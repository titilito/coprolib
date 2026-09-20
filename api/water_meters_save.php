<?php
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);
check_csrf();

header('Content-Type: application/json; charset=utf-8');

$id          = isset($_POST['id']) ? (int)$_POST['id'] : 0;
$reference   = trim($_POST['reference'] ?? '');
$description = trim($_POST['description'] ?? '');
$photo_url   = trim($_POST['photo_url'] ?? '');
$photo_url   = ($photo_url === '') ? null : $photo_url;

$apartments  = $_POST['apartments'] ?? [];

if ($reference === '') { echo json_encode(['success'=>false,'message'=>'Référence requise']); exit; }

if ($id > 0){
  $stmt = $conn->prepare('UPDATE water_meters SET reference=?, description=?, photo_url=? WHERE id=?');
  $stmt->bind_param('sssi', $reference, $description, $photo_url, $id);
  $ok = $stmt->execute(); $stmt->close();
  if (!$ok) { echo json_encode(['success'=>false,'message'=>'Maj compteur impossible']); exit; }
} else {
  $stmt = $conn->prepare('INSERT INTO water_meters (reference, description, photo_url) VALUES (?,?,?)');
  $stmt->bind_param('sss', $reference, $description, $photo_url);
  $ok = $stmt->execute();
  if (!$ok) { $stmt->close(); echo json_encode(['success'=>false,'message'=>'Création impossible']); exit; }
  $id = (int)$stmt->insert_id;
  $stmt->close();
}

/* Sync apartment_water_meter */
$del = $conn->prepare('DELETE FROM apartment_water_meter WHERE water_meter_id=?');
$del->bind_param('i',$id); $del->execute(); $del->close();

if (is_array($apartments)){
  $ins = $conn->prepare('INSERT IGNORE INTO apartment_water_meter (apartment_id, water_meter_id) VALUES (?,?)');
  foreach ($apartments as $aid){
    $a = (int)$aid;
    if ($a>0){ $ins->bind_param('ii',$a,$id); $ins->execute(); }
  }
  $ins->close();
}

echo json_encode(['success'=>true,'id'=>$id]);
