<?php
// api/transport_departures.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../env.php';

require_user_id();

$stopId = trim((string)($_GET['stop_id'] ?? ''));
if ($stopId === '' || !preg_match('/^STIF:(StopPoint:Q|StopArea:SP):\d+:$/', $stopId)) {
    json_fail(400, 'stop_id invalide');
}

$apiKey = getenv('PRIM_API_KEY');
if (!$apiKey || $apiKey === 'REPLACE_WITH_YOUR_API_KEY') {
    json_fail(500, "Clé PRIM_API_KEY manquante dans .env. Demandez une clé gratuite sur prim.iledefrance-mobilites.fr.");
}

$url = 'https://prim.iledefrance-mobilites.fr/marketplace/stop-monitoring?MonitoringRef=' . urlencode($stopId);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['apikey: ' . $apiKey],
    CURLOPT_TIMEOUT        => 8,
]);
$body   = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err    = curl_error($ch);
curl_close($ch);

if ($body === false) {
    json_fail(502, 'Erreur réseau vers PRIM : ' . $err);
}
if ($status >= 400) {
    json_fail($status, 'PRIM a renvoyé une erreur (' . $status . ')');
}

$data   = json_decode((string)$body, true);
$visits = $data['Siri']['ServiceDelivery']['StopMonitoringDelivery'][0]['MonitoredStopVisit'] ?? [];

function extract_line_label(array $journey): string
{
    // PublishedLineName manque souvent dans le flux PRIM : on retombe sur le
    // suffixe de OperatorRef (ex: "RATP.SAE-TRAM.T6:" -> "T6"), puis sur le
    // code brut de LineRef en dernier recours.
    $published = $journey['PublishedLineName'][0]['value'] ?? null;
    if ($published) return $published;

    $operatorRef = $journey['OperatorRef']['value'] ?? '';
    if (preg_match('/\.([A-Za-z0-9]+):?$/', rtrim($operatorRef, ':'), $m)) {
        return strtoupper($m[1]);
    }

    $lineRef = $journey['LineRef']['value'] ?? '';
    if (preg_match('/Line::([^:]+):/', $lineRef, $m)) {
        return $m[1];
    }

    return '?';
}

$items = [];
foreach ($visits as $visit) {
    $journey  = $visit['MonitoredVehicleJourney'] ?? [];
    $call     = $journey['MonitoredCall'] ?? [];
    $expected = $call['ExpectedDepartureTime'] ?? ($call['AimedDepartureTime'] ?? null);
    $line     = extract_line_label($journey);
    $dest     = $journey['DestinationName'][0]['value']
        ?? $journey['DirectionName'][0]['value']
        ?? $call['DestinationDisplay'][0]['value']
        ?? '?';

    $minutes = null;
    if ($expected) {
        $diff    = strtotime($expected) - time();
        $minutes = max(0, (int) round($diff / 60));
    }

    $items[] = [
        'line'    => $line,
        'dest'    => $dest,
        'minutes' => $minutes,
        'time'    => $minutes === null ? '-' : ($minutes <= 0 ? 'Proche' : $minutes . ' min'),
    ];
}

json_ok(['items' => $items]);
