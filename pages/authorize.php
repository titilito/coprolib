<?php
require __DIR__.'/../vendor/autoload.php';

use Google\Client;

session_start();

$client = new Client();
$client->setApplicationName("Gmail API Sync");
$client->setScopes(Google\Service\Gmail::MAIL_GOOGLE_COM);
$client->setAuthConfig(__DIR__.'/../credentials.json');
$client->setAccessType('offline');
$client->setPrompt('select_account consent');

$redirectUri = 'https://da27-2a01-cb00-13de-d500-ac76-31ac-9d7d-8b.eu.ngrok.io/oauth2callback';// Remplace avec ton URL ngrok
$client->setRedirectUri($redirectUri);

// Si pas encore de token, on redirige vers Google OAuth
if (!isset($_GET['code'])) {
    $authUrl = $client->createAuthUrl();
    echo "Ouvrez cette URL pour autoriser l'accès : <a href='$authUrl'>$authUrl</a>";
    exit;
}

// Récupération du token avec le code reçu
$token = $client->fetchAccessTokenWithAuthCode($_GET['code']);
file_put_contents(__DIR__.'/../token.json', json_encode($token));
echo "✅ Token stocké avec succès.";
?>
