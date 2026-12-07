<?php
// lib/eauidf_helpers.php — relevé officiel du compteur général d'eau via
// pyeauidf (portail Eau Île-de-France / SEDIF), et vérification de cohérence
// avec la somme des compteurs d'appartement déclarés manuellement.

function eauidf_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) return;

    $res = $conn->query("SHOW COLUMNS FROM water_meters LIKE 'provider'");
    $hasProvider = $res && $res->num_rows > 0;
    if ($res) $res->close();
    if (!$hasProvider) {
        $conn->query("ALTER TABLE water_meters ADD COLUMN provider ENUM('manual','eauidf') NOT NULL DEFAULT 'manual' AFTER photo_url");
    }

    $done = true;
}

function eauidf_table_exists(mysqli $conn, string $table): bool
{
    $table = $conn->real_escape_string($table);
    if ($rs = $conn->query("SHOW TABLES LIKE '$table'")) {
        $ok = $rs->num_rows > 0;
        $rs->close();
        return $ok;
    }
    return false;
}

function eauidf_set_setting(mysqli $conn, string $key, string $value): bool
{
    if (!eauidf_table_exists($conn, 'settings')) {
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

/** Trouve (ou crée) le compteur "officiel" représentant le relevé Eau IDF. */
function eauidf_get_or_create_official_meter(mysqli $conn): int
{
    $stmt = $conn->prepare("SELECT id FROM water_meters WHERE provider = 'eauidf' LIMIT 1");
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) return (int)$row['id'];

    $ref  = 'eauidf-officiel';
    $desc = 'Compteur officiel — Eau Île-de-France (relevé auto)';
    $stmt = $conn->prepare("INSERT INTO water_meters (reference, description, provider) VALUES (?, ?, 'eauidf')");
    $stmt->bind_param('ss', $ref, $desc);
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();
    return $id;
}

/** Lance scripts/eauidf_fetch.py et retourne son JSON décodé. */
function eauidf_run_fetch(?string $start, ?string $end): array
{
    $python = __DIR__ . '/../venv/bin/python3';
    $script = __DIR__ . '/../scripts/eauidf_fetch.py';

    $cmd = escapeshellarg($python) . ' ' . escapeshellarg($script);
    if ($start) $cmd .= ' ' . escapeshellarg('--start=' . $start);
    if ($end)   $cmd .= ' ' . escapeshellarg('--end=' . $end);

    $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException("Impossible de lancer eauidf_fetch.py");
    }
    $stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $code = proc_close($proc);

    if ($code !== 0) {
        // stderr peut contenir des lignes de diagnostic (tentatives) avant le
        // JSON d'erreur final : on ne décode que la dernière ligne.
        $lines   = preg_split('/\R/', trim((string)$stderr));
        $decoded = json_decode((string)end($lines), true);
        $msg = (is_array($decoded) && isset($decoded['error'])) ? $decoded['error'] : trim($stderr ?: $stdout);
        throw new RuntimeException("eauidf_fetch.py: $msg");
    }
    $data = json_decode($stdout, true);
    if (!is_array($data)) {
        throw new RuntimeException('Réponse eauidf_fetch.py illisible.');
    }
    return $data;
}

/**
 * Synchronise le relevé officiel depuis le dernier jour connu jusqu'à
 * avant-hier (le portail publie avec 1-2 jours de retard).
 * Premier sync : on ne fixe pas de date de début — au-delà d'une certaine
 * ancienneté (avant l'activation du télérelevé), l'API Eau IDF renvoie une
 * erreur technique plutôt qu'une liste vide ; pyeauidf se limite alors à ses
 * 90 derniers jours par défaut, ce qui couvre largement l'historique réel.
 */
function eauidf_sync(mysqli $conn): array
{
    $email    = defined('EAUIDF_EMAIL') ? EAUIDF_EMAIL : '';
    $password = defined('EAUIDF_PASSWORD') ? EAUIDF_PASSWORD : '';
    if ($email === '' || $password === '') {
        throw new RuntimeException('EAUIDF_EMAIL / EAUIDF_PASSWORD ne sont pas configurés dans .env');
    }

    eauidf_ensure_schema($conn);
    $meterId = eauidf_get_or_create_official_meter($conn);

    $stmt = $conn->prepare('SELECT MAX(reading_date) AS last FROM water_consumption WHERE water_meter_id = ?');
    $stmt->bind_param('i', $meterId);
    $stmt->execute();
    $last = $stmt->get_result()->fetch_assoc()['last'] ?? null;
    $stmt->close();

    $to    = (new DateTimeImmutable('-2 days'))->format('Y-m-d');
    $start = $last ? (new DateTimeImmutable($last))->modify('+1 day')->format('Y-m-d') : null;

    if ($start !== null && $start > $to) {
        return ['synced' => 0, 'from' => null, 'to' => null, 'message' => 'Déjà à jour.'];
    }

    $result  = eauidf_run_fetch($start, $to);
    $records = $result['records'] ?? [];

    $stmtSel = $conn->prepare('SELECT id FROM water_consumption WHERE water_meter_id = ? AND reading_date = ? LIMIT 1');
    $stmtIns = $conn->prepare('INSERT INTO water_consumption (water_meter_id, meter_value, reading_date) VALUES (?, ?, ?)');
    $stmtUpd = $conn->prepare('UPDATE water_consumption SET meter_value = ? WHERE id = ? LIMIT 1');

    $total = 0;
    $lastDate = null;
    foreach ($records as $rec) {
        $date = $rec['date'] ?? null;
        if (!$date) continue;
        $value = round((float)($rec['meter_reading'] ?? 0), 2);

        $stmtSel->bind_param('is', $meterId, $date);
        $stmtSel->execute();
        $exists = $stmtSel->get_result()->fetch_assoc();
        if ($exists) {
            $id = (int)$exists['id'];
            $stmtUpd->bind_param('di', $value, $id);
            $stmtUpd->execute();
        } else {
            $stmtIns->bind_param('ids', $meterId, $value, $date);
            $stmtIns->execute();
        }
        // Le portail renvoie aussi la veille de la date de début : elle est
        // remise à jour (upsert) mais ne compte pas comme un nouveau jour.
        if ($start === null || $date >= $start) {
            $total++;
            if ($lastDate === null || $date > $lastDate) $lastDate = $date;
        }
    }
    $stmtSel->close();
    $stmtIns->close();
    $stmtUpd->close();

    if (!empty($result['price_per_m3'])) {
        // Tarif réel publié par Eau IDF : on met à jour le prix utilisé pour
        // l'estimation de coût sur la page « Consommation d'eau ».
        eauidf_set_setting($conn, 'water_eur_per_m3', number_format((float)$result['price_per_m3'], 4, '.', ''));
    }

    return [
        'synced'       => $total,
        'from'         => $start,
        'to'           => $lastDate ?: null,
        'price_per_m3' => $result['price_per_m3'] ?? null,
        'message'      => $total > 0 ? null : 'Aucune nouvelle donnée disponible chez Eau Île-de-France.',
    ];
}

