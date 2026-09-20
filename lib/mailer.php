<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

file_put_contents('/var/www/html/log.txt', date('Y-m-d H:i:s') . " - Cron exécuté\n", FILE_APPEND);


require __DIR__ . '/../vendor/autoload.php';  // Inclure l'autoload de Composer
require_once __DIR__ . '/../env.php';

// Connexion à la base de données MariaDB
require_once __DIR__ . '/../db.php';

// Récupérer les e-mails avec le statut 'pending'
$query = "SELECT e.*, d.server_file_name FROM emails e
          LEFT JOIN documents d ON e.document_id = d.id
          WHERE e.status = 'pending'";

$result = mysqli_query($conn, $query);

// Charger le template d'e-mail
$template = file_get_contents(__DIR__ . '/../email_template.html');

// Envoyer les e-mails
$mail = new PHPMailer(true);

if (mysqli_num_rows($result) > 0) {
    while ($email = mysqli_fetch_assoc($result)) {
        try {
            // Configuration SMTP
            $mail->isSMTP();
	        $mail->Host       = getenv('SMTP_HOST');
	        $mail->SMTPAuth   = true;                    // Activer l'authentification SMTP
	        $mail->Username   = getenv('SMTP_USERNAME');
	        $mail->Password   = getenv('SMTP_PASSWORD');
	        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // Activer TLS
	        $mail->Port       = (int) getenv('SMTP_PORT');

	        $mail->CharSet = 'UTF-8';

            // Remplacer les placeholders dans le template
            $emailBody = str_replace('{{body}}', nl2br($email['body']), $template);
            $emailBody = str_replace('{{subject}}', $email['object'], $emailBody);

            // Configurer l'e-mail
            $mail->setFrom('140boucicaut@thierryguyotdelahardrouyere.fr', 'Copropiété - 140 R.Boucicaut');
            $receivers = explode(',', $email['receivers']);  // Gérer plusieurs destinataires
            foreach ($receivers as $receiver) {
                $mail->addAddress(trim($receiver));  // Ajouter chaque destinataire
            }

            $mail->isHTML(true);
            $mail->Subject = $email['object'];  // Utiliser le sujet de la base de données
            $mail->Body    = $emailBody;  // Utiliser le template
            $mail->AltBody = strip_tags($email['body']) . "\n\nCe message est généré automatiquement. Veuillez ne pas répondre.";

            if (!empty($email['server_file_name'])) {
                $filePath = __DIR__ . '/../documents/' . $email['server_file_name'];
                if (file_exists($filePath)) {
                    $mail->addAttachment($filePath);
                }
            }

            // Envoyer l'e-mail
            $mail->send();

            // Mise à jour de la base de données avec le statut "sent" et le timestamp
            $updateQuery = "UPDATE emails SET status = 'sent', sent_at = NOW() WHERE id = {$email['id']}";
            mysqli_query($conn, $updateQuery);

        } catch (Exception $e) {
            // Si une erreur se produit, mettre à jour le statut "failed"
            $updateQuery = "UPDATE emails SET status = 'failed' WHERE id = {$email['id']}";
            mysqli_query($conn, $updateQuery);

            echo "Erreur lors de l'envoi de l'e-mail à {$email['receivers']}: {$mail->ErrorInfo}\n";
        }

        // Réinitialiser PHPMailer pour le prochain e-mail
        $mail->clearAddresses();
    }
} else {
    echo "Aucun e-mail à envoyer.";
}


?>
