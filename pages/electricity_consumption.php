<?php
// electricity_consumption.php — Consommation électrique des parties communes (Enedis / myelectricaldata.fr)
ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);
session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }

require_once __DIR__.'/../db.php';
require_once __DIR__.'/../lib/electricity_helpers.php';
electricity_ensure_schema($conn);

$userId    = (int)$_SESSION['user_id'];
$userRight = $_SESSION['user_right'] ?? 'user';
$isAdmin   = ($userRight === 'admin');

if (empty($_SESSION['csrf_token'])) {
  $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_token'];

$eurPerKwh = (float) electricity_get_setting($conn, 'electricity_eur_per_kwh', 0.25);

$savedRange = electricity_get_setting($conn, 'electricity_range_user_'.$userId, null);
$savedRangeData = null;
if (is_string($savedRange) && $savedRange !== '') {
  $decoded = json_decode($savedRange, true);
  if (is_array($decoded) && !empty($decoded['from']) && !empty($decoded['to'])) {
    $savedRangeData = ['from' => $decoded['from'], 'to' => $decoded['to']];
  }
}

/* --- Compteurs --- */
$meters = $conn->query("SELECT id AS meter_id, reference, description, provider FROM electricity_meters ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);

/* --- Relevés de tous les compteurs --- */
$readings = [];
if (!empty($meters)) {
  $res = $conn->query("SELECT electricity_meter_id, period_start, period_end, kwh, source FROM electricity_consumption ORDER BY electricity_meter_id ASC, period_start ASC");
  while ($row = $res->fetch_assoc()) {
    $mid = (int)$row['electricity_meter_id'];
    if (!isset($readings[$mid])) $readings[$mid] = [];
    $readings[$mid][] = [
      'period_start' => $row['period_start'],
      'period_end'   => $row['period_end'],
      'kwh'          => (float)$row['kwh'],
      'source'       => $row['source'],
    ];
  }
}

$enedisConnected = (defined('ENEDIS_PRM') && ENEDIS_PRM !== '' && defined('MYELECTRICALDATA_TOKEN') && MYELECTRICALDATA_TOKEN !== '');

$lastSync = null;
if (!empty($meters)) {
  $r = $conn->query("SELECT MAX(period_end) AS last FROM electricity_consumption WHERE source = 'enedis'");
  $row = $r ? $r->fetch_assoc() : null;
  $lastSync = $row['last'] ?? null;
}

$boot = [
  'user'     => ['id'=>$userId, 'right'=>$userRight, 'is_admin'=>$isAdmin],
  'meters'   => $meters,
  'readings' => $readings,
  'csrf'     => $csrf,
  'ui'       => [
    'eur_per_kwh'         => $eurPerKwh,
    'default_range_months'=> 12,
    'saved_range'         => $savedRangeData,
    'enedis_connected'    => $enedisConnected,
    'enedis_prm'          => $enedisConnected ? ENEDIS_PRM : null,
    'last_sync'           => $lastSync,
  ],
];
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Consommation électrique — Copro</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/electricity_consumption.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
  <link rel="stylesheet" href="css/flatpickr-theme.css">
  <script src="https://cdn.jsdelivr.net/npm/dayjs@1/dayjs.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/dayjs@1/plugin/utc.js"></script>
  <script>dayjs.extend(dayjs_plugin_utc);</script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js"></script>
</head>
<body class="ec-body">
  <?php include(__DIR__.'/../header.php') ?>
  <header class="ec-header">
    <div class="ec-header-inner">
      <div class="ec-heading">
        <h1 class="ec-title">Consommation électrique</h1>
        <p class="ec-subtitle" id="ecSubtitle">Parties communes</p>
      </div>

      <div class="ec-controls">
        <div class="ec-range">
          <input id="ecFrom" type="text" class="ec-date" placeholder="Du" autocomplete="off">
          <span class="ec-range-sep" aria-hidden="true">→</span>
          <input id="ecTo" type="text" class="ec-date" placeholder="Au" autocomplete="off">
        </div>

        <div class="ec-segments" role="tablist" aria-label="Granularité">
          <button class="ec-segment" data-granularity="day">Jour</button>
          <button class="ec-segment is-active" data-granularity="month">Mois</button>
          <button class="ec-segment" data-granularity="year">Année</button>
        </div>

        <?php if ($isAdmin): ?>
        <button id="ecSyncBtn" class="ec-btn ghost ec-sync-btn" type="button" title="Synchroniser avec Enedis">
          <svg class="ec-sync-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" aria-hidden="true"><path d="M4 4v6h6M20 20v-6h-6M4.6 15a8 8 0 0 0 14.5 2.4M19.4 9A8 8 0 0 0 4.9 6.6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          <span class="ec-btn-spinner ec-spinner-dark" hidden></span>
          <span>Synchroniser</span>
        </button>
        <button id="ecDeclareBtn" class="ec-declare-btn" type="button">
          <svg class="ec-declare-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M13 2 4 14h6l-1 8 9-12h-6l1-8Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
          </svg>
          <span>Déclarer un relevé</span>
        </button>
        <?php endif; ?>
      </div>
    </div>

    <div class="ec-filters">
      <div class="ec-filters-inner">
        <div class="ec-status">
          <?php if ($enedisConnected): ?>
            <span class="ec-badge ok">
              <svg viewBox="0 0 24 24" width="13" height="13" fill="none"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
              Enedis connecté — PRM <?= htmlspecialchars(substr(ENEDIS_PRM,0,4).'••••••'.substr(ENEDIS_PRM,-4)) ?>
            </span>
          <?php else: ?>
            <span class="ec-badge warn">Enedis non connecté — saisie manuelle uniquement</span>
          <?php endif; ?>
          <span class="ec-sync-info" id="ecSyncInfo"></span>
        </div>
        <?php if ($isAdmin): ?>
        <div class="ec-switches">
          <label class="ec-switch ec-switch-price">
            <span>Prix</span>
            <input type="number" id="ecEurKwh" min="0" step="0.0001" value="<?= htmlspecialchars(number_format($eurPerKwh,4,'.','')) ?>" class="ec-input-mini">
            <span>€/kWh</span>
          </label>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="ec-main">
    <section class="ec-grid">
      <div class="ec-card kpis">
        <div class="kpi"><div class="kpi-label">Total période</div><div class="kpi-value" id="kpiTotal">—</div></div>
        <div class="kpi"><div class="kpi-label">Moy./jour</div><div class="kpi-value" id="kpiAvg">—</div></div>
        <div class="kpi"><div class="kpi-label">Pic</div><div class="kpi-value" id="kpiPeak">—</div></div>
        <div class="kpi"><div class="kpi-label">Coût estimé</div><div class="kpi-value" id="kpiCost">—</div></div>
        <div class="kpi"><div class="kpi-label">Dernière donnée</div><div class="kpi-value" id="kpiLast">—</div></div>
      </div>

      <div class="ec-card chart">
        <canvas id="ecChart" height="120"></canvas>
        <p class="ec-extra-note" id="ecExtraNote" hidden></p>
      </div>
    </section>
  </main>

  <?php if ($isAdmin): ?>
  <div class="ec-overlay" id="ecOverlay" hidden>
    <div class="ec-declare-modal" id="ecDeclareModal" role="dialog" aria-modal="true" aria-labelledby="ecModalTitle">
      <button class="ec-modal-close" id="ecModalClose" type="button" aria-label="Fermer">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
      </button>

      <div class="ec-modal-hero">
        <div class="ec-modal-drop">
          <svg viewBox="0 0 24 24" width="24" height="24" fill="none"><path d="M13 2 4 14h6l-1 8 9-12h-6l1-8Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
        </div>
        <div>
          <h2 id="ecModalTitle">Déclarer un relevé</h2>
          <p class="ec-modal-sub">Ex. la conso lue sur une facture EDF, ou sur l'afficheur Linky des parties communes.</p>
        </div>
      </div>

      <div class="ec-field">
        <label for="ecPeriodStart">Période — du</label>
        <input type="text" id="ecPeriodStart" class="ec-date ec-date-modal" autocomplete="off">
      </div>
      <div class="ec-field">
        <label for="ecPeriodEnd">Période — au</label>
        <input type="text" id="ecPeriodEnd" class="ec-date ec-date-modal" autocomplete="off">
      </div>
      <div class="ec-field">
        <label for="ecKwhValue">Consommation sur cette période (kWh)</label>
        <div class="ec-value-input-wrap">
          <input type="number" id="ecKwhValue" inputmode="decimal" step="0.1" min="0" placeholder="Ex. 42.5">
          <span class="ec-value-unit">kWh</span>
        </div>
        <div class="ec-field-error" id="ecFieldError" hidden></div>
      </div>

      <div class="ec-modal-footer">
        <button class="ec-btn ghost" id="ecModalCancel" type="button">Annuler</button>
        <button class="ec-btn primary ec-submit-btn" id="ecModalSubmit" type="button">
          <span class="ec-btn-label">Enregistrer</span>
          <span class="ec-btn-spinner" id="ecBtnSpinner" hidden></span>
        </button>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <script id="ec-boot" type="application/json"><?=json_encode($boot, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)?></script>
  <script src="js/electricity_consumption.js"></script>
  <?php include(__DIR__.'/../footer.php') ?>
