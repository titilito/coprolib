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
  <title>Nouvel appel de fonds — Assistant</title>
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
  <link rel="stylesheet" href="css/funds_wizard.css?v=3">
</head>
<body class="page-funds-wizard">
<?php include __DIR__.'/../header.php'; ?>

<main id="wiz" class="with-fixed-header">
  <!-- Progress / hero -->
  <header class="hero container-xxl">
    <div class="hero-left">
      <span class="pill"><i class="fa-solid fa-magic-wand-sparkles"></i> Assistant</span>
      <h1>Créer un appel <span class="gA">méthodiquement</span> et <span class="gB">rapidement</span></h1>
      <p class="lead">Un guide simple en 4 étapes. Tout est modifiable ensuite.</p>
      <div class="progress">
        <div id="bar" class="bar" style="width:0%"></div>
        <div id="dots" class="dots">
          <button class="dot active" data-step="1" aria-label="Étape 1"></button>
          <button class="dot" data-step="2" aria-label="Étape 2"></button>
          <button class="dot" data-step="3" aria-label="Étape 3"></button>
          <button class="dot" data-step="4" aria-label="Étape 4"></button>
        </div>
      </div>
      <div id="autosave" class="autosave" aria-live="polite">
        <i class="fa-solid fa-cloud-arrow-up spin hidden"></i>
        <span class="txt muted">Rien à enregistrer</span>
      </div>
    </div>
    <div class="hero-right">
      <div class="orb orb-a"></div><div class="orb orb-b"></div><div class="orb orb-c"></div>
      <div class="mini-card">
        <div class="line"><i class="fa-regular fa-calendar"></i> <strong id="miniLabel">—</strong></div>
        <div class="line"><i class="fa-regular fa-clock"></i> <span id="miniRange">—</span></div>
        <div class="line"><i class="fa-regular fa-bell"></i> <span id="miniDue">—</span></div>
      </div>
    </div>
  </header>

  <!-- Steps -->
  <section class="container-xxl space">
    <!-- STEP 1: Période -->
    <div class="card step show" data-step="1">
      <div class="hd">
        <h3><i class="fa-regular fa-calendar"></i> 1) Définir la période</h3>
        <div class="hint">S1 : 1 jan → 31 mai (échéance fin nov N-1) • S2 : 1 juin → 31 déc (échéance fin mai)</div>
      </div>
      <div class="bd grid">
        <div>
          <label class="label">Année</label>
          <input id="year" type="number" class="input" min="2020" value="<?= date('Y'); ?>">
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
          <input id="label" class="input" placeholder="Appel S1 2026">
        </div>
        <div>
          <label class="label">Début</label>
          <input id="start" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
        </div>
        <div>
          <label class="label">Fin</label>
          <input id="end" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
        </div>
        <div>
          <label class="label">Échéance</label>
          <input id="due" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
        </div>
      </div>
      <div class="ft">
        <button id="prefill" class="btn tone"><i class="fa-regular fa-wand-magic-sparkles"></i> Auto-remplir</button>
        <div class="spacer"></div>
        <button class="btn next primary">Étape suivante</button>
      </div>
    </div>

    <!-- STEP 2: Relevés d’eau -->
    <div class="card step" data-step="2" aria-hidden="true">
      <div class="hd">
        <h3><i class="fa-regular fa-droplet"></i> 2) Relevés d’eau</h3>
        <div class="hint">Si aucun relevé depuis plus d’un mois, ils sont à faire avant de continuer.</div>
      </div>
      <div class="bd">
        <div id="waterState" class="water-banner">
          <i class="fa-regular fa-circle-check"></i>
          <strong>Chargement…</strong>
          <span>—</span>
        </div>
        <div class="water-actions">
          <div>
            <label class="label small">Date du relevé</label>
            <input id="waterDate" type="text" class="input w160" placeholder="Date" autocomplete="off">
          </div>
          <div>
            <label class="label small">Surcharge %</label>
            <input id="waterPct" class="input w120" type="number" value="10">
          </div>
          <button id="waterReload" class="btn tone"><i class="fa-regular fa-rotate"></i> Actualiser</button>
          <button id="saveWaterReadings" class="btn tone"><i class="fa-regular fa-floppy-disk"></i> Enregistrer</button>
          <span id="waterMsg" class="muted"></span>
        </div>
        <div id="waterList" class="water-list"></div>
      </div>
      <div class="ft">
        <button class="btn prev tone">Précédent</button>
        <div class="spacer"></div>
        <button class="btn next primary">Étape suivante</button>
      </div>
    </div>

    <!-- STEP 3: Factures -->
    <div class="card step" data-step="3" aria-hidden="true">
      <div class="hd">
        <h3><i class="fa-regular fa-file-invoice"></i> 3) Valider les factures N-1</h3>
        <div class="hint">Passe-les en revue, corrige les champs, et associe le document.</div>
      </div>
      <div class="bd">
        <div class="toolbar">
          <div class="search">
            <i class="fa-solid fa-magnifying-glass"></i>
            <input id="q" placeholder="Rechercher émetteur / poste…">
          </div>
          <div class="chips" id="chips"></div>
          <div class="badge">Factures année précédente</div>
        </div>
        <div class="split">
          <div class="split-left">
            <div id="list" class="inv-list empty">
              <div class="empty-state">
                <i class="fa-regular fa-inbox"></i>
                <div>Aucune facture chargée pour cette période</div>
                <small class="muted">Continue, tu pourras revenir plus tard.</small>
              </div>
            </div>
          </div>
          <div class="split-right">
            <div class="doc-panel">
              <div class="doc-head">
                <div>
                  <div id="docTitle" class="doc-title">Sélectionnez une facture</div>
                  <div id="docMeta" class="doc-meta">—</div>
                </div>
                <div class="doc-nav">
                  <button id="docPrev" class="btn tone btn-mini"><i class="fa-regular fa-arrow-left"></i></button>
                  <button id="docNext" class="btn tone btn-mini"><i class="fa-regular fa-arrow-right"></i></button>
                  <a id="docOpen" class="btn tone btn-mini hidden" target="_blank">Ouvrir</a>
                </div>
              </div>
              <div id="docView" class="doc-view"></div>
              <div id="docMissing" class="doc-missing show">
                <i class="fa-regular fa-file-circle-xmark"></i>
                <div>Aucun document associé.</div>
              </div>
              <div class="doc-search">
                <label class="label small">Associer un document</label>
                <input id="docSearch" class="input" placeholder="Rechercher un PDF ou un nom…">
                <div id="docResults" class="doc-results"></div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="ft">
        <button class="btn prev tone">Précédent</button>
        <div class="spacer"></div>
        <button class="btn next primary">Étape suivante</button>
      </div>
    </div>

    <!-- STEP 4: Finaliser -->
    <div class="card step" data-step="4" aria-hidden="true">
      <div class="hd">
        <h3><i class="fa-regular fa-circle-check"></i> 4) Finaliser</h3>
        <div class="hint">Un dernier coup d’œil, puis on crée l’appel.</div>
      </div>
      <div class="bd confirm">
        <div class="sum">
          <div><span class="k">Libellé</span><span id="sLabel" class="v">—</span></div>
          <div><span class="k">Période</span><span id="sRange" class="v">—</span></div>
          <div><span class="k">Échéance</span><span id="sDue" class="v">—</span></div>
          <div><span class="k">Factures sélectionnées</span><span id="sCount" class="v">—</span></div>
          <div><span class="k">Surcharge eau</span><span id="sPct" class="v">—</span></div>
        </div>
        <div class="estimate">
          <div class="estimate-title">Paramètres d’estimation</div>
          <div class="estimate-grid">
            <div>
              <label class="label small">Dernière facture eau — Début</label>
              <input id="lastWaterStart" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
            </div>
            <div>
              <label class="label small">Dernière facture eau — Fin</label>
              <input id="lastWaterEnd" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
            </div>
            <div>
              <label class="label small">Montant dernière facture</label>
              <input id="lastWaterAmount" type="number" step="0.01" class="input">
            </div>
            <div>
              <label class="label small">Date cible</label>
              <input id="targetDate" type="text" class="input" placeholder="Sélectionner une date" autocomplete="off">
            </div>
            <div>
              <label class="label small">Jours jusqu’à la date cible</label>
              <input id="daysToTarget" class="input" readonly>
            </div>
            <div>
              <label class="label small">Total eau estimé</label>
              <input id="waterTotal" type="number" step="0.01" class="input">
            </div>
            <div>
              <label class="label small">MACIF annuel</label>
              <input id="macifAnnual" type="number" step="0.01" class="input" value="839.95">
            </div>
            <div>
              <label class="label small">EDF mensuel</label>
              <input id="edfMonthly" type="number" step="0.01" class="input" value="22">
            </div>
            <div>
              <label class="label small">Nombre de mois</label>
              <input id="monthsCount" class="input" readonly>
            </div>
          </div>
        </div>
        <hr>
        <div class="per-app">
          <label class="label">Prévisualisation par appartement</label>
          <select id="apPrevSel" class="input"></select>
          <div class="per-app-row">
            <label class="label small">Solde N-1</label>
            <input id="apSolde" class="input w160" type="number" step="0.01" value="0">
          </div>
          <div id="apPrevCard" class="ap-prev-card muted">Sélectionnez un appartement pour voir le détail.</div>
          <div class="per-app-actions">
            <button id="genPdf" class="btn tone"><i class="fa-regular fa-file-pdf"></i> Générer PDF</button>
            <a id="dlPdf" class="btn tone hidden" target="_blank"><i class="fa-regular fa-download"></i> Télécharger</a>
            <button id="mailPdf" class="btn tone"><i class="fa-regular fa-envelope"></i> Préparer le mail</button>
            <span id="pdfMsg" class="muted"></span>
          </div>
        </div>
      </div>
      <div class="ft">
        <button class="btn prev tone">Précédent</button>
        <div class="spacer"></div>
        <button id="create" class="btn primary"><i class="fa-regular fa-circle-plus"></i> Créer l’appel</button>
      </div>
    </div>

    <!-- DONE overlay -->
    <div id="done" class="done hidden" aria-hidden="true">
      <canvas id="confetti"></canvas>
      <div class="done-card">
        <div class="icon"><i class="fa-solid fa-sparkles"></i></div>
        <h4>Appel créé !</h4>
        <p class="muted">Tu peux maintenant consulter le détail et envoyer les PDF/mails.</p>
        <div class="act">
          <a id="goDetail" href="#" class="btn primary">Voir le détail</a>
          <a href="funds_home.php" class="btn tone">Retour à l’historique</a>
        </div>
      </div>
    </div>

  </section>
</main>

<script>window.CSRF = <?= json_encode($CSRF) ?>;</script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="js/funds_wizard.js?v=3"></script>
<?php include __DIR__.'/../footer.php'; ?>
</body>
</html>
