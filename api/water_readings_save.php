<?php
// api/water_readings_save.php — enregistre des relevés de compteurs
// Admin : tous les compteurs. Utilisateur standard : uniquement les compteurs
// rattachés à son (ses) appartement(s).
require_once __DIR__.'/_bootstrap.php';
must_auth($conn);
check_csrf();

$userId  = (int)$_SESSION['user_id'];
$isAdmin = (($_SESSION['user_right'] ?? 'user') === 'admin');

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) $data = $_POST ?: $_GET;

$date = trim((string)($data['date'] ?? ''));
if ($date === '') $date = (new DateTimeImmutable('today'))->format('Y-m-d');

$readings = $data['readings'] ?? [];
if (is_string($readings)) $readings = json_decode($readings, true);
if (!is_array($readings) || empty($readings)) {
  json(['success'=>false,'message'=>'Aucun relevé fourni.']);
}

// Un utilisateur non-admin ne peut déclarer que les compteurs de son appartement.
$allowedMeterIds = null;
if (!$isAdmin) {
  $allowedMeterIds = [];
  $stmtAllowed = $conn->prepare("
    SELECT awm.water_meter_id
    FROM user_apartment ua
    JOIN apartment_water_meter awm ON awm.apartment_id = ua.apartment_id
    WHERE ua.user_id = ?
  ");
  $stmtAllowed->bind_param('i', $userId);
  $stmtAllowed->execute();
  $resAllowed = $stmtAllowed->get_result();
  while ($row = $resAllowed->fetch_assoc()) {
    $allowedMeterIds[(int)$row['water_meter_id']] = true;
  }
  $stmtAllowed->close();
}

$stmtLast = $conn->prepare("SELECT meter_value, reading_date FROM water_consumption WHERE water_meter_id = ? ORDER BY reading_date DESC LIMIT 1");
$stmtSel  = $conn->prepare("SELECT id FROM water_consumption WHERE water_meter_id = ? AND reading_date = ? LIMIT 1");
$stmtIns  = $conn->prepare("INSERT INTO water_consumption (water_meter_id, meter_value, reading_date) VALUES (?,?,?)");
$stmtUpd  = $conn->prepare("UPDATE water_consumption SET meter_value = ? WHERE id = ? LIMIT 1");

if (!$stmtLast || !$stmtSel || !$stmtIns || !$stmtUpd) {
  json(['success'=>false,'message'=>'Erreur SQL: '.$conn->error]);
}

$errors = [];
$saved = 0;

foreach ($readings as $r) {
  $mid = (int)($r['water_meter_id'] ?? 0);
  $val = $r['meter_value'] ?? null;
  if ($mid <= 0 || $val === null || !is_numeric($val)) {
    $errors[] = "Relevé invalide pour le compteur $mid";
    continue;
  }

  if ($allowedMeterIds !== null && !isset($allowedMeterIds[$mid])) {
    $errors[] = "Compteur $mid non autorisé pour cet utilisateur";
    continue;
  }
  $val = (float)$val;

  // Vérifie cohérence par rapport au dernier relevé
  $stmtLast->bind_param('i', $mid);
  $stmtLast->execute();
  $last = $stmtLast->get_result()->fetch_assoc();
  if ($last && $last['reading_date'] <= $date) {
    $lastVal = (float)$last['meter_value'];
    if ($val < $lastVal) {
      $errors[] = "Compteur $mid : valeur inférieure au dernier relevé ($lastVal)";
      continue;
    }
  }

  $stmtSel->bind_param('is', $mid, $date);
  $stmtSel->execute();
  $exists = $stmtSel->get_result()->fetch_assoc();
  if ($exists) {
    $id = (int)$exists['id'];
    $stmtUpd->bind_param('di', $val, $id);
    $stmtUpd->execute();
  } else {
    $stmtIns->bind_param('ids', $mid, $val, $date);
    $stmtIns->execute();
  }
  $saved++;
}

$stmtLast->close();
$stmtSel->close();
$stmtIns->close();
$stmtUpd->close();

if ($errors) {
  json(['success'=>false,'message'=>'Certains relevés sont invalides.', 'errors'=>$errors]);
}

json(['success'=>true,'saved'=>$saved]);
