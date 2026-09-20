<?php
// api/water_meters_photo_delete.php
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);
check_csrf();

header('Content-Type: application/json; charset=utf-8');
function out($ok,$data=[]){ echo json_encode(array_merge(['success'=>$ok],$data)); exit; }

$raw = json_decode(file_get_contents('php://input'), true);
$id  = isset($raw['id']) ? (int)$raw['id'] : 0;
if ($id <= 0) { http_response_code(400); out(false,['message'=>'ID invalide']); }

// Récupère l’URL actuelle
$stmt = $conn->prepare('SELECT photo_url FROM water_meters WHERE id=? LIMIT 1');
$stmt->bind_param('i',$id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();
$stmt->close();

if (!$row){ http_response_code(404); out(false,['message'=>'Compteur introuvable']); }

$photo = trim((string)($row['photo_url'] ?? ''));
if ($photo){
  // On supprime le fichier seulement s’il est dans notre dossier uploads/water_meters (sécurité)
  $root = realpath(__DIR__.'/../uploads/water_meters');
  $target = realpath(__DIR__.'/../'.preg_replace('#^/+?#','',$photo)); // normalise chemin relatif
  if ($root && $target && str_starts_with($target, $root) && is_file($target)){
    @unlink($target);
  }
}

// Vide le champ en BDD
$u = $conn->prepare('UPDATE water_meters SET photo_url=NULL WHERE id=?');
$u->bind_param('i',$id);
$ok = $u->execute();
$u->close();

out($ok, $ok ? [] : ['message'=>'Mise à jour BDD impossible']);
