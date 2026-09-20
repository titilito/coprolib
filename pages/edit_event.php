<?php
// Connexion à la base de données
require_once __DIR__.'/../db.php';

// Récupérer les données envoyées via POST
$id = $_POST['id'];
$name = $_POST['name'];
$start_date = $_POST['start_date'];
$end_date = $_POST['end_date'];
$description = $_POST['description'];

// Préparer la mise à jour de l'événement
$sql = "UPDATE events SET name = ?, start_date = ?, end_date = ?, description = ? WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ssssi", $name, $start_date, $end_date, $description, $id);

if ($stmt->execute()) {
    echo "success";
} else {
    echo "error: " . $conn->error;
}

$stmt->close();
$conn->close();
?>
