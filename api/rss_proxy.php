<?php
// api/rss_proxy.php
declare(strict_types=1);

// ---- CONFIG ----
$FEED = 'https://www.fontenay-aux-roses.fr/feed/';
$CACHE_TTL = 600; // 10 minutes
$STALE_TTL = 86400; // serve stale data for up to 24 h if upstream is down
$CACHE_DIR  = __DIR__ . '/_cache';
$CACHE_FILE = $CACHE_DIR . '/rss_fontenay.json';
$LOCK_FILE  = $CACHE_DIR . '/rss_fontenay.lock';
$LOG_FILE   = $CACHE_DIR . '/rss_fontenay.log';

// ---- DEBUG SWITCH ----
$DEBUG = isset($_GET['debug']); // call /api/rss_proxy.php?debug=1 for verbose plaintext

// ---- ERROR REPORTING (server-side) ----
ini_set('display_errors', $DEBUG ? '1' : '0');
ini_set('display_startup_errors', $DEBUG ? '1' : '0');
error_reporting(E_ALL);

// ---- UTIL ----
function jexit(array $data, int $status = 200): void {
  http_response_code($status);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
  exit;
}
function pexit(string $text, int $status = 200): void {
  http_response_code($status);
  header('Content-Type: text/plain; charset=utf-8');
  echo $text;
  exit;
}
function send_json(string $json, bool $exit = true): void {
  header('Content-Type: application/json; charset=utf-8');
  echo $json;
  if ($exit) exit;
}
function logline(string $path, string $msg): void {
  @file_put_contents($path, date('c') . ' ' . $msg . "\n", FILE_APPEND);
}
function read_cache_json(string $file): ?string {
  if (!is_file($file)) {
    return null;
  }
  $json = @file_get_contents($file);
  return ($json === false) ? null : $json;
}

// ---- ENSURE CACHE DIR ----
if (!is_dir($CACHE_DIR)) {
  @mkdir($CACHE_DIR, 0775, true);
}
if (!is_dir($CACHE_DIR)) {
  $msg = "Cache directory missing and cannot be created: $CACHE_DIR";
  if ($DEBUG) {
    pexit($msg, 500);
  }
  jexit(['success' => false, 'message' => $msg], 500);
}
if (!is_writable($CACHE_DIR)) {
  $msg = "Cache directory not writable: $CACHE_DIR";
  if ($DEBUG) {
    pexit($msg, 500);
  }
  jexit(['success' => false, 'message' => $msg], 500);
}

// ---- EXTENSIONS CHECKS ----
$haveSimpleXml = extension_loaded('simplexml');
$haveCurl      = function_exists('curl_init');
$allowUrlOpen  = filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN);

// ---- CACHE STATE ----
$cacheJson  = read_cache_json($CACHE_FILE);
$cacheMtime = ($cacheJson !== null) ? @filemtime($CACHE_FILE) : null;
$cacheAge   = ($cacheMtime !== false && $cacheMtime !== null) ? time() - $cacheMtime : null;

// ---- QUICK DIAG ----
if ($DEBUG) {
  $diag = [
    'feed'            => $FEED,
    'php_version'     => PHP_VERSION,
    'doc_root'        => $_SERVER['DOCUMENT_ROOT'] ?? '',
    'cache_dir'       => $CACHE_DIR,
    'cache_exists'    => $cacheJson !== null ? 'yes' : 'no',
    'cache_age_sec'   => $cacheAge,
    'cache_ttl'       => $CACHE_TTL,
    'stale_ttl'       => $STALE_TTL,
    'cache_writable'  => is_writable($CACHE_DIR),
    'curl'            => $haveCurl ? 'yes' : 'no',
    'allow_url_fopen' => $allowUrlOpen ? 'yes' : 'no',
    'simplexml'       => $haveSimpleXml ? 'yes' : 'no',
    'can_background'  => function_exists('fastcgi_finish_request') ? 'yes' : 'no',
  ];
  pexit("DIAG:
" . print_r($diag, true));
}

// ---- SERVE FRESH CACHE WHEN VALID ----
if ($cacheJson !== null && $cacheAge !== null && $cacheAge < $CACHE_TTL) {
  send_json($cacheJson);
}

// ---- BACKGROUND REFRESH WITH STALE CACHE ----
$background = false;
if (
  $cacheJson !== null &&
  $cacheAge !== null &&
  $cacheAge >= $CACHE_TTL &&
  $cacheAge < $STALE_TTL &&
  function_exists('fastcgi_finish_request')
) {
  send_json($cacheJson, false);
  fastcgi_finish_request();
  ignore_user_abort(true);
  $background = true;
}

// ---- FETCHERS ----
function fetch_via_curl(string $url): ?string {
  if (!function_exists('curl_init')) {
    return null;
  }
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_TIMEOUT        => 4,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_USERAGENT      => 'CoproDashboard/1.0',
    CURLOPT_ENCODING       => '',
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2,
  ]);
  $data = curl_exec($ch);
  $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);
  if ($data === false || $code >= 400) {
    return null;
  }
  return $data;
}
function fetch_via_stream(string $url): ?string {
  if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
    return null;
  }
  $ctx = stream_context_create([
    'http' => [
      'timeout'         => 4,
      'user_agent'      => 'CoproDashboard/1.0',
      'follow_location' => 1,
    ],
    'ssl' => [
      'verify_peer'      => true,
      'verify_peer_name' => true,
    ],
  ]);
  $raw = @file_get_contents($url, false, $ctx);
  return ($raw === false) ? null : $raw;
}

// ---- LOCK (avoid double refresh) ----
$lockHandle = @fopen($LOCK_FILE, 'c');
if ($lockHandle && $background) {
  if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fclose($lockHandle);
    exit;
  }
} elseif ($lockHandle) {
  flock($lockHandle, LOCK_EX);
}
if ($lockHandle) {
  @chmod($LOCK_FILE, 0664);
}

// ---- FETCH ----
$raw = null;
if ($haveCurl) {
  $raw = fetch_via_curl($FEED);
}
if ($raw === null) {
  $raw = fetch_via_stream($FEED);
}

if ($raw === null) {
  if ($lockHandle) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
  }

  if ($background) {
    logline($LOG_FILE, "BACKGROUND FETCH FAILED for $FEED");
    exit;
  }

  if ($cacheJson !== null && $cacheAge !== null && $cacheAge < $STALE_TTL) {
    send_json($cacheJson);
  }

  logline($LOG_FILE, "FETCH FAILED for $FEED (curl=" . ($haveCurl ? 'yes' : 'no') . ", fopen=" . ($allowUrlOpen ? 'yes' : 'no') . ")");
  jexit(['success' => false, 'message' => 'Fetch failed (network or PHP config)'], 502);
}

// ---- PARSE ----
if (!$haveSimpleXml) {
  $items = [];
  if (preg_match_all('#<item>.*?</item>#si', $raw, $m)) {
    foreach ($m[0] as $chunk) {
      preg_match('#<title>(.*?)</title>#si', $chunk, $mt); $title = isset($mt[1]) ? strip_tags($mt[1]) : '';
      preg_match('#<link>(.*?)</link>#si',  $chunk, $ml); $link  = isset($ml[1]) ? trim($ml[1]) : '';
      preg_match('#<pubDate>(.*?)</pubDate>#si', $chunk, $mp); $pub = $mp[1] ?? '';
      $iso = $pub ? date('c', strtotime($pub)) : null;
      preg_match('#<description>(.*?)</description>#si', $chunk, $md);
      $desc = isset($md[1]) ? html_entity_decode($md[1]) : '';
      $img = null;
      if ($desc && preg_match("/<img[^>]+src=[\"']([^\"']+)[\"']/i", $desc, $mi)) $img = $mi[1];
      $text = trim(preg_replace('/\s+/', ' ', strip_tags($desc)));
      if (mb_strlen($text) > 240) $text = mb_substr($text, 0, 239) . '…';
      if ($title || $link) $items[] = ['title' => $title, 'link' => $link, 'date' => $iso, 'image' => $img, 'text' => $text];
      if (count($items) >= 12) break;
    }
  }
} else {
  libxml_use_internal_errors(true);
  $xml = simplexml_load_string($raw);
  if (!$xml) {
    if ($lockHandle) {
      flock($lockHandle, LOCK_UN);
      fclose($lockHandle);
    }

    if ($background) {
      logline($LOG_FILE, "BACKGROUND PARSE FAILED for $FEED");
      exit;
    }

    if ($cacheJson !== null && $cacheAge !== null && $cacheAge < $STALE_TTL) {
      send_json($cacheJson);
    }

    logline($LOG_FILE, "PARSE FAILED for $FEED");
    jexit(['success' => false, 'message' => 'Parse failed (invalid XML?)'], 500);
  }

  $items = [];
  $nodes = $xml->channel->item ?? $xml->entry ?? [];
  foreach ($nodes as $it) {
    $title = (string)($it->title ?? '');
    $link  = (string)($it->link ?? '');
    if (!$link && isset($it->link['href'])) $link = (string)$it->link['href'];

    $desc = (string)($it->description ?? $it->summary ?? '');
    $ns   = $it->getNameSpaces(true);
    if (isset($ns['content'])) {
      $c = $it->children($ns['content']);
      if (!empty($c->encoded)) $desc = (string)$c->encoded;
    }
    $img = null;
    if (isset($it->enclosure['url'])) $img = (string)$it->enclosure['url'];
    if (!$img && isset($ns['media'])) {
      $media = $it->children($ns['media']);
      if (isset($media->content['url'])) $img = (string)$media->content['url'];
    }
    if (!$img && $desc && preg_match("/<img[^>]+src=[\"']([^\"']+)[\"']/i", $desc, $m)) $img = $m[1];

    $pub = (string)($it->pubDate ?? $it->updated ?? $it->published ?? '');
    $iso = $pub ? date('c', strtotime($pub)) : null;

    $text = trim(preg_replace('/\s+/', ' ', strip_tags($desc)));
    if (mb_strlen($text) > 240) $text = mb_substr($text, 0, 239) . '…';

    if ($title || $link) $items[] = ['title' => $title, 'link' => $link, 'date' => $iso, 'image' => $img, 'text' => $text];
    if (count($items) >= 12) break;
  }
}

// ---- OUTPUT + CACHE ----
$out  = ['success' => true, 'items' => $items];
$json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

if ($json === false) {
  if ($lockHandle) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
  }

  if ($background) {
    logline($LOG_FILE, "BACKGROUND JSON ENCODE FAILED for $FEED");
    exit;
  }

  jexit(['success' => false, 'message' => 'JSON encoding failed'], 500);
}

@file_put_contents($CACHE_FILE, $json, LOCK_EX);

if ($lockHandle) {
  flock($lockHandle, LOCK_UN);
  fclose($lockHandle);
}

if ($background) {
  exit;
}

send_json($json);
