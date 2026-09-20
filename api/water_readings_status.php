<?php
// api/water_readings_status.php — état des relevés (admin)
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);

$today = new DateTimeImmutable('today');
$threshold = $today->modify('-30 days')->format('Y-m-d');

$sql = "
  SELECT wm.id AS meter_id, wm.reference, wm.description, wm.photo_url,
         a.id AS apartment_id, a.name AS apartment_name
  FROM water_meters wm
  JOIN apartment_water_meter awm ON awm.water_meter_id = wm.id
  JOIN apartments a ON a.id = awm.apartment_id
  ORDER BY a.id ASC, wm.reference ASC, wm.id ASC
";
$rs = $conn->query($sql);
$items = [];
$needsAny = false;
$lastGlobal = null;

$stmtLast = $conn->prepare("SELECT meter_value, reading_date FROM water_consumption WHERE water_meter_id = ? ORDER BY reading_date DESC LIMIT 1");
if (!$stmtLast) json(['success'=>false,'message'=>'Erreur SQL: '.$conn->error]);

while ($m = $rs->fetch_assoc()) {
  $mid = (int)$m['meter_id'];
  $lastDate = null;
  $lastValue = null;
  $stmtLast->bind_param('i', $mid);
  $stmtLast->execute();
  $r = $stmtLast->get_result()->fetch_assoc();
  if ($r) {
    $lastDate = $r['reading_date'];
    $lastValue = $r['meter_value'] !== null ? (float)$r['meter_value'] : null;
    if ($lastGlobal === null || $lastDate > $lastGlobal) $lastGlobal = $lastDate;
  }

  $needs = (!$lastDate || $lastDate < $threshold);
  if ($needs) $needsAny = true;

  $items[] = [
    'meter_id' => $mid,
    'reference' => $m['reference'],
    'description' => $m['description'],
    'photo_url' => $m['photo_url'],
    'apartment_id' => (int)$m['apartment_id'],
    'apartment_name' => $m['apartment_name'],
    'last_date' => $lastDate,
    'last_value' => $lastValue,
    'needs_reading' => $needs ? 1 : 0
  ];
}
$stmtLast->close();
$rs->close();

json([
  'success' => true,
  'needs_reading' => $needsAny ? 1 : 0,
  'last_global' => $lastGlobal,
  'items' => $items
]);
