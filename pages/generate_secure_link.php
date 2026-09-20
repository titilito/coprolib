<?php
session_start();
require_once __DIR__.'/../db.php';

// 🔐 Lecture unique de php://input
$rawInput = file_get_contents('php://input');


$data = json_decode($rawInput, true);
$documentId = intval($data['document_id'] ?? 0);

if (!$documentId || !isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Requête invalide.']);
    exit;
}
// Générer un token sécurisé
$token = bin2hex(random_bytes(32));

// Enregistrer dans la base
$stmt = $conn->prepare("INSERT INTO document_links (token, document_id) VALUES (?, ?)");
$stmt->bind_param("si", $token, $documentId);
$stmt->execute();

$link = $_SERVER['HTTP_HOST'] . "/download.php?token=$token&debug=1";
echo json_encode([
    'success' => true,
    'link' => $link,
    'document_id' => $documentId
]);

