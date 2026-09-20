<?php
session_start();
require_once __DIR__.'/../env.php';
// Si tu veux forcer la connexion, décommente :
// if (empty($_SESSION['user_id'])) { header("Location: login.php"); exit; }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <title>AG Copro — Keynote</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />

  <!-- Reveal.js (core + thème clair neutre) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/reveal.js/dist/reveal.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/reveal.js/dist/theme/white.css" id="theme">

  <!-- Fonts & Icons -->
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

  <!-- Style keynote -->
  <link rel="stylesheet" href="css/ag.css?v=2">
</head>
<body>

<!-- Parallax background (toujours derrière tout) -->
<div class="ag-parallax" aria-hidden="true">
  <div class="layer l1"></div>
  <div class="layer l2"></div>
  <div class="layer l3"></div>
</div>

<!-- Fil d’Ariane / Timeline (fixe, cliquable) -->
<nav class="ag-crumbs" id="agCrumbs">
  <div class="crumbs-inner">
    <div class="crumbs-track">
      <div class="crumbs-fill" id="crumbsFill"></div>
    </div>
    <ol class="crumbs-steps" id="crumbsSteps">
      <!-- étapes injectées par JS -->
    </ol>
  </div>
</nav>

<div class="reveal">
  <div class="slides">

    <!-- Slide intro -->
    <section data-background-gradient="linear-gradient(115deg,#3b82f6 0%,#06b6d4 100%)">
      <h1 data-anim>Assemblée Générale</h1>
      <p class="subtitle" data-anim>Copropriété — <?= htmlspecialchars(COPRO_STREET) ?><br><small>Septembre 2025</small></p>
      <div class="sommaire" data-anim>
        <h3>Ordre du jour</h3>
        <ol>
          <li><a href="#/rapport">Rapport du Conseil Syndical</a></li>
          <li><a href="#/comptes">Vérification des comptes</a></li>
          <li><a href="#/quitus">Quitus de gestion</a></li>
          <li><a href="#/budget">Budget prévisionnel</a></li>
          <li><a href="#/syndic">Mandat du syndic</a></li>
          <li><a href="#/cs">Conseil syndical</a></li>
          <li><a href="#/travaux">Provisions travaux</a></li>
          <li><a href="#/marches">Marchés & contrats</a></li>
          <li><a href="#/questions">Questions diverses</a></li>
        </ol>
      </div>
    </section>

    <!-- 1 -->
    <section id="rapport">
      <h2 data-anim>Rapport du Conseil Syndical</h2>

      <div class="twocol">
        <div data-anim>
          <h3>Contexte</h3>
          <ul class="bullets">
            <li>Première AG depuis la <strong>passation du 19/09/2024</strong></li>
          </ul>

          <h3 style="margin-top:1rem">Équipements</h3>
          <ul class="bullets">
            <li><strong>Changement du compteur électrique</strong> des parties communes</li>
            <li><strong>Installation </strong> compteur Linky</li>
            <li><strong>Boitier à clé </strong>de fermeture du gaz dans les escaliers au RDC</li>
          </ul>
        </div>

        <div data-anim>
          <h3>Organisation</h3>
          <ul class="bullets">
            <li>Création d’un <strong>mail unique</strong> :
              <a href="mailto:<?= htmlspecialchars(COPRO_CONTACT_EMAIL) ?>"><?= htmlspecialchars(COPRO_CONTACT_EMAIL) ?></a></li>
            <li>Centralisation des comptes sur ce <strong>mail unique</strong></li>
          </ul>

          <h3 style="margin-top:1rem">Finances</h3>
          <ul class="bullets">
            <li>Tous les contrats basculés en <strong>prélèvement SEPA</strong></li>
            <li>EDF, Eau Île-de-France, MACIF</li>
          </ul>
        </div>
      </div>
    </section>
    <!-- 2 -->
    <section id="comptes">
      <h2 data-anim>Vérification des comptes</h2>
      <p class="subtitle slim" data-anim>Comparatif <strong>Prévu</strong> vs <strong>Réalisé</strong></p>
      <div class="chart-container" data-anim>
        <canvas id="chartComptes" width="900" height="460"></canvas>
      </div>
    </section>

    <!-- 3 -->
    <section id="quitus">
      <h2 data-anim>Quitus de Gestion</h2>
      <div class="twocol">
        <div data-anim>
          <ul class="bullets">
            <li>Approbation de la gestion du syndic</li>
            <li>Valide l’exercice écoulé</li>
            <li>Dégage sa responsabilité pour les actes présentés</li>
          </ul>
        </div>
      </div>
    </section>

    <!-- 4 -->
    <section id="budget">
      <h2 data-anim>Budget prévisionnel 2025–2026</h2>
      <p class="subtitle slim" data-anim>
        Hypothèses : <strong>EDF +10 %</strong> · <strong>Eau = moyenne 24–25</strong> ·
        <strong>MACIF & Frais stables</strong> · <strong>Recettes +5 %</strong>
      </p>

      <div class="twocol">
        <!-- Tableau -->
        <div class="card" data-anim>
          <table class="budget-table" style="width:100%;border-collapse:collapse">
            <thead>
              <tr>
                <th style="text-align:left;padding:.6rem 0.5rem;border-bottom:1px solid #e2e8f0;">Poste</th>
                <th style="text-align:right;padding:.6rem 0.5rem;border-bottom:1px solid #e2e8f0;">Réalisé 2024–2025</th>
                <th style="text-align:right;padding:.6rem 0.5rem;border-bottom:1px solid #e2e8f0;">Prévision 2025–2026</th>
              </tr>
            </thead>
            <tbody id="budgetRows"></tbody>
            <tfoot>
              <tr>
                <th style="text-align:left;padding:.6rem 0.5rem;border-top:1px solid #e2e8f0;">Total charges</th>
                <th id="sumReal" style="text-align:right;padding:.6rem 0.5rem;border-top:1px solid #e2e8f0;"></th>
                <th id="sumPrev" style="text-align:right;padding:.6rem 0.5rem;border-top:1px solid #e2e8f0;"></th>
              </tr>
            </tfoot>
          </table>

          <div class="kpi-grid" style="display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:12px;">
            <div class="card kpi-card"><p class="kpi-label">Recettes prévues</p><p id="kpiRecettes" class="kpi-val">—</p></div>
            <div class="card kpi-card"><p class="kpi-label">Appel de fonds (S1)</p><p id="kpiS1" class="kpi-val">—</p></div>
            <div class="card kpi-card"><p class="kpi-label">Appel de fonds (S2)</p><p id="kpiS2" class="kpi-val">—</p></div>
          </div>
        </div>

        <!-- Donut -->
        <div class="card" data-anim style="display:flex;flex-direction:column;align-items:center;justify-content:center;">
          <canvas id="budgetDonut" width="320" height="320" style="max-width:540px"></canvas>
          <div class="legend-inline" style="margin-top:.5rem"></div>
        </div>
      </div>
    </section>




    <!-- 5 -->
    <section id="syndic">
      <h2 data-anim>Mandat du Syndic</h2>

      <div class="twocol">
        <div data-anim>
          <ul class="bullets">
            <li>Mandat en cours depuis le <strong>19/09/2024</strong></li>
            <li><strong>1 an</strong> de gestion effectué</li>
            <li>Durée maximale légale : <strong>3 ans</strong></li>
          </ul>
        </div>
      </div>

      <div class="timeline" data-anim>
        <div class="tl-bar"></div>
        <div class="tl-point start">
          <span>19/09/2024<br>Début</span>
        </div>
        <div class="tl-point now">
          <span>09/2025<br>1 an</span>
        </div>
        <div class="tl-point end">
          <span>09/2027<br>Max 3 ans</span>
        </div>
      </div>
    </section>


    <!-- 6 -->
    <section id="cs">
      <h2 data-anim>Conseil Syndical</h2>

      <div class="twocol">
        <div data-anim>
          <p>Depuis le <strong>19/09/2024</strong>, le Conseil Syndical est composé de&nbsp;:</p>
          <ul class="bullets">
            <li><strong>Président :</strong> Thierry GUYOT DE LA HARDROUYERE</li>
            <li><strong>Secrétaire :</strong> Agathe JAOUEN</li>
          </ul>
        </div>

        <div class="card" data-anim>
          <p><i class="fa-regular fa-people-group" style="font-size:1.4rem;color:#0ea5e9"></i></p>
          <p><strong>Vote attendu :</strong><br> Reconduction ?</p>
        </div>
      </div>
    </section>



    <!-- 7 -->
    <!-- 7 — Travaux (Synthèse épurée) -->
<section id="travaux">
  <h2 data-anim>Travaux — Synthèse</h2>
  <p class="subtitle slim" data-anim>Points à l’étude</p>

  <!-- Liste (rendue par JS) -->
  <ul id="travauxList" class="t-list" data-anim></ul>

  <h3 style="margin-top:1rem">Travaux en suivi (hors vote)</h3>
  <ul class="t-follow">
    <li>
      <span class="badge badge-follow">Devis en cours</span>
      <strong>Sablage des volets</strong>
      <span class="t-note">— (Nadine)</span>
    </li>
    <li>
      <span class="badge badge-follow">A prévoir en octobre</span>
      <strong>Branchement Linky (compteur)</strong>
      <span class="t-note">— (Thierry)</span>
    </li>
  </ul>
</section>

<!-- 7bis — Détail & votes -->
<section id="travaux-detail">
  <h2 data-anim>Travaux — Détail & votes</h2>
  <div class="tdetail" data-anim>
    <div class="tdetail-head">
      <h3 id="tdetailTitle" class="tdetail-title">—</h3>
      <div class="tdetail-actions">
        <button id="tdetailBack" class="btn btn-light">
          <i class="fa-regular fa-arrow-left-long"></i> Retour
        </button>
        <button id="tdetailDelete" class="btn btn-danger">
          <i class="fa-regular fa-trash"></i> Supprimer
        </button>
      </div>
    </div>

    <label class="tdetail-label">Notes</label>
    <textarea id="tdetailNote" class="tdetail-note" rows="3" placeholder="Détails, devis, échéance…"></textarea>

    <div class="tdetail-votes">
      <h4>Votes</h4>
      <div id="tdetailVotes"></div>
    </div>

    <div class="tdetail-footer">
      <div id="tdetailTally" class="t-tally">Non voté</div>
      <button id="tdetailSave" class="btn btn-primary">
        <i class="fa-regular fa-floppy-disk"></i> Enregistrer
      </button>
    </div>
  </div>
</section>


    <!-- 8 -->
    <section id="marches">
      <h2 data-anim>Marchés & contrats</h2>

      <p class="subtitle slim" data-anim>Contrats en cours de la copropriété</p>

      <table class="contracts" data-anim>
        <thead>
          <tr>
            <th>Prestataire</th>
            <th>Objet</th>
            <th>Échéance</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td>EDF</td>
            <td>Électricité parties communes</td>
            <td>Contrat en cours</td>
          </tr>
          <tr>
            <td>Eau Île-de-France</td>
            <td>Consommation parties communes</td>
            <td>Contrat en cours</td>
          </tr>
          <tr>
            <td>MACIF</td>
            <td>Assurance multirisque immeuble</td>
            <td>Contrat en cours</td>
          </tr>
        </tbody>
      </table>

      <div class="card kpi-card" data-anim style="margin-top:1.5rem;text-align:center">
        <i class="fa-regular fa-circle-check" style="font-size:2rem;color:#0ea5e9"></i>
        <p><strong>Vote attendu :</strong><br>
          Reconduction de l'ensemble des contrats ?</p>
      </div>
    </section>


    <!-- 9 -->
    <section id="questions">
      <h2 data-anim>Questions</h2>
      <p class="subtitle slim" data-anim>Échanges libres avec les copropriétaires</p>

      <ul id="qaList" class="qa-list" data-anim"></ul>

      <!-- FAB poser une question -->
      <button id="qaFab" class="fab" aria-label="Poser une question" title="Poser une question">
        <i class="fa-regular fa-comment-medical"></i>
      </button>

      <!-- Modale question -->
      <dialog id="qaModal" class="idea-modal">
        <form method="dialog" class="im-wrap">
          <div class="im-head"><h3>Nouvelle question</h3></div>
          <div class="im-body">
            <label class="im-label">Votre question <span class="req">*</span></label>
            <textarea id="qaText" class="im-textarea" rows="3" placeholder="Ex. Peut-on prioriser la rénovation électrique ?"
                      required></textarea>
          </div>
          <div class="im-actions">
            <button value="cancel" class="btn btn-light im-btn">Annuler</button>
            <button value="ok" class="btn btn-primary im-btn im-ok">Ajouter</button>
          </div>
        </form>
      </dialog>
    </section>


    <!-- Outro -->
    <section id="merci" data-background-gradient="linear-gradient(115deg,#06b6d4 0%,#3b82f6 100%)">
      <h2 data-anim>Merci 🙏</h2>
      <p class="subtitle" data-anim>Fin de la séance</p>

      <!-- Canvas confettis -->
      <canvas id="confetti-canvas"></canvas>
    </section>


  </div>
</div>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/reveal.js/dist/reveal.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<script>window.COPRO_MEETING_TITLE = <?= json_encode('AG Copro — ' . COPRO_STREET . ' — Septembre 2025', JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="js/ag.js?v=2"></script>
<script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.9.3/dist/confetti.browser.min.js"></script>
</body>
</html>
