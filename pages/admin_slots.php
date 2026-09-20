<?php
session_start();
require_once __DIR__.'/../db.php';

// Assurez-vous que l'utilisateur est un administrateur
if ($_SESSION['role'] !== 'admin') {
    header('Location: index.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $agSlot = $_POST['agSlot'];
    $adminId = $_SESSION['user_id'];

    // Insertion dans la table ag_slots
    $stmt = $conn->prepare("INSERT INTO ag_slots (slot_datetime, created_by) VALUES (?, ?)");
    $stmt->bind_param("si", $agSlot, $adminId);
    
    if ($stmt->execute()) {
        echo "Créneau ajouté avec succès.";
    } else {
        echo "Erreur lors de l'ajout du créneau.";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Proposition de créneaux AG</title>
</head>
<body>
    <h1>Proposer des créneaux pour l'Assemblée Générale (AG)</h1>
    <form action="admin_slots.php" method="POST">
        <label for="agSlot">Propose a new slot:</label>
        <input type="datetime-local" id="agSlot" name="agSlot" required>
        <button type="submit">Add Slot</button>
    </form>
</body>
</html>
