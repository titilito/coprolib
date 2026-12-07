<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }

$q     = trim((string)($_GET['q'] ?? ''));
$scope = preg_replace('/[^a-z]/', '', (string)($_GET['scope'] ?? 'all')) ?: 'all';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <title><?= $q !== '' ? htmlspecialchars($q) . ' — ' : '' ?>Recherche</title>

  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"/>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="css/search.css?v=<?= @filemtime(__DIR__ . '/../css/search.css') ?: 1 ?>">
</head>
<body class="with-fixed-header">
<?php include __DIR__ . '/../header.php'; ?>

<main class="sp" data-scope="<?= htmlspecialchars($scope) ?>">
  <header class="sp-head">
    <h1 class="sp-title">Recherche</h1>
    <form class="sp-input" id="spForm" role="search" autocomplete="off">
      <i class="fa-solid fa-magnifying-glass sp-input__ico" aria-hidden="true"></i>
      <span class="sp-input__spin" aria-hidden="true"></span>
      <input id="pageSearchInput" type="search" enterkeyhint="search"
             placeholder="Documents, contacts, transactions, événements…"
             aria-label="Rechercher" aria-controls="spResults"
             value="<?= htmlspecialchars($q, ENT_QUOTES) ?>">
      <button type="button" class="sp-input__clear" id="spClear" aria-label="Effacer" <?= $q === '' ? 'hidden' : '' ?>><i class="fa-solid fa-circle-xmark"></i></button>
    </form>
    <nav class="sp-tabs" id="spTabs" aria-label="Filtrer par catégorie" hidden></nav>
    <p class="sp-summary" id="spSummary" aria-live="polite"></p>
  </header>

  <div id="spResults" class="sp-results" role="listbox" aria-label="Résultats"></div>
</main>

<script src="js/search.js?v=<?= @filemtime(__DIR__ . '/../js/search.js') ?: 1 ?>" defer></script>
<?php include __DIR__ . '/../footer.php'; ?>
</body>
</html>
