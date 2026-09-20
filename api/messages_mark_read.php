<?php
// api/messages_mark_read.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';

$uid = require_user_id();
check_csrf_optional();

$in  = get_input();
$cid = (int)($in['conversation_id'] ?? 0);
if ($cid<=0) json_fail(400, 'conversation_id manquant');

// Vérifier participation
$st = $conn->prepare("SELECT 1 FROM conversation_participants WHERE conversation_id=? AND user_id=? LIMIT 1");
$st->bind_param('ii', $cid, $uid);
$st->execute();
$ok = (bool)$st->get_result()->fetch_row();
$st->close();
if (!$ok) json_fail(403, 'Accès refusé à cette conversation');

$st = $conn->prepare("UPDATE conversation_participants SET last_read_at=NOW() WHERE conversation_id=? AND user_id=?");
$st->bind_param('ii', $cid, $uid);
$ok = $st->execute();
$st->close();

json_ok(['updated'=>$ok]);
