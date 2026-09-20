<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__.'/../vendor/autoload.php';
session_start();

// Scopes nécessaires pour lire les e-mails
define('SCOPES', implode(' ', [Google_Service_Gmail::GMAIL_READONLY]));

function authenticateGmail() {
    $client = new Google_Client();
    $client->setApplicationName('Gmail API Test');
    $client->setAuthConfig(__DIR__.'/../credentials.json'); // Chemin vers le fichier credentials.json
    $client->setScopes(SCOPES);
    $client->setAccessType('offline');
    $client->setPrompt('select_account consent');

    $tokenPath = __DIR__.'/../token.json';
    if (file_exists($tokenPath)) {
        $accessToken = json_decode(file_get_contents($tokenPath), true);
        $client->setAccessToken($accessToken);
    }

    // Rafraîchir le token s'il a expiré
    if ($client->isAccessTokenExpired()) {
        if ($client->getRefreshToken()) {
            $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
        } else {
            $authUrl = $client->createAuthUrl();
            printf("Ouvrez ce lien dans votre navigateur : <a href='%s' target='_blank'>Se connecter à Gmail</a>", $authUrl);
            echo "<br><form method='POST'>";
            echo "Code d'autorisation : <input type='text' name='auth_code'>";
            echo "<button type='submit'>Envoyer</button>";
            echo "</form>";
            
            if (isset($_POST['auth_code'])) {
                $authCode = trim($_POST['auth_code']);
                $accessToken = $client->fetchAccessTokenWithAuthCode($authCode);
                $client->setAccessToken($accessToken);
                file_put_contents($tokenPath, json_encode($client->getAccessToken()));
            }
        }
    }

    return $client;
}

function getLastEmails($client) {
    $service = new Google_Service_Gmail($client);
    $results = $service->users_messages->listUsersMessages('me', ['maxResults' => 5]);
    $messages = $results->getMessages();
    $emails = [];

    foreach ($messages as $message) {
        $msg = $service->users_messages->get('me', $message->getId());
        $payload = $msg->getPayload();
        $headers = $payload->getHeaders();

        $emailData = [
            'from' => '',
            'subject' => '',
            'date' => ''
        ];

        foreach ($headers as $header) {
            if ($header->getName() == 'From') {
                $emailData['from'] = $header->getValue();
            } elseif ($header->getName() == 'Subject') {
                $emailData['subject'] = $header->getValue();
            } elseif ($header->getName() == 'Date') {
                $emailData['date'] = $header->getValue();
            }
        }

        $emails[] = $emailData;
    }

    return $emails;
}

// Authentification et récupération des e-mails
$client = authenticateGmail();
$emails = getLastEmails($client);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Derniers e-mails Gmail</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
</head>
<body>
    <div class="container mt-5">
        <h2>Derniers e-mails reçus</h2>
        <ul class="list-group">
            <?php foreach ($emails as $email): ?>
                <li class="list-group-item">
                    <strong>De :</strong> <?= htmlspecialchars($email['from']) ?><br>
                    <strong>Sujet :</strong> <?= htmlspecialchars($email['subject']) ?><br>
                    <small><strong>Date :</strong> <?= htmlspecialchars($email['date']) ?></small>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</body>
</html>
