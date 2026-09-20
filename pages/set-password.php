<?php
require_once __DIR__.'/../db.php';  // Connexion à la base de données

if (isset($_GET['token'])) {
    $token = $_GET['token'];

    // Vérifier si le token est valide et qu'il n'a pas expiré
    $stmt = $conn->prepare("SELECT id, reset_expires FROM users WHERE reset_token = ?");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $current_time = date('Y-m-d H:i:s');

        if ($current_time < $user['reset_expires']) {
            // Le token est valide, afficher le formulaire pour définir le mot de passe
            echo "
                <form action='process_set_password.php' method='POST'>
                    <input type='hidden' name='user_id' value='{$user['id']}'>
                    <label for='new_password'>Nouveau mot de passe :</label>
                    <input type='password' name='new_password' required>
                    <button type='submit'>Définir le mot de passe</button>
                </form>
            ";
        } else {
            echo "Le lien de réinitialisation a expiré.";
        }
    } else {
        echo "Token invalide.";
    }
}
?>
