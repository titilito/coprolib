<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
  if (($_SESSION['user_right'] ?? '') !== 'admin') {
    http_response_code(403); echo json_encode(['ok'=>false,'error'=>'forbidden']); exit;
  }
  if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf'] ?? '')) {
    http_response_code(400); echo json_encode(['ok'=>false,'error'=>'csrf']); exit;
  }

  $root = dirname(__DIR__, 1);
  require_once $root.'/db.php';

  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) { echo json_encode(['ok'=>false,'error'=>'id']); exit; }

  // Nettoyage inputs
  $poste         = trim((string)($_POST['poste'] ?? ''));
  $date_facture  = ($_POST['date_facture'] ?? '') ?: null;
  $service_start = ($_POST['service_start'] ?? '') ?: null;
  $service_end   = ($_POST['service_end']   ?? '') ?: null;
  $montant       = isset($_POST['montant']) ? (float)$_POST['montant'] : null;
  $qty           = isset($_POST['qty']) && $_POST['qty'] !== '' ? (float)$_POST['qty'] : null;
  $validated     = isset($_POST['validated']) ? (int)((int)$_POST['validated'] === 1) : null;
  $imputable     = ($_POST['imputable'] ?? null);
  if ($validated !== null) {
    $imputable = $validated;
  }
  $document_id = isset($_POST['document_id']) ? (int)$_POST['document_id'] : null;
  if ($document_id <= 0) $document_id = null;

  // Swap si inversion de dates
  if ($service_start && $service_end && $service_start > $service_end) {
    [$service_start, $service_end] = [$service_end, $service_start];
  }

  $stmt = $conn->prepare("
    UPDATE factures
    SET poste = ?,
        date_facture = ?,
        service_start = ?,
        service_end = ?,
        montant = ?,
        qty = ?,
        imputable = ?,
        validated = ?,
        document_id = ?
    WHERE id = ?
    LIMIT 1
  ");
  $stmt->bind_param(
    'ssssddiiii',
    $poste,
    $date_facture,
    $service_start,
    $service_end,
    $montant,
    $qty,
    $imputable,
    $validated,
    $document_id,
    $id
  );
  $stmt->execute();
  $stmt->close();

  echo json_encode(['ok'=>true]);
} catch (Throwable $e) {
  error_log('[facture_update] '.$e->getMessage());
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'server_error','hint'=>$e->getMessage()]);
}
