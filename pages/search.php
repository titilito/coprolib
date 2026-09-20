<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }

$q = trim($_GET['q'] ?? '');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Recherche — Espace Copro</title>

  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"/>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

  <link rel="stylesheet" href="css/search.css">
</head>
<body class="with-fixed-header">
<?php include __DIR__.'/../header.php'; ?>

<main class="container-xl py-4 search-page">
  <div class="search-page-head">
    <h1><i class="fa-solid fa-magnifying-glass"></i> Résultats de recherche</h1>
    <div class="search-page-input">
      <i class="fa-solid fa-magnifying-glass"></i>
      <input id="pageSearchInput" type="search" autocomplete="off"
             placeholder="Rechercher un document, un contact, une actualité…"
             value="<?= htmlspecialchars($q, ENT_QUOTES) ?>">
    </div>
  </div>

  <div id="searchIdle" class="search-idle" <?= $q === '' ? '' : 'hidden' ?>>
    <i class="fa-regular fa-compass"></i>
    <p>Tapez un mot-clé pour chercher parmi vos documents, les contacts utiles et les actualités de la ville.</p>
  </div>

  <div id="searchNoResults" class="search-idle" hidden>
    <i class="fa-regular fa-face-frown"></i>
    <p>Aucun résultat pour <strong id="noResultsQuery"></strong>.</p>
  </div>

  <div id="searchSections">
    <section class="search-section" data-section="docs">
      <div class="ss-head">
        <h2><i class="fa-regular fa-file-lines"></i> Documents</h2>
        <span class="ss-count" id="docsCount"></span>
      </div>
      <div id="docsResults" class="ss-list"></div>
      <p class="ss-empty text-muted small" id="docsEmpty" hidden>Aucun document trouvé.</p>
    </section>

    <section class="search-section" data-section="contacts">
      <div class="ss-head">
        <h2><i class="fa-solid fa-address-book"></i> Contacts</h2>
        <span class="ss-count" id="contactsCount"></span>
      </div>
      <div id="contactsResults" class="ss-list"></div>
      <p class="ss-empty text-muted small" id="contactsEmpty" hidden>Aucun contact trouvé.</p>
    </section>

    <section class="search-section" data-section="news">
      <div class="ss-head">
        <h2><i class="fa-regular fa-rss"></i> Actualités</h2>
        <span class="ss-count" id="newsCount"></span>
      </div>
      <div id="newsResults" class="ss-list"></div>
      <p class="ss-empty text-muted small" id="newsEmpty" hidden>Aucune actualité trouvée.</p>
    </section>
  </div>
</main>

<script src="js/search.js" defer></script>

<?php include __DIR__.'/../footer.php'; ?>
</body>
</html>
