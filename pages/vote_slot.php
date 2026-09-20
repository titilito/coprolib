<?php
session_start();
require_once __DIR__.'/../db.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $slotId = $_POST['slotId'];
    $userId = $_SESSION['user_id'];

    // Vérifier si l'utilisateur a déjà voté pour ce créneau
    $checkVote = $conn->prepare("SELECT id FROM user_slots_votes WHERE user_id = ? AND slot_id = ?");
    $checkVote->bind_param("ii", $userId, $slotId);
    $checkVote->execute();
    $checkVote->store_result();

    if ($checkVote->num_rows == 0) {
        // Insertion du vote dans la table user_slots_votes
        $stmt = $conn->prepare("INSERT INTO user_slots_votes (user_id, slot_id) VALUES (?, ?)");
        $stmt->bind_param("ii", $userId, $slotId);
        if ($stmt->execute()) {
            echo "Vote enregistré avec succès.";
        } else {
            echo "Erreur lors de l'enregistrement du vote.";
        }
    } else {
        echo "Vous avez déjà voté pour ce créneau.";
    }
}
?>
