<?php
// scripts/electricity_sync_cron.php — à lancer une fois par jour via crontab :
//   0 6,14 * * * /usr/bin/php /var/www/html/scripts/electricity_sync_cron.php >> /var/www/html/electricity_sync.log 2>&1
// (déjà installé dans le crontab de cet utilisateur)
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../lib/electricity_helpers.php';

$ts = date('Y-m-d H:i:s');
try {
    $result = electricity_sync_enedis($conn);
    if ($result['synced'] > 0) {
        echo "[$ts] OK — {$result['synced']} jour(s) synchronisé(s), du {$result['from']} au {$result['to']}\n";
    } else {
        echo "[$ts] OK — " . ($result['message'] ?? 'rien à synchroniser') . "\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "[$ts] ERREUR — " . $e->getMessage() . "\n");
    exit(1);
}
