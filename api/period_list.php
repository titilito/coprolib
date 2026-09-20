<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
  if (($_SESSION['user_right'] ?? '') !== 'admin') {
    http_response_code(403); echo json_encode(['ok'=>false,'error'=>'forbidden']); exit;
  }
  $root = dirname(__DIR__, 1);
  require_once $root.'/db.php';

  $rs = $conn->query("
    SELECT id, label, start_date, end_date, due_date, locked
    FROM fund_periods
    ORDER BY id DESC
    LIMIT 50
  ");
  $items = [];
  while ($row = $rs->fetch_assoc()){
    $items[] = [
      'id' => (int)$row['id'],
      'label' => $row['label'],
      'start_date' => $row['start_date'],
      'end_date' => $row['end_date'],
      'due_date' => $row['due_date'],
      'locked' => (int)$row['locked'],
    ];
  }
  echo json_encode(['ok'=>true,'items'=>$items]);
} catch (Throwable $e) {
  error_log('[period_list] '.$e->getMessage());
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'server_error']);
}
