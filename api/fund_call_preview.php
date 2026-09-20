<?php
// api/fund_call_preview.php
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
  require_once $root.'/lib/funds_call_helpers.php';

  $pid = isset($_GET['period_id']) ? (int)$_GET['period_id'] : 0;
  if ($pid <= 0) { echo json_encode(['ok'=>false,'error'=>'period_id']); exit; }

  $opts = [];
  foreach (['target_date','last_water_start','last_water_end','last_water_amount','macif_annual','edf_monthly','water_total'] as $k) {
    if (isset($_GET[$k]) && $_GET[$k] !== '') $opts[$k] = $_GET[$k];
  }

  $data = fund_call_forecast($conn, $pid, $opts);
  echo json_encode(['ok'=>true] + $data, JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  error_log('[fund_call_preview] '.$e->getMessage());
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'server_error','hint'=>$e->getMessage()]);
}
