<?php
// api/conversations.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';

$uid = require_user_id();
check_csrf_optional();

$q      = trim((string)($_GET['q'] ?? ''));
$limit  = max(1, min(50, (int)($_GET['limit']  ?? 20)));
$offset = max(0, (int)($_GET['offset'] ?? 0));

/*
 * On récupère les conversations où l'utilisateur est participant, avec :
 * - dernier message
 * - nombre de messages non lus (depuis last_read_at)
 * - l’autre participant (pour 1:1)
 */
$sql = "
  SELECT c.id AS conversation_id, c.title, c.created_at,
         lm.id AS last_message_id, lm.body AS last_message_body, lm.created_at AS last_message_at,
         cp.last_read_at,
         -- non lus = messages plus récents que last_read_at et non envoyés par l'utilisateur
         SUM(CASE WHEN m.created_at > IFNULL(cp.last_read_at, '1970-01-01') AND m.sender_user_id <> ? THEN 1 ELSE 0 END) AS unread_count
  FROM conversations c
  JOIN conversation_participants cp ON cp.conversation_id = c.id AND cp.user_id = ?
  LEFT JOIN messages m ON m.conversation_id = c.id
  LEFT JOIN LATERAL (
      SELECT mm.* FROM messages mm
      WHERE mm.conversation_id = c.id
      ORDER BY mm.id DESC
      LIMIT 1
  ) lm ON TRUE
  WHERE 1
";
$params = 'ii';
$bind   = [$uid, $uid];

if ($q !== '') {
  // recherche sur titre / dernier message
  $sql .= " AND (c.title LIKE CONCAT('%', ?, '%') OR lm.body LIKE CONCAT('%', ?, '%'))";
  $params .= 'ss'; $bind[] = $q; $bind[] = $q;
}
$sql .= "
  GROUP BY c.id
  ORDER BY COALESCE(lm.created_at, c.created_at) DESC
  LIMIT ? OFFSET ?
";
$params .= 'ii'; $bind[] = $limit; $bind[] = $offset;

$st = $conn->prepare($sql);
$st->bind_param($params, ...$bind);
$st->execute();
$res = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

/* Optionnel : charger un “otherUser” pour les conversations à 2 */
foreach ($res as &$row) {
  $cid = (int)$row['conversation_id'];
  $st2 = $conn->prepare("SELECT u.id,u.username,u.profile_picture 
                         FROM conversation_participants cp 
                         JOIN users u ON u.id=cp.user_id 
                         WHERE cp.conversation_id=? AND cp.user_id<>? LIMIT 1");
  $st2->bind_param('ii', $cid, $uid);
  $st2->execute();
  $row['other_user'] = $st2->get_result()->fetch_assoc() ?: null;
  $st2->close();
}

json_ok(['conversations'=>$res]);
