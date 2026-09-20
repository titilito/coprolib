<?php
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);
check_csrf();

$raw = json_decode(file_get_contents('php://input'), true);
$id  = isset($raw['id']) ? (int)$raw['id'] : 0;
if ($id <= 0) json(['success'=>false,'message'=>'ID invalide']);

$stmt = $conn->prepare('DELETE FROM water_meters WHERE id=?');
$stmt->bind_param('i',$id);
$ok = $stmt->execute();
$stmt->close();

json(['success'=>$ok ? true : false]);
