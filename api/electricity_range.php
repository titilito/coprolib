<?php
// api/electricity_range.php — enregistre la plage de dates utilisateur (électricité).
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../lib/electricity_helpers.php';

must_auth($conn);
check_csrf();

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) $data = $_POST ?: $_GET;

$from = isset($data['from']) ? trim((string)$data['from']) : '';
$to   = isset($data['to']) ? trim((string)$data['to']) : '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    json(['success' => false, 'message' => 'Plage invalide']);
}

$uid = (int)$_SESSION['user_id'];
$key = 'electricity_range_user_' . $uid;
$val = json_encode(['from' => $from, 'to' => $to], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if (!electricity_set_setting($conn, $key, $val)) {
    json(['success' => false, 'message' => 'Erreur SQL: ' . $conn->error]);
}

json(['success' => true]);
