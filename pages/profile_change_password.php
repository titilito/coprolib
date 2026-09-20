<?php
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../db.php';
header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['ok'=>false,'msg'=>'Non autorisé']); exit; }
$userId = (int)$_SESSION['user_id'];

$csrf = $_POST['csrf'] ?? '';
if (!hash_equals($_SESSION['csrf'] ?? '', $csrf)) {
  http_response_code(400); echo json_encode(['ok'=>false,'msg'=>'CSRF invalide']); exit;
}

$cur = $_POST['current'] ?? '';
$new = $_POST['new'] ?? '';
$rep = $_POST['repeat'] ?? '';

if (!$cur || !$new || !$rep) { echo json_encode(['ok'=>false,'msg'=>'Champs manquants']); exit; }
if ($new !== $rep) { echo json_encode(['ok'=>false,'msg'=>'Les mots de passe ne correspondent pas']); exit; }

// Récupère le hash actuel
$hash = null;
$st = $conn->prepare("SELECT password FROM users WHERE id=?");
$st->bind_param("i",$userId); $st->execute(); $st->bind_result($hash); $st->fetch(); $st->close();
if (!$hash) { echo json_encode(['ok'=>false,'msg'=>'Utilisateur introuvable']); exit; }

// Compat md5 => migrer au passage
$valid = false;
if (strlen($hash) === 32 && ctype_xdigit($hash)) {
  // ancien md5
  $valid = (md5($cur) === $hash);
} else {
  // hash password_hash()
  $valid = password_verify($cur, $hash);
}
if (!$valid) { echo json_encode(['ok'=>false,'msg'=>'Mot de passe actuel incorrect']); exit; }

// Règles basiques de robustesse
if (strlen($new) < 10 || !preg_match('/[A-Z]/',$new) || !preg_match('/[a-z]/',$new) || !preg_match('/\d/',$new)) {
  echo json_encode(['ok'=>false,'msg'=>'Mot de passe trop faible (10+ car., majuscule, minuscule, chiffre)']); exit;
}

$newHash = password_hash($new, PASSWORD_DEFAULT);

// Mets à jour (et migre si md5)
$st = $conn->prepare("UPDATE users SET password=? WHERE id=?");
$st->bind_param("si", $newHash, $userId);
$ok = $st->execute();
$st->close();

echo json_encode(['ok'=>$ok, 'msg'=>$ok?'Mot de passe mis à jour.':'Erreur de mise à jour']);
