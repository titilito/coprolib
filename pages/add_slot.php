<?php
include(__DIR__.'/../db.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $slot = $_POST['slot'];

    // Vérifiez si le champ est rempli
    if (!empty($slot)) {
        $stmt = $conn->prepare("INSERT INTO ag_slots (slot) VALUES (?)");
        $stmt->bind_param("s", $slot);

        if ($stmt->execute()) {
            echo "Créneau ajouté avec succès.";
        } else {
            echo "Erreur lors de l'ajout du créneau.";
        }
    } else {
        echo "Le créneau ne peut pas être vide.";
    }
}
?>
