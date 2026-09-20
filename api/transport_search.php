<?php
// api/transport_search.php
declare(strict_types=1);
require_once __DIR__ . '/_common.php';
require_once __DIR__ . '/../env.php';

require_user_id();

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    json_ok(['items' => []]);
}

$apiKey = getenv('PRIM_API_KEY');
if (!$apiKey || $apiKey === 'REPLACE_WITH_YOUR_API_KEY') {
    json_fail(500, "Clé PRIM_API_KEY manquante dans .env. Demandez une clé gratuite sur prim.iledefrance-mobilites.fr.");
}

$url = 'https://prim.iledefrance-mobilites.fr/marketplace/v2/navitia/coverage/idfm/places'
     . '?q=' . urlencode($q)
     . '&type[]=stop_point'
     . '&count=10';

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

$data  = json_decode((string)$body, true);
$items = [];
foreach (($data['places'] ?? []) as $place) {
    if (($place['embedded_type'] ?? '') !== 'stop_point') continue;
    $navitiaId = $place['id'] ?? '';
    // Les identifiants SIRI (temps réel) sont dérivés du suffixe numérique de l'id Navitia IDFM.
    if (!preg_match('/:(\d+)$/', $navitiaId, $m)) continue;
    $items[] = [
        'id'   => 'STIF:StopPoint:Q:' . $m[1] . ':',
        'name' => $place['name'] ?? $navitiaId,
    ];
}

json_ok(['items' => $items]);
