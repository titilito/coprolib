<?php
// header.php
if (session_status()===PHP_SESSION_NONE) session_start();

// Petite aide au versionning anti-cache pour les fichiers locaux
function v($path){ $p = $_SERVER['DOCUMENT_ROOT'].$path; return is_file($p) ? $path.'?v='.filemtime($p) : $path; }
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= htmlspecialchars($pageTitle ?? 'Profile') ?></title>

  <!-- CDNs (toujours en https) -->
  <link rel="preconnect" href="https://cdn.jsdelivr.net">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet" crossorigin="anonymous">
  <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet" crossorigin="anonymous">

  <!-- Tes CSS locales (chemins absolus !) -->
  <link href="<?= v('/css/app.css') ?>" rel="stylesheet">
  <link href="<?= v('/css/profile.css') ?>" rel="stylesheet">
</head>
<body>
<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../db.php';

if (empty($_SESSION['user_id'])) { header("Location: login.php"); exit; }
$userId = (int)$_SESSION['user_id'];

/* CSRF */
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf  = $_SESSION['csrf'];
$toast = null;

/* ---------- UPDATE PROFIL (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
    $toast = ['type'=>'error','msg'=>"Requête invalide (CSRF)."];
  } else {
    $full_name = trim($_POST['full_name'] ?? '');
    $phone     = trim($_POST['phone_number'] ?? '');
    $color     = trim($_POST['color'] ?? '#4f46e5');

    $newPath = null;
    if (!empty($_FILES['profile_picture']['name'])) {
      $dir = __DIR__ . '/../uploads/profiles';
      if (!is_dir($dir)) mkdir($dir, 0777, true);

      $tmp  = $_FILES['profile_picture']['tmp_name'];
      $size = (int)($_FILES['profile_picture']['size'] ?? 0);
      $mime = null;

      // Détecte MIME même si fileinfo est indisponible
      if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($tmp);
      } elseif (function_exists('mime_content_type')) {
        $mime = mime_content_type($tmp);
      } else {
        // Fallback très basique par extension
        $extGuess = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
        $mime = ($extGuess==='png') ? 'image/png' : (($extGuess==='webp') ? 'image/webp' : 'image/jpeg');
      }

      $okMime = in_array($mime, ['image/jpeg','image/png','image/webp'], true);
      if (!$okMime) {
        $toast = ['type'=>'error','msg'=>"Format non supporté (JPEG/PNG/WebP)."];
      } elseif ($size > 3*1024*1024) {
        $toast = ['type'=>'error','msg'=>"Fichier trop volumineux (max 3 Mo)."];
      } else {
        $ext  = $mime==='image/png'?'png':($mime==='image/webp'?'webp':'jpg');
        $name = 'u'.$userId.'_'.time().'_'.bin2hex(random_bytes(4)).'.'.$ext;
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file($tmp, $dest)) {
          $toast = ['type'=>'error','msg'=>"Erreur lors de l'upload."];
        } else {
          $newPath = 'uploads/profiles/'.$name;
        }
      }
    }

    if (!$toast) {
      if ($newPath) {
        // supprime ancienne photo si existante
        $old = null;
        $st = $conn->prepare("SELECT profile_picture FROM users WHERE id=?");
        $st->bind_param("i",$userId); $st->execute();
        $st->bind_result($old); $st->fetch(); $st->close();
        if ($old && is_file(__DIR__.'/../'.$old)) @unlink(__DIR__.'/../'.$old);

        $st = $conn->prepare("UPDATE users SET full_name=?, phone_number=?, color=?, profile_picture=? WHERE id=?");
        $st->bind_param("ssssi", $full_name, $phone, $color, $newPath, $userId);
      } else {
        $st = $conn->prepare("UPDATE users SET full_name=?, phone_number=?, color=? WHERE id=?");
        $st->bind_param("sssi", $full_name, $phone, $color, $userId);
      }
      $ok = $st->execute(); $st->close();
      $toast = ['type'=>$ok?'success':'error','msg'=>$ok?'Profil mis à jour.':"Erreur lors de la mise à jour."];
    }
  }
}

/* ---------- INFOS UTILISATEUR ---------- */
$u = ['email'=>'','full_name'=>'','phone_number'=>'','color'=>'#4f46e5','profile_picture'=>null];
$st = $conn->prepare("SELECT email, full_name, phone_number, color, profile_picture, first_name, last_name FROM users WHERE id=?");
$st->bind_param("i",$userId); $st->execute();
$st->bind_result($u['email'],$u['full_name'],$u['phone_number'],$u['color'],$u['profile_picture'], $u['first_name'],$u['last_name']);
$st->fetch(); $st->close();

/* Avatar (initiales) */
$initials = '';
if ($u['full_name']) {
  $parts = preg_split('/\s+/', trim($u['full_name']));
  $initials = strtoupper(substr($parts[0] ?? '',0,1).substr($parts[count($parts)-1] ?? '',0,1));
} else {
  $initials = strtoupper(substr($u['email'] ?? 'U',0,1));
}

/* ---------- APPARTEMENT & COMPTEURS ---------- */
/* ---------- APPARTEMENT & COMPTEURS (version champs FR) ---------- */
$profileApartment = null;
$waterMeters = [];

// 1) Récupère l'apartment_id lié à l'utilisateur
$apId = null;
if ($stmt = $conn->prepare("SELECT apartment_id FROM user_apartment WHERE user_id=? LIMIT 1")) {
  $stmt->bind_param("i", $userId);
  $stmt->execute();
  $stmt->bind_result($apId);
  $stmt->fetch();
  $stmt->close();
}

if ($apId !== null) {
  // 2) Détails appartement (utilise tes colonnes FR)
  //    ⚠️ `tantièmes` contient un accent : on le protège avec des backticks
  $sqlAp = "SELECT name,
                   participe_assurance,
                   participe_electricite,
                   participe_eau,
                   `tantiemes` AS tantiemes
            FROM apartments
            WHERE id = ?";
  if ($st = $conn->prepare($sqlAp)) {
    $st->bind_param("i", $apId);
    $st->execute();
    $res = $st->get_result();
    $ap  = $res ? $res->fetch_assoc() : null;
    $st->close();

    if ($ap) {
      // Normalise pour le front (noms de clés simples)
      $profileApartment = [
        'id'         => (int)$apId,
        'name'       => $ap['name'] ?? null,
        'assurance'  => isset($ap['participe_assurance'])   ? (int)$ap['participe_assurance']   : null,
        'electricite'=> isset($ap['participe_electricite']) ? (int)$ap['participe_electricite'] : null,
        'eau'        => isset($ap['participe_eau'])         ? (int)$ap['participe_eau']         : null,
        'tantiemes'  => isset($ap['tantiemes'])             ? (float)$ap['tantiemes']           : null,
      ];
    } else {
      // Fallback si aucune ligne trouvée
      $profileApartment = [ 'id'=>$apId, 'name'=>null, 'assurance'=>null, 'electricite'=>null, 'eau'=>null, 'tantiemes'=>null ];
    }
  } else {
    // Fallback si la table/colonnes ne sont pas présentes
    $profileApartment = [ 'id'=>$apId, 'name'=>null, 'assurance'=>null, 'electricite'=>null, 'eau'=>null, 'tantiemes'=>null ];
  }

  // 3) Compteurs d'eau liés
  $sqlMeters = "SELECT wm.id AS meter_id, wm.reference, wm.description
                FROM water_meters wm
                JOIN apartment_water_meter awm ON wm.id = awm.water_meter_id
                WHERE awm.apartment_id = ?";
  $waterMeters = [];
    if ($st = $conn->prepare($sqlMeters)) {
        $st->bind_param("i", $apId);
        $st->execute();
        $st->store_result();                                  // ✅ verrouille le jeu de résultats

        $st->bind_result($meter_id, $reference, $description);
        while ($st->fetch()) {
            $waterMeters[] = [
                'meter_id'    => $meter_id,
                'reference'   => $reference,
                'description' => $description
            ];
        }
        $st->free_result();
        $st->close();
    }

}

/* ---------- BOOT JSON (une seule construction, on N'ÉCRASE PAS) ---------- */
$boot = [
  'toast' => $toast,
  'user'  => [
    'email'           => $u['email'],
    'full_name'       => $u['full_name'],
    'phone'           => $u['phone_number'],
    'color'           => $u['color'],
    'profile_picture' => $u['profile_picture'],
    'initials'        => $initials
  ],
  'housing' => [
    'apartment' => $profileApartment,
    'meters'    => $waterMeters
  ]
];

include(__DIR__.'/../header.php');
?>

<div class="container py-4" id="profilePage">
  <h1 class="h3 mb-4">Mon profil</h1>

  <div class="row g-4">
    <!-- Col gauche : avatar + infos -->
    <div class="col-md-4">
      <div class="card p-3">
        <div class="text-center mb-3">
          <div class="avatar-wrap mx-auto" style="--accent: <?= htmlspecialchars($u['color'] ?? '#4f46e5') ?>;">
            <?php if (!empty($u['profile_picture'])): ?>
              <img id="avatarImg" src="<?= htmlspecialchars($u['profile_picture']) ?>" alt="Avatar" />
            <?php else: ?>
              <div id="avatarFallback" class="avatar-fallback"><?= htmlspecialchars($initials) ?></div>
            <?php endif; ?>
          </div>
          <div class="d-flex gap-2 justify-content-center mt-2">
            <button type="button" id="avatarEdit" class="btn btn-sm btn-outline-primary">
              <i class="fa fa-image me-1"></i>Changer
            </button>
            <button type="button" id="avatarRemove" class="btn btn-sm btn-outline-danger" <?= empty($u['profile_picture']) ? 'hidden' : '' ?>>
              <i class="fa fa-trash me-1"></i>Supprimer
            </button>
          </div>
        </div>

        <form id="profileForm" class="needs-validation" method="post" enctype="multipart/form-data" novalidate>
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
          <input type="file" name="profile_picture" id="profile_picture" accept="image/png,image/jpeg,image/webp" hidden>

          <div class="mb-3">
            <label class="form-label">Nom</label>
            <input type="text" class="form-control" name="first_name" value="<?= htmlspecialchars($u['first_name'] ?? '') ?>" required>
            <div class="invalid-feedback">Indiquez votre nom.</div>
          </div>

          <div class="mb-3">
            <label class="form-label">Prénom</label>
            <input type="text" class="form-control" name="last_name" value="<?= htmlspecialchars($u['last_name'] ?? '') ?>" required>
            <div class="invalid-feedback">Indiquez votre prénom.</div>
          </div>

          <div class="mb-3">
            <label class="form-label">Téléphone</label>
            <input type="tel" class="form-control" name="phone_number" value="<?= htmlspecialchars($u['phone_number'] ?? '') ?>">
          </div>

          <div class="mb-3">
            <label class="form-label">E-mail</label>
            <input type="text" class="form-control" name="email" value="<?= htmlspecialchars($u['email'] ?? '') ?>" required>
            <div class="invalid-feedback">Indiquez votre email.</div>
          </div>

          <div class="mb-3">
            <label class="form-label">Couleur</label>
            <div class="d-flex align-items-center gap-2">
              <input type="color" id="colorPicker" class="form-control form-control-color" name="color" value="<?= htmlspecialchars($u['color'] ?? '#4f46e5') ?>">
              <span id="colorLive" class="d-inline-block rounded" style="width:28px;height:28px;border:1px solid #ddd;"></span>
            </div>
          </div>

          <button type="submit" class="btn btn-primary w-100">Enregistrer</button>
        </form>
      </div>
    </div>

    <!-- Col droite : logement + compteurs + mot de passe -->
    <div class="col-md-8">
      <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center">
          <h2 class="h5 m-0">Appartement</h2>
        </div>
        <div id="apartmentBox" class="mt-2 small text-muted">
          <!-- rempli par JS -->
        </div>
      </div>

      <div class="card p-3 mb-3">
        <h2 class="h5">Compteurs d’eau</h2>
        <div id="metersList" class="mt-2">
          <!-- rempli par JS -->
        </div>
      </div>

      <div class="card p-3">
        <h2 class="h5">Changer le mot de passe</h2>
        <form id="pwdForm" class="mt-2">
          <div class="row g-3">
            <div class="col-md-4 pwd-field">
              <label class="form-label">Actuel</label>
              <div class="input-group">
                <input type="password" class="form-control" name="current" required>
                <button class="btn btn-outline-secondary pwd-toggle" type="button" aria-label="Afficher">
                  <i class="fa fa-eye"></i>
                </button>
              </div>
            </div>
            <div class="col-md-4 pwd-field">
              <label class="form-label">Nouveau</label>
              <div class="input-group">
                <input type="password" id="pwdNew" class="form-control" name="new" required>
                <button class="btn btn-outline-secondary pwd-toggle" type="button" aria-label="Afficher">
                  <i class="fa fa-eye"></i>
                </button>
              </div>
              </div>
            <div class="col-md-4 pwd-field">
              <label class="form-label">Confirmation</label>
              <div class="input-group">
                <input type="password" class="form-control" name="confirm" required>
                <button class="btn btn-outline-secondary pwd-toggle" type="button" aria-label="Afficher">
                  <i class="fa fa-eye"></i>
                </button>
              </div>
            </div>
          </div>

          <div class="text-end mt-3">
            <button id="pwdBtn" class="btn btn-outline-primary" type="submit">Mettre à jour</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Boot JSON + scripts spécifiques à cette page -->
<script id="profile-boot" type="application/json">
<?= json_encode($boot, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>
</script>
<script src="js/profile.js" defer></script>
<link href="css/profile.css" rel="stylesheet" />
<?php include(__DIR__.'/../footer.php'); ?>
<?php // footer.php ?>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer crossorigin="anonymous"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer crossorigin="anonymous"></script>
</body>
</html>
