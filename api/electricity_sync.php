<?php
// api/electricity_sync.php — déclenche une synchronisation Enedis (myelectricaldata.fr)
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../lib/electricity_helpers.php';

must_admin($conn);
check_csrf();

// Anti-abus simple : pas plus d'une synchro manuelle toutes les 2 minutes
// (le quota myelectricaldata est partagé et limité par jour).
$lastAttempt = (int) electricity_get_setting($conn, 'electricity_last_sync_attempt', 0);
if ($lastAttempt && (time() - $lastAttempt) < 120) {
    json(['success' => false, 'message' => 'Merci de patienter avant une nouvelle synchronisation.']);
}
electricity_set_setting($conn, 'electricity_last_sync_attempt', (string) time());

try {
    $result = electricity_sync_enedis($conn);
    json(['success' => true] + $result);
} catch (Throwable $e) {
    json(['success' => false, 'message' => $e->getMessage()]);
}
