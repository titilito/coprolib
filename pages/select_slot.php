<?php
// Inclure la connexion à la base de données
include(__DIR__.'/../db.php');

// Vérifier si une requête POST a été reçue
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupérer les IDs de créneaux
    $slotIds = $_POST['slot_ids'] ?? '';

    if (!empty($slotIds)) {
        // Éclater les IDs en tableau
        $slotIdsArray = explode(',', $slotIds);

        // Préparer la requête SQL pour mettre à jour le statut et l'utilisateur qui a sélectionné les créneaux
        $placeholders = implode(',', array_fill(0, count($slotIdsArray), '?'));
        $sql = "UPDATE ag_slots SET status = 'selected', selected_by = ?, selected_on = NOW() WHERE id IN ($placeholders)";

        // Préparer la requête avec mysqli
        if ($stmt = $conn->prepare($sql)) {
            // Bind les paramètres (premier paramètre de bind_param contient un nombre de 'i' égal au nombre de slot IDs)
            $types = str_repeat('i', count($slotIdsArray) + 1);
            $userId = $_SESSION['user_id']; // ou une autre variable contenant l'ID de l'utilisateur

            // Ajouter l'ID de l'utilisateur au début des paramètres
            $params = array_merge([$types, $userId], $slotIdsArray);

            // Utiliser call_user_func_array pour passer dynamiquement les paramètres
            call_user_func_array([$stmt, 'bind_param'], $this->makeValuesReferenced($params));

            // Exécuter la requête
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Créneaux sélectionnés avec succès']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Erreur lors de la sélection des créneaux']);
            }
            $stmt->close();
        } else {
            echo json_encode(['success' => false, 'message' => 'Erreur lors de la préparation de la requête']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Aucun créneau sélectionné']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Requête invalide']);
}

// Fonction pour corriger l'utilisation de call_user_func_array avec bind_param
function makeValuesReferenced($arr) {
    $refs = [];
    foreach ($arr as $key => $value) {
        $refs[$key] = &$arr[$key];
    }
    return $refs;
}

?>
