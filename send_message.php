<?php
include('db.php');

file_put_contents('debug_send_message.txt', print_r($_POST, true));

// Vérifier que les données sont envoyées
if (isset($_POST['title'], $_POST['content'], $_POST['users'])) {
    $title = $_POST['title'];
    $content = $_POST['content'];
    $userIds = $_POST['users'];  // Peut être une chaîne ou un tableau

    // Forcer $userIds à être un tableau
    if (!is_array($userIds)) {
        $userIds = array($userIds);
    }

    // Pour chaque utilisateur sélectionné, insérer un message
    foreach ($userIds as $userId) {
        $query = "INSERT INTO user_messages (user_id, title, message, status) VALUES (?, ?, ?, 'unread')";
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            error_log("Erreur de préparation de la requête : " . $conn->error);
            continue;
        }
        $stmt->bind_param("iss", $userId, $title, $content);
        if (!$stmt->execute()) {
            error_log("Erreur d'exécution : " . $stmt->error);
        }
        $stmt->close();
    }

    // Répondre avec succès
    echo json_encode(['success' => true]);
} else {
    // Si des données sont manquantes
    echo json_encode(['success' => false]);
}
?>
