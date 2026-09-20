<?php
session_start();
require_once __DIR__.'/../db.php';

ini_set('display_errors', 0);
error_reporting(E_ALL);

function logd($msg) {
    file_put_contents(__DIR__ . '/../debug_download.txt', '['.date('c')."] ".$msg."\n", FILE_APPEND);
}

logd("---- hit download.php ----");
logd("GET=" . json_encode($_GET));

$token = $_GET['token'] ?? '';
if (!$token) {
    http_response_code(400);
    logd("No token");
    exit("❌ Lien invalide.");
}

// Rechercher le lien
$stmt = $conn->prepare("
    SELECT dl.id, dl.document_id, dl.downloaded_at, d.server_file_name, d.original_file_name
    FROM document_links dl
    JOIN documents d ON d.id = dl.document_id
    WHERE dl.token = ?
");
$stmt->bind_param("s", $token);
$stmt->execute();
$result = $stmt->get_result();
$link = $result->fetch_assoc();
$stmt->close();

if (!$link) {
    http_response_code(404);
    logd("Token not found");
    exit("❌ Lien introuvable ou expiré.");
}

if (!empty($link['downloaded_at'])) {
    http_response_code(403);
    logd("Already downloaded at ".$link['downloaded_at']);
    exit("⚠️ Ce document a déjà été téléchargé.");
}

// Résolution du chemin de fichier
$serverFile = $link['server_file_name'] ?? '';
// Si $serverFile est ABSOLU (/var/www/...), on n’ajoute pas DOCUMENT_ROOT
if (strlen($serverFile) > 0 && $serverFile[0] === '/') {
    $filePath = $serverFile;
} else {
    $root = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/');
    $filePath = $root . '/' . ltrim($serverFile, '/');
}
$real = realpath($filePath);
logd("server_file_name=".$serverFile." -> filePath=".$filePath." -> realpath=".$real);

if ($real === false || !is_file($real)) {
    http_response_code(404);
    logd("File not found on disk");
    exit("❌ Fichier non trouvé sur le serveur.");
}

$size = filesize($real);
if ($size === false) {
    http_response_code(500);
    logd("filesize() failed");
    exit("❌ Erreur serveur (filesize).");
}

// ⚠️ Marquer comme téléchargé AVANT l’envoi (on ne sait pas si le client ira au bout)
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
$stmt = $conn->prepare("UPDATE document_links SET downloaded_at = NOW(), downloaded_ip = ? WHERE id = ?");
$stmt->bind_param("si", $ip, $link['id']);
if (!$stmt->execute()) {
    logd("UPDATE failed: ".$stmt->error);
}
$stmt->close();

// Préparation headers
$downloadName = basename($link['original_file_name'] ?: basename($real));

// Évite toute sortie avant headers
if (ob_get_level()) { @ob_end_clean(); }

// En-têtes de téléchargement
header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="'.str_replace('"', '', $downloadName).'"');
header('Content-Length: ' . $size);
header('Cache-Control: private, no-transform, no-store, must-revalidate');
header('Pragma: public');
header('Expires: 0');

// Envoi du fichier
$ok = readfile($real);
logd("readfile returned=".var_export($ok, true)." bytes_expected=".$size);

exit;
