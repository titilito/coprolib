<?php
require_once __DIR__.'/../db.php';
require_once __DIR__.'/../lib/ocr_helpers.php';

header('Content-Type: application/json; charset=utf-8');

$payload = !empty($_POST) ? $_POST : json_decode(file_get_contents('php://input'), true);
$id = (int)($payload['document_id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['success' => false, 'error' => "Identifiant de document invalide"]);
    exit;
}

$stmt = $conn->prepare("SELECT server_file_name FROM documents WHERE id = ?");
if (!$stmt) {
    echo json_encode(['success' => false, 'error' => 'Requête invalide']);
    exit;
}
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result()->fetch_assoc();
$stmt->close();

$file = $res['server_file_name'] ?? '';
if (!$file) {
    echo json_encode(['success' => false, 'error' => 'Document introuvable']);
    exit;
}

$ocr = ocr_extract_text($file, 'fra');
$text = trim($ocr['text'] ?? '');
if ($text === '') {
    $msg = $ocr['error'] ?? 'OCR vide';
    echo json_encode(['success' => false, 'error' => $msg]);
    exit;
}

$stmt = $conn->prepare("UPDATE documents SET ocr_text = ? WHERE id = ?");
if (!$stmt) {
    echo json_encode(['success' => false, 'error' => 'Impossible de mettre à jour le document']);
    exit;
}
$stmt->bind_param('si', $text, $id);
if (!$stmt->execute()) {
    $err = $stmt->error ?: 'Erreur inconnue';
    $stmt->close();
    echo json_encode(['success' => false, 'error' => 'Échec mise à jour OCR : ' . $err]);
    exit;
}
$stmt->close();

echo json_encode(['success' => true, 'chars' => mb_strlen($text)]);
