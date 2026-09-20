<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__.'/../db.php';

if (empty($_SESSION['user_id'])) {
  http_response_code(401);
  echo json_encode(['success'=>false,'message'=>'Non authentifié']);
  exit;
}

$uid = (int)$_SESSION['user_id'];
$id  = 0;

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
  $id = (int)$_GET['id'];
} else {
  $in  = json_decode(file_get_contents('php://input'), true) ?? $_POST;
  $id  = isset($in['id']) ? (int)$in['id'] : 0;
}

if ($id <= 0) {
  http_response_code(400);
  echo json_encode(['success'=>false,'message'=>'id manquant']);
  exit;
}

// Vérifier que le message appartient à l'utilisateur
$st = $conn->prepare("SELECT 1 FROM user_messages WHERE id=? AND user_id=? LIMIT 1");
$st->bind_param('ii', $id, $uid);
$st->execute();
$ok = (bool)$st->get_result()->fetch_row();
$st->close();

if (!$ok) {
  http_response_code(403);
  echo json_encode(['success'=>false,'message'=>'Accès refusé']);
  exit;
}

// Marquer comme lu
$up = $conn->prepare("UPDATE user_messages SET status='read', seen_at=NOW() WHERE id=? AND user_id=?");
$up->bind_param('ii', $id, $uid);
$ok2 = $up->execute();
$up->close();

echo json_encode(['success'=>$ok2]);
