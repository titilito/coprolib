<?php
// header.php doit contenir l'ouverture de la page HTML, l'en-tête, l'inclusion de Bootstrap, etc.
include(__DIR__.'/../header.php');
?>

<div class="container my-5">
  <div class="row">
    <div class="col-12 text-center">
      <h1 class="display-4">Mentions Légales &amp; Copyrights</h1>
      <hr class="my-4">
      <p class="lead">Site web officiel de la copropriété du <b><?= htmlspecialchars(COPRO_STREET) ?></b></p>
    </div>
  </div>

  <div class="row">
    <div class="col-md-10 offset-md-1">
      <div class="card shadow-sm mb-4">
        <div class="card-body">
          <h3 class="card-title">Propriété Intellectuelle</h3>
          <p class="card-text">
            Tous les contenus présents sur ce site (textes, images, logos, graphiques, etc.) sont la propriété exclusive de la copropriété du <?= htmlspecialchars(COPRO_STREET) ?> et sont protégés par le droit de la propriété intellectuelle. Toute reproduction, distribution ou exploitation non autorisée est strictement interdite.
          </p>
        </div>
      </div>

      <div class="card shadow-sm mb-4">
        <div class="card-body">
          <h3 class="card-title">Utilisation du Site</h3>
          <p class="card-text">
            L'accès et l'utilisation de ce site sont soumis aux conditions d'utilisation en vigueur. Vous vous engagez à ne pas utiliser ce site à des fins illégales ou interdites par les présentes mentions.
          </p>
        </div>
      </div>

      <div class="card shadow-sm mb-4">
        <div class="card-body">
          <h3 class="card-title">Contact</h3>
          <p class="card-text">
            Pour toute question relative aux droits d'utilisation ou pour toute demande d'information, veuillez nous contacter à l'adresse suivante : <a href="mailto:<?= htmlspecialchars(COPRO_CONTACT_EMAIL) ?>"><?= htmlspecialchars(COPRO_CONTACT_EMAIL) ?></a>.
          </p>
        </div>
      </div>
    </div>
  </div>
</div>

<?php
// footer.php doit contenir la fermeture des balises HTML, les scripts JS, etc.
include(__DIR__.'/../footer.php');
?>
