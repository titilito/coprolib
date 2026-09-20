<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit(); }
require_once __DIR__.'/../db.php';

if (($_SESSION['user_right'] ?? '') !== 'admin'){ http_response_code(403); echo 'Accès refusé'; exit(); }

if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$CSRF = $_SESSION['csrf_token'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Appels de fonds — Historique & Création</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <!-- Fonts / Icons -->
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"/>
  <!-- Flatpickr (sélecteurs de date) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
  <link rel="stylesheet" href="css/flatpickr-theme.css">
  <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js"></script>
  <!-- Styles -->
  <link rel="stylesheet" href="css/funds_home.css?v=1">
</head>
<body>
<?php include __DIR__.'/../header.php'; ?>

<main id="fundsHome" class="with-fixed-header">
  <!-- Topbar -->
  <header class="page-head container-xxl">
    <div class="title">
      <span class="pill"><i class="fa-solid fa-file-invoice-dollar"></i> Appels de fonds</span>
      <h1>Historique & création</h1>
      <p class="lead">Consulte, recherche, et prépare un nouvel appel de fonds en quelques secondes.</p>
    </div>
    <div class="toolbar">
      <div class="search">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input id="q" placeholder="Rechercher un appel ou un appartement…" />
      </div>
      <select id="year" class="select">
        <option value="">Toutes années</option>
      </select>
    </div>
  </header>

  <!-- Liste des appels -->
  <section class="container-xxl stack">
    <div id="callsList" class="card-list">
      <!-- Skeletons -->
      <div class="row-card skeleton"></div>
      <div class="row-card skeleton"></div>
      <div class="row-card skeleton"></div>
    </div>

    <!-- Création -->
    <div class="panel">
      <div class="panel-hd">
        <h3><i class="fa-regular fa-plus"></i> Créer un nouvel appel</h3>
        <p class="muted">S1 = 1 jan → 31 mai (échéance fin nov N-1) — S2 = 1 juin → 31 déc (échéance fin mai).</p>
      </div>
      <div class="panel-bd">
        <div class="grid">
          <div>
            <label class="label">Année</label>
            <input id="c_year" type="number" class="input" min="2020" value="<?= date('Y'); ?>">
          </div>
          <div>
            <label class="label">Semestre</label>
            <div class="seg">
              <button type="button" class="seg-btn active" data-sem="S1">S1</button>
              <button type="button" class="seg-btn" data-sem="S2">S2</button>
            </div>
          </div>
          <div>
            <label class="label">Libellé</label>
            <input id="c_label" class="input" placeholder="Appel S1 2026">
          </div>
          <div>
            <label class="label">Début</label>
            <input id="c_start" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
          </div>
          <div>
            <label class="label">Fin</label>
            <input id="c_end" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
          </div>
          <div>
            <label class="label">Échéance</label>
            <input id="c_due" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
          </div>
        </div>
        <div class="actions">
          <button id="btnCreate" class="btn primary"><i class="fa-regular fa-circle-plus"></i> Créer l’appel</button>
        </div>
        <div id="c_msg" class="msg"></div>
      </div>
    </div>
  </section>
</main>

<!-- Drawer détail -->
<div id="drawer" class="drawer">
  <div class="drawer-panel">
    <div class="drawer-hd">
      <div class="info">
        <div class="tag">Appel</div>
        <h4 id="d_title">—</h4>
        <div class="meta" id="d_meta">—</div>
      </div>
      <button id="d_close" class="icon-btn" aria-label="Fermer">
        <i class="fa-regular fa-xmark"></i>
      </button>
    </div>

    <div class="drawer-bd" id="d_body">
      <div class="totals">
        <div class="tile"><span>Assurance</span><strong id="t_ass">—</strong></div>
        <div class="tile"><span>Électricité</span><strong id="t_edf">—</strong></div>
        <div class="tile"><span>Eau</span><strong id="t_eau">—</strong></div>
        <div class="tile total"><span>Total</span><strong id="t_tot">—</strong></div>
      </div>

      <div class="lines">
        <div class="lines-head">
          <div>Appartement</div>
          <div class="num">Assurance</div>
          <div class="num">EDF</div>
          <div class="num">Eau</div>
          <div class="num">Ajust.</div>
          <div class="num">Total</div>
        </div>
        <div id="linesBody" class="lines-body">
          <!-- Skeleton rows -->
          <div class="line skeleton"></div>
          <div class="line skeleton"></div>
          <div class="line skeleton"></div>
        </div>
      </div>
    </div>
  </div>
  <div id="drawerBackdrop" class="drawer-backdrop"></div>
</div>

<script>window.CSRF = <?= json_encode($CSRF) ?>;</script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="js/funds_home.js?v=1"></script>
<?php include __DIR__.'/../footer.php'; ?>
</body>
</html>
