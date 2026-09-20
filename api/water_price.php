<?php
// api/water_price.php
// Enregistre le prix du m3 d'eau (global).

require_once __DIR__ . '/_bootstrap.php';

must_admin($conn);
check_csrf();

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
  $data = $_POST ?: $_GET;
}

$value = isset($data['value']) ? trim((string)$data['value']) : '';
if ($value === '' || !is_numeric($value)) {
  json(['success' => false, 'error' => 'Valeur invalide']);
}

$num = (float) $value;
if ($num < 0) {
  json(['success' => false, 'error' => 'Valeur invalide']);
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

$stmt = $conn->prepare('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
if (!$stmt) {
  json(['success' => false, 'error' => 'Erreur préparation SQL: ' . $conn->error]);
}

$key = 'water_eur_per_m3';
$val = number_format($num, 3, '.', '');
$stmt->bind_param('ss', $key, $val);
if (!$stmt->execute()) {
  $err = $stmt->error;
  $stmt->close();
  json(['success' => false, 'error' => 'Erreur exécution SQL: ' . $err]);
}
$stmt->close();

json(['success' => true, 'value' => $val]);
