<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
require_once __DIR__.'/../db.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>À propos — <?= htmlspecialchars(COPRO_NAME) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <!-- Fonts / Icons / Libs -->
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"/>
  <!-- GSAP (animations douces, fallback si absent) -->
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js" defer></script>
  <!-- CSS About -->
  <link rel="stylesheet" href="css/about.css">
  <!-- Header global -->
  <link rel="stylesheet" href="css/header.css">
</head>
<body>
<?php include __DIR__.'/../header.php'; ?>

<main id="about" class="about with-fixed-header">

  <!-- HERO -->
  <section class="hero container-xxl">
    <div class="grid">
      <div class="copy">
        <span class="pill"><i class="fa-solid fa-city"></i> <?= htmlspecialchars(COPRO_NAME) ?></span>
        <h1>
          Une copropriété <span class="gradient">bien gérée</span>, <span class="gradient2">transparente</span> et <span class="gradient3">conviviale</span>.
        </h1>
        <p class="lead">
          Notre portail simplifie le quotidien des copropriétaires : informations centralisées, suivi des interventions,
          documents d’AG, travaux, incidents et échanges avec le conseil syndical.
        </p>
        <div class="cta">
          <a href="documents.php" class="btn btn-primary btn-lg">
            <i class="fa-regular fa-file-lines me-2"></i> PV & Docs d’AG
          </a>
          <a href="profile.php" class="btn btn-outline-secondary btn-lg">
            <i class="fa-regular fa-user me-2"></i> Mon espace
          </a>
        </div>
        <div class="hero-meta">
          <div class="meta-item"><i class="fa-solid fa-screwdriver-wrench"></i> Interventions suivies</div>
          <div class="meta-item"><i class="fa-solid fa-scale-balanced"></i> Transparence budgétaire</div>
          <div class="meta-item"><i class="fa-solid fa-comments"></i> Communication facilitée</div>
        </div>
      </div>
      <div class="visual">
        <div class="orb orb-1"></div>
        <div class="orb orb-2"></div>
        <div class="orb orb-3"></div>
        <div class="card3d">
          <div class="card3d-inner">
            <div class="badge">
              <i class="fa-solid fa-house-chimney"></i> Copro en ligne
            </div>
            <div class="stat">
              <div class="n" data-counter="3">0</div>
              <div class="l">Lots principaux</div>
            </div>
            <div class="stat">
              <div class="n" data-counter="2.4" data-suffix=" j">0</div>
              <div class="l">Délais moyens incident</div>
            </div>
            <div class="ribbon"><i class="fa-solid fa-leaf"></i> Éco-gestes</div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- STATS -->
  <section class="stats container-xxl">
    <div class="stat-card">
      <i class="fa-solid fa-people-roof"></i>
      <div class="num" data-counter="3">0</div>
      <div class="lab">Lots</div>
    </div>
    <div class="stat-card">
      <i class="fa-solid fa-clipboard-list"></i>
      <div class="num" data-counter="4">0</div>
      <div class="lab">Prestataires actifs</div>
    </div>
    <div class="stat-card">
      <i class="fa-solid fa-screwdriver-wrench"></i>
      <div class="num" data-counter="87">0</div>
      <div class="lab">Interventions clôturées</div>
    </div>
    <div class="stat-card">
      <i class="fa-solid fa-coins"></i>
      <div class="num" data-counter="100" data-suffix="%">0</div>
      <div class="lab">Appels de fonds réglés</div>
    </div>
  </section>

  <!-- VALEURS -->
  <section class="values container-xxl">
    <div class="head">
      <h2>Nos engagements</h2>
      <p>Clarté, réactivité et bonne tenue de l’immeuble.</p>
    </div>
    <div class="values-grid">
      <article class="v">
        <div class="ic"><i class="fa-solid fa-handshake"></i></div>
        <h3>Transparence</h3>
        <p>Budgets, devis, décisions d’AG : une information accessible et compréhensible.</p>
      </article>
      <article class="v">
        <div class="ic"><i class="fa-solid fa-bell"></i></div>
        <h3>Réactivité</h3>
        <p>Signalement d’incident simple, suivi en temps réel, notifications utiles.</p>
      </article>
      <article class="v">
        <div class="ic"><i class="fa-solid fa-shield-heart"></i></div>
        <h3>Confort & sécurité</h3>
        <p>Entretien, contrôles réglementaires et prévention, pour vivre sereinement.</p>
      </article>
      <article class="v">
        <div class="ic"><i class="fa-solid fa-seedling"></i></div>
        <h3>Durabilité</h3>
        <p>Suivi énergétique, projets d’amélioration et optimisation des charges.</p>
      </article>
    </div>
  </section>

  <!-- TIMELINE -->
  <section class="timeline container-xxl">
    <div class="head">
      <h2>Feuille de route</h2>
      <p>Les jalons récents et à venir pour la copropriété.</p>
    </div>
    <div class="tl">
      <div class="tli">
        <div class="dot"></div>
        <div class="box">
          <h4>Portail copro — v1.3</h4>
          <p>Mise en ligne des suivis d’interventions et des comptes rendus simplifiés.</p>
          <span class="tag">Communication</span><span class="tag">Suivi</span>
        </div>
      </div>
      <div class="tli">
        <div class="dot"></div>
        <div class="box">
          <h4>Travaux parties communes</h4>
          <p>Programme de rafraîchissement (peinture, éclairage LED, signalétique).</p>
          <span class="tag">Travaux</span><span class="tag">Énergie</span>
        </div>
      </div>
      <div class="tli">
        <div class="dot"></div>
        <div class="box">
          <h4>AG Annuelle</h4>
          <p>Votes dématérialisés, mise à disposition des convocations et PV.</p>
          <span class="tag">AG</span>
        </div>
      </div>
    </div>
  </section>

  <!-- MODULES / SERVICES -->
  <section class="stack container-xxl">
    <div class="head">
      <h2>Modules du portail</h2>
      <p>Tout ce qu’il faut pour une copro bien gérée.</p>
    </div>
    <div class="badges">
      <span class="b"><i class="fa-solid fa-file-pen"></i> Documents & PV</span>
      <span class="b"><i class="fa-solid fa-euro-sign"></i> Appels de fonds</span>
      <span class="b"><i class="fa-solid fa-screwdriver-wrench"></i> Incidents & Interventions</span>
      <span class="b"><i class="fa-solid fa-users"></i> Conseil syndical</span>
      <span class="b"><i class="fa-solid fa-building-shield"></i> Contrôles réglementaires</span>
      <span class="b"><i class="fa-solid fa-plug-circle-bolt"></i> Suivi conso (IoT)</span>
      <span class="b"><i class="fa-solid fa-hand-holding-dollar"></i> Budgets & devis</span>
    </div>
  </section>
</main>

<?php include(__DIR__.'/../footer.php'); ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="js/about.js" defer></script>
</body>
</html>
