<?php
// api/transport.php — widget « Transports » (API PRIM d'Île-de-France Mobilités)
//
// GET  ?action=lines&q=…                         lignes (métro, RER, tram, bus, Transilien…)
// GET  ?action=stops&line=line:IDFM:C01743       arrêts de la ligne (cache 7 j)
// GET  ?action=destinations&line=…&stop=…        destinations temps réel de la ligne à l'arrêt
// GET  ?action=board                             favoris de l'utilisateur + prochains départs
// POST action=fav_add | fav_delete | fav_move    (JSON, en-tête X-CSRF-Token)
//
// Identifiants :
//   Navitia  line:IDFM:C01743      ↔ SIRI  STIF:Line::C01743:
//   Navitia  stop_area:IDFM:43125  ↔ SIRI  STIF:StopArea:SP:43125:
// Le temps réel (stop-monitoring) d'un RER n'est publié qu'au niveau de la zone
// d'arrêt (StopArea) : interroger un « StopPoint:Q » renvoie 0 passage.

declare(strict_types=1);
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../env.php';

// Le serveur PHP est en UTC : les horaires affichés doivent être à l'heure de Paris
date_default_timezone_set('Europe/Paris');

$uid = require_user_id();
session_write_close(); // ne bloque pas les autres requêtes de l'utilisateur

const PRIM_BASE = 'https://prim.iledefrance-mobilites.fr/marketplace/';
const CACHE_DIR = __DIR__ . '/_cache/prim';

/* ---------- PRIM ---------- */

function prim_get(string $path, int $ttl = 0): array
{
    $file = CACHE_DIR . '/' . sha1($path) . '.json';
    if ($ttl > 0 && is_file($file) && (time() - filemtime($file)) < $ttl) {
        $j = json_decode((string)file_get_contents($file), true);
        if (is_array($j)) return $j;
    }
    $key = getenv('PRIM_API_KEY');
    if (!$key || in_array($key, ['changeme', 'REPLACE_WITH_YOUR_API_KEY'], true)) {
        json_fail(500, 'Clé PRIM_API_KEY manquante dans .env (gratuite sur prim.iledefrance-mobilites.fr).');
    }
    $ch = curl_init(PRIM_BASE . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['apikey: ' . $key, 'Accept: application/json'],
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_ENCODING       => '',
    ]);
    $body   = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err    = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        // Réseau coupé : on se rabat sur un cache même périmé plutôt que rien
        if (is_file($file) && ($j = json_decode((string)file_get_contents($file), true))) return $j;
        json_fail(502, 'PRIM injoignable : ' . $err);
    }
    if ($status === 429) json_fail(429, 'Quota PRIM atteint, réessayez dans un instant.');
    if ($status >= 400) json_fail(502, "PRIM a répondu une erreur ($status).");

    $j = json_decode((string)$body, true);
    if (!is_array($j)) json_fail(502, 'Réponse PRIM illisible.');
    if ($ttl > 0) {
        @mkdir(CACHE_DIR, 0775, true);
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $body) !== false) @rename($tmp, $file);
    }
    return $j;
}

function line_ref_from_navitia(string $id): ?string
{
    return preg_match('/^line:IDFM:([A-Z0-9]+)$/', $id, $m) ? $m[1] : null;  // C01743
}

function stop_ref_valid(string $ref): bool
{
    return (bool)preg_match('/^STIF:(StopArea:SP|StopPoint:Q):\d+:$/', $ref);
}

/** Libellé court + icône pour un mode de transport Navitia. */
function mode_info(string $mode): array
{
    $m = mb_strtolower($mode);
    return match (true) {
        str_contains($m, 'métro'), str_contains($m, 'metro') => ['metro', 'Métro'],
        str_contains($m, 'rer')                              => ['rer', 'RER'],
        str_contains($m, 'tram')                             => ['tram', 'Tram'],
        str_contains($m, 'train'), str_contains($m, 'transilien') => ['train', 'Train'],
        str_contains($m, 'funi'), str_contains($m, 'câble'), str_contains($m, 'cable') => ['cable', 'Câble'],
        default                                              => ['bus', 'Bus'],
    };
}

/** Passages temps réel à un arrêt (cache 30 s, partagé entre favoris et utilisateurs). */
function stop_visits(string $stopRef): array
{
    $j = prim_get('stop-monitoring?MonitoringRef=' . urlencode($stopRef), 30);
    $visits = $j['Siri']['ServiceDelivery']['StopMonitoringDelivery'][0]['MonitoredStopVisit'] ?? [];
    $now = time();
    $out = [];
    foreach ($visits as $v) {
        $mvj  = $v['MonitoredVehicleJourney'] ?? [];
        $call = $mvj['MonitoredCall'] ?? [];
        $iso  = $call['ExpectedDepartureTime'] ?? $call['ExpectedArrivalTime'] ?? $call['AimedDepartureTime'] ?? $call['AimedArrivalTime'] ?? null;
        $ts   = $iso ? strtotime($iso) : false;
        if (!$ts || $ts < $now - 60) continue;
        $lineRef = '';
        if (preg_match('/Line::([A-Z0-9]+):/', $mvj['LineRef']['value'] ?? '', $m)) $lineRef = $m[1];
        $status = strtolower((string)($call['DepartureStatus'] ?? $call['ArrivalStatus'] ?? ''));
        $aimed  = $call['AimedDepartureTime'] ?? $call['AimedArrivalTime'] ?? null;
        $delay  = ($aimed && ($a = strtotime($aimed))) ? (int)round(($ts - $a) / 60) : 0;
        $out[] = [
            'line'      => $lineRef,
            'dest'      => trim((string)($mvj['DestinationName'][0]['value'] ?? $mvj['DirectionName'][0]['value'] ?? $call['DestinationDisplay'][0]['value'] ?? '?')),
            'ts'        => $ts,
            'minutes'   => max(0, (int)floor(($ts - $now) / 60)),
            'time'      => date('H:i', $ts),
            'mission'   => $mvj['JourneyNote'][0]['value'] ?? ($mvj['VehicleJourneyName'][0]['value'] ?? null),
            'platform'  => $call['DeparturePlatformName']['value'] ?? ($call['ArrivalPlatformName']['value'] ?? null),
            'cancelled' => $status === 'cancelled',
            'delay'     => $delay >= 2 ? $delay : 0,
            'at_stop'   => !empty($call['VehicleAtStop']),
        ];
    }
    usort($out, fn($a, $b) => $a['ts'] <=> $b['ts']);
    return $out;
}

function fold(string $s): string
{
    $s = mb_strtolower(trim($s));
    if (class_exists('Normalizer')) $s = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($s, Normalizer::FORM_D));
    return preg_replace('/[^a-z0-9]+/', ' ', $s);
}

/* ---------- Favoris (base) ---------- */

function fav_schema(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS transport_favorites (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        line_ref VARCHAR(20) NOT NULL,
        line_code VARCHAR(20) NOT NULL,
        line_name VARCHAR(120) NOT NULL,
        mode VARCHAR(10) NOT NULL,
        color CHAR(6) DEFAULT NULL,
        text_color CHAR(6) DEFAULT NULL,
        stop_ref VARCHAR(40) NOT NULL,
        stop_name VARCHAR(120) NOT NULL,
        destinations TEXT DEFAULT NULL,
        position INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_user (user_id, position)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Premier passage : on recrée les deux raccourcis historiques du widget. */
function fav_seed(mysqli $conn, int $uid): void
{
    $flag = 'transport_seeded_' . $uid;
    $st = $conn->prepare("SELECT 1 FROM settings WHERE `key` = ?");
    if (!$st) return; // pas de table settings : pas de semis
    $st->bind_param('s', $flag);
    $st->execute();
    $done = (bool)$st->get_result()->fetch_row();
    $st->close();
    if ($done) return;

    $seed = [
        ['C01794', 'T6', 'Tramway T6', 'tram', 'FF1400', 'FFFFFF', 'STIF:StopArea:SP:59179:', 'Parc André Malraux', ['Châtillon - Montrouge']],
        ['C01743', 'B', 'RER B', 'rer', '5091CB', 'FFFFFF', 'STIF:StopArea:SP:43125:', 'Fontenay-aux-Roses', []],
    ];
    $ins = $conn->prepare("INSERT INTO transport_favorites (user_id, line_ref, line_code, line_name, mode, color, text_color, stop_ref, stop_name, destinations, position)
                           VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    foreach ($seed as $i => [$lr, $lc, $ln, $mo, $co, $tc, $sr, $sn, $de]) {
        $dj = json_encode($de, JSON_UNESCAPED_UNICODE);
        $ins->bind_param('isssssssssi', $uid, $lr, $lc, $ln, $mo, $co, $tc, $sr, $sn, $dj, $i);
        $ins->execute();
    }
    $ins->close();
    $st = $conn->prepare("INSERT INTO settings (`key`, `value`) VALUES (?, '1')");
    $st->bind_param('s', $flag);
    $st->execute();
    $st->close();
}

function fav_list(mysqli $conn, int $uid): array
{
    $st = $conn->prepare("SELECT * FROM transport_favorites WHERE user_id = ? ORDER BY position, id");
    $st->bind_param('i', $uid);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['destinations'] = json_decode((string)$r['destinations'], true) ?: [];
        unset($r['user_id'], $r['created_at'], $r['position']);
    }
    return $rows;
}

function require_csrf(): void
{
    // Le jeton est généré par index.php (BOOT.csrf)
    session_start();
    $tok = $_SESSION['csrf_token'] ?? '';
    session_write_close();
    $hdr = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($tok === '' || !hash_equals($tok, $hdr)) json_fail(419, 'Session expirée, rechargez la page.');
}

/* ---------- Actions ---------- */

$action = (string)($_GET['action'] ?? '');
$in = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $action = (string)($in['action'] ?? $action);
}

switch ($action) {

case 'lines': {
    $q = trim((string)($_GET['q'] ?? ''));
    if (mb_strlen($q) < 1) json_ok(['items' => []]);
    $j = prim_get('v2/navitia/pt_objects?q=' . urlencode($q) . '&type[]=line&count=20&depth=1', 86400);
    $items = [];
    foreach ($j['pt_objects'] ?? [] as $o) {
        $l = $o['line'] ?? null;
        $ref = $l ? line_ref_from_navitia((string)$l['id']) : null;
        if (!$ref) continue;
        [$mode, $modeLabel] = mode_info((string)($l['commercial_mode']['name'] ?? ''));
        $items[] = [
            'id'         => $l['id'],
            'ref'        => $ref,
            'code'       => (string)($l['code'] ?? '?'),
            'name'       => (string)($o['name'] ?? $l['name'] ?? ''),
            'mode'       => $mode,
            'mode_label' => $modeLabel,
            'network'    => (string)($l['network']['name'] ?? ''),
            'color'      => preg_match('/^[0-9A-Fa-f]{6}$/', (string)($l['color'] ?? '')) ? strtoupper($l['color']) : null,
            'text_color' => preg_match('/^[0-9A-Fa-f]{6}$/', (string)($l['text_color'] ?? '')) ? strtoupper($l['text_color']) : null,
        ];
    }
    // Code exact d'abord (« B » → RER B avant RER Bus B), puis modes lourds
    $qf = fold($q);
    $rank = ['metro' => 0, 'rer' => 1, 'train' => 2, 'tram' => 3, 'cable' => 4, 'bus' => 5];
    usort($items, function ($a, $b) use ($qf, $rank) {
        $ea = fold($a['code']) === $qf || fold($a['mode_label'] . ' ' . $a['code']) === $qf;
        $eb = fold($b['code']) === $qf || fold($b['mode_label'] . ' ' . $b['code']) === $qf;
        return [$eb, $rank[$a['mode']]] <=> [$ea, $rank[$b['mode']]];
    });
    json_ok(['items' => array_slice($items, 0, 12)]);
}

case 'stops': {
    $line = (string)($_GET['line'] ?? '');
    if (!line_ref_from_navitia($line)) json_fail(400, 'Ligne invalide');
    $j = prim_get('v2/navitia/lines/' . rawurlencode($line) . '/stop_areas?count=500&depth=1', 7 * 86400);
    $items = [];
    foreach ($j['stop_areas'] ?? [] as $s) {
        if (!preg_match('/^stop_area:IDFM:(\d+)$/', (string)$s['id'], $m)) continue;
        $city = '';
        foreach ($s['administrative_regions'] ?? [] as $ar) if (($ar['level'] ?? 0) == 8) { $city = $ar['name']; break; }
        $items[] = ['ref' => 'STIF:StopArea:SP:' . $m[1] . ':', 'name' => (string)$s['name'], 'city' => $city];
    }
    usort($items, fn($a, $b) => strcoll(fold($a['name']), fold($b['name'])));
    json_ok(['items' => $items]);
}

case 'destinations': {
    $lineRef = line_ref_from_navitia((string)($_GET['line'] ?? ''));
    $stop    = (string)($_GET['stop'] ?? '');
    if (!$lineRef || !stop_ref_valid($stop)) json_fail(400, 'Paramètres invalides');
    $visits = array_values(array_filter(stop_visits($stop), fn($v) => $v['line'] === $lineRef));
    $dest = [];
    foreach ($visits as $v) {
        $dest[$v['dest']] ??= ['name' => $v['dest'], 'next' => []];
        if (count($dest[$v['dest']]['next']) < 3) $dest[$v['dest']]['next'][] = $v['minutes'];
    }
    json_ok(['destinations' => array_values($dest), 'departures' => array_slice($visits, 0, 8)]);
}

case 'board': {
    fav_schema($conn);
    fav_seed($conn, $uid);
    $favs = fav_list($conn, $uid);
    $byStop = [];
    $errors = 0;
    foreach ($favs as &$f) {
        try {
            $byStop[$f['stop_ref']] ??= stop_visits($f['stop_ref']);
        } catch (Throwable $e) { $byStop[$f['stop_ref']] = []; $errors++; }
        $want = array_map('fold', $f['destinations']);
        $f['departures'] = array_values(array_slice(array_filter($byStop[$f['stop_ref']], function ($v) use ($f, $want) {
            if ($v['line'] !== $f['line_ref']) return false;
            return !$want || in_array(fold($v['dest']), $want, true);
        }), 0, 2));
        foreach ($f['departures'] as &$d) unset($d['line'], $d['ts']);
    }
    json_ok(['favorites' => $favs, 'updated_at' => date('H:i:s')]);
}

case 'fav_add': {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_fail(405, 'POST requis');
    require_csrf();
    fav_schema($conn);
    $l = $in['line'] ?? [];
    $lineRef = line_ref_from_navitia((string)($l['id'] ?? ''));
    $stop = (string)($in['stop']['ref'] ?? '');
    $stopName = trim((string)($in['stop']['name'] ?? ''));
    if (!$lineRef || !stop_ref_valid($stop) || $stopName === '') json_fail(400, 'Favori incomplet');
    $dest = array_values(array_unique(array_filter(array_map(
        fn($d) => mb_substr(trim((string)$d), 0, 120), (array)($in['destinations'] ?? [])), 'strlen')));
    $hex = fn($c) => preg_match('/^[0-9A-Fa-f]{6}$/', (string)$c) ? strtoupper((string)$c) : null;
    [$mode] = mode_info((string)($l['mode_label'] ?? $l['mode'] ?? ''));

    $st = $conn->prepare("SELECT COALESCE(MAX(position), -1) + 1 FROM transport_favorites WHERE user_id = ?");
    $st->bind_param('i', $uid); $st->execute();
    $pos = (int)$st->get_result()->fetch_row()[0]; $st->close();

    $code = mb_substr((string)($l['code'] ?? '?'), 0, 20);
    $name = mb_substr((string)($l['name'] ?? $code), 0, 120);
    $color = $hex($l['color'] ?? null); $tcolor = $hex($l['text_color'] ?? null);
    $stopName = mb_substr($stopName, 0, 120);
    $dj = json_encode($dest, JSON_UNESCAPED_UNICODE);
    $st = $conn->prepare("INSERT INTO transport_favorites (user_id, line_ref, line_code, line_name, mode, color, text_color, stop_ref, stop_name, destinations, position)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?)");
    $st->bind_param('isssssssssi', $uid, $lineRef, $code, $name, $mode, $color, $tcolor, $stop, $stopName, $dj, $pos);
    $st->execute();
    $id = (int)$st->insert_id;
    $st->close();
    json_ok(['id' => $id]);
}

case 'fav_delete': {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_fail(405, 'POST requis');
    require_csrf();
    $id = (int)($in['id'] ?? 0);
    $st = $conn->prepare("DELETE FROM transport_favorites WHERE id = ? AND user_id = ?");
    $st->bind_param('ii', $id, $uid);
    $st->execute();
    $ok = $st->affected_rows > 0;
    $st->close();
    $ok ? json_ok() : json_fail(404, 'Favori introuvable');
}

case 'fav_move': {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_fail(405, 'POST requis');
    require_csrf();
    $ids = array_map('intval', (array)($in['ids'] ?? []));
    $st = $conn->prepare("UPDATE transport_favorites SET position = ? WHERE id = ? AND user_id = ?");
    foreach ($ids as $i => $id) { $st->bind_param('iii', $i, $id, $uid); $st->execute(); }
    $st->close();
    json_ok();
}

default:
    json_fail(400, 'Action inconnue');
}
