<?php
// api/messages_send.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';

$uid = require_user_id();
check_csrf_optional();

$in   = get_input();
$cid  = (int)($in['conversation_id'] ?? 0);
$body = trim((string)($in['body'] ?? ''));

if ($cid<=0 || $body==='') json_fail(400, 'conversation_id et body requis');

// Vérifier participation
$st = $conn->prepare("SELECT 1 FROM conversation_participants WHERE conversation_id=? AND user_id=? LIMIT 1");
$st->bind_param('ii', $cid, $uid);
$st->execute();
$ok = (bool)$st->get_result()->fetch_row();
$st->close();
if (!$ok) json_fail(403, 'Accès refusé à cette conversation');

$st = $conn->prepare("INSERT INTO messages (conversation_id, sender_user_id, body, created_at) VALUES (?, ?, ?, NOW())");
$st->bind_param('iis', $cid, $uid, $body);
$ok = $st->execute();
$msgId = $ok ? (int)$st->insert_id : 0;
$st->close();

if (!$ok) json_fail(500, 'Échec envoi');

json_ok(['message'=>[
  'id'=>$msgId,
  'conversation_id'=>$cid,
  'sender_user_id'=>$uid,
  'body'=>$body,
  'created_at'=>date('Y-m-d H:i:s')
]]);