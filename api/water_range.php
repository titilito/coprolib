<?php
// api/water_range.php
// Enregistre la plage de dates utilisateur (eau).

require_once __DIR__ . '/_bootstrap.php';

must_auth($conn);
check_csrf();

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
  $data = $_POST ?: $_GET;
}

$from = isset($data['from']) ? trim((string)$data['from']) : '';
$to   = isset($data['to']) ? trim((string)$data['to']) : '';
if ($from === '' || $to === '') {
  json(['success' => false, 'error' => 'Plage invalide']);
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
  json(['success' => false, 'error' => 'Format invalide']);
}

function api_table_exists(mysqli $conn, string $table): bool {
  $table = $conn->real_escape_string($table);
  $sql   = "SHOW TABLES LIKE '$table'";
  if ($rs = $conn->query($sql)) {
    $ok = $rs->num_rows > 0;
    $rs->close();
    return $ok;
  }
  return false;
}

if (!api_table_exists($conn, 'settings')) {
  $sql = "CREATE TABLE IF NOT EXISTS `settings` (
            `key`   VARCHAR(191) NOT NULL,
            `value` TEXT DEFAULT NULL,
            PRIMARY KEY (`key`)
          ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
  if (!$conn->query($sql)) {
    json(['success' => false, 'error' => 'Erreur création table settings: ' . $conn->error]);
  }
}

$uid = (int)$_SESSION['user_id'];
$key = 'water_range_user_' . $uid;
$val = json_encode(['from' => $from, 'to' => $to], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

$stmt = $conn->prepare('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
if (!$stmt) {
  json(['success' => false, 'error' => 'Erreur préparation SQL: ' . $conn->error]);
}
$stmt->bind_param('ss', $key, $val);
if (!$stmt->execute()) {
  $err = $stmt->error;
  $stmt->close();
  json(['success' => false, 'error' => 'Erreur exécution SQL: ' . $err]);
}
$stmt->close();

json(['success' => true]);
