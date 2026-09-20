<?php
// api/rss_search.php
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if ($q === '') {
  echo json_encode(['items' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

$limit = max(1, min((int)($_GET['limit'] ?? 6), 25));

$cacheFile = __DIR__ . '/_cache/rss_fontenay.json';
$raw = is_file($cacheFile) ? @file_get_contents($cacheFile) : false;

if ($raw === false) {
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https'
          : ($_SERVER['REQUEST_SCHEME'] ?? 'http');
  $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $url  = $scheme . '://' . $host . '/api/rss_proxy.php';
  $raw  = @file_get_contents($url);
}

if ($raw === false) {
  echo json_encode(['items' => []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}

$data = json_decode($raw, true);
$all  = is_array($data['items'] ?? null) ? $data['items'] : [];

$qLower = mb_strtolower($q, 'UTF-8');
$filtered = array_values(array_filter($all, function ($it) use ($qLower) {
  $hay = mb_strtolower(($it['title'] ?? '') . ' ' . ($it['text'] ?? ''), 'UTF-8');
  return strpos($hay, $qLower) !== false;
}));

$items = [];
foreach (array_slice($filtered, 0, $limit) as $it) {
  $items[] = [
    'title'  => (string)($it['title'] ?? 'Sans titre'),
    'link'   => (string)($it['link'] ?? '#'),
    'date'   => isset($it['date']) ? date('d/m H:i', strtotime($it['date'])) : '',
    'source' => 'Actualités'
  ];
}

echo json_encode(['items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
