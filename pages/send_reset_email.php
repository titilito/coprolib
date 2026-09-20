<?php
header('Content-Type: application/json');
require_once __DIR__.'/../db.php';  // Inclure la connexion à la base de données

if (isset($_POST['user_id']) && isset($_POST['email']) && isset($_POST['object']) && isset($_POST['body'])) {
    $user_id = $_POST['user_id'];
    $email = $_POST['email'];
    $object = $_POST['object'];
    $body = $_POST['body'];

    // Générer un token unique pour la réinitialisation du mot de passe
    $reset_token = bin2hex(random_bytes(16));  // 32 caractères hexadécimaux
    $token_expiration = date('Y-m-d H:i:s', strtotime('+1 hour')); // Token valide pour 1 heure

    // Mettre à jour le reset_token et sa date d'expiration dans la base de données
    $stmt = $conn->prepare("UPDATE users SET reset_token = ?, reset_expires = ? WHERE id = ?");
    $stmt->bind_param('ssi', $reset_token, $token_expiration, $user_id);

    if ($stmt->execute()) {
        // Ajouter le lien de réinitialisation dans l'email
        $reset_link = "http://192.168.1.100/reset_password.php?token=" . $reset_token;

        // Mise à jour du corps du mail pour inclure le lien de réinitialisation sécurisé
        $body .= "\n\nVeuillez cliquer sur le lien ci-dessous pour réinitialiser votre mot de passe :\n" . $reset_link;

        // Insertion de l'email dans la table emails
        $stmt = $conn->prepare("INSERT INTO emails (receivers, object, body, status) VALUES (?, ?, ?, 'pending')");
        $stmt->bind_param('sss', $email, $object, $body);

        if ($stmt->execute()) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Erreur lors de l\'insertion de l\'email.']);
        }

        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'error' => 'Erreur lors de la mise à jour du reset_token.']);
    }
} else {
    echo json_encode(['success' => false, 'error' => 'Paramètres manquants.']);
}

$conn->close();
?>
