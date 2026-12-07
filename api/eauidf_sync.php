<?php
// api/eauidf_sync.php — déclenche une synchronisation du relevé officiel Eau IDF
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../lib/eauidf_helpers.php';

must_admin($conn);
check_csrf();

// Anti-abus simple (l'API SEDIF n'a pas de quota documenté, mais la session
// Salesforce est coûteuse à ouvrir : on évite les clics répétés).
if (!eauidf_table_exists($conn, 'settings')) {
    $conn->query("CREATE TABLE IF NOT EXISTS `settings` (
        `key`   VARCHAR(191) NOT NULL,
        `value` TEXT DEFAULT NULL,
        PRIMARY KEY (`key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
$stmt = $conn->prepare("SELECT `value` FROM settings WHERE `key` = 'eauidf_last_sync_attempt' LIMIT 1");
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$last = (int)($row['value'] ?? 0);
if ($last && (time() - $last) < 120) {
    json(['success' => false, 'message' => 'Merci de patienter avant une nouvelle synchronisation.']);
}
eauidf_set_setting($conn, 'eauidf_last_sync_attempt', (string) time());

try {
    $result = eauidf_sync($conn);
    json(['success' => true] + $result);
} catch (Throwable $e) {
    json(['success' => false, 'message' => $e->getMessage()]);
}
