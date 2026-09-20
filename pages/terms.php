<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
require_once __DIR__.'/../db.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Conditions d’utilisation — <?= htmlspecialchars(COPRO_NAME) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"/>
  <link rel="stylesheet" href="css/header.css">
  <link rel="stylesheet" href="css/terms.css">
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js" defer></script>
</head>
<body>
<?php include __DIR__.'/../header.php'; ?>

<main class="with-fixed-header" id="terms">
  <!-- HERO -->
  <section class="hero container-xxl">
    <div class="grid">
      <div class="copy">
        <span class="pill"><i class="fa-regular fa-file-lines"></i> Conditions d’utilisation</span>
        <h1>Utiliser le portail <span class="gradient">en confiance</span>.</h1>
        <p class="lead">Ces conditions d’utilisation encadrent l’accès et l’usage du portail de la copropriété <strong><?= htmlspecialchars(COPRO_NAME) ?></strong>.</p>
        <div class="meta">
          <span class="i"><i class="fa-regular fa-clock"></i> Version du <?= date('d/m/Y') ?></span>
        </div>
      </div>
      <div class="visual">
        <div class="orb orb-1"></div><div class="orb orb-2"></div><div class="orb orb-3"></div>
        <div class="doccard"><i class="fa-regular fa-file-lines"></i></div>
      </div>
    </div>
  </section>

  <!-- LAYOUT -->
  <section class="content container-xxl">
    <aside class="toc" id="toc">
      <div class="toc-head">Sommaire</div>
      <nav>
        <a href="#objet">Objet</a>
        <a href="#acces">Accès & comptes</a>
        <a href="#usage">Bon usage</a>
        <a href="#contenus">Contenus & propriété</a>
        <a href="#responsabilites">Responsabilités</a>
        <a href="#securite">Sécurité</a>
        <a href="#modifs">Modifications</a>
        <a href="#loi">Loi applicable</a>
      </nav>
    </aside>

    <article class="doc">
      <div class="alert-tip"><i class="fa-solid fa-circle-info"></i> Lisez attentivement ces conditions avant toute utilisation.</div>

      <section class="block" id="objet">
        <h2>1. Objet</h2>
        <p>Le portail vise à faciliter l’accès aux informations de la copropriété (documents, incidents, interventions, AG…), dans un cadre sécurisé et réservé aux personnes autorisées.</p>
      </section>

      <section class="block" id="acces">
        <h2>2. Accès & comptes</h2>
        <ul class="bullets">
          <li>Accès réservé aux copropriétaires, occupants et membres habilités (rôles).</li>
          <li>Identifiants personnels et intransmissibles ; vous êtes responsable de leur confidentialité.</li>
          <li>Signalement immédiat en cas de suspicion d’accès non autorisé.</li>
        </ul>
      </section>

      <section class="block" id="usage">
        <h2>3. Bon usage</h2>
        <p>Vous vous engagez à :</p>
        <ul class="bullets">
          <li>Respecter la finalité du portail (gestion de la copropriété).</li>
          <li>Ne pas altérer le fonctionnement, tenter un accès non autorisé ou porter atteinte aux données.</li>
          <li>Respecter la vie privée et la confidentialité des informations.</li>
        </ul>
      </section>

      <section class="block" id="contenus">
        <h2>4. Contenus & propriété</h2>
        <p>Les documents déposés (PV, devis, factures, règlements…) restent la propriété de la copropriété. Toute reproduction non autorisée est interdite.</p>
      </section>

      <section class="block" id="responsabilites">
        <h2>5. Responsabilités</h2>
        <p>Nous mettons en œuvre les moyens raisonnables pour assurer la disponibilité et la sécurité du service. Des interruptions peuvent survenir (maintenance, incidents).</p>
      </section>

      <section class="block" id="securite">
        <h2>6. Sécurité</h2>
        <ul class="bullets">
          <li>Chiffrement en transit, journalisation, principe du moindre privilège.</li>
          <li>Revues d’accès périodiques et corrections de vulnérabilités.</li>
        </ul>
      </section>

      <section class="block" id="modifs">
        <h2>7. Modifications</h2>
        <p>Les présentes conditions peuvent être mises à jour. En cas de changement majeur, une information sera publiée sur le portail.</p>
      </section>

      <section class="block" id="loi">
        <h2>8. Loi applicable</h2>
        <p>Les présentes sont régies par le droit français. En cas de litige, une solution amiable est encouragée avant toute action.</p>
      </section>
  </section>
</main>

<?php include(__DIR__.'/../footer.php') ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="js/terms.js" defer></script>
</body>
</html>
