<?php
// api/conversations_create.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';

$uid = require_user_id();
check_csrf_optional();

$in         = get_input();
$peerId     = (int)($in['user_id'] ?? 0);
$title      = trim((string)($in['title'] ?? ''));

if ($peerId <= 0) json_fail(400, 'user_id destinataire requis');
if ($peerId === $uid) json_fail(400, 'Impossible de créer une conversation avec soi‑même');

// Vérifier que le destinataire existe
$st = $conn->prepare("SELECT id, username FROM users WHERE id=? LIMIT 1");
$st->bind_param('i', $peerId);
$st->execute();
$peer = $st->get_result()->fetch_assoc();
$st->close();
if (!$peer) json_fail(404, 'Utilisateur introuvable');

// Chercher une 1:1 existante (exactement 2 participants)
$sql = "
  SELECT c.id
  FROM conversations c
  JOIN conversation_participants a ON a.conversation_id=c.id AND a.user_id=?
  JOIN conversation_participants b ON b.conversation_id=c.id AND b.user_id=?
  WHERE (SELECT COUNT(*) FROM conversation_participants cp WHERE cp.conversation_id=c.id)=2
  LIMIT 1
";
$st = $conn->prepare($sql);
$st->bind_param('ii', $uid, $peerId);
$st->execute();
$exist = $st->get_result()->fetch_assoc();
$st->close();

if ($exist) {
  json_ok(['conversation'=>['id'=>(int)$exist['id'], 'reused'=>true]]);
}

// Sinon on crée
if ($title==='') $title = $peer['username'] ?? ('Conv avec #'.$peerId);

$conn->begin_transaction();
try {
  $st = $conn->prepare("INSERT INTO conversations (title, created_at) VALUES (?, NOW())");
  $st->bind_param('s', $title);
  $st->execute();
  $cid = (int)$st->insert_id;
  $st->close();

  $now = date('Y-m-d H:i:s');
  $st = $conn->prepare("INSERT INTO conversation_participants (conversation_id, user_id, last_read_at, added_at) VALUES 
                        (?, ?, NULL, ?), (?, ?, NULL, ?)");
  $st->bind_param('iisiis', $cid, $uid, $now, $cid, $peerId, $now);
  $st->execute();
  $st->close();

  $conn->commit();
  json_ok(['conversation'=>['id'=>$cid, 'reused'=>false]]);
} catch (Throwable $e) {
  $conn->rollback();
  json_fail(500, 'Création impossible', ['error'=>$e->getMessage()]);
}
