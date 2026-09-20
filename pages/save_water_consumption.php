<?php
session_start();
header('Content-Type: application/json');

require_once __DIR__.'/../db.php';

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "error" => "Utilisateur non authentifié"]);
    exit;
}

$userId = $_SESSION['user_id'];
$current_month = date("n");
$current_year = date("Y");

$data = json_decode(file_get_contents("php://input"), true);

if (!$data || !is_array($data)) {
    echo json_encode(["success" => false, "error" => "Données invalides"]);
    exit;
}

$errors = [];

// Identifier le semestre en cours
$semester_start = ($current_month <= 6) ? "$current_year-01-01 00:00:00" : "$current_year-07-01 00:00:00";
$semester_end   = ($current_month <= 6) ? "$current_year-06-30 23:59:59" : "$current_year-12-31 23:59:59";


foreach ($water_meters as $meter) {
    $meter_id = $meter['meter_id'];

    echo "<h4>Compteur ID : {$meter_id}</h4>";

    $stmt = $conn->prepare("SELECT id, meter_value, reading_date FROM water_consumption WHERE water_meter_id = ? ORDER BY reading_date DESC LIMIT 3");
    $stmt->bind_param("i", $meter_id);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        echo "ID relevé : " . $row['id'] . ", Valeur : " . $row['meter_value'] . ", Date : " . $row['reading_date'] . "<br>";
    }

    $stmt->close();
}

foreach ($data as $meter_id => $meter_value) {
    if (!is_numeric($meter_value) || $meter_value <= 0) {
        $errors[] = "Valeur invalide pour le compteur ID $meter_id";
        continue;
    }

    // Vérification de l'existence d'un relevé pour ce semestre
    $sql_check = "
        SELECT id FROM water_consumption 
        WHERE water_meter_id = ? 
        AND DATE(reading_date) BETWEEN ? AND ?
    ";
    $stmt_check = $conn->prepare($sql_check);
    if (!$stmt_check) {
        $errors[] = "Erreur préparation SQL check : " . $conn->error;
        continue;
    }

    $stmt_check->bind_param("iss", $meter_id, $semester_start, $semester_end);
    $stmt_check->execute();
    $result_check = $stmt_check->get_result();
    $existing_entry = $result_check->fetch_assoc();
    $stmt_check->close();

    if ($existing_entry) {
        // Mise à jour uniquement si relevé existant pour le semestre en cours
        $sql_update = "UPDATE water_consumption SET meter_value = ?, reading_date = NOW() WHERE id = ?";
        $stmt_update = $conn->prepare($sql_update);
        if (!$stmt_update) {
            $errors[] = "Erreur préparation SQL update : " . $conn->error;
            continue;
        }
        $stmt_update->bind_param("di", $meter_value, $existing_entry['id']);
        if (!$stmt_update->execute()) {
            $errors[] = "Erreur exécution SQL update : " . $stmt_update->error;
        }
        $stmt_update->close();
    } else {
        // Sinon, insertion d'un nouveau relevé
        $sql_insert = "INSERT INTO water_consumption (water_meter_id, meter_value, reading_date) VALUES (?, ?, NOW())";
        $stmt_insert = $conn->prepare($sql_insert);
        if (!$stmt_insert) {
            $errors[] = "Erreur préparation SQL insert : " . $conn->error;
            continue;
        }
        $stmt_insert->bind_param("id", $meter_id, $meter_value);
        if (!$stmt_insert->execute()) {
            $errors[] = "Erreur exécution SQL insert : " . $stmt_insert->error;
        }
        $stmt_insert->close();
    }
}

if (empty($errors)) {
    echo json_encode(["success" => true, "message" => "Consommations enregistrées avec succès"]);
} else {
    echo json_encode(["success" => false, "errors" => $errors]);
}

$conn->close();
exit;