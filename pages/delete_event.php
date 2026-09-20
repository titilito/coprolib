<?php
require_once __DIR__.'/../db.php';

// Récupérer l'ID de l'événement à masquer
$id = $_POST['id'];

// Mettre à jour le champ is_deleted à 1 pour masquer l'événement
$sql = "UPDATE events SET is_deleted = 1 WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    echo "success";
} else {
    echo "error: " . $conn->error;
}

$stmt->close();
$conn->close();
?>
