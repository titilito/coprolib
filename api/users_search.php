<?php
// api/users_search.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';

$uid   = require_user_id();
check_csrf_optional();

$q     = trim((string)($_GET['q'] ?? ''));
$limit = max(1, min(30, (int)($_GET['limit'] ?? 12)));

if ($q === '') json_ok(['users'=>[]]);

$sql = "SELECT id, username, email, profile_picture
        FROM users
        WHERE id<>? AND (username LIKE CONCAT('%',?,'%') OR email LIKE CONCAT('%',?,'%'))
        ORDER BY username ASC
        LIMIT ?";
$st = $conn->prepare($sql);
$st->bind_param('issi', $uid, $q, $q, $limit);
$st->execute();
$rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
$st->close();

json_ok(['users'=>$rows]);
