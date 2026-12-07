<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header("Location: login.php"); exit(); }
require_once __DIR__.'/../db.php';
require_once __DIR__.'/../lib/ocr_helpers.php';

$userId  = (int)($_SESSION['user_id'] ?? 0);
$isAdmin = (($_SESSION['user_right'] ?? '') === 'admin');

require_once __DIR__.'/../lib/facture_categories.php';

/* -------- DATA SOURCES -------- */
$types = $conn->query("SELECT id,type_name FROM document_types WHERE is_active=1 ORDER BY type_name")->fetch_all(MYSQLI_ASSOC);

$aptsQ = "
 SELECT a.id,a.name, GROUP_CONCAT(u.username SEPARATOR ', ') AS residents
 FROM apartments a
 LEFT JOIN user_apartment ua ON a.id=ua.apartment_id
 LEFT JOIN users u ON u.id=ua.user_id
 GROUP BY a.id,a.name ORDER BY a.name";
$apartments = $conn->query($aptsQ)->fetch_all(MYSQLI_ASSOC);

$userApartments = [];
$userApartmentIds = [];
$stmtUserApt = $conn->prepare("SELECT a.id, a.name FROM apartments a JOIN user_apartment ua ON a.id = ua.apartment_id WHERE ua.user_id = ? ORDER BY a.name");
if ($stmtUserApt) {
    $stmtUserApt->bind_param('i', $userId);
    $stmtUserApt->execute();
    $userApartments = $stmtUserApt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtUserApt->close();
    $userApartmentIds = array_map('intval', array_column($userApartments, 'id'));
} else {
    $userApartments = [];
    $userApartmentIds = [];
}
$availableApartmentIds = array_map('intval', array_column($apartments, 'id'));

$imputationRules = [];
$rulesQuery = $conn->prepare("SELECT id, keyword, apply_all_apartments, apartment_ids FROM document_imputation_rules WHERE is_active = 1 ORDER BY id");
if ($rulesQuery) {
    $rulesQuery->execute();
    $imputationRules = $rulesQuery->get_result()->fetch_all(MYSQLI_ASSOC);
    $rulesQuery->close();
}

function redirect_with_flash(string $type, string $title, string $text, string $location = 'documents.php'): void {
    $_SESSION['flash'] = [
        'type' => $type,
        'title' => $title,
        'text'  => $text
    ];
    header('Location: ' . $location);
    exit;
}

function normalize_type_name(string $name): string {
    $clean = trim($name);
    $clean = preg_replace('/\s+/', ' ', $clean);
    if ($clean !== '' && function_exists('mb_substr')) {
        $clean = mb_substr($clean, 0, 255);
    } elseif ($clean !== '') {
        $clean = substr($clean, 0, 255);
    }
    return $clean ?? '';
}

function get_or_create_document_type(mysqli $conn, string $name): int {
    $clean = normalize_type_name($name);
    if ($clean === '') {
        return 0;
    }
    $stmt = $conn->prepare("SELECT id, type_name, is_active FROM document_types WHERE LOWER(type_name) = LOWER(?) LIMIT 1");
    $stmt->bind_param('s', $clean);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $id = (int)$row['id'];
        $needsUpdate = ((int)($row['is_active'] ?? 0) === 0) || ($row['type_name'] !== $clean);
        if ($needsUpdate) {
            $up = $conn->prepare("UPDATE document_types SET type_name = ?, is_active = 1 WHERE id = ?");
            $up->bind_param('si', $clean, $id);
            $up->execute();
            $up->close();
        }
        return $id;
    }

    $ins = $conn->prepare("INSERT INTO document_types (type_name, is_active, created_at) VALUES (?, 1, NOW())");
    $ins->bind_param('s', $clean);
    $ins->execute();
    $newId = (int)$ins->insert_id;
    $ins->close();
    return $newId;
}


/* -------- UPLOAD -------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!isset($_FILES['document']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
    redirect_with_flash('error', 'Erreur', 'Aucun fichier ou upload en erreur.');
  }
  $original = $_FILES['document']['name'];
  $ext      = strtolower(pathinfo($original, PATHINFO_EXTENSION) ?? '');
  $server   = 'documents/'.uniqid('doc_', true).'.'.$ext;
  $tmpPath  = $_FILES['document']['tmp_name'];
  $sha256   = hash_file('sha256', $tmpPath);
  if (!$sha256) {
    redirect_with_flash('error', 'Erreur', "Impossible de calculer l'empreinte du fichier.");
  }

  $dupStmt = $conn->prepare("SELECT id, original_file_name, deposit_date FROM documents WHERE sha256 = ? AND is_deleted = 0 LIMIT 1");
  if ($dupStmt) {
    $dupStmt->bind_param('s', $sha256);
    $dupStmt->execute();
    $dup = $dupStmt->get_result()->fetch_assoc();
    $dupStmt->close();
    if ($dup) {
      $dupDate = date('d/m/Y H:i', strtotime($dup['deposit_date']));
      $dupName = $dup['original_file_name'] ?: 'Document existant';
      redirect_with_flash('warning', 'Déjà déposé', "Le fichier existe déjà ({$dupName}, {$dupDate}).");
    }
  }

  $docTypeRaw = $_POST['document_type'] ?? '';
  if ($docTypeRaw === '__new__') {
    $newTypeName = trim($_POST['new_type_name'] ?? '');
    if ($newTypeName === '') {
      redirect_with_flash('error', 'Erreur', 'Saisissez un nom pour le nouveau type.');
    }
    $docType = get_or_create_document_type($conn, $newTypeName);
    if ($docType <= 0) {
      redirect_with_flash('error', 'Erreur', "Impossible d'ajouter ce type.");
    }
  } else {
    if (empty($docTypeRaw)) {
      redirect_with_flash('error', 'Erreur', 'Sélectionnez un type.');
    }
    $docType = (int)$docTypeRaw;
    $checkType = $conn->prepare("SELECT id FROM document_types WHERE id = ? AND is_active = 1 LIMIT 1");
    $checkType->bind_param('i', $docType);
    $checkType->execute();
    $exists = $checkType->get_result()->fetch_assoc();
    $checkType->close();
    if (!$exists) {
      redirect_with_flash('error', 'Erreur', 'Type invalide.');
    }
  }

  $typeNameStmt = $conn->prepare("SELECT type_name FROM document_types WHERE id = ? LIMIT 1");
  $typeNameStmt->bind_param('i', $docType);
  $typeNameStmt->execute();
  $typeNameRow = $typeNameStmt->get_result()->fetch_assoc();
  $typeNameStmt->close();
  $isFactureType = $typeNameRow && mb_strtolower(trim($typeNameRow['type_name'] ?? '')) === 'facture';

  $metadatasJson = null;
  if ($isFactureType) {
    $factureCategorie = trim($_POST['facture_type_categorie'] ?? '');
    if ($factureCategorie !== '' && in_array($factureCategorie, FACTURE_CATEGORIES, true)) {
      $metadatasJson = json_encode(['type_facture' => $factureCategorie], JSON_UNESCAPED_UNICODE);
    }
  }

  $selectedApartments = $isAdmin
    ? array_map('intval', (array)($_POST['apartments'] ?? []))
    : $userApartmentIds;
  $selectedApartments = array_values(array_unique(array_filter(
    $selectedApartments,
    static function ($id) {
      return $id !== null && $id !== '' && (int)$id > 0;
    }
  )));
  if ($isAdmin) {
    $selectedApartments = array_values(array_intersect($selectedApartments, $availableApartmentIds));
  }
  if (empty($selectedApartments)) {
    $errorMsg = $isAdmin ? 'Sélectionnez au moins un appartement.' : 'Aucun appartement associé. Contactez un administrateur.';
    redirect_with_flash('error', 'Erreur', $errorMsg);
  }
  $apts = $selectedApartments;

  if (!move_uploaded_file($_FILES['document']['tmp_name'], __DIR__.'/../'.$server)) {
    redirect_with_flash('error', 'Erreur', "Impossible d'enregistrer le fichier.");
  }

  $docId = 0;
  if (!$conn->begin_transaction()) {
    @unlink(__DIR__.'/../'.$server);
    error_log('Document upload failed: unable to start transaction: ' . $conn->error);
    redirect_with_flash('error', 'Erreur', "Échec lors de l'enregistrement du document.");
  }
  try {
    $stmt = $conn->prepare("INSERT INTO documents (original_file_name, server_file_name, sha256, deposit_date, user_id, file_type, metadatas) VALUES (?,?,?,NOW(),?,?,?)");
    if (!$stmt) {
      throw new RuntimeException('Prepare document insert failed: ' . $conn->error);
    }
    $stmt->bind_param('sssiis', $original, $server, $sha256, $userId, $docType, $metadatasJson);
    if (!$stmt->execute()) {
      throw new RuntimeException('Insert document failed: ' . $stmt->error);
    }
    $docId = (int)$stmt->insert_id;
    $stmt->close();

    $stmtA = $conn->prepare("INSERT INTO document_apartment (document_id, apartment_id) VALUES (?,?)");
    if (!$stmtA) {
      throw new RuntimeException('Prepare document/apartment insert failed: ' . $conn->error);
    }
    $aid = 0;
    $linkedCount = 0;
    $stmtA->bind_param('ii', $docId, $aid);
    foreach ($apts as $ap) {
      $aid = (int)$ap;
      if ($aid <= 0) {
        continue;
      }
      if (!$stmtA->execute()) {
        throw new RuntimeException('Insert document/apartment failed: ' . $stmtA->error);
      }
      $linkedCount += $stmtA->affected_rows;
    }
    $stmtA->close();

    if ($docId <= 0 || $linkedCount <= 0) {
      throw new RuntimeException('Invalid document identifier or missing apartment linkage.');
    }

    $conn->commit();
  } catch (Throwable $e) {
    $conn->rollback();
    @unlink(__DIR__.'/../'.$server);
    error_log('Document upload failed: ' . $e->getMessage());
    redirect_with_flash('error', 'Erreur', "Échec lors de l'enregistrement du document.");
  }

  // OCR post-traitement : tesseract/pdftoppm peuvent prendre plusieurs dizaines
  // de secondes. On libère le verrou de session pendant ce temps, sinon PHP
  // bloque TOUTES les autres requêtes (autres onglets/pages) utilisant le même
  // PHPSESSID jusqu'à la fin de l'OCR.
  session_write_close();
  $ocrResult = ocr_extract_text($server, 'fra');
  $extracted = trim($ocrResult['text'] ?? '');
  if ($extracted !== '') {
    $up = $conn->prepare("UPDATE documents SET ocr_text=? WHERE id=?");
    if ($up) {
      $up->bind_param('si', $extracted, $docId);
      if (!$up->execute()) {
        error_log('Document OCR update failed: ' . $up->error);
      }
      $up->close();
    } else {
      error_log('Document OCR update prepare failed: ' . $conn->error);
    }
  } elseif (!empty($ocrResult['error'])) {
    error_log('Document OCR skipped (doc ' . $docId . '): ' . $ocrResult['error']);
  }
  session_start();

redirect_with_flash('success', 'Succès', 'Document ajouté & OCR traité.');
}

/* -------- DOCUMENTS LIST -------- */
$isDeleted = 0;
$q = $conn->prepare("
SELECT d.id, d.original_file_name, d.server_file_name, d.deposit_date, d.ocr_text, d.metadatas,
       dt.type_name AS file_type, u.username AS deposer,
       CASE WHEN v.document_id IS NULL THEN 0 ELSE 1 END AS is_read,
       COALESCE(bt.tx_count, 0) AS tx_count
FROM (
  SELECT MAX(d.id) AS id
  FROM documents d
  JOIN document_apartment da ON da.document_id = d.id
  JOIN user_apartment ua ON ua.apartment_id = da.apartment_id
  WHERE ua.user_id = ? AND d.is_deleted = ?
  GROUP BY COALESCE(d.sha256, CONCAT('id:', d.id))
) pick
JOIN documents d ON d.id = pick.id
JOIN users u ON u.id = d.user_id
JOIN document_types dt ON dt.id = d.file_type
LEFT JOIN user_document_views v ON v.document_id = d.id AND v.user_id = ?
LEFT JOIN (
  SELECT doc_id, COUNT(*) AS tx_count
  FROM bank_transactions
  WHERE doc_id IS NOT NULL
  GROUP BY doc_id
) bt ON bt.doc_id = d.id
ORDER BY d.deposit_date DESC
");
$q->bind_param('iii', $userId, $isDeleted, $userId);
$q->execute();
$docs = $q->get_result()->fetch_all(MYSQLI_ASSOC);
$q->close();

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <title>Documents — Copro</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <!-- Fonts / Icons -->
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"/>
  <!-- Bootstrap + DataTables -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
  <link rel="stylesheet" href="css/flatpickr-theme.css">
  <script>
    // Compat legacy: certains scripts attendent un global `output(...)`
    window.output = window.output || function(){};
    // Assure un binding global (si accès direct à `output`)
    var output = window.output;
  </script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js" defer></script>

  <!-- Page CSS -->
  <link rel="stylesheet" href="css/documents.css?v=<?= @filemtime(__DIR__.'/../css/documents.css') ?: time() ?>">
  <link rel="stylesheet" href="css/ocr_fx.css?v=<?= @filemtime(__DIR__.'/../css/ocr_fx.css') ?: 1 ?>">
  <!-- GSAP (optionnel) -->
  <script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js" defer></script>
</head>
<body class="with-fixed-header">
<?php include __DIR__.'/../header.php'; ?>
<main id="documents" class="container-xxl py-3">
  <div class="mb-3 text-end">
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addModal">
      <i class="fa-solid fa-plus me-1"></i> Déposer un document
    </button>
  </div>
  <!-- OMNIBAR (recherche + filtres) -->
    <section class="omni card mb-3">
    <div id="omniBar" class="omni-bar" role="button" tabindex="0" aria-expanded="false">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input id="omniInput" class="omni-input" type="text" placeholder="Rechercher (nom, type, auteur, texte OCR…)" autocomplete="off">
        <span class="omni-caret"><i class="fa-solid fa-chevron-down"></i></span>
    </div>

    <div id="omniPanel" class="omni-panel">
        <div class="filters-grid">
        <!-- Type -->
        <label class="f">
            <span class="lab">Type</span>
            <select id="fltType">
            <option value="">Tous</option>
            <?php foreach($types as $t): ?>
                <option value="<?= htmlspecialchars($t['type_name']) ?>"><?= htmlspecialchars($t['type_name']) ?></option>
            <?php endforeach; ?>
            </select>
        </label>

        <!-- Déposé par (future métadonnée possible) -->
        <label class="f">
            <span class="lab">Déposé par</span>
            <input id="fltDeposant" type="text" placeholder="Nom d’utilisateur">
        </label>

        <!-- Date (range) avec Flatpickr -->
        <label class="f">
            <span class="lab">Période</span>
            <input id="fltDateRange" type="text" placeholder="Sélectionner une période">
        </label>

        <!-- APRÈS -->
        <div class="f">
          <span class="lab">État</span>
          <div class="form-check mt-1">
            <input class="form-check-input" type="checkbox" id="fltUnread">
            <label class="form-check-label" for="fltUnread">Non lus uniquement</label>
          </div>
        </div>



        <div class="filters-actions">
        <button id="fltReset" class="btn btn-light"><i class="fa-solid fa-rotate-left me-1"></i>Réinitialiser</button>
        </div>
    </div>

    <!-- Chips (filtres actifs) -->
    <div id="activeChips" class="chipbar"></div>

    <div class="omni-help">
        <span class="hint">Astuce : tapez pour chercher partout (métadonnées + OCR). Cliquez pour ouvrir les filtres.</span>
        <div class="omni-right">
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addModal"><i class="fa-solid fa-plus me-1"></i>Ajouter</button>
        <button id="bulkDelete" class="btn btn-outline-danger btn-sm" disabled><i class="fa-solid fa-trash-can me-1"></i>Supprimer sélection</button>
        </div>
    </div>
    </section>


  <!-- GRID : table + preview -->
  <section id="grid" class="grid">
    <div class="card table-card">
      <div class="table-responsive">
        <table id="docsTable" class="table table-hover align-middle">
          <thead>
            <tr>
              <th>ID</th>
              <th>Type</th>
              <th>Nom du fichier</th>
              <th>Déposé par</th>
              <th>Déposé le</th>
              <th>OCR</th>
              <th class="text-center" title="Lié à une transaction bancaire"><i class="fa-solid fa-building-columns"></i></th>
              <th>Actions</th>
              <th>__OCR_TEXT__</th><!-- colonne cachée mais searchable -->
              <th>__METADATA__</th><!-- colonne cachée mais searchable -->
            </tr>
          </thead>
          <tbody>
            <?php foreach($docs as $d): $ocrOk = !empty($d['ocr_text']); ?>
            <tr
              data-id="<?= (int)$d['id']; ?>"
              data-file="<?= htmlspecialchars($d['server_file_name']); ?>"
              data-name="<?= htmlspecialchars($d['original_file_name']); ?>"
              data-type="<?= htmlspecialchars($d['file_type']); ?>"
              data-deposer="<?= htmlspecialchars($d['deposer']); ?>"
              data-date="<?= htmlspecialchars($d['deposit_date']); ?>"
              data-read="<?= (int)$d['is_read']; ?>"
            >
              <?php
                $metaArr = [];
                if (!empty($d['metadatas'])) {
                  $tmp = json_decode($d['metadatas'], true);
                  if (is_array($tmp)) $metaArr = $tmp;
                }
                $typeFacture = is_string($metaArr['type_facture'] ?? null) ? $metaArr['type_facture'] : '';
              ?>
              <td><?= (int)$d['id']; ?></td>
              <td class="col-type">
                <div class="type-chips">
                  <span class="chip"><?= htmlspecialchars($d['file_type']); ?></span>
                  <?php if ($typeFacture !== ''): ?>
                  <span class="chip chip-sub"><?= htmlspecialchars($typeFacture); ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td class="truncate" title="<?= htmlspecialchars($d['original_file_name']); ?>">
                <?= htmlspecialchars($d['original_file_name']); ?>
              </td>
              <td><?= htmlspecialchars($d['deposer']); ?></td>
              <td title="<?= htmlspecialchars($d['deposit_date']); ?>" data-order="<?= strtotime($d['deposit_date']); ?>">
                <?= htmlspecialchars(DateTime::createFromFormat('Y-m-d H:i:s',$d['deposit_date'])->format('d/m/Y H:i')); ?>
              </td>
              <td><?= $ocrOk ? '<span class="badge bg-success">OK</span>' : '<span class="badge bg-secondary">—</span>'; ?></td>
              <td class="text-center">
                <?php if (!empty($d['tx_count'])): ?>
                <i class="fa-solid fa-building-columns text-primary" title="Lié à <?= (int)$d['tx_count']; ?> transaction(s) bancaire(s)"></i>
                <?php endif; ?>
              </td>
              <td class="col-actions text-end">
                <button class="btn btn-sm btn-light action-toggle" data-id="<?= (int)$d['id']; ?>">
                  <i class="fas fa-ellipsis-v"></i>
                </button>
              </td>
              <td class="ocr-hidden"><?= htmlspecialchars(mb_substr($d['ocr_text'] ?? '', 0, 20000)); ?></td>
              <?php
                $bits = [];
                foreach ($metaArr as $mk => $mf) {
                  if (is_array($mf)) {
                    $bits[] = trim(($mf['label'] ?? '').' '.($mf['value'] ?? ''));
                  } elseif (is_scalar($mf)) {
                    $bits[] = trim($mk.' '.$mf);
                  }
                }
                $metaText = implode(' ', $bits);
              ?>
              <td class="meta-hidden"><?= htmlspecialchars($metaText); ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- preview MASQUÉE par défaut -->
    <div id="preview" class="preview is-hidden">
      <div class="pane">
        <div class="pane-head">
          <div class="ph-left">
            <i class="fa-regular fa-file-lines ph-ic"></i>
            <div class="ph-title">
              <div id="pvName" class="ph-name" title=""></div>
              <div id="pvInfo" class="ph-meta"></div>
            </div>
          </div>
          <div class="ph-actions">
            <div class="pv-zoom btn-group" role="group" aria-label="Zoom du document">
              <button id="pvZoomOut" class="btn btn-ghost" type="button" title="Zoom -">
                <i class="fa-solid fa-minus"></i>
              </button>
              <button id="pvZoomReset" class="btn btn-ghost" type="button" title="Zoom 100%">
                <span id="pvZoomLabel">100%</span>
              </button>
              <button id="pvZoomIn" class="btn btn-ghost" type="button" title="Zoom +">
                <i class="fa-solid fa-plus"></i>
              </button>
            </div>
            <button id="pvOpen"  class="btn btn-ghost">
              <i class="fa-solid fa-up-right-from-square me-1"></i> Ouvrir
            </button>
            <button id="pvClose" class="btn btn-ghost" aria-label="Fermer">
              <i class="fa-solid fa-xmark"></i>
            </button>
          </div>
        </div>
        <div class="pane-body">
          <iframe id="pvFrame" src="" frameborder="0"></iframe>
          <img id="pvImage" class="is-hidden" alt="" draggable="false">
        </div>
      </div>
    </div>

  </section>
</main>

<!-- Menu contextuel -->
<div id="floatingMenu" class="floating card shadow-sm" style="display:none;">
  <ul id="actionList" class="list-group list-group-flush">
    <li class="list-group-item action" data-action="view"><i class="fa-regular fa-eye me-2"></i>Voir</li>
    <li class="list-group-item action" data-action="download"><i class="fa-solid fa-download me-2"></i>Télécharger</li>
    <li class="list-group-item action text-danger" data-action="delete"><i class="fa-solid fa-trash-can me-2"></i>Supprimer</li>
  </ul>
</div>

<!-- Modal ajout -->
<div class="modal fade" id="addModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <form id="uploadForm" method="POST" enctype="multipart/form-data" novalidate>
        <div class="modal-header">
          <h5 class="modal-title"><i class="fa-solid fa-file-circle-plus me-2"></i>Ajouter un document</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-semibold">Type de document</label>
            <select class="form-select" name="document_type" id="document_type" required>
              <option value="">Sélectionnez un type</option>
              <?php foreach($types as $t): ?>
              <option value="<?= (int)$t['id']; ?>"><?= htmlspecialchars($t['type_name']); ?></option>
              <?php endforeach; ?>
              <option value="__new__">+ Ajouter un type…</option>
            </select>
            <div id="newTypeWrap" class="mt-2 d-none">
              <input type="text" class="form-control" id="new_type_name" name="new_type_name" maxlength="255" placeholder="Nom du nouveau type">
              <div class="form-text">Le nouveau type sera ajouté automatiquement.</div>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Fichier</label>
            <div id="dropzone" class="dropzone">
              <input type="file" id="document" name="document" class="d-none" required>
              <div class="dz-i">
                <i class="fa-solid fa-cloud-arrow-up"></i>
                <div class="t1">Glissez-déposez ici</div>
                <div class="t2">ou <span class="link" id="browseBtn">parcourir</span></div>
                <div class="filename" id="fileName">Aucun fichier sélectionné</div>
              </div>
            </div>
            <div id="uploadPreview" class="upload-preview card mt-2 is-hidden" style="display:none;">
              <div class="upload-preview-head">
                <div class="up-title"><i class="fa-regular fa-eye me-1"></i>Aperçu</div>
                <div class="up-actions btn-group" role="group" aria-label="Zoom aperçu">
                  <button id="upZoomOut" type="button" class="btn btn-sm btn-light" title="Zoom -"><i class="fa-solid fa-minus"></i></button>
                  <button id="upZoomReset" type="button" class="btn btn-sm btn-light" title="Zoom 100%"><span id="upZoomLabel">100%</span></button>
                  <button id="upZoomIn" type="button" class="btn btn-sm btn-light" title="Zoom +"><i class="fa-solid fa-plus"></i></button>
                </div>
              </div>
              <div class="upload-preview-body">
                <div id="upEmpty" class="upload-preview-empty">Aucun aperçu disponible</div>
                <div id="upStage" class="upload-preview-stage is-hidden">
                  <img id="upImg" alt="Aperçu du document" class="upload-preview-media is-hidden" />
                  <iframe id="upFrame" class="upload-preview-media is-hidden" title="Aperçu PDF"></iframe>
                </div>
              </div>
            </div>
          </div>

          <?php if ($isAdmin): ?>
          <div class="mb-3">
            <label class="form-label fw-semibold">Appartements concernés</label>
            <div class="border rounded p-1 apartments-grid apartments-scroll">
              <?php foreach ($apartments as $apt): ?>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="apartments[]" value="<?= (int)$apt['id']; ?>" id="apt<?= (int)$apt['id']; ?>">
                <label class="form-check-label" for="apt<?= (int)$apt['id']; ?>">
                  <?= htmlspecialchars($apt['name'], ENT_QUOTES, 'UTF-8'); ?>
                  <?php if (!empty($apt['residents'])): ?>
                    <span class="text-muted small d-inline"><?= htmlspecialchars($apt['residents'], ENT_QUOTES, 'UTF-8'); ?></span>
                  <?php endif; ?>
                </label>
              </div>
              <?php endforeach; ?>
            </div>
            <div class="text-danger small d-none mt-1" id="aptError">Sélectionnez au moins un appartement.</div>
          </div>
          <?php else: ?>
          <?php foreach ($userApartments as $ua): ?>
            <input type="hidden" name="apartments[]" value="<?= (int)$ua['id']; ?>">
          <?php endforeach; ?>
          <div class="mb-3">
            <label class="form-label fw-semibold">Appartement<?= count($userApartments) > 1 ? 's' : '' ?></label>
            <p class="form-control-plaintext mb-0">
              <?php if ($userApartments): ?>
                <?php
                  $namesDisplay = htmlspecialchars(implode(', ', array_column($userApartments, 'name')), ENT_QUOTES, 'UTF-8');
                  echo $namesDisplay;
                ?>
              <?php else: ?>
                <span class="text-danger">Aucun appartement associé.</span>
              <?php endif; ?>
            </p>
            <?php if (!$userApartments): ?>
              <div class="text-danger small mt-1">Impossible de déterminer votre appartement. Contactez un administrateur.</div>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <!-- Facture -->
          <div id="facture_section" class="mb-2 d-none">
            <div class="mb-2">
              <label class="form-label small mb-1" for="facture_type_categorie">Type de facture</label>
              <select class="form-select form-select-sm" id="facture_type_categorie" name="facture_type_categorie">
                <option value="">Sélectionnez…</option>
                <?php foreach (FACTURE_CATEGORIES as $cat): ?>
                <option value="<?= htmlspecialchars($cat); ?>"><?= htmlspecialchars($cat); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" id="imputer_copro" name="facture_option">
              <label class="form-check-label" for="imputer_copro">Imputer à la copropriété</label>
            </div>
          </div>
          <div id="facture_details" class="row g-2 d-none">
            <div class="col-md-4">
              <label class="form-label small">Émetteur</label>
              <input type="text" class="form-control form-control-sm" id="facture_emetteur" name="facture_emetteur">
            </div>
            <div class="col-md-4">
              <label class="form-label small">Date</label>
              <input type="date" class="form-control form-control-sm" id="facture_date" name="facture_date">
            </div>
            <div class="col-md-4">
              <label class="form-label small">Montant (€)</label>
              <input type="number" step="0.01" class="form-control form-control-sm" id="facture_montant" name="facture_montant">
            </div>
          </div>

        </div>
        <div class="modal-footer">
          <button class="btn btn-light" type="button" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" type="submit"><i class="fa-solid fa-check me-1"></i>Ajouter</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Boot & libs -->
<script>
  window.BOOT = {
    IS_ADMIN: <?= $isAdmin ? 'true':'false' ?>,
    IMPUTATION_RULES: <?= json_encode($imputationRules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
  };
</script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js" defer></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
<script src="js/ocr_fx.js?v=<?= @filemtime(__DIR__.'/../js/ocr_fx.js') ?: 1 ?>" defer></script>
<script src="js/documents.js?v=<?= @filemtime(__DIR__.'/../js/documents.js') ?: time() ?>" defer></script>
<?php if (!empty($flash)): ?>
<script>
  document.addEventListener('DOMContentLoaded', function () {
    var flash = <?php echo json_encode($flash, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    if (!flash) return;
    var title = flash.title || '';
    var text = flash.text || '';
    var type = flash.type || 'info';
    if (window.Swal) {
      Swal.fire({ icon: type, title: title, text: text });
    } else {
      alert((title ? title + '\n' : '') + text);
    }
  });
</script>
<?php endif; ?>

<?php include __DIR__.'/../footer.php'; ?>
</body>
</html>
