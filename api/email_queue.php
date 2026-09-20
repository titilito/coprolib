<?php
// api/email_queue.php — ajoute un email en file d'attente (admin)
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

  $receivers = $_POST['receivers'] ?? '';
  if (is_array($receivers)) $receivers = implode(',', $receivers);
  $receivers = trim((string)$receivers);
  $subject = trim((string)($_POST['subject'] ?? ''));
  $body = trim((string)($_POST['body'] ?? ''));
  $document_id = isset($_POST['document_id']) ? (int)$_POST['document_id'] : null;

  if ($receivers === '' || $subject === '' || $body === '') {
    echo json_encode(['ok'=>false,'error'=>'missing_fields']); exit;
  }

  $stmt = $conn->prepare("INSERT INTO emails (receivers, object, body, status, document_id) VALUES (?,?,?,'pending',?)");
  $stmt->bind_param('sssi', $receivers, $subject, $body, $document_id);
  $stmt->execute();
  $id = (int)$stmt->insert_id;
  $stmt->close();

  echo json_encode(['ok'=>true,'id'=>$id]);
} catch (Throwable $e) {
  error_log('[email_queue] '.$e->getMessage());
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'server_error','hint'=>$e->getMessage()]);
}
