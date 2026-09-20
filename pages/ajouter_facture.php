<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require __DIR__.'/../db.php'; // Connexion MySQLi

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emetteur = $_POST['emetteur'] ?? '';
    $date_facture = $_POST['date_facture'] ?? '';
    $montant = isset($_POST['montant']) ? floatval($_POST['montant']) : 0;

    if (empty($emetteur) || empty($date_facture) || $montant <= 0) {
        die(json_encode(["success" => false, "error" => "Données manquantes ou invalides."]));
    }

    // Définir le type de facture et la répartition
    $imputable = 0;
    $repartition = [];

    // Récupérer les appartements et leurs tantièmes
    $sql_apartments = "SELECT id, tantiemes FROM apartments";
    $result = $conn->query($sql_apartments);

    if (!$result) {
        die(json_encode(["success" => false, "error" => "Erreur SQL : " . $conn->error]));
    }

    $apartments = [];
    while ($row = $result->fetch_assoc()) {
        $apartments[] = $row;
    }

    // Répartition selon l'émetteur
    if (stripos($emetteur, "EDF") !== false) {
        $imputable = 1;
        foreach ($apartments as $apartment) {
            if ($apartment['id'] == 1 || $apartment['id'] == 2) {
                $repartition[$apartment['id']] = $montant / 2;
            }
        }
    } elseif (stripos($emetteur, "MACIF") !== false) {
        $imputable = 1;
        $total_tantiemes = array_sum(array_column($apartments, 'tantiemes'));
        foreach ($apartments as $apartment) {
            $repartition[$apartment['id']] = ($montant * $apartment['tantiemes']) / $total_tantiemes;
        }
    } elseif (stripos($emetteur, "Eau") !== false) {
        $imputable = 1;
        $total_consommation = 0;
        foreach ($apartments as $apartment) {
            if ($total_consommation > 0) {
                $repartition[$apartment['id']] = ($montant * $apartment['consommation']) / $total_consommation;
            }
        }
    }

    // Enregistrer la facture
    $stmt = $conn->prepare("INSERT INTO factures (type, emetteur, date_facture, montant, imputable) VALUES ('facture', ?, ?, ?, ?)");
    if ($stmt === false) {
        die(json_encode(["success" => false, "error" => "Erreur préparation SQL : " . $conn->error]));
    }

    $stmt->bind_param("ssdi", $emetteur, $date_facture, $montant, $imputable);
    if ($stmt->execute()) {
        $facture_id = $stmt->insert_id;
        $stmt->close();

        // Enregistrer la répartition
        $stmt = $conn->prepare("INSERT INTO paiements (facture_id, apartment_id, montant) VALUES (?, ?, ?)");
        if ($stmt === false) {
            die(json_encode(["success" => false, "error" => "Erreur préparation SQL (paiements) : " . $conn->error]));
        }

        foreach ($repartition as $apartment_id => $montant_apartment) {
            $stmt->bind_param("iid", $facture_id, $apartment_id, $montant_apartment);
            if (!$stmt->execute()) {
                die(json_encode(["success" => false, "error" => "Erreur exécution SQL (paiements) : " . $stmt->error]));
            }
        }

        $stmt->close();
        echo json_encode(["success" => true, "facture_id" => $facture_id]);
    } else {
        die(json_encode(["success" => false, "error" => "Erreur SQL (factures) : " . $stmt->error]));
    }
}

$conn->close();
?>
