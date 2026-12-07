<?php
// water_consumption.php
ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);
session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }

require_once __DIR__.'/../db.php';
require_once __DIR__.'/../lib/eauidf_helpers.php';
eauidf_ensure_schema($conn);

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

// Prix €/m3 (paramètre global, mis à jour automatiquement par la synchro Eau IDF)
$eurPerM3 = (float) get_setting($conn, 'water_eur_per_m3', 4.20);
// Plage persistée par utilisateur (YYYY-MM-DD)
$savedRange = get_setting($conn, 'water_range_user_'.$userId, null);
$savedRangeData = null;
if (is_string($savedRange) && $savedRange !== '') {
  $decoded = json_decode($savedRange, true);
  if (is_array($decoded) && !empty($decoded['from']) && !empty($decoded['to'])) {
    $savedRangeData = ['from' => $decoded['from'], 'to' => $decoded['to']];
  }
}

/* --- Compteurs (admin: tous les appartements, user: son appart) --- */
$apartmentId = null;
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

/* --- Relevé officiel Eau IDF : dispo pour tout le monde sur le graphique (donnée
       globale à l'immeuble, pas de contenu privé par appartement) --- */
$eauidfConnected = (defined('EAUIDF_EMAIL') && EAUIDF_EMAIL !== '' && defined('EAUIDF_PASSWORD') && EAUIDF_PASSWORD !== '');
$officialMeter = null;
$eauidfLastSync = null;
$r = $conn->query("SELECT id, reference, description FROM water_meters WHERE provider = 'eauidf' LIMIT 1");
$row = $r ? $r->fetch_assoc() : null;
if ($row) {
  $officialMeter = ['meter_id' => (int)$row['id'], 'reference' => $row['reference'], 'description' => $row['description']];
  $stmt = $conn->prepare("SELECT reading_date, meter_value FROM water_consumption WHERE water_meter_id = ? ORDER BY reading_date ASC");
  $stmt->bind_param('i', $officialMeter['meter_id']);
  $stmt->execute();
  $res = $stmt->get_result();
  $officialReadings = [];
  while ($row2 = $res->fetch_assoc()) {
    $officialReadings[] = ['date' => $row2['reading_date'], 'value' => (float)$row2['meter_value']];
  }
  $stmt->close();
  if (!empty($officialReadings)) {
    $readings[$officialMeter['meter_id']] = $officialReadings;
    $eauidfLastSync = end($officialReadings)['date'];
  }
}

/* --- Boot JSON --- */
$boot = [
  'user'     => ['id'=>$userId,'right'=>$userRight,'apartment_id'=>$apartmentId,'is_admin'=>$isAdmin],
  'meters'   => $meters,                 // [{meter_id, reference, description, apartment_id, apartment_name}]
  'readings' => $readings,               // {meter_id: [{date,value},...]} (inclut le compteur officiel)
  'official' => $officialMeter,          // {meter_id, reference, description} | null
  'csrf'     => $csrf,
  'ui'       => [
    'eur_per_m3' => $eurPerM3,
    'default_range_months' => 12,
    'saved_range' => $savedRangeData,
    'eauidf_connected' => $eauidfConnected,
    'eauidf_last_sync' => $eauidfLastSync,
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
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
  <link rel="stylesheet" href="css/flatpickr-theme.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js"></script>
</head>
<body class="wc-body">
  <?php include(__DIR__.'/../header.php') ?>

  <header class="wc-header">
    <div class="wc-header-inner">
      <div class="wc-heading">
        <h1 class="wc-title">Consommation d’eau</h1>
        <p class="wc-subtitle" id="wcSubtitle"></p>
      </div>

      <div class="wc-controls">
        <?php if ($isAdmin): ?>
        <button id="wcSyncBtn" class="wc-btn ghost wc-sync-btn" type="button" title="Synchroniser le relevé officiel Eau IDF">
          <svg class="wc-sync-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true"><path d="M4 4v6h6M20 20v-6h-6M4.6 15a8 8 0 0 0 14.5 2.4M19.4 9A8 8 0 0 0 4.9 6.6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          <span class="wc-btn-spinner wc-spinner-dark" hidden></span>
          <span>Synchroniser Eau IDF</span>
        </button>
        <?php endif; ?>
        <button id="wcDeclareBtn" class="wc-declare-btn" type="button">
          <svg class="wc-declare-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M12 3s6.5 7.1 6.5 11.5A6.5 6.5 0 1 1 5.5 14.5C5.5 10.1 12 3 12 3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
          </svg>
          <span>Déclarer un relevé</span>
        </button>
      </div>
    </div>

    <?php if ($isAdmin): ?>
    <div class="wc-status-row">
      <?php if ($eauidfConnected): ?>
        <span class="wc-badge ok">
          <svg viewBox="0 0 24 24" width="13" height="13" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
          Eau IDF connecté
        </span>
        <span class="wc-sync-info" id="wcSyncInfo"></span>
      <?php else: ?>
        <span class="wc-badge warn">Eau IDF non connecté — relevé officiel indisponible</span>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="wc-toolbar">
      <div class="wc-toolbar-group">
        <span class="wc-toolbar-label">Période</span>
        <div class="wc-presets" id="wcPresets">
          <button type="button" class="wc-preset" data-preset="month">Ce mois</button>
          <button type="button" class="wc-preset" data-preset="semester">Ce semestre</button>
          <button type="button" class="wc-preset" data-preset="year">Cette année</button>
          <button type="button" class="wc-preset" data-preset="all">Tout</button>
        </div>
        <div class="wc-range">
          <input id="wcFrom" type="text" class="wc-date" placeholder="Du" autocomplete="off">
          <span class="wc-range-sep" aria-hidden="true">→</span>
          <input id="wcTo" type="text" class="wc-date" placeholder="Au" autocomplete="off">
        </div>
      </div>

      <div class="wc-toolbar-group">
        <span class="wc-toolbar-label">Grouper par</span>
        <div class="wc-segments" role="tablist" aria-label="Regroupement">
          <button class="wc-segment is-active" data-groupby="apartment">Appartement</button>
          <button class="wc-segment" data-groupby="meter">Compteur</button>
          <button class="wc-segment" data-groupby="total">Total</button>
        </div>
      </div>

      <div class="wc-toolbar-group">
        <span class="wc-toolbar-label">Granularité</span>
        <div class="wc-segments" role="tablist" aria-label="Granularité">
          <button class="wc-segment" data-granularity="day">Jour</button>
          <button class="wc-segment is-active" data-granularity="month">Mois</button>
          <button class="wc-segment" data-granularity="year">Année</button>
        </div>
      </div>
    </div>
  </header>

  <main class="wc-main">
    <section class="wc-grid">
      <div class="wc-card kpis">
        <div class="kpi"><div class="kpi-label">Total sélection</div><div class="kpi-value" id="kpiTotal">—</div></div>
        <div class="kpi"><div class="kpi-label">Compteur officiel</div><div class="kpi-value" id="kpiOfficial">—</div></div>
        <div class="kpi"><div class="kpi-label">Écart</div><div class="kpi-value" id="kpiDiff">—</div></div>
        <div class="kpi"><div class="kpi-label">Coût estimé</div><div class="kpi-value" id="kpiCost">—</div></div>
        <div class="kpi"><div class="kpi-label">Dernière donnée</div><div class="kpi-value" id="kpiLast">—</div></div>
      </div>

      <div class="wc-card chart">
        <div class="wc-chart-hd">
          <button id="wcToggleFilters" class="wc-btn ghost wc-filter-toggle" type="button">Filtrer les compteurs</button>
          <label class="wc-switch wc-switch-price">
            <span>Prix</span>
            <input type="number" id="wcEurM3" min="0" step="0.01" value="4.20" class="wc-input-mini">
            <span>€/m³</span>
          </label>
        </div>
        <div class="wc-filter-panel" id="wcFilterPanel" hidden></div>
        <canvas id="wcChart" height="110"></canvas>
        <p class="wc-extra-note" id="wcExtraNote" hidden>
          Écart = eau entrée dans l'immeuble (compteur officiel) moins eau comptée sur la sélection d'appartements/compteurs.
          Un écart positif est normal (parties communes) ; un écart élevé peut signaler une fuite. Un écart négatif indique
          le plus souvent des relevés désynchronisés plutôt qu'un vrai problème.
        </p>
      </div>
    </section>
  </main>

  <!-- Modale « Déclarer un relevé » -->
  <div class="wc-overlay" id="wcOverlay" hidden>
    <div class="wc-declare-modal" id="wcDeclareModal" role="dialog" aria-modal="true" aria-labelledby="wcModalTitle">
      <button class="wc-modal-close" id="wcModalClose" type="button" aria-label="Fermer">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
      </button>

      <div class="wc-modal-step" id="wcStepForm">
        <div class="wc-modal-hero">
          <div class="wc-modal-drop">
            <svg viewBox="0 0 24 24" width="26" height="26" fill="none"><path d="M12 3s6.5 7.1 6.5 11.5A6.5 6.5 0 1 1 5.5 14.5C5.5 10.1 12 3 12 3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
          </div>
          <div>
            <h2 id="wcModalTitle">Déclarer un relevé</h2>
            <p class="wc-modal-sub">Choisissez un compteur, on vous montre son dernier index.</p>
          </div>
        </div>

        <div class="wc-field">
          <label for="wcMeterToggleBtn">Compteur</label>
          <button type="button" class="wc-meter-select" id="wcMeterToggleBtn" aria-haspopup="listbox" aria-expanded="false">
            <span class="wc-meter-select-text is-placeholder" id="wcMeterSelectText">Sélectionner un compteur…</span>
            <svg class="wc-meter-select-chevron" viewBox="0 0 24 24" width="16" height="16" fill="none"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </button>
          <div class="wc-meter-listbox" id="wcMeterListbox" hidden>
            <input type="text" id="wcMeterSearch" class="wc-meter-search" placeholder="Rechercher une référence…" autocomplete="off">
            <div class="wc-meter-options" id="wcMeterOptions" role="listbox"></div>
          </div>
        </div>

        <div class="wc-last-card" id="wcLastCard" hidden>
          <div class="wc-last-card-label">Dernier relevé enregistré</div>
          <div class="wc-last-card-row">
            <span class="wc-last-card-value" id="wcLastCardValue">0.000</span>
            <span class="wc-last-card-unit">m³</span>
          </div>
          <div class="wc-last-card-date" id="wcLastCardDate">—</div>
        </div>

        <div class="wc-field" id="wcValueField" hidden>
          <label for="wcNewValue">Nouvel index (m³)</label>
          <div class="wc-value-input-wrap">
            <input type="number" id="wcNewValue" inputmode="decimal" step="0.01" min="0" placeholder="Ex. 1245.30">
            <span class="wc-value-unit">m³</span>
          </div>
          <div class="wc-delta-preview" id="wcDeltaPreview" hidden>
            <span class="wc-delta-badge" id="wcDeltaBadge">+0.000 m³</span> consommés depuis le dernier relevé
          </div>
          <div class="wc-field-error" id="wcFieldError" hidden></div>
        </div>

        <div class="wc-field" id="wcDateField" hidden>
          <label for="wcReadingDate">Date du relevé</label>
          <input type="text" id="wcReadingDate" class="wc-date wc-date-modal" autocomplete="off">
        </div>

        <div class="wc-modal-footer">
          <button class="wc-btn ghost" id="wcModalCancel" type="button">Annuler</button>
          <button class="wc-btn primary wc-submit-btn" id="wcModalSubmit" type="button" disabled>
            <span class="wc-btn-label">Enregistrer</span>
            <span class="wc-btn-spinner" id="wcBtnSpinner" hidden></span>
          </button>
        </div>
      </div>

      <div class="wc-modal-step wc-modal-success" id="wcStepSuccess" hidden>
        <div class="wc-success-ring">
          <svg viewBox="0 0 52 52" width="72" height="72">
            <circle class="wc-success-circle" cx="26" cy="26" r="24" fill="none"/>
            <path class="wc-success-check" fill="none" d="M14 27l8 8 16-16"/>
          </svg>
        </div>
        <h3>Relevé enregistré !</h3>
        <p id="wcSuccessDetail" class="wc-modal-sub"></p>
      </div>
    </div>
  </div>

  <!-- BOOT -->
  <script id="wc-boot" type="application/json"><?=json_encode($boot, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?></script>
  <script src="js/water_consumption.js"></script>
  <?php include(__DIR__.'/../footer.php') ?>
