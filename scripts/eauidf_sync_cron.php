<?php
// scripts/eauidf_sync_cron.php — à lancer une fois par jour via crontab :
//   0 6,14 * * * /usr/bin/php /var/www/html/scripts/eauidf_sync_cron.php >> /var/www/html/eauidf_sync.log 2>&1
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/eauidf_helpers.php';

$ts = date('Y-m-d H:i:s');
try {
    $result = eauidf_sync($conn);
    if ($result['synced'] > 0) {
        echo "[$ts] OK — {$result['synced']} jour(s) synchronisé(s), du {$result['from']} au {$result['to']}\n";
    } else {
        echo "[$ts] OK — " . ($result['message'] ?? 'rien à synchroniser') . "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[$ts] ERREUR — " . $e->getMessage() . "\n");
    exit(1);
}
