<?php
// api/water_semester_declare.php
// Déclare manuellement qu'un relevé d'eau a été effectué pour un semestre donné.

require_once __DIR__ . '/_bootstrap.php';

must_admin($conn);
check_csrf();

// Lecture des données (JSON ou formulaire classique)
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
  $data = $_POST ?: $_GET;
}

$year     = isset($data['year']) ? (int)$data['year'] : 0;
$semester = isset($data['semester']) ? strtoupper(trim((string)$data['semester'])) : '';

if ($year < 2000 || $year > 2100 || !in_array($semester, ['S1','S2'], true)) {
  json(['success' => false, 'error' => 'Paramètres invalides']);
}

$key = sprintf('water_%d_%s_declared', $year, $semester);

// Helpers locaux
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

// S'assure que la table settings existe (structure clé/valeur simple)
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

// Upsert du flag de semestre
$stmt = $conn->prepare('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
if (!$stmt) {
  json(['success' => false, 'error' => 'Erreur préparation SQL: ' . $conn->error]);
}

$value = '1';
$stmt->bind_param('ss', $key, $value);
if (!$stmt->execute()) {
  $err = $stmt->error;
  $stmt->close();
  json(['success' => false, 'error' => 'Erreur exécution SQL: ' . $err]);
}
$stmt->close();

json(['success' => true]);
