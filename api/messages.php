<?php
// api/messages.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';

$uid = require_user_id();
check_csrf_optional();

$cid    = (int)($_GET['conversation_id'] ?? 0);
$after  = (int)($_GET['after_id'] ?? 0);   // pour charger les messages plus récents que X
$before = (int)($_GET['before_id'] ?? 0);  // pour “scrollback” (plus anciens que X)
$limit  = max(1, min(100, (int)($_GET['limit'] ?? 50)));

if ($cid <= 0) json_fail(400, 'conversation_id manquant');

// Vérifier que l’utilisateur participe à la conversation
$st = $conn->prepare("SELECT 1 FROM conversation_participants WHERE conversation_id=? AND user_id=? LIMIT 1");
$st->bind_param('ii', $cid, $uid);
$st->execute();
$ok = (bool)$st->get_result()->fetch_row();
$st->close();
if (!$ok) json_fail(403, 'Accès refusé à cette conversation');

$sql = "SELECT m.id, m.sender_user_id, u.username, u.profile_picture,
               m.body, m.created_at
        FROM messages m
        LEFT JOIN users u ON u.id=m.sender_user_id
        WHERE m.conversation_id=?";
$params='i'; $bind=[$cid];

if ($after > 0) { $sql .= " AND m.id > ?"; $params.='i'; $bind[]=$after; }
if ($before> 0) { $sql .= " AND m.id < ?"; $params.='i'; $bind[]=$before; }

$sql .= " ORDER BY m.id DESC LIMIT ?";
$params.='i'; $bind[]=$limit;

$st = $conn->prepare($sql);
$st->bind_param($params, ...$bind);
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

// On renvoie du plus ancien au plus récent côté UI (souvent plus simple à peindre)
$rows = array_reverse($rows);

json_ok(['messages'=>$rows]);
