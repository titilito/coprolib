<?php
// api/_bootstrap.php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once __DIR__.'/../db.php';

function json($arr){ header('Content-Type: application/json; charset=utf-8'); echo json_encode($arr); exit; }
function must_admin(mysqli $conn){
  if (empty($_SESSION['user_id'])) { http_response_code(401); json(['success'=>false,'message'=>'Auth requise']); }
  $uid = (int)$_SESSION['user_id'];
  $stmt = $conn->prepare('SELECT user_right FROM users WHERE id = ?');
  $stmt->bind_param('i',$uid);
  $stmt->execute();
  $r = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if (!$r || $r['user_right'] !== 'admin'){ http_response_code(403); json(['success'=>false,'message'=>'Accès refusé']); }
}

function must_auth(mysqli $conn) {
  if (session_status() !== PHP_SESSION_ACTIVE) session_start();
  if (empty($_SESSION['user_id'])) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success'=>false,'message'=>'Not authenticated']);
    exit;
  }
}


function check_csrf(){
  $t = $_POST['csrf'] ?? ($_GET['csrf'] ?? '');
  if (!$t){
    $raw = file_get_contents('php://input');
    if ($raw){
      $j = json_decode($raw,true);
      if (is_array($j) && !empty($j['csrf'])) $t = $j['csrf'];
    }
  }
  $hdr = $_SERVER['HTTP_X_CSRF'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
  if (!$t && $hdr) $t = $hdr;
  if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $t)){
    http_response_code(400); json(['success'=>false,'message'=>'CSRF invalide']);
  }
}
