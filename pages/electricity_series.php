<?php
// electricity_series.php — série mensuelle (12 derniers mois) pour le mini-widget du tableau de bord
ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);
session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['error'=>'auth']); exit; }

require_once __DIR__.'/../db.php';
require_once __DIR__.'/../lib/electricity_helpers.php';
electricity_ensure_schema($conn);

$end   = new DateTime('last day of this month');
$start = new DateTime('first day of this month');
$start->modify('-11 months');

$res = $conn->query("SELECT period_start, period_end, kwh FROM electricity_consumption
                      WHERE period_end >= '".$start->format('Y-m-d')."' AND period_start <= '".$end->format('Y-m-d')."'
                      ORDER BY period_start ASC");

$byMonth = []; // 'YYYY-MM' => kwh
$cursor = clone $start;
while ($cursor <= $end) {
  $byMonth[$cursor->format('Y-m')] = 0.0;
  $cursor->modify('+1 month');
}

while ($row = $res->fetch_assoc()) {
  $ps = new DateTime($row['period_start']);
  $pe = new DateTime($row['period_end']);
  $days = (int)$ps->diff($pe)->days + 1;
  $share = ((float)$row['kwh']) / max(1,$days);

  $d = clone $ps;
  for ($i=0; $i<$days; $i++) {
    $key = $d->format('Y-m');
    if (isset($byMonth[$key])) $byMonth[$key] += $share;
    $d->modify('+1 day');
  }
}

$labels = [];
$values = [];
foreach ($byMonth as $key => $kwh) {
  $d = DateTime::createFromFormat('Y-m-d', $key.'-01');
  $labels[] = $d->format('M Y');
  $values[] = round($kwh, 2);
}

echo json_encode(['labels'=>$labels, 'values'=>$values], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
