<?php
// water_consumption.php
ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);
session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }

require_once __DIR__.'/../db.php';

$userId    = (int)$_SESSION['user_id'];
$userRight = $_SESSION['user_right'] ?? 'user';
$isAdmin   = ($userRight === 'admin');

if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

function table_exists(mysqli $conn, string $table): bool {
  $table = $conn->real_escape_string($table);
  $sql = "SHOW TABLES LIKE '$table'";
  if ($rs = $conn->query($sql)) { $ok = $rs->num_rows > 0; $rs->close(); return $ok; }
  return false;
}

function get_setting(mysqli $conn, string $key, $default = null) {
  if (!table_exists($conn, 'settings')) return $default;
  $sql = 'SELECT `value` FROM settings WHERE `key` = ? LIMIT 1';
  $stmt = $conn->prepare($sql);
  if (!$stmt) return $default;
  $stmt->bind_param('s', $key);
  $stmt->execute();
  $res = $stmt->get_result();
  $row = $res ? $res->fetch_assoc() : null;
  $stmt->close();
  return $row ? $row['value'] : $default;
}

// Prix €/m3 (paramètre global)
$eurPerM3 = (float) get_setting($conn, 'water_eur_per_m3', 4.20);
// Plage persistée par utilisateur (YYYY-MM-DD)
$savedRange = get_setting($conn, 'water_range_user_'.$userId, null);
$savedRangeData = null;
if (is_string($savedRange) && $savedRange !== '') {
  $decoded = json_decode($savedRange, true);
  if (is_array($decoded) && !empty($decoded['from']) && !empty($decoded['to'])) {
    $savedRangeData = [
      'from' => $decoded['from'],
      'to'   => $decoded['to']
    ];
  }
}

/* --- Compteurs (admin: tous les appartements, user: son appart) --- */
$meters = [];
if ($isAdmin) {
  $sql = "SELECT wm.id AS meter_id, wm.reference, wm.description,
                 a.id AS apartment_id, a.name AS apartment_name
          FROM water_meters wm
          JOIN apartment_water_meter awm ON wm.id = awm.water_meter_id
          JOIN apartments a ON a.id = awm.apartment_id
          ORDER BY a.id ASC, wm.reference ASC";
  $stmt = $conn->prepare($sql); if(!$stmt) die("Err prep meters: ".$conn->error);
  $stmt->execute();
  $meters = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $stmt->close();
} else {
  $sql  = "SELECT apartment_id FROM user_apartment WHERE user_id = ?";
  $stmt = $conn->prepare($sql); if(!$stmt) die("Err prep apartment: ".$conn->error);
  $stmt->bind_param("i",$userId); $stmt->execute();
  $r = $stmt->get_result()->fetch_assoc(); $stmt->close();
  if(!$r) die("Aucun appartement associé.");
  $apartmentId = (int)$r['apartment_id'];

  $sql = "SELECT wm.id AS meter_id, wm.reference, wm.description,
                 a.id AS apartment_id, a.name AS apartment_name
          FROM water_meters wm
          JOIN apartment_water_meter awm ON wm.id = awm.water_meter_id
          JOIN apartments a ON a.id = awm.apartment_id
          WHERE awm.apartment_id = ?
          ORDER BY wm.reference ASC";
  $stmt = $conn->prepare($sql); if(!$stmt) die("Err prep meters: ".$conn->error);
  $stmt->bind_param("i",$apartmentId); $stmt->execute();
  $meters = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
  $stmt->close();
}

/* --- Relevés des 36 derniers mois pour ces compteurs --- */
/* --- Relevés pour tous les compteurs (plage max) --- */
$meterIds = array_map(fn($m)=>(int)$m['meter_id'],$meters);
$readings = [];
if (!empty($meterIds)) {
  $placeholders = implode(',', array_fill(0, count($meterIds), '?'));
  $types = str_repeat('i', count($meterIds));
  $sql = "SELECT water_meter_id, reading_date, meter_value
            FROM water_consumption
            WHERE water_meter_id IN ($placeholders)
            ORDER BY water_meter_id ASC, reading_date ASC";

  $stmt = $conn->prepare($sql); if(!$stmt) die("Err prep readings: ".$conn->error);
  $stmt->bind_param($types, ...$meterIds);
  $stmt->execute();
  $res = $stmt->get_result();
  while($row = $res->fetch_assoc()){
    $mid = (int)$row['water_meter_id'];
    if (!isset($readings[$mid])) $readings[$mid] = [];
    $readings[$mid][] = [
      'date'  => $row['reading_date'],
      'value' => (float)$row['meter_value']
    ];
  }
  $stmt->close();
}


/* --- Boot JSON --- */
$boot = [
  'user'     => ['id'=>$userId,'right'=>$userRight,'apartment_id'=>$apartmentId ?? null],
  'meters'   => $meters,                 // [{meter_id, reference, description}]
  'readings' => $readings,               // {meter_id: [{date,value},...]}
  'csrf'     => $csrf,
  'ui'       => [
    'eur_per_m3' => $eurPerM3,           // coût estimé (modifiable côté JS)
    'default_range_months' => 12,
    'saved_range' => $savedRangeData
  ]
];
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Consommation d’eau — Copro</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/water_consumption.css">
  <!-- Flatpickr (sélecteurs de date) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
  <link rel="stylesheet" href="css/flatpickr-theme.css">
  <!-- Chart.js + dayjs -->
  <script src="https://cdn.jsdelivr.net/npm/dayjs@1/dayjs.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/dayjs@1/plugin/utc.js"></script>
  <script>dayjs.extend(dayjs_plugin_utc);</script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js"></script>
</head>
<body class="wc-body">
  <?php include(__DIR__.'/../header.php') ?>
  <!-- Header -->
  <header class="wc-header">
    <div class="wc-header-inner">
      <div class="wc-left">
        <div class="wc-nav">
            <input id="wcFrom" type="text" class="wc-date" placeholder="Du" autocomplete="off"> —
            <input id="wcTo" type="text" class="wc-date" placeholder="Au" autocomplete="off">
        </div>
    </div>


      <div class="wc-title-group">
        <h1 class="wc-title">Consommation d’eau</h1>
        <p class="wc-subtitle" id="wcSubtitle"></p>
      </div>

      <div class="wc-right">
        <div class="wc-segments" role="tablist" aria-label="Granularité">
          <button class="wc-segment is-active" data-granularity="month">Mois</button>
          <button class="wc-segment" data-granularity="day">Jour</button>
          <button class="wc-segment" data-granularity="year">Année</button>
        </div>
      </div>
    </div>

    <div class="wc-filters">
      <div class="wc-filters-inner">
        <div class="wc-meter-picker">
          <button id="wcToggleMeters" class="wc-btn ghost wc-meter-toggle">Compteurs</button>
          <div class="wc-chips wc-meter-panel" id="wcMeters"></div>
        </div>
        <div class="wc-switches">
          <label class="wc-switch">
            <input type="checkbox" id="wcModeCumule"><span>Afficher le cumulé</span>
          </label>
          <label class="wc-switch">
            <input type="checkbox" id="wcCompare"><span>Comparer multi-compteurs</span>
          </label>
          <label class="wc-switch">
            <input type="number" id="wcEurM3" min="0" step="0.01" value="4.20" class="wc-input-mini">
            <span>€/m³</span>
          </label>
        </div>
      </div>
    </div>
  </header>

  <!-- Main -->
  <main class="wc-main">
    <section class="wc-grid">
      <div class="wc-card kpis">
        <div class="kpi"><div class="kpi-label">Total période</div><div class="kpi-value" id="kpiTotal">—</div></div>
        <div class="kpi"><div class="kpi-label">Moy./jour</div><div class="kpi-value" id="kpiAvg">—</div></div>
        <div class="kpi"><div class="kpi-label">Pic</div><div class="kpi-value" id="kpiPeak">—</div></div>
        <div class="kpi"><div class="kpi-label">Coût estimé</div><div class="kpi-value" id="kpiCost">—</div></div>
        <div class="kpi"><div class="kpi-label">Dernier relevé</div><div class="kpi-value" id="kpiLast">—</div></div>
      </div>

      <div class="wc-card chart">
        <canvas id="wcChart" height="120"></canvas>
        <p class="wc-extra-note" id="wcExtraNote" hidden></p>
      </div>

    </section>
  </main>

  <!-- BOOT -->
  <script id="wc-boot" type="application/json"><?=json_encode($boot, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?></script>
  <script src="js/water_consumption.js"></script>
  <?php include(__DIR__.'/../footer.php') ?>
