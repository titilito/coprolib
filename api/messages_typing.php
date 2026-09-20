<?php
// api/messages_typing.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';

$uid = require_user_id();
check_csrf_optional();

$in  = get_input();
$cid = (int)($in['conversation_id'] ?? 0);
$on  = isset($in['typing']) ? (bool)$in['typing'] : true;

if ($cid<=0) json_fail(400, 'conversation_id manquant');

/* Ici on pourrait stocker en Redis/mémoire partagée: key "typing:$cid:$uid" TTL 5s */
json_ok(['typing'=>$on, 'at'=>date('Y-m-d H:i:s')]);
