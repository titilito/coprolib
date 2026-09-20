<?php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentification requise.']);
    exit;
}

require_once __DIR__.'/../db.php';
require_once __DIR__.'/../lib/facture_categories.php';

$userId       = (int)$_SESSION['user_id'];
$documentId   = (int)($_POST['document_id'] ?? 0);
$typeFacture  = trim($_POST['type_facture'] ?? '');

if ($documentId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Document invalide.']);
    exit;
}
if ($typeFacture !== '' && !in_array($typeFacture, FACTURE_CATEGORIES, true)) {
    echo json_encode(['success' => false, 'message' => 'Catégorie invalide.']);
    exit;
}

$stmt = $conn->prepare("
    SELECT d.metadatas
    FROM documents d
    JOIN document_apartment da ON da.document_id = d.id
    JOIN user_apartment ua ON ua.apartment_id = da.apartment_id
    WHERE d.id = ? AND ua.user_id = ? AND d.is_deleted = 0
    LIMIT 1
");
$stmt->bind_param('ii', $documentId, $userId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Document introuvable ou accès refusé.']);
    exit;
}

$metas = [];
if (!empty($row['metadatas'])) {
    $tmp = json_decode($row['metadatas'], true);
    if (is_array($tmp)) $metas = $tmp;
}

if ($typeFacture === '') {
    unset($metas['type_facture']);
} else {
    $metas['type_facture'] = $typeFacture;
}

$json = empty($metas) ? null : json_encode($metas, JSON_UNESCAPED_UNICODE);

$upd = $conn->prepare("UPDATE documents SET metadatas = ? WHERE id = ?");
$upd->bind_param('si', $json, $documentId);
$upd->execute();
$upd->close();

echo json_encode(['success' => true]);
