<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__.'/../vendor/autoload.php';  // Inclure l'autoload de Composer
require_once __DIR__.'/../env.php';

$mail = new PHPMailer(true);

try {
    // Configuration du serveur SMTP
    $mail->isSMTP();
    $mail->Host       = getenv('SMTP_HOST');
    $mail->SMTPAuth   = true;                    // Activer l'authentification SMTP
    $mail->Username   = getenv('SMTP_USERNAME');
    $mail->Password   = getenv('SMTP_PASSWORD');
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // Activer TLS
    $mail->Port       = (int) getenv('SMTP_PORT');

    // Paramètres de l'e-mail
    $mail->setFrom('140boucicaut@thierryguyotdelahardrouyere.fr', 'Copropiété - 140 R.Boucicaut');
    $mail->addAddress('thierry.guyot67@gmail.com');    // Destinataire

    // Contenu de l'e-mail
    $mail->isHTML(true);  // Format HTML
    $mail->Subject = 'Test d\'envoi d\'e-mail via OVH';
    $mail->Body    = 'Voici un test d\'envoi d\'e-mail via OVH <b>avec PHPMailer</b>';
    $mail->AltBody = 'Voici un test d\'envoi d\'e-mail en texte brut via OVH';  // Version texte

    // Envoyer l'e-mail
    $mail->send();
    echo 'Le message a été envoyé avec succès';
} catch (Exception $e) {
    echo "Le message n'a pas pu être envoyé. Erreur: {$mail->ErrorInfo}";
}
?>