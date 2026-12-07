<?php
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ✅ Auth hard gate
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

require_once __DIR__.'/../db.php';

// ✅ Current user + rights
$user_id = (int) $_SESSION['user_id'];
$stmt = $conn->prepare('SELECT id, username, `user_right` FROM users WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $user_id);
$stmt->execute();
$res = $stmt->get_result();
$current = $res->fetch_assoc();
$stmt->close();

if (!$current || $current['user_right'] !== 'admin') {
    http_response_code(403);
    echo 'Accès refusé.';
    exit();
}

// ✅ CSRF token for POSTs
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$CSRF = $_SESSION['csrf_token'];

// ---------- helpers ----------
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function table_exists(mysqli $conn, string $table): bool {
    $table = $conn->real_escape_string($table);
    $sql = "SHOW TABLES LIKE '$table'";
    if ($rs = $conn->query($sql)) { $ok = $rs->num_rows > 0; $rs->close(); return $ok; }
    return false;
}

function get_setting(mysqli $conn, string $key, $default = null) {
    if (!table_exists($conn, 'settings')) return $default;
    $sql = 'SELECT `value` FROM settings WHERE `key` = ? LIMIT 1';
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $key);
    $stmt->execute();
    $res = $stmt->get_result();
    $row = $res->fetch_assoc();
    $stmt->close();
    return $row ? $row['value'] : $default;
}

function check_tesseract_status(): string {
    $output = [];
    $ret = 1;
    @exec('tesseract --version 2>&1', $output, $ret);
    return $ret === 0 ? 'Actif' : 'Arrêté';
}

function parse_apartment_ids(string $raw, array $allowedIds): string {
    $ids = array_filter(array_map('intval', explode(',', $raw)));
    $ids = array_values(array_intersect($ids, $allowedIds));
    return implode(',', $ids);
}

// ---------- imputation rules (documents) ----------
$imputation_msg = null;
// apartments list (for rule selection)
$apartments = [];
$apt_ids = [];
if (table_exists($conn, 'apartments')) {
    $rs = $conn->query("SELECT id, name FROM apartments ORDER BY name");
    if ($rs) {
        $apartments = $rs->fetch_all(MYSQLI_ASSOC);
        $apt_ids = array_map('intval', array_column($apartments, 'id'));
        $rs->close();
    }
}

// ---------- users <-> apartments (association map) ----------
$user_apartment_map = [];
if (table_exists($conn, 'user_apartment')) {
    $rs = $conn->query("SELECT user_id, apartment_id FROM user_apartment");
    if ($rs) {
        while ($row = $rs->fetch_assoc()) {
            $user_apartment_map[(int)$row['user_id']][] = (int)$row['apartment_id'];
        }
        $rs->close();
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    if (in_array($action, ['add_imputation_rule', 'edit_imputation_rule', 'deactivate_imputation_rule'], true)) {
        $csrf_in = $_POST['csrf'] ?? '';
        if (!hash_equals($CSRF, $csrf_in)) {
            $imputation_msg = ['type' => 'danger', 'text' => 'CSRF invalide.'];
        } elseif (!table_exists($conn, 'document_imputation_rules')) {
            $imputation_msg = ['type' => 'danger', 'text' => 'Table document_imputation_rules introuvable.'];
        } else {
            try {
                if ($action === 'add_imputation_rule') {
                    $keyword = trim($_POST['keyword'] ?? '');
                    $apt_ids_raw = implode(',', array_map('intval', (array)($_POST['apartment_ids'] ?? [])));
                    $apt_ids_clean = parse_apartment_ids($apt_ids_raw, $apt_ids);
                    if ($keyword !== '') {
                        $stmt = $conn->prepare("INSERT INTO document_imputation_rules (keyword, apply_all_apartments, apartment_ids, is_active, created_at)
                                                VALUES (?, 0, ?, 1, NOW())
                                                ON DUPLICATE KEY UPDATE apply_all_apartments = 0, apartment_ids = VALUES(apartment_ids), is_active = 1, updated_at = NOW()");
                        $stmt->bind_param('ss', $keyword, $apt_ids_clean);
                        $stmt->execute();
                        $imputation_msg = ['type' => 'success', 'text' => 'Règle ajoutée.'];
                    } else {
                        $imputation_msg = ['type' => 'warning', 'text' => 'Mot-clé requis.'];
                    }
                } elseif ($action === 'edit_imputation_rule') {
                    $rule_id = (int)($_POST['rule_id'] ?? 0);
                    $keyword = trim($_POST['keyword'] ?? '');
                    $apt_ids_raw = implode(',', array_map('intval', (array)($_POST['apartment_ids'] ?? [])));
                    $apt_ids_clean = parse_apartment_ids($apt_ids_raw, $apt_ids);
                    $is_active = isset($_POST['is_active']) ? 1 : 0;
                    if ($rule_id > 0 && $keyword !== '') {
                        $stmt = $conn->prepare("UPDATE document_imputation_rules
                                                SET keyword = ?, apply_all_apartments = 0, apartment_ids = ?, is_active = ?, updated_at = NOW()
                                                WHERE id = ?");
                        $stmt->bind_param('ssii', $keyword, $apt_ids_clean, $is_active, $rule_id);
                        $stmt->execute();
                        $imputation_msg = ['type' => 'success', 'text' => 'Règle mise à jour.'];
                    } else {
                        $imputation_msg = ['type' => 'warning', 'text' => 'Données invalides.'];
                    }
                } elseif ($action === 'deactivate_imputation_rule') {
                    $rule_id = (int)($_POST['rule_id'] ?? 0);
                    if ($rule_id > 0) {
                        $stmt = $conn->prepare("UPDATE document_imputation_rules SET is_active = 0, updated_at = NOW() WHERE id = ?");
                        $stmt->bind_param('i', $rule_id);
                        $stmt->execute();
                        $imputation_msg = ['type' => 'success', 'text' => 'Règle désactivée.'];
                    } else {
                        $imputation_msg = ['type' => 'warning', 'text' => 'ID de règle invalide.'];
                    }
                }
            } catch (Throwable $e) {
                $imputation_msg = ['type' => 'danger', 'text' => 'Erreur: ' . $e->getMessage()];
            }
        }
    }
}

// ---------- dashboard data ----------
$kpi_users_total   = 0;
$kpi_emails_wait   = 0;
$kpi_cron_active   = 0;
$tesseract_status  = check_tesseract_status();
$solde_copro       = get_setting($conn, 'solde_copro', null);

if (table_exists($conn, 'users')) {
    $rs = $conn->query('SELECT COUNT(*) AS c FROM users');
    if ($rs) { $kpi_users_total = (int)($rs->fetch_assoc()['c'] ?? 0); $rs->close(); }
}
if (table_exists($conn, 'emails')) {
    $rs = $conn->query("SELECT COUNT(*) AS c FROM emails WHERE status = 'pending'");
    if ($rs) { $kpi_emails_wait = (int)($rs->fetch_assoc()['c'] ?? 0); $rs->close(); }
}
if (table_exists($conn, 'cron_jobs')) {
    $rs = $conn->query("SELECT COUNT(*) AS c FROM cron_jobs WHERE status = 'active'");
    if ($rs) { $kpi_cron_active = (int)($rs->fetch_assoc()['c'] ?? 0); $rs->close(); }
}

// ---------- fetch lists ----------
$users = [];
if (table_exists($conn, 'users')) {
    $rs = $conn->query('SELECT id, full_name, email, username, `user_right` FROM users ORDER BY id ASC');
    while ($row = $rs->fetch_assoc()) { $users[] = $row; }
    $rs->close();
}

$cron_jobs = [];
if (table_exists($conn, 'cron_jobs')) {
    $rs = $conn->query('SELECT id, description, last_run, status FROM cron_jobs ORDER BY id ASC');
    while ($row = $rs->fetch_assoc()) { $cron_jobs[] = $row; }
    $rs->close();
}

$emails = [];
if (table_exists($conn, 'emails')) {
    $rs = $conn->query('SELECT id, receivers, `object`, status FROM emails ORDER BY id DESC');
    while ($row = $rs->fetch_assoc()) { $emails[] = $row; }
    $rs->close();
}

$imputation_rules = [];
if (table_exists($conn, 'document_imputation_rules')) {
    $rs = $conn->query("SELECT * FROM document_imputation_rules ORDER BY is_active DESC, keyword ASC");
    if ($rs) { $imputation_rules = $rs->fetch_all(MYSQLI_ASSOC); $rs->close(); }
}

// DO NOT close $conn; downstream endpoints may reuse connection
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Administration</title>
  <meta name="csrf-token" content="<?= e($CSRF) ?>">

  <!-- Bootstrap 5 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" />
  <!-- DataTables -->
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css" />
  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" />
  <!-- SweetAlert2 -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <!-- Flatpickr -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" />
  <link rel="stylesheet" href="css/flatpickr-theme.css" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/filepond/dist/filepond.min.css" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/choices.js/public/assets/styles/choices.min.css" />

  <!-- App CSS -->
  <link rel="stylesheet" href="css/admin.css?v=1" />
</head>
<body>
  <div id="adminApp" class="d-flex">
    <!-- Sidebar -->
    <aside class="sidebar p-3 border-end">
      <div class="brand d-flex align-items-center mb-3">
        <div class="brand-dot me-2"></div>
        <strong>Admin</strong>
      </div>
      <nav class="nav flex-column gap-1">
        <a class="nav-link active" href="#dash"><i class="fa-solid fa-gauge-high me-2"></i>Tableau de bord</a>
        <a class="nav-link" href="#users"><i class="fa-solid fa-users me-2"></i>Utilisateurs</a>
        <a class="nav-link" href="#userApartments"><i class="fa-solid fa-building-user me-2"></i>Appartements</a>
        <a class="nav-link" href="#meters"><i class="fa-solid fa-gauge me-2"></i>Compteurs</a>
        <a class="nav-link" href="#emails"><i class="fa-solid fa-envelope me-2"></i>E-mails</a>
        <a class="nav-link" href="#cron"><i class="fa-solid fa-clock-rotate-left me-2"></i>Tâches cron</a>
        <a class="nav-link" href="#tools"><i class="fa-solid fa-screwdriver-wrench me-2"></i>Outils</a>
        <a class="nav-link" href="#comms"><i class="fa-solid fa-bullhorn me-2"></i>Comms & AG</a>
        <a class="nav-link" href="#funds"><i class="fa-solid fa-file-invoice-dollar me-2"></i>Appels de fonds</a>
      </nav>
    </aside>

    <!-- Main content -->
    <main class="content flex-grow-1">
      <!-- Topbar -->
        <?php include(__DIR__.'/../header.php') ?>

      <!-- Dashboard -->
      <section id="dash" class="page-section">
        <div class="row g-3">
          <div class="col-12 col-md-6 col-lg-3">
            <div class="kpi-card">
              <div class="kpi-icon"><i class="fa-solid fa-users"></i></div>
              <div class="kpi-body">
                <div class="kpi-title">Utilisateurs</div>
                <div class="kpi-value"><?= e($kpi_users_total) ?></div>
              </div>
            </div>
          </div>
          <div class="col-12 col-md-6 col-lg-3">
            <div class="kpi-card">
              <div class="kpi-icon"><i class="fa-solid fa-inbox"></i></div>
              <div class="kpi-body">
                <div class="kpi-title">E-mails en attente</div>
                <div class="kpi-value"><?= e($kpi_emails_wait) ?></div>
              </div>
            </div>
          </div>
          <div class="col-12 col-md-6 col-lg-3">
            <div class="kpi-card">
              <div class="kpi-icon"><i class="fa-solid fa-clock"></i></div>
              <div class="kpi-body">
                <div class="kpi-title">Cron actifs</div>
                <div class="kpi-value"><?= e($kpi_cron_active) ?></div>
              </div>
            </div>
          </div>
          <div class="col-12 col-md-6 col-lg-3">
            <div class="kpi-card">
              <div class="kpi-icon"><i class="fa-solid fa-robot"></i></div>
              <div class="kpi-body">
                <div class="kpi-title">Tesseract</div>
                <div class="kpi-value text-<?= $tesseract_status==='Actif'?'success':'danger' ?>"><?= e($tesseract_status) ?></div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Users -->
      <section id="users" class="page-section">
        <div class="card shadow-sm">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0"><i class="fa-solid fa-users me-2"></i>Gestion des utilisateurs</h5>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal"><i class="fa-solid fa-user-plus me-2"></i>Ajouter</button>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table id="usersTable" class="table table-hover align-middle" style="width:100%">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Nom</th>
                    <th>Email</th>
                    <th>Nom d'utilisateur</th>
                    <th>Droits</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($users as $u): ?>
                    <tr data-id="<?= (int)$u['id'] ?>">
                      <td><?= (int)$u['id'] ?></td>
                      <td contenteditable="true" data-col="full_name"><?= e($u['full_name']) ?></td>
                      <td contenteditable="true" data-col="email"><?= e($u['email']) ?></td>
                      <td contenteditable="true" data-col="username"><?= e($u['username']) ?></td>
                      <td>
                        <select class="form-select form-select-sm role-select" data-col="right">
                          <?php $r = $u['user_right']; ?>
                          <option value="admin"   <?= $r==='admin'?'selected':'' ?>>Admin</option>
                          <option value="user"    <?= $r==='user'?'selected':'' ?>>Utilisateur</option>
                          <option value="viewer"  <?= $r==='viewer'?'selected':'' ?>>Visiteur</option>
                        </select>
                      </td>
                      <td class="text-end">
                        <div class="btn-group">
                          <button class="btn btn-outline-success btn-sm btn-save"><i class="fa-solid fa-floppy-disk"></i></button>
                          <button class="btn btn-outline-warning btn-sm btn-reset" title="Réinitialiser le MDP"><i class="fa-solid fa-envelope"></i></button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Users <-> Apartments -->
      <section id="userApartments" class="page-section">
        <div class="card shadow-sm">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0"><i class="fa-solid fa-building-user me-2"></i>Appartements des utilisateurs</h5>
          </div>
          <div class="card-body">
            <p class="text-muted">Associez chaque utilisateur aux appartements dont il a la charge. Ces associations déterminent l’accès aux documents, compteurs, etc.</p>
            <div class="table-responsive">
              <table id="userApartmentsTable" class="table table-hover align-middle">
                <thead>
                  <tr>
                    <th>Utilisateur</th>
                    <th>Appartements</th>
                    <th style="width:90px;" class="text-end">Statut</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($users as $u): ?>
                    <?php $uid = (int)$u['id']; $currentApts = $user_apartment_map[$uid] ?? []; ?>
                    <tr data-user-id="<?= $uid ?>">
                      <td>
                        <div class="fw-semibold"><?= e($u['username']) ?></div>
                        <div class="text-muted small"><?= e($u['email']) ?></div>
                      </td>
                      <td>
                        <select class="form-select user-apt-select" multiple>
                          <?php foreach ($apartments as $apt): ?>
                            <option value="<?= (int)$apt['id'] ?>" <?= in_array((int)$apt['id'], $currentApts, true) ? 'selected' : '' ?>>
                              <?= e($apt['name']) ?>
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                      <td class="text-end">
                        <span class="user-apt-status text-muted small">—</span>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <p class="text-muted small mt-2 mb-0">Les modifications sont enregistrées automatiquement.</p>
            </div>
          </div>
        </div>
      </section>

      <!-- Meters -->
      <section id="meters" class="page-section">
        <div class="card shadow-sm">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0"><i class="fa-solid fa-gauge me-2"></i>Compteurs d'eau</h5>
            <div class="d-flex gap-2">
              <button class="btn btn-outline-teal" id="btnWaterDeclare"><i class="fa-solid fa-check me-2"></i>Déclarer relevé semestre</button>
              <button class="btn btn-outline-secondary" id="btnMetersViewCards"><i class="fa-regular fa-images me-2"></i>Vue cartes</button>
              <button class="btn btn-primary" id="btnMeterNew"><i class="fa-solid fa-plus me-2"></i>Ajouter un compteur</button>
            </div>
          </div>
          <div class="card-body">
            <div id="metersCards" class="meters-grid d-none"><!-- rempli par JS --></div>
            <div class="table-responsive" id="metersTableWrap">
              <table id="metersTable" class="table table-hover align-middle" style="width:100%">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Référence</th>
                    <th>Description</th>
                    <th>Date du dernier relevé</th>
                    <th>Appartements liés</th>
                    <th>Photo</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody><!-- JS --></tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Modal: créer/éditer compteur -->
      <div class="modal fade" id="meterModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
          <div class="modal-content">
            <form id="meterForm" class="vstack gap-3" enctype="multipart/form-data">
              <div class="modal-header">
                <h5 class="modal-title">Nouveau compteur</h5>
                <button class="btn-close" type="button" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">
                <input type="hidden" name="csrf" value="<?= e($CSRF) ?>">
                <input type="hidden" name="id" id="meterId">
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label">Référence</label>
                    <input class="form-control" name="reference" id="meterRef" required>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">Description</label>
                    <input class="form-control" name="description" id="meterDesc">
                  </div>
                  <div class="col-12">
                    <label class="form-label">Photo du compteur</label>
                    <input type="file" id="meterPhoto" name="file" accept="image/*">
                    <input type="hidden" name="photo_url" id="meterPhotoUrl">
                    <div class="d-flex align-items-center gap-2 mt-2">
                      <button class="btn btn-outline-danger btn-sm" type="button" id="btnPhotoRemove">
                        <i class="fa-regular fa-trash-can me-1"></i>Supprimer la photo
                      </button>
                      <a id="meterPhotoPreview" href="#" class="small text-decoration-none d-none js-photo-view" data-photo-url="">
                        <i class="fa-regular fa-image me-1"></i>Voir l’image actuelle
                      </a>
                    </div>
                    <div class="form-text">JPG/PNG, 5 Mo max.</div>
                  </div>
                  <div class="col-12">
                    <label class="form-label">Appartements associés</label>
                    <select id="meterApartments" name="apartments[]" multiple size="6" class="form-select"></select>
                    <div class="form-text">Tapez pour filtrer, sélection multiple possible.</div>
                  </div>
                </div>
              </div>
              <div class="modal-footer">
                <button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Annuler</button>
                <button class="btn btn-primary" type="submit">Enregistrer</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <!-- Modal: aperçu photo compteur -->
      <div class="modal fade photo-lightbox" id="photoLightbox" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
          <div class="modal-content">
            <button type="button" class="photo-lightbox-close" data-bs-dismiss="modal" aria-label="Fermer">
              <i class="fa-solid fa-xmark"></i>
            </button>
            <div class="photo-lightbox-body">
              <div class="photo-lightbox-spinner" id="photoLightboxSpinner">
                <div class="spinner-border" role="status"><span class="visually-hidden">Chargement…</span></div>
              </div>
              <img id="photoLightboxImg" class="photo-lightbox-img" alt="Photo du compteur">
            </div>
            <div class="photo-lightbox-footer">
              <span class="photo-lightbox-title" id="photoLightboxTitle"><i class="fa-regular fa-image me-2"></i></span>
              <a href="#" id="photoLightboxDownload" class="btn btn-sm btn-light" download target="_blank" rel="noopener">
                <i class="fa-solid fa-download me-1"></i>Télécharger
              </a>
            </div>
          </div>
        </div>
      </div>


      <!-- Emails -->
      <section id="emails" class="page-section">
        <div class="card shadow-sm">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0"><i class="fa-solid fa-envelope me-2"></i>Gestion des e-mails</h5>
            <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#emailModal"><i class="fa-solid fa-paper-plane me-2"></i>Envoyer un e-mail</button>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table id="emailTable" class="table table-hover align-middle" style="width:100%">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Destinataire(s)</th>
                    <th>Objet</th>
                    <th>Statut</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($emails as $m): ?>
                    <?php
                      $status_label = $m['status'] === 'sent' ? 'Envoyé' : ($m['status'] === 'pending' ? 'En attente' : 'Échec');
                      $badge_class  = $m['status'] === 'sent' ? 'success' : ($m['status'] === 'pending' ? 'warning' : 'danger');
                    ?>
                    <tr data-id="<?= (int)$m['id'] ?>">
                      <td><?= (int)$m['id'] ?></td>
                      <td class="text-truncate" style="max-width:360px;" title="<?= e($m['receivers']) ?>"><?= e($m['receivers']) ?></td>
                      <td class="text-truncate" style="max-width:260px;" title="<?= e($m['object']) ?>"><?= e($m['object']) ?></td>
                      <td><span class="badge bg-<?= $badge_class ?>"><?= e($status_label) ?></span></td>
                      <td class="text-end">
                        <div class="btn-group">
                          <button class="btn btn-outline-success btn-sm btn-email-status" data-status="sent"    title="Marquer envoyé"><i class="fa-solid fa-check"></i></button>
                          <button class="btn btn-outline-warning btn-sm btn-email-status" data-status="pending" title="Marquer en attente"><i class="fa-solid fa-hourglass-half"></i></button>
                          <button class="btn btn-outline-danger btn-sm btn-email-status" data-status="failed"  title="Marquer échec"><i class="fa-solid fa-xmark"></i></button>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Cron -->
      <section id="cron" class="page-section">
        <div class="card shadow-sm">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0"><i class="fa-solid fa-clock-rotate-left me-2"></i>Gestion des tâches Cron</h5>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table id="cronTable" class="table table-hover align-middle" style="width:100%">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Description</th>
                    <th>Dernière exécution</th>
                    <th>Statut</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($cron_jobs as $job): ?>
                  <?php $label = $job['status']==='active' ? 'Actif' : 'En pause'; ?>
                  <tr data-id="<?= (int)$job['id'] ?>">
                    <td><?= (int)$job['id'] ?></td>
                    <td><?= e($job['description']) ?></td>
                    <td><?= e($job['last_run']) ?></td>
                    <td><span class="badge bg-<?= $job['status']==='active'?'success':'secondary' ?>"><?= e($label) ?></span></td>
                    <td class="text-end">
                      <div class="btn-group">
                        <a href="pause_cron.php?id=<?= (int)$job['id'] ?>&csrf=<?= e($CSRF) ?>" class="btn btn-outline-warning btn-sm" title="Pause"><i class="fa-solid fa-pause"></i></a>
                        <a href="resume_cron.php?id=<?= (int)$job['id'] ?>&csrf=<?= e($CSRF) ?>" class="btn btn-outline-success btn-sm" title="Relancer"><i class="fa-solid fa-play"></i></a>
                        <a href="force_cron.php?id=<?= (int)$job['id'] ?>&csrf=<?= e($CSRF) ?>" class="btn btn-outline-danger btn-sm" title="Forcer"><i class="fa-solid fa-bolt"></i></a>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Funds -->
      <section id="funds" class="page-section">
        <div class="card shadow-sm">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h5 class="mb-0">
              <i class="fa-solid fa-file-invoice-dollar me-2"></i>Appels de fonds
            </h5>
            <div class="d-flex gap-2">
              <a class="btn btn-outline-secondary" href="funds_home.php">
                <i class="fa-solid fa-up-right-from-square me-2"></i>Ouvrir en page
              </a>
              <button class="btn btn-primary" id="btnFundsNew">
                <i class="fa-solid fa-plus me-2"></i>Créer un appel
              </button>
            </div>
          </div>
          <div class="card-body">
            <p class="text-muted mb-3">
              Historique des périodes (S1/S2). Cliquez pour rouvrir ou reprendre un brouillon.
            </p>
            <div class="table-responsive">
              <table id="fundsPeriodsTable" class="table table-hover align-middle mb-0">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>Libellé</th>
                    <th>Période</th>
                    <th>Échéance</th>
                    <th>Statut</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <!-- rempli par JS -->
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Offcanvas: module Appels de fonds (iframe) -->
      <div class="offcanvas offcanvas-end" tabindex="-1" id="ocFunds" aria-labelledby="ocFundsLabel" style="--oc-w: min(1100px, 92vw); width: var(--oc-w);">
        <div class="offcanvas-header">
          <h5 class="mb-0" id="ocFundsLabel"><i class="fa-solid fa-file-invoice-dollar me-2"></i>Appels de fonds</h5>
          <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fermer"></button>
        </div>
        <div class="offcanvas-body p-0" style="height: calc(100dvh - 56px);">
          <iframe id="fundsFrame" src="about:blank" style="border:0; width:100%; height:100%;"></iframe>
        </div>
      </div>


      <!-- Tools -->
      <section id="tools" class="page-section">
        <div class="row g-3">
          <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
              <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0"><i class="fa-solid fa-robot me-2"></i>État de Tesseract</h5>
                <span class="badge rounded-pill bg-<?= $tesseract_status==='Actif'?'success':'danger' ?>" id="badgeTesseract"><?= e($tesseract_status) ?></span>
              </div>
              <div class="card-body d-flex flex-column gap-3">
                <p class="text-muted mb-0">Vérifie si <code>tesseract</code> est accessible via la CLI du serveur.</p>
                <div>
                  <?php if ($tesseract_status === 'Arrêté'): ?>
                    <a href="start_tesseract.php?csrf=<?= e($CSRF) ?>" class="btn btn-success" id="btnTesseract"><i class="fa-solid fa-play me-2"></i>Lancer Tesseract</a>
                  <?php else: ?>
                    <a href="start_tesseract.php?csrf=<?= e($CSRF) ?>" class="btn btn-warning" id="btnTesseract"><i class="fa-solid fa-rotate me-2"></i>Redémarrer Tesseract</a>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>

          <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
              <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0"><i class="fa-solid fa-scale-balanced me-2"></i>Solde de la copropriété</h5>
                <span class="badge rounded-pill bg-light text-dark" id="badgeSolde"><?= $solde_copro !== null ? e(number_format((float)$solde_copro, 2, ',', ' ')).' €' : '—' ?></span>
              </div>
              <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted mb-2">Mise à jour manuelle et déclarative (pas de popup au chargement).</p>
                <button class="btn btn-outline-teal" id="btnUpdateSolde"><i class="fa-solid fa-pen-to-square me-2"></i>Mettre à jour le solde</button>
              </div>
            </div>
          </div>
        </div>

        <div class="row g-3 mt-1">
          <div class="col-12">
            <div class="card shadow-sm">
              <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0"><i class="fa-solid fa-file-invoice me-2"></i>Règles d’imputation (documents)</h5>
              </div>
              <div class="card-body">
                <p class="text-muted">Si le mot-clé est détecté dans l’émetteur OCR, l’imputation est cochée automatiquement (et tous les appartements si activé).</p>

                <?php if ($imputation_msg): ?>
                  <div class="alert alert-<?= e($imputation_msg['type']) ?>"><?= e($imputation_msg['text']) ?></div>
                <?php endif; ?>

                <form method="POST" class="row g-2 align-items-end mb-3">
                  <input type="hidden" name="csrf" value="<?= e($CSRF) ?>">
                  <input type="hidden" name="action" value="add_imputation_rule">
                  <div class="col-12 col-md-5">
                    <label class="form-label">Mot-clé à détecter</label>
                    <input type="text" class="form-control" name="keyword" placeholder="ex: Franciliane" required>
                  </div>
                  <div class="col-12 col-md-5">
                    <label class="form-label">Appartements à imputer</label>
                    <select name="apartment_ids[]" class="form-select" multiple size="5">
                      <?php foreach ($apartments as $apt): ?>
                        <option value="<?= (int)$apt['id'] ?>"><?= e($apt['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <div class="form-text">Ctrl/Cmd pour multisélection.</div>
                  </div>
                  <div class="col-12 col-md-2 text-end">
                    <button class="btn btn-primary" type="submit">Ajouter la règle</button>
                  </div>
                </form>

                <?php if (empty($imputation_rules)): ?>
                  <p class="text-muted mb-0">Aucune règle enregistrée.</p>
                <?php else: ?>
                  <div class="table-responsive">
                    <table class="table table-striped align-middle">
                      <thead>
                        <tr>
                          <th>ID</th>
                          <th>Mot-clé</th>
                          <th>Appartements</th>
                          <th>Statut</th>
                          <th class="text-end">Actions</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($imputation_rules as $rule): ?>
                          <?php
                            $apt_names = [];
                            if (!empty($rule['apartment_ids'])) {
                              $ids = array_filter(array_map('intval', explode(',', (string)$rule['apartment_ids'])));
                              foreach ($apartments as $apt) {
                                if (in_array((int)$apt['id'], $ids, true)) $apt_names[] = $apt['name'];
                              }
                            }
                            $apt_label = $apt_names ? implode(', ', $apt_names) : '—';
                          ?>
                          <tr>
                            <td><?= (int)$rule['id'] ?></td>
                            <td><?= e($rule['keyword']) ?></td>
                            <td><?= e($apt_label) ?></td>
                            <td><?= !empty($rule['is_active']) ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Désactivée</span>' ?></td>
                            <td class="text-end">
                              <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#editRuleModal<?= (int)$rule['id'] ?>">Modifier</button>
                              <?php if (!empty($rule['is_active'])): ?>
                                <form method="POST" style="display:inline;">
                                  <input type="hidden" name="csrf" value="<?= e($CSRF) ?>">
                                  <input type="hidden" name="action" value="deactivate_imputation_rule">
                                  <input type="hidden" name="rule_id" value="<?= (int)$rule['id'] ?>">
                                  <button type="submit" class="btn btn-danger btn-sm">Désactiver</button>
                                </form>
                              <?php endif; ?>
                            </td>
                          </tr>

                          <div class="modal fade" id="editRuleModal<?= (int)$rule['id'] ?>" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog">
                              <div class="modal-content">
                                <div class="modal-header">
                                  <h5 class="modal-title">Modifier la règle</h5>
                                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                  <form method="POST">
                                    <input type="hidden" name="csrf" value="<?= e($CSRF) ?>">
                                    <input type="hidden" name="action" value="edit_imputation_rule">
                                    <input type="hidden" name="rule_id" value="<?= (int)$rule['id'] ?>">
                                    <div class="mb-3">
                                      <label class="form-label">Mot-clé</label>
                                      <input type="text" class="form-control" name="keyword" value="<?= e($rule['keyword']) ?>" required>
                                    </div>
                                    <div class="mb-3">
                                      <label class="form-label">Appartements à imputer</label>
                                      <select name="apartment_ids[]" class="form-select" multiple size="5">
                                        <?php
                                          $ids = array_filter(array_map('intval', explode(',', (string)$rule['apartment_ids'] ?? '')));
                                        ?>
                                        <?php foreach ($apartments as $apt): ?>
                                          <option value="<?= (int)$apt['id'] ?>" <?= in_array((int)$apt['id'], $ids, true) ? 'selected' : '' ?>>
                                            <?= e($apt['name']) ?>
                                          </option>
                                        <?php endforeach; ?>
                                      </select>
                                      <div class="form-text">Ctrl/Cmd pour multisélection.</div>
                                    </div>
                                    <div class="form-check mb-3">
                                      <input class="form-check-input" type="checkbox" id="is_active_<?= (int)$rule['id'] ?>" name="is_active" <?= !empty($rule['is_active']) ? 'checked' : '' ?>>
                                      <label class="form-check-label" for="is_active_<?= (int)$rule['id'] ?>">Règle active</label>
                                    </div>
                                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                                  </form>
                                </div>
                              </div>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Comms & AG -->
      <section id="comms" class="page-section">
        <div class="row g-3">
          <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
              <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0"><i class="fa-solid fa-message me-2"></i>Message aux utilisateurs</h5>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#messageModal"><i class="fa-solid fa-plus me-2"></i>Nouveau message</button>
              </div>
              <div class="card-body">
                <p class="text-muted mb-0">Créez un message et sélectionnez les destinataires.</p>
              </div>
            </div>
          </div>
          <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
              <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0"><i class="fa-solid fa-calendar-plus me-2"></i>Ajouter un créneau pour l'AG</h5>
              </div>
              <div class="card-body">
                <form id="addSlotForm" class="row g-2 align-items-center">
                  <div class="col">
                    <input type="text" class="form-control" id="agSlot" placeholder="Sélectionner une date & heure (FR)" />
                  </div>
                  <div class="col-auto">
                    <button class="btn btn-outline-primary" type="submit"><i class="fa-solid fa-plus me-2"></i>Ajouter</button>
                  </div>
                </form>
                <hr />
                <ul class="list-group list-group-flush small" id="slotList"></ul>
              </div>
            </div>
          </div>
        </div>
        <div class="row g-3">
          <div class="col-12 col-lg-6">
            <div class="card shadow-sm h-100">
              <div class="card-header d-flex align-items-center justify-content-between">
                <h5 class="mb-0"><i class="fa-solid fa-message me-2"></i>Appels de fonds</h5>
              </div>
              <div class="card-body">
                <p class="text-muted mb-0">Voir les anciens appels de fonds ou créer en un nouevau</p>
              </div>
            </div>
          </div>
        </div>
      </section>

      <footer class="footer small text-muted">© <?= date('Y') ?> — Administration</footer>
    </main>
  </div>

  <!-- Modals -->
  <!-- Add user -->
  <div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Ajouter un utilisateur</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="formAddUser" action="create_user.php" method="POST" class="vstack gap-3">
            <input type="hidden" name="csrf" value="<?= e($CSRF) ?>" />
            <div>
              <label class="form-label">Nom d'utilisateur</label>
              <input class="form-control" name="username" required />
            </div>
            <div>
              <label class="form-label">Email</label>
              <input type="email" class="form-control" name="email" required />
            </div>
            <div>
              <label class="form-label">Droit</label>
              <select class="form-select" name="right">
                <option value="admin">Admin</option>
                <option value="user" selected>Utilisateur</option>
                <option value="viewer">Visiteur</option>
              </select>
            </div>
            <button class="btn btn-primary" type="submit">Créer</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- Compose email -->
  <div class="modal fade" id="emailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Envoyer un e-mail</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="emailForm" action="add_email.php" method="POST" class="vstack gap-3">
            <input type="hidden" name="csrf" value="<?= e($CSRF) ?>" />
            <div>
              <label class="form-label">Destinataires</label>
              <select id="receivers" name="receivers[]" class="form-select" multiple size="6" required>
                <?php if (!empty($users)):
                  foreach ($users as $u): ?>
                    <option value="<?= e($u['email']) ?>"><?= e($u['username']) ?> — <?= e($u['email']) ?></option>
                <?php endforeach; else: ?>
                    <option disabled>Aucun utilisateur</option>
                <?php endif; ?>
              </select>
              <div class="form-text">Maintenez Ctrl/Cmd pour multisélection.</div>
            </div>
            <div>
              <label class="form-label">Objet</label>
              <input class="form-control" name="object" required />
            </div>
            <div>
              <label class="form-label">Message</label>
              <textarea class="form-control" name="body" rows="6" required></textarea>
            </div>
          </form>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" type="submit" form="emailForm">Envoyer</button>
        </div>
      </div>
    </div>
  </div>

  <!-- New message -->
  <div class="modal fade" id="messageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Nouveau message</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="addMessageForm" method="POST" action="send_message.php" class="vstack gap-3">
            <input type="hidden" name="csrf" value="<?= e($CSRF) ?>" />
            <div>
              <label class="form-label">Titre</label>
              <input class="form-control" name="title" required />
            </div>
            <div>
              <label class="form-label">Contenu</label>
              <textarea class="form-control" name="content" rows="5" required></textarea>
            </div>
            <div>
              <label class="form-label">Destinataires</label>
              <select id="selectUsers" name="users[]" class="form-select" multiple size="6" required>
                <?php foreach ($users as $u): ?>
                  <option value="<?= (int)$u['id'] ?>"><?= e($u['username']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </form>
        </div>
        <div class="modal-footer">
          <button class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" type="submit" form="addMessageForm">Envoyer</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Vendors -->
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>

  <!-- Boot data for JS -->
  <script>
    window.ADMIN_BOOT = {
      csrf: '<?= e($CSRF) ?>',
      tesseractStatus: '<?= e($tesseract_status) ?>',
      solde: <?= $solde_copro !== null ? json_encode((float)$solde_copro) : 'null' ?>
    };
  </script>
  <script src="https://cdn.jsdelivr.net/npm/filepond/dist/filepond.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/filepond-plugin-file-validate-type/dist/filepond-plugin-file-validate-type.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/filepond-plugin-file-validate-size/dist/filepond-plugin-file-validate-size.min.js"></script>

  <script src="https://cdn.jsdelivr.net/npm/choices.js/public/assets/scripts/choices.min.js"></script>

  <script src="js/admin.js?v=1"></script>
</body>
</html>
