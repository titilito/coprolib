<?php
// lib/electricity_helpers.php — schéma + logique partagée pour le widget
// « Consommation électrique des parties communes ».
require_once __DIR__ . '/myelectricaldata.php';

function electricity_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) return;

    $conn->query("CREATE TABLE IF NOT EXISTS electricity_meters (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        reference VARCHAR(32) NOT NULL,
        description VARCHAR(100) DEFAULT NULL,
        provider ENUM('enedis','manual') NOT NULL DEFAULT 'manual',
        UNIQUE KEY uniq_reference (reference)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS electricity_consumption (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        electricity_meter_id INT UNSIGNED NOT NULL,
        period_start DATE NOT NULL,
        period_end DATE NOT NULL,
        kwh DECIMAL(10,3) NOT NULL,
        source ENUM('enedis','manual') NOT NULL DEFAULT 'manual',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_meter_period (electricity_meter_id, period_start, period_end, source),
        KEY idx_meter_dates (electricity_meter_id, period_start, period_end),
        CONSTRAINT fk_elec_meter FOREIGN KEY (electricity_meter_id) REFERENCES electricity_meters(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $done = true;
}

function electricity_table_exists(mysqli $conn, string $table): bool
{
    $table = $conn->real_escape_string($table);
    if ($rs = $conn->query("SHOW TABLES LIKE '$table'")) {
        $ok = $rs->num_rows > 0;
        $rs->close();
        return $ok;
    }
    return false;
}

function electricity_get_setting(mysqli $conn, string $key, $default = null)
{
    if (!electricity_table_exists($conn, 'settings')) return $default;
    $stmt = $conn->prepare('SELECT `value` FROM settings WHERE `key` = ? LIMIT 1');
    if (!$stmt) return $default;
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ? $row['value'] : $default;
}

function electricity_set_setting(mysqli $conn, string $key, string $value): bool
{
    if (!electricity_table_exists($conn, 'settings')) {
        $conn->query("CREATE TABLE IF NOT EXISTS `settings` (
            `key`   VARCHAR(191) NOT NULL,
            `value` TEXT DEFAULT NULL,
            PRIMARY KEY (`key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $stmt = $conn->prepare('INSERT INTO settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
    if (!$stmt) return false;
    $stmt->bind_param('ss', $key, $value);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/** Trouve (ou crée) le compteur Enedis correspondant à ENEDIS_PRM. */
function electricity_get_or_create_enedis_meter(mysqli $conn, string $prm): int
{
    $stmt = $conn->prepare("INSERT INTO electricity_meters (reference, description, provider)
                             VALUES (?, 'Compteur général — parties communes', 'enedis')
                             ON DUPLICATE KEY UPDATE provider = 'enedis', id = LAST_INSERT_ID(id)");
    $stmt->bind_param('s', $prm);
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();
    return $id;
}

/**
 * Synchronise la consommation quotidienne Enedis (via myelectricaldata.fr)
 * depuis le dernier jour connu jusqu'à hier (Enedis publie avec ~1-2j de retard).
 * Retourne ['synced'=>int, 'from'=>?string, 'to'=>?string, 'message'=>?string].
 */
function electricity_sync_enedis(mysqli $conn): array
{
    $prm   = defined('ENEDIS_PRM') ? ENEDIS_PRM : '';
    $token = defined('MYELECTRICALDATA_TOKEN') ? MYELECTRICALDATA_TOKEN : '';
    if ($prm === '' || $token === '') {
        throw new RuntimeException('ENEDIS_PRM / MYELECTRICALDATA_TOKEN ne sont pas configurés dans .env');
    }

    electricity_ensure_schema($conn);
    $meterId = electricity_get_or_create_enedis_meter($conn, $prm);

    $stmt = $conn->prepare("SELECT MAX(period_end) AS last FROM electricity_consumption WHERE electricity_meter_id = ? AND source = 'enedis'");
    $stmt->bind_param('i', $meterId);
    $stmt->execute();
    $last = $stmt->get_result()->fetch_assoc()['last'] ?? null;
    $stmt->close();

    $from = $last ? (new DateTimeImmutable($last))->modify('+1 day') : (new DateTimeImmutable('-30 days'));
    // Enedis publie J-1 le plus souvent dès le matin, mais pas toujours : tant que
    // la donnée n'est pas consolidée l'API répond une erreur technique. On tente
    // donc J-1 et on se replie sur J-2 si besoin (cf. boucle ci-dessous).
    $from = $from->setTime(0, 0);
    $to   = (new DateTimeImmutable('-1 day'))->setTime(0, 0);

    if ($from > $to) {
        return ['synced' => 0, 'from' => null, 'to' => null, 'message' => 'Déjà à jour.'];
    }

    $client = new MyElectricalDataClient($prm, $token);
    $stmtUp = $conn->prepare("INSERT INTO electricity_consumption (electricity_meter_id, period_start, period_end, kwh, source)
                               VALUES (?, ?, ?, ?, 'enedis')
                               ON DUPLICATE KEY UPDATE kwh = VALUES(kwh)");

    $cursor = $from;
    $total = 0;
    $lastDate = null;
    while ($cursor <= $to) {
        // Découpage défensif par tranches de ~1 an, myelectricaldata autorisant jusqu'à 36 mois d'historique.
        $chunkEnd = $cursor->modify('+359 days');
        if ($chunkEnd > $to) $chunkEnd = $to;

        try {
            $days = electricity_fetch_with_retry($client, $cursor, $chunkEnd);
        } catch (MyElectricalDataException $e) {
            if ($chunkEnd != $to || !$e->isTransient()) throw $e;
            // Dernière tranche : J-1 sans doute pas encore publié par Enedis.
            if ($chunkEnd <= $cursor) {
                if ($total > 0) break;
                return ['synced' => 0, 'from' => null, 'to' => null,
                        'message' => "Les données d'hier ne sont pas encore publiées par Enedis, réessayez plus tard."];
            }
            $to = $chunkEnd = $chunkEnd->modify('-1 day');
            $days = electricity_fetch_with_retry($client, $cursor, $chunkEnd);
        }
        foreach ($days as $date => $wh) {
            $kwh = $wh / 1000;
            $stmtUp->bind_param('issd', $meterId, $date, $date, $kwh);
            $stmtUp->execute();
            $total++;
            $lastDate = $date;
        }

        $cursor = $chunkEnd->modify('+1 day');
    }
    $stmtUp->close();

    return [
        'synced'  => $total,
        'from'    => $from->format('Y-m-d'),
        'to'      => $lastDate ?: null,
        'message' => $total > 0 ? null : 'Aucune nouvelle donnée disponible chez Enedis.',
    ];
}

/** Appel myelectricaldata avec quelques nouvelles tentatives sur erreur passagère (5xx, réseau). */
function electricity_fetch_with_retry(MyElectricalDataClient $client, DateTimeImmutable $start, DateTimeImmutable $end): array
{
    $delays = [3, 10];
    for ($attempt = 0; ; $attempt++) {
        try {
            return $client->dailyConsumption($start->format('Y-m-d'), $end->format('Y-m-d'));
        } catch (MyElectricalDataException $e) {
            if (!$e->isTransient() || $attempt >= count($delays)) throw $e;
            sleep($delays[$attempt]);
        }
    }
}
