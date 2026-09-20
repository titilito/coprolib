<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
require_once __DIR__.'/../db.php';

// Vérifiez que les paramètres id et status sont passés
if (isset($_GET['id']) && isset($_GET['status'])) {
    $email_id = $_GET['id'];
    $new_status = $_GET['status'];

    // Préparez la requête pour mettre à jour le statut
    $stmt = $conn->prepare("UPDATE emails SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $new_status, $email_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => $stmt->error]);
    }

    $stmt->close();
} else {
    echo json_encode(['success' => false, 'error' => 'Invalid parameters']);
}

$conn->close();

?>
