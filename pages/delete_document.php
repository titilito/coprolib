<?php
require_once __DIR__.'/../db.php';
session_start();
header('Content-Type: application/json');

// Vérifier que l'utilisateur est bien connecté
if (!isset($_SESSION['user_id'])) {
    echo json_encode(["success" => false, "error" => "Utilisateur non connecté."]);
    exit;
}

// Vérifier que l'ID du document est bien envoyé
$documentId = isset($_POST['document_id']) ? intval($_POST['document_id']) : 0;
if ($documentId == 0) {
    echo json_encode(["success" => false, "error" => "ID de document invalide."]);
    exit;
}

// Mettre à jour `is_deleted` à 1
$query = "UPDATE documents SET is_deleted = 1 WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $documentId);

if ($stmt->execute()) {
    echo json_encode(["success" => true]);
} else {
    echo json_encode(["success" => false, "error" => "Erreur lors de la suppression."]);
}

$stmt->close();
$conn->close();
?>
