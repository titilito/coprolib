<?php
require_once __DIR__.'/../db.php';  // Connexion à la base de données

if (isset($_POST['user_id']) && isset($_POST['new_password'])) {
    $user_id = $_POST['user_id'];
    $new_password = password_hash($_POST['new_password'], PASSWORD_BCRYPT);  // Hachage du mot de passe

    // Mise à jour du mot de passe et suppression du reset_token
    $stmt = $conn->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?");
    $stmt->bind_param('si', $new_password, $user_id);

    if ($stmt->execute()) {
        echo "Votre mot de passe a été défini avec succès.";
    } else {
        echo "Erreur lors de la définition du mot de passe.";
    }
}
?>
