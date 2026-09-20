<?php
require_once __DIR__.'/../lib/mailer.php';  // Script pour l'envoi d'e-mail via PHPMailer
require_once __DIR__.'/../db.php';  // Connexion à la base de données

// Activer les erreurs
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Vérifier si la connexion MySQLi est toujours active
if ($conn === null || !$conn->ping()) {
    die("Erreur : La connexion MySQLi est fermée ou invalide.");
}

if (isset($_POST['username']) && isset($_POST['email']) && isset($_POST['right'])) {
    $username = $_POST['username'];
    $email = $_POST['email'];
    $right = $_POST['right'];

    // Générer un token unique pour l'initialisation du mot de passe
    $reset_token = bin2hex(random_bytes(16));  // 32 caractères hexadécimaux
    $token_expiration = date('Y-m-d H:i:s', strtotime('+1 day'));  // Token valide pendant 24h

    // Insérer l'utilisateur dans la base de données avec le token et un placeholder pour le mot de passe
    $stmt = $conn->prepare("INSERT INTO users (username, email, `right`, reset_token, reset_expires) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('sssss', $username, $email, $right, $reset_token, $token_expiration);


    if ($stmt->execute()) {
        // Lien d'initialisation du mot de passe
        $reset_link = "http://192.168.1.100/set-password.php?token=" . $reset_token;

        // Objet et corps de l'e-mail
        $subject = "Initialisez votre mot de passe";
        $body = "Bonjour $username,\n\nVeuillez cliquer sur le lien ci-dessous pour initialiser votre mot de passe :\n$reset_link\n\nCe lien expirera dans 24 heures.";

        // Insérer l'e-mail dans la table 'mails'
        $stmt_mail = $conn->prepare("INSERT INTO emails (receivers, object, body, status, created_at) VALUES (?, ?, ?, 'pending', NOW())");

        if (!$stmt_mail) {
            die("Erreur de préparation de l'e-mail : " . $conn->error);
        }

        $stmt_mail->bind_param('sss', $email, $subject, $body);

        if ($stmt_mail->execute()) {
            echo "Utilisateur créé et e-mail ajouté à la file d'attente.";
        } else {
            echo "Utilisateur créé, mais l'e-mail n'a pas pu être ajouté à la file d'attente.";
        }

        $stmt_mail->close();

    } else {
        echo "Erreur lors de la création de l'utilisateur.";
    }
}
?>
