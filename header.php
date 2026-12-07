<?php
if (session_status() === PHP_SESSION_NONE) session_start();

if (empty($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
require_once 'db.php';

if (!defined('APP_HEADER_ASSETS')) {
  define('APP_HEADER_ASSETS', true);

  // Dépendances DU HEADER (autonomie du composant)
  echo '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
  echo '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">';
  echo '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">';
  echo '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">';
  echo '<link rel="stylesheet" href="css/tokens.css?v=1">';
  echo '<link rel="stylesheet" href="css/header.css?v=' . (@filemtime(__DIR__ . '/css/header.css') ?: 2) . '">';
  echo '<link rel="icon" href="favicon.ico" />';

  // Helper global pour scripts legacy qui appellent `output(...)`
  echo '<script>window.output = window.output || function(){}; var output = window.output;</script>';

  // ⚠️ Bootstrap JS AVANT header.js (ordre important)
  echo '<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>';
  echo '<script src="js/search_core.js?v=' . (@filemtime(__DIR__ . '/js/search_core.js') ?: 1) . '" defer></script>';
  echo '<script src="js/header.js?v=' . (@filemtime(__DIR__ . '/js/header.js') ?: 1) . '" defer></script>';
}

$userId   = (int)($_SESSION['user_id'] ?? 0);
$userRole = $_SESSION['user_right'] ?? 'user';
/* Notifications non lues */
$notifications = [];
$stmt = $conn->prepare("SELECT id, type, message, icon, color, url, created_at
                        FROM notifications
                        WHERE user_id = ? AND is_read = 0
                        ORDER BY created_at DESC");
$stmt->bind_param("i", $userId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) $notifications[] = $row;
$stmt->close();

$bootHeader = [
  'user' => ['id'=>$userId, 'role'=>$userRole],
  'notifications' => $notifications
];

$firstName = trim((string)($_SESSION['first_name'] ?? ''));
$lastName  = trim((string)($_SESSION['last_name']  ?? ''));
$fullName  = trim((string)($_SESSION['full_name']  ?? ''));
$email     = trim((string)($_SESSION['email']      ?? ''));

$displayName = $fullName !== '' ? $fullName
              : (($firstName !== '' || $lastName !== '') ? trim($firstName . ' ' . $lastName)
              : ($email !== '' ? $email : 'Utilisateur'));

// Initiales : 1ère lettre du prénom + 1ère lettre du nom ; fallback "U"
if ($firstName !== '' || $lastName !== '') {
  $initials = strtoupper(mb_substr($firstName, 0, 1) . mb_substr($lastName, 0, 1));
} else {
  // fallback : essayer avec $displayName si c'est une identité, sinon "U"
  $parts = preg_split('/\s+/', trim($displayName));
  $i1 = mb_substr($parts[0] ?? 'U', 0, 1);
  $i2 = mb_substr($parts[count($parts)-1] ?? '', 0, 1);
  $initials = strtoupper($i1 . $i2);
  if ($initials === '') $initials = 'U';
}

// Photo de profil (si définie en base)
$avatarUrl = null;
$stmtAvatar = $conn->prepare("SELECT profile_picture FROM users WHERE id = ? LIMIT 1");
if ($stmtAvatar) {
  $stmtAvatar->bind_param("i", $userId);
  $stmtAvatar->execute();
  $rowAvatar = $stmtAvatar->get_result()->fetch_assoc();
  $stmtAvatar->close();
  if (!empty($rowAvatar['profile_picture'])) $avatarUrl = $rowAvatar['profile_picture'];
}

function render_avatar(string $class, ?string $avatarUrl, string $initials, string $alt): string {
  if ($avatarUrl) {
    return '<img class="'.htmlspecialchars($class).' has-photo" src="'.htmlspecialchars($avatarUrl, ENT_QUOTES).'" alt="'.htmlspecialchars($alt, ENT_QUOTES).'">';
  }
  return '<span class="'.htmlspecialchars($class).'">'.htmlspecialchars($initials).'</span>';
}

?>
<!-- HEADER / NAVBAR -->
<header id="appHeader" class="app-header">
  <div class="inner container-fluid d-flex align-items-center justify-content-between">
    <!-- Brand -->
    <a class="brand d-flex align-items-center gap-2 text-decoration-none" href="index.php" aria-label="Accueil">
      <i class="fa-solid fa-building"></i>
      <span class="brand-text"><?= htmlspecialchars(COPRO_NAME) ?></span>
    </a>

    <!-- Search -->
    <div class="search-wrap position-relative">
      <i class="fa-solid fa-magnifying-glass"></i>
      <input id="globalSearch" type="search" placeholder="Rechercher ( / )" autocomplete="off" />
      <div id="searchResults" class="search-results" hidden></div>
    </div>

    <!-- Actions -->
    <nav class="actions d-flex align-items-center gap-2">
      <!-- Notifications -->
      <button id="notifToggle" class="action has-badge" title="Notifications (N)" type="button" aria-expanded="false" aria-controls="notifPanel">
        <i class="fa-regular fa-bell"></i>
        <span id="notifBadge" class="badge" hidden>0</span>
      </button>

      <!-- User menu (desktop) -->
      <div class="dropdown d-none d-md-inline-block" id="userDropdownRoot" style="position:relative;">
        <button id="userDropdownBtn"
                class="action dropdown-toggle d-inline-flex align-items-center gap-2"
                type="button"
                data-bs-toggle="dropdown"
                data-bs-display="static"
                aria-expanded="false"
                aria-haspopup="true"
                aria-controls="userDropdownMenu"
                >
          <?= render_avatar('avatar-chip', $avatarUrl, $initials, $displayName) ?>
          <span class="label d-none d-lg-inline"><?= htmlspecialchars($displayName) ?></span>
        </button>
        <ul id="userDropdownMenu"
            class="dropdown-menu dropdown-menu-end shadow user-dd"
            style="z-index: 1080;"
            aria-labelledby="userDropdownBtn">
          <!-- En-tête compact -->
          <li class="px-3 pt-2 pb-1">
            <a href="profile.php" class="d-flex align-items-center gap-2 text-decoration-none" style="color:inherit;">
              <?= render_avatar('avatar-chip', $avatarUrl, $initials, $displayName) ?>
              <div class="small">
                <div class="fw-semibold"><?= htmlspecialchars($displayName) ?></div>
                <div class="text-muted">Connecté</div>
              </div>
            </a>
          </li>
          <li><hr class="dropdown-divider"></li>

          <!-- Thème -->
          <li class="px-3 py-1">
            <div class="d-flex align-items-center justify-content-between">
              <span class="small text-muted">Thème</span>
              <label class="theme-switch mb-0">
                <input id="themeSwitch" type="checkbox" aria-label="Basculer sombre/clair">
                <span class="track">
                  <i class="fa-solid fa-moon"></i>
                  <i class="fa-regular fa-sun"></i>
                </span>
              </label>
            </div>
          </li>

          <!-- Liens -->

          <?php if ($userRole === 'admin'): ?>
            <li><hr class="dropdown-divider"></li>
            <li class="px-3 py-1 text-muted small">Administration</li>
            <li>
              <a class="dropdown-item" href="admin.php">
                <i class="fa-solid fa-gear me-2"></i>Paramètres
              </a>
            </li>
          <?php endif; ?>


          <li><hr class="dropdown-divider"></li>

          <li><a class="dropdown-item text-danger" href="logout.php">
            <i class="fa-solid fa-right-from-bracket me-2"></i>Déconnexion
          </a></li>
        </ul>
      </div>

      <!-- 🔎 Bouton recherche mobile -->
      <button class="action only-mobile" type="button" id="mobileSearchToggle" aria-expanded="false" aria-controls="mobileSearch" aria-label="Rechercher (raccourci /)" title="Rechercher ( / )">
        <i class="fa-solid fa-magnifying-glass"></i>
      </button>

      <!-- Menu mobile -->
      <button class="action only-mobile" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileMenu" aria-label="Ouvrir le menu">
        <i class="fa-solid fa-bars"></i>
      </button>
    </nav>
  </div>

  <!-- Drawer notifications -->
  <div id="notifPanel" class="notif-panel" hidden>
    <div class="notif-head">
      <div class="title"><i class="fa-regular fa-bell"></i> Notifications</div>
      <div class="actions">
        <button id="markAllRead" class="btn btn-ghost" type="button"><i class="fa-regular fa-circle-check"></i> Tout lire</button>
        <button id="closeNotif" class="btn btn-ghost" type="button" aria-label="Fermer"><i class="fa-solid fa-xmark"></i></button>
      </div>
    </div>
    <div id="notifList" class="notif-list"></div>
    <div class="notif-empty" hidden>Aucune notification 📭</div>
  </div>
</header>

<!-- Palette de recherche globale (plein écran sur mobile, fenêtre centrée sur grand écran) -->
<div id="mobileSearch" class="mobile-search" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-label="Recherche">
  <div class="ms-backdrop" data-close></div>
  <div class="ms-panel">
    <form id="mobileSearchForm" class="ms-form" role="search" autocomplete="off">
      <span class="ms-ico" aria-hidden="true">
        <i class="fa-solid fa-magnifying-glass"></i>
        <span class="ms-spinner"></span>
      </span>
      <input id="mobileSearchInput" type="search" enterkeyhint="search"
             placeholder="Documents, contacts, transactions, événements…"
             role="combobox" aria-expanded="true" aria-controls="mobileSearchResults" aria-autocomplete="list" />
      <button type="button" class="ms-clear" id="mobileSearchClear" title="Effacer" aria-label="Effacer" hidden>
        <i class="fa-solid fa-circle-xmark"></i>
      </button>
      <button type="button" class="ms-close" id="mobileSearchClose" title="Fermer" aria-label="Fermer">
        <span class="ms-close__txt">Annuler</span><kbd class="ms-close__kbd">Échap</kbd>
      </button>
    </form>
    <div class="ms-progress" aria-hidden="true"></div>
    <div id="mobileSearchResults" class="ms-results" role="listbox" aria-label="Résultats"></div>
    <div class="ms-status visually-hidden" id="mobileSearchStatus" aria-live="polite"></div>
    <footer class="ms-foot" aria-hidden="true">
      <span><kbd>↑</kbd><kbd>↓</kbd> naviguer</span>
      <span><kbd>↵</kbd> ouvrir</span>
      <span><kbd>/</kbd> rechercher partout</span>
      <a class="ms-foot__all" id="mobileSearchAll" href="search.php" hidden>Tous les résultats <i class="fa-solid fa-arrow-right"></i></a>
    </footer>
  </div>
</div>

<!-- Offcanvas mobile menu -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="mobileMenu" aria-labelledby="mobileMenuLabel">
  <div class="offcanvas-header">
    <h5 id="mobileMenuLabel" class="mb-0">Menu</h5>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fermer"></button>
  </div>
    <div class="offcanvas-body">
    <div class="off-head">
      <?= render_avatar('off-avatar', $avatarUrl, $initials, $displayName) ?>
      <div class="off-id">
        <div class="off-name"><?= htmlspecialchars($displayName) ?></div>
        <div class="off-role"><?= htmlspecialchars($userRole) ?></div>
      </div>
    </div>

    <div class="off-section">Navigation</div>
    <nav class="off-list">
      <a href="index.php" class="off-item">
        <i class="fa-solid fa-house off-ico"></i><span>Accueil</span>
        <i class="fa-solid fa-chevron-right off-chev"></i>
      </a>
      <a href="documents.php" class="off-item">
        <i class="fa-regular fa-folder-open off-ico"></i><span>Documents</span>
        <i class="fa-solid fa-chevron-right off-chev"></i>
      </a>
    </nav>

    <?php if ($userRole === 'admin'): ?>
      <div class="off-section">Administration</div>
      <nav class="off-list">
        <a href="admin.php" class="off-item">
          <i class="fa-solid fa-gear off-ico"></i><span>Paramètres</span>
          <i class="fa-solid fa-chevron-right off-chev"></i>
        </a>
      </nav>
    <?php endif; ?>

    <div class="off-section"></div>
    <nav class="off-list">
      <a href="logout.php" class="off-item text-danger">
        <i class="fa-solid fa-right-from-bracket off-ico"></i><span>Déconnexion</span>
      </a>
    </nav>
  </div>

</div>

<!-- Boot JSON (notifications & user) -->
<script id="header-boot" type="application/json">
<?= json_encode($bootHeader, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
</script>
