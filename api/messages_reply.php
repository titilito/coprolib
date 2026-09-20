<?php
// message_reply.php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../db.php';

if (empty($_SESSION['user_id'])) {
  http_response_code(401);
  echo json_encode(['success' => false, 'message' => 'Non authentifié']);
  exit;
}

$uid = (int)$_SESSION['user_id'];

// --- Récupération des données (JSON ou x-www-form-urlencoded) ---
$raw = file_get_contents('php://input');
$in  = json_decode($raw, true);
if (!is_array($in) || $in === []) {
  // fallback POST classique
  $in = $_POST;
}

$origId = isset($in['original_message_id']) ? (int)$in['original_message_id'] : 0;
$reply  = trim((string)($in['reply'] ?? ''));

if ($origId <= 0 || $reply === '') {
  http_response_code(400);
  echo json_encode(['success'=>false,'message'=>'Paramètres manquants (original_message_id, reply)']);
  exit;
}

// --- Charger le message d’origine et vérifier l’accès ---
$sql = "SELECT id, user_id, sender_user_id, title
        FROM user_messages
        WHERE id = ? AND user_id = ?
        LIMIT 1";
$st = $conn->prepare($sql);
if (!$st) {
  http_response_code(500);
  echo json_encode(['success'=>false,'message'=>'Erreur préparation SQL (load)']);
  exit;
}
$st->bind_param('ii', $origId, $uid);
$st->execute();
$orig = $st->get_result()->fetch_assoc();
$st->close();

if (!$orig) {
  http_response_code(403);
  echo json_encode(['success'=>false,'message'=>"Accès refusé au message d’origine"]);
  exit;
}

$toUserId = (int)($orig['sender_user_id'] ?? 0);
if ($toUserId <= 0) {
  http_response_code(400);
  echo json_encode(['success'=>false,'message'=>"Impossible de répondre : pas de destinataire valide (sender_user_id manquant)."]);
  exit;
}

// --- Construire le titre de réponse ---
$origTitle = (string)($orig['title'] ?? '');
$replyTitle = trim($origTitle) !== '' ? 'Re: ' . $origTitle : 'Réponse';

// (optionnel) tronquer message côté serveur pour éviter des payloads énormes
$MAX_LEN = 5000;
if (mb_strlen($reply) > $MAX_LEN) {
  $reply = mb_substr($reply, 0, $MAX_LEN);
}

// --- Insérer le nouveau message ---
$ins = $conn->prepare("INSERT INTO user_messages
  (user_id, sender_user_id, title, message, created_at, status)
  VALUES (?, ?, ?, ?, NOW(), 'unread')");
if (!$ins) {
  http_response_code(500);
  echo json_encode(['success'=>false,'message'=>'Erreur préparation SQL (insert)']);
  exit;
}
$ins->bind_param('iiss', $toUserId, $uid, $replyTitle, $reply);
$ok = $ins->execute();
$newId = $ok ? (int)$ins->insert_id : 0;
$ins->close();

if (!$ok) {
  http_response_code(500);
  echo json_encode(['success'=>false,'message'=>'Échec de l’envoi de la réponse']);
  exit;
}

// (optionnel) NE PAS marquer le message d’origine comme lu ici, tu as déjà un endpoint dédié.
// Si tu veux le faire automatiquement, décommente ceci :
$up = $conn->prepare("UPDATE user_messages SET status='read', seen_at=NOW() WHERE id=? AND user_id=?");
$up->bind_param('ii', $origId, $uid);
$up->execute(); $up->close();

echo json_encode([
  'success' => true,
  'id'      => $newId,
  'to'      => $toUserId,
  'title'   => $replyTitle,
  'created_at' => date('Y-m-d H:i:s')
], JSON_UNESCAPED_UNICODE);
