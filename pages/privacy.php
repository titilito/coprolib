<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
require_once __DIR__.'/../db.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Confidentialité — <?= htmlspecialchars(COPRO_NAME) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <!-- Fonts / Icons / Libs -->
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"/>
  <!-- Animations (facultatif, fallback gracieux) -->
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js" defer></script>
  <!-- Header global -->
  <link rel="stylesheet" href="css/header.css">
  <!-- Page CSS -->
  <link rel="stylesheet" href="css/privacy.css">
</head>
<body>
<?php include __DIR__.'/../header.php'; ?>

<main id="privacy" class="with-fixed-header">

  <!-- HERO -->
  <section class="hero container-xxl">
    <div class="grid">
      <div class="copy">
        <span class="pill"><i class="fa-solid fa-user-shield"></i> Confidentialité</span>
        <h1>Vos données, <span class="gradient">notre priorité</span>.</h1>
        <p class="lead">
          Cette page explique comment nous collectons, utilisons et protégeons vos données au sein de la
          copropriété <strong><?= htmlspecialchars(COPRO_NAME) ?></strong>.
        </p>
        <div class="meta">
          <span class="i"><i class="fa-solid fa-shield-halved"></i> RGPD conforme</span>
          <span class="i"><i class="fa-solid fa-lock"></i> Chiffrement en transit</span>
          <span class="i"><i class="fa-solid fa-file-signature"></i> Traçabilité</span>
        </div>
      </div>
      <div class="visual">
        <div class="orb orb-1"></div>
        <div class="orb orb-2"></div>
        <div class="orb orb-3"></div>
        <div class="shield">
          <i class="fa-solid fa-shield"></i>
          <div class="pulse"></div>
        </div>
      </div>
    </div>
  </section>

  <!-- LAYOUT : TOC + CONTENT -->
  <section class="content container-xxl">
    <aside class="toc" id="toc">
      <div class="toc-head">Sommaire</div>
      <nav>
        <a href="#categ">Catégories de données</a>
        <a href="#baselegale">Base légale</a>
        <a href="#finalites">Finalités</a>
        <a href="#partage">Partage & sous-traitants</a>
        <a href="#duree">Durées de conservation</a>
        <a href="#droits">Vos droits</a>
        <a href="#securite">Sécurité</a>
        <a href="#cookies">Cookies</a>
        <a href="#contact">Contact</a>
      </nav>
    </aside>

    <article class="doc">
      <div class="alert-tip">
        <i class="fa-solid fa-circle-info"></i>
        Dernière mise à jour : <strong><?= date('d/m/Y') ?></strong>
      </div>

      <!-- Catégories -->
      <section id="categ" class="block">
        <h2>Catégories de données</h2>
        <p>Nous traitons uniquement les données nécessaires à la gestion de la copropriété :</p>

        <div class="cards">
          <div class="cardi">
            <i class="fa-regular fa-id-card"></i>
            <h3>Identité & contact</h3>
            <ul>
              <li>Nom, prénom</li>
              <li>Adresse e-mail, téléphone</li>
              <li>Adresse postale (lot)</li>
            </ul>
          </div>
          <div class="cardi">
            <i class="fa-solid fa-key"></i>
            <h3>Compte & accès</h3>
            <ul>
              <li>Identifiants (hachés)</li>
              <li>Rôles & autorisations</li>
              <li>Journaux d’accès (audit)</li>
            </ul>
          </div>
          <div class="cardi">
            <i class="fa-regular fa-file-lines"></i>
            <h3>Gestion de la copro</h3>
            <ul>
              <li>Documents d’AG (convocations, PV)</li>
              <li>Incidents / interventions</li>
              <li>Devis, factures, appels de fonds</li>
            </ul>
          </div>
          <div class="cardi">
            <i class="fa-solid fa-gauge-high"></i>
            <h3>Technique (optionnel)</h3>
            <ul>
              <li>Métadonnées techniques (IoT, conso)</li>
              <li>Logs techniques (sécurité)</li>
            </ul>
          </div>
        </div>
      </section>

      <!-- Base légale -->
      <section id="baselegale" class="block">
        <h2>Base légale</h2>
        <div class="accordion" id="acc-legal">
          <div class="acc-item">
            <button class="acc-head" data-acc>
              Intérêt légitime (gestion courante) <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="acc-body">
              <p>Gestion des parties communes, communication aux copropriétaires, suivi des interventions.</p>
            </div>
          </div>
          <div class="acc-item">
            <button class="acc-head" data-acc>
              Obligation légale <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="acc-body">
              <p>Conservation de pièces comptables, documents d’AG, contrôles réglementaires.</p>
            </div>
          </div>
          <div class="acc-item">
            <button class="acc-head" data-acc>
              Contrat / pré-contrat <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="acc-body">
              <p>Exécution des décisions d’AG, prestations de services, travaux votés.</p>
            </div>
          </div>
          <div class="acc-item">
            <button class="acc-head" data-acc>
              Consentement (facultatif) <i class="fa-solid fa-chevron-down"></i>
            </button>
            <div class="acc-body">
              <p>Ex : notifications e-mail/SMS optionnelles, sondages, fonctionnalités IoT non essentielles.</p>
            </div>
          </div>
        </div>
      </section>

      <!-- Finalités -->
      <section id="finalites" class="block">
        <h2>Finalités</h2>
        <ul class="bullets">
          <li>Accès aux documents (AG, devis, factures, règlements).</li>
          <li>Suivi des incidents et interventions prestataires.</li>
          <li>Communication entre copropriétaires et conseil syndical.</li>
          <li>Gestion des accès, sécurité et audit de la plateforme.</li>
          <li>Amélioration de l’expérience (ergonomie, performance).</li>
        </ul>
      </section>

      <!-- Partage -->
      <section id="partage" class="block">
        <h2>Partage & sous-traitants</h2>
        <p>Nous ne partageons vos données qu’avec des acteurs indispensables et contractuellement encadrés (DPA). Exemples :</p>
        <div class="processors">
          <div class="p">
            <i class="fa-solid fa-server"></i>
            <div>
              <strong>Hébergement</strong>
              <div class="muted">Serveurs situés dans l’UE, sauvegardes chiffrées.</div>
            </div>
          </div>
          <div class="p">
            <i class="fa-solid fa-screwdriver-wrench"></i>
            <div>
              <strong>Prestataires</strong>
              <div class="muted">Interventions (ascenseur, plomberie, électricité) — uniquement les infos nécessaires.</div>
            </div>
          </div>
          <div class="p">
            <i class="fa-solid fa-envelope-open-text"></i>
            <div>
              <strong>Notification e-mail/SMS (optionnel)</strong>
              <div class="muted">Envoi d’alertes liées à la copropriété.</div>
            </div>
          </div>
        </div>
      </section>

      <!-- Durées -->
      <section id="duree" class="block">
        <h2>Durées de conservation</h2>
        <div class="table-wrap">
          <table class="table table-sm table-striped">
            <thead>
              <tr>
                <th>Donnée</th>
                <th>Durée</th>
                <th>Justification</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td>Comptes & accès</td>
                <td>Durée d’usage + 24 mois</td>
                <td>Gestion des litiges / audit</td>
              </tr>
              <tr>
                <td>Pièces comptables</td>
                <td>10 ans</td>
                <td>Obligation légale</td>
              </tr>
              <tr>
                <td>Journal d’accès</td>
                <td>6 à 12 mois</td>
                <td>Sécurité</td>
              </tr>
              <tr>
                <td>Incidents / interventions</td>
                <td>5 ans</td>
                <td>Historique technique</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="muted small">Au-delà, anonymisation ou suppression sécurisée.</p>
      </section>

      <!-- Droits -->
      <section id="droits" class="block">
        <h2>Vos droits</h2>
        <div class="rights">
          <div class="r"><i class="fa-regular fa-eye"></i> Accès</div>
          <div class="r"><i class="fa-regular fa-pen-to-square"></i> Rectification</div>
          <div class="r"><i class="fa-solid fa-eraser"></i> Effacement (si applicable)</div>
          <div class="r"><i class="fa-solid fa-arrow-right-arrow-left"></i> Portabilité</div>
          <div class="r"><i class="fa-regular fa-circle-stop"></i> Opposition</div>
          <div class="r"><i class="fa-solid fa-shield-halved"></i> Limitation</div>
        </div>
      </section>

      <!-- Sécurité -->
      <section id="securite" class="block">
        <h2>Sécurité</h2>
        <ul class="bullets">
          <li>Chiffrement TLS (1.2) en transit, durcissement des accès, rôles et permissions.</li>
          <li>Journaux d’audit, détection d’anomalies et sauvegardes chiffrées.</li>
          <li>Principe du moindre privilège, revues périodiques des accès.</li>
        </ul>
      </section>

      <!-- Cookies -->
      <section id="cookies" class="block">
        <h2>Cookies</h2>
        <p>Cookies strictement nécessaires au fonctionnement (session, sécurité). Aucune publicité ciblée.</p>
        <div class="chips">
          <span class="chip">PHPSESSID</span>
          <span class="chip">csrf_token</span>
          <span class="chip">app_theme</span>
        </div>
      </section>

      <!-- Contact -->
      <section id="contact" class="block">
        <h2>Contact</h2>
        <p>Conseil syndical — <?= htmlspecialchars(COPRO_NAME) ?></p>
        <ul class="bullets">
          <li>E-mail : <a href="mailto:contact@copro.local">contact@copro.local</a></li>
          <li>Adresse : <?= htmlspecialchars(COPRO_STREET) ?>, <?= htmlspecialchars(COPRO_POSTAL_CODE) ?> <?= htmlspecialchars(COPRO_CITY) ?></li>
        </ul>
      </section>
    </article>
  </section>

</main>

<?php include(__DIR__.'/../footer.php'); ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="js/privacy.js" defer></script>
</body>
</html>
