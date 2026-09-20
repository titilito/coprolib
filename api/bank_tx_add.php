<?php
// api/bank_tx_add.php
declare(strict_types=1);
ini_set('display_errors',1); error_reporting(E_ALL);
session_start();
require_once __DIR__.'/../db.php';

header('Content-Type: application/json; charset=utf-8');

// Auth basique
if (empty($_SESSION['user_id'])) {
  http_response_code(401);
  echo json_encode(['success'=>false,'message'=>'Non autorisé']); exit;
}

$raw = file_get_contents('php://input');
$in  = json_decode($raw, true);

if (!is_array($in)) {
  echo json_encode(['success'=>false,'message'=>'Payload JSON invalide']); exit;
}

// Champs requis
$op_date = trim($in['op_date'] ?? '');
$label   = trim($in['label']   ?? '');
$type    = trim($in['type']    ?? '');
$amount  = $in['amount']       ?? null;

// Nettoyages
if ($op_date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $op_date)) {
  echo json_encode(['success'=>false,'message'=>'Date invalide (YYYY-MM-DD)']); exit;
}
if ($label === '') {
  echo json_encode(['success'=>false,'message'=>'Libellé requis']); exit;
}

$allowed = ['income','expense','adjustment','invoice'];
if (!in_array($type, $allowed, true)) {
  echo json_encode(['success'=>false,'message'=>'Type invalide']); exit;
}

if (!is_numeric($amount)) {
  echo json_encode(['success'=>false,'message'=>'Montant invalide']); exit;
}
$amount = (float)$amount;

// Normalise le signe selon le type
if ($type === 'expense' || $type === 'invoice') {
  $amount = -abs($amount);
} elseif ($type === 'income') {
  $amount = abs($amount);
} // adjustment: on garde le signe saisi

// Optionnels
$doc_id = isset($in['doc_id']) && $in['doc_id'] !== '' ? (int)$in['doc_id'] : null;
$notes  = isset($in['notes'])  ? trim((string)$in['notes']) : null;

// Source DB + meta JSON (colonne "meta")
$source = 'manual';
if ($type === 'invoice') $source = 'invoice';
elseif ($type === 'adjustment') $source = 'adjust';

$meta = null;
$metaPayload = [];
if ($notes !== null && $notes !== '') $metaPayload['notes'] = $notes;
if ($type !== '') $metaPayload['type'] = $type;
if (!empty($metaPayload)) {
  $meta = json_encode($metaPayload, JSON_UNESCAPED_UNICODE);
}

// Insertion
$sql = "INSERT INTO bank_transactions (account_id, op_date, label, amount, source, doc_id, meta)
        VALUES (1, ?, ?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
if (!$stmt) {
  echo json_encode(['success'=>false,'message'=>'Préparation SQL impossible']); exit;
}
$stmt->bind_param('ssdsis', $op_date, $label, $amount, $source, $doc_id, $meta);
$ok = $stmt->execute();

if (!$ok) {
  echo json_encode(['success'=>false,'message'=>'Insertion impossible: '.$stmt->error]); 
  $stmt->close(); exit;
}
$id = (int)$stmt->insert_id;
$stmt->close();

echo json_encode(['success'=>true,'id'=>$id]);
