<?php
ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }

require_once __DIR__.'/../db.php';
require_once __DIR__.'/../lib/facture_categories.php';

$userId   = (int)($_SESSION['user_id'] ?? 0);
$isAdmin  = ($_SESSION['user_right'] ?? '') === 'admin';

/* --- Récup doc --- */
function request_int(array $keys): int {
  foreach ($keys as $k) {
    if (isset($_GET[$k]))  return (int)$_GET[$k];
    if (isset($_POST[$k])) return (int)$_POST[$k];
  }
  return 0;
}

$documentId = request_int(['id','document_id','doc_id']);
if ($documentId <= 0) { http_response_code(400); echo "ID de document manquant."; exit; }

$sql = "
  SELECT d.id, d.original_file_name, d.server_file_name, d.deposit_date, d.user_id,
         d.file_type, d.metadatas, d.ocr_text,
         dt.type_name,
         u.username AS deposer,
         u.first_name, u.last_name, u.email
  FROM documents d
  INNER JOIN document_types dt ON dt.id = d.file_type
  INNER JOIN users u ON u.id = d.user_id
  INNER JOIN document_apartment da ON da.document_id = d.id
  INNER JOIN user_apartment ua ON ua.apartment_id = da.apartment_id
  WHERE d.id = ? AND ua.user_id = ? AND d.is_deleted = 0
  LIMIT 1
";
$stmt = $conn->prepare($sql);
$stmt->bind_param('ii', $documentId, $userId);
$stmt->execute();
$res = $stmt->get_result();
$doc = $res->fetch_assoc();
$stmt->close();

if (!$doc) { http_response_code(404); echo "Document introuvable ou accès refusé."; exit; }

$serverPath = $doc['server_file_name'];
$original   = $doc['original_file_name'];
$ext        = strtolower(pathinfo($original, PATHINFO_EXTENSION));
$absPath    = rtrim($_SERVER['DOCUMENT_ROOT'],'/').'/'.$serverPath;
$hasFile    = is_file($absPath);

$metas = [];
if (!empty($doc['metadatas'])) {
  $tmp = json_decode($doc['metadatas'], true);
  if (is_array($tmp)) $metas = $tmp;
}

$isFacture   = mb_strtolower(trim($doc['type_name'] ?? '')) === 'facture';
$typeFacture = $metas['type_facture'] ?? '';

/* --- Boot pour le JS --- */
$BOOT = [
  'DOC' => [
    'id' => (int)$doc['id'],
    'name' => $doc['original_file_name'],
    'path' => '/'.$serverPath,
    'exists' => $hasFile,
    'ext' => $ext,
    'type' => $doc['type_name'],
    'deposer' => trim(($doc['first_name']??'').' '.($doc['last_name']??'')) ?: ($doc['username'] ?? '—'),
    'date' => $doc['deposit_date'],
    'metas' => $metas,
    'hasOCR' => !empty($doc['ocr_text'])
  ],
  'IS_ADMIN' => $isAdmin
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <title><?= htmlspecialchars($original) ?> — Document</title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <!-- Fonts / Icons -->
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"/>
   <!-- ✅ Bootstrap CSS (manquait) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

  <!-- Flatpickr (datepicker pour métadonnées si tu en ajoutes) -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
  <link rel="stylesheet" href="css/flatpickr-theme.css">
  <!-- SweetAlert2 -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <!-- CSS page -->
  <link rel="stylesheet" href="css/document.css?v=<?= @filemtime(__DIR__.'/../css/document.css') ?: time() ?>">
  
</head>
<body class="with-fixed-header">
<?php include __DIR__.'/../header.php'; ?>

<main class="wow-doc" data-file-ext="<?= htmlspecialchars($ext) ?>">
  <!-- Header flottant en verre -->
  <section class="wow-head">
    <div class="wow-head__left">
      <div class="wow-filebadge">
        <span class="wow-filebadge__ext"><?= strtoupper(htmlspecialchars($ext ?: 'FILE')) ?></span>
      </div>
      <div class="wow-head__titles">
        <div class="wow-title" title="<?= htmlspecialchars($original) ?>">
          <?= htmlspecialchars($original) ?>
        </div>
        <div class="wow-meta">
          <span class="wow-chip"><i class="fa-regular fa-folder-open"></i><?= htmlspecialchars($doc['type_name']) ?></span>
          <span class="wow-dot"></span>
          <span><?= htmlspecialchars($doc['deposer'] ?: 'Inconnu') ?></span>
          <span class="wow-dot"></span>
          <span title="<?= htmlspecialchars($doc['deposit_date']) ?>">
            <?= htmlspecialchars(DateTime::createFromFormat('Y-m-d H:i:s',$doc['deposit_date'])->format('d/m/Y H:i')) ?>
          </span>
        </div>
      </div>
    </div>

    <div class="wow-head__actions">
      <button id="wow-btn-open" class="wow-btn wow-btn--ghost"><i class="fa-regular fa-up-right-from-square"></i><span>Ouvrir</span></button>
      <button id="wow-btn-download" class="wow-btn wow-btn--primary"><i class="fa-regular fa-download"></i><span>Télécharger</span></button>
      <?php if ($isAdmin): ?>
        <button id="wow-btn-share" class="wow-btn wow-btn--ghost"><i class="fa-regular fa-link"></i><span>Lien sécurisé</span></button>
      <?php endif; ?>
      <button id="wow-btn-sign" class="wow-btn wow-btn--ghost"><i class="fa-regular fa-signature"></i><span>Signer</span></button>
      <?php if ($isAdmin): ?>
        <button id="wow-btn-ocr" class="wow-btn wow-btn--ghost"><i class="fa-regular fa-arrows-rotate"></i><span>OCR</span></button>
        <button id="wow-btn-delete" class="wow-btn wow-btn--danger" title="Supprimer"><i class="fa-regular fa-trash-can"></i></button>
      <?php endif; ?>
      <a href="documents.php" id="wow-btn-close" class="wow-btn wow-btn--ghost" title="Fermer et revenir à la liste"><i class="fa-regular fa-xmark"></i><span>Fermer</span></a>
    </div>
  </section>


  <!-- Grille avec split draggable -->
  <section class="wow-grid" id="wow-grid">
    <div class="wow-viewer" id="wow-viewer">
      <?php if (!$hasFile): ?>
        <div class="wow-empty">
          <i class="fa-regular fa-triangle-exclamation"></i>
          <div>Fichier introuvable</div>
          <a class="wow-btn wow-btn--ghost" href="documents.php"><i class="fa-regular fa-arrow-left"></i> Retour</a>
        </div>
      <?php else: ?>
        <?php
          $url = '/'.$serverPath;
          $isPdf = ($ext === 'pdf');
          $isImg = in_array($ext, ['jpg','jpeg','png','gif','bmp','webp','tiff','tif']);
          $isTxt = in_array($ext, ['txt','csv','log','json','md']);
          $isVid = in_array($ext, ['mp4','webm','ogv']);
          $isAud = in_array($ext, ['mp3','wav','ogg']);
        ?>
        <?php if ($isPdf): ?>
          <iframe id="wow-frame" src="<?= 'pdfjs/web/viewer.html?file='.rawurlencode($url) ?>" loading="lazy"></iframe>
        <?php elseif ($isImg): ?>
          <img id="wow-image" src="<?= htmlspecialchars($url) ?>" alt="Image" draggable="false"/>
        <?php elseif ($isVid): ?>
          <video id="wow-video" controls>
            <source src="<?= htmlspecialchars($url) ?>" type="video/<?= htmlspecialchars($ext) ?>">
          </video>
        <?php elseif ($isAud): ?>
          <audio id="wow-audio" controls>
            <source src="<?= htmlspecialchars($url) ?>" type="audio/<?= htmlspecialchars($ext) ?>">
          </audio>
        <?php elseif ($isTxt): ?>
          <iframe id="wow-frame" src="<?= htmlspecialchars($url) ?>" loading="lazy"></iframe>
        <?php else: ?>
          <div class="wow-unknown">
            <i class="fa-regular fa-file"></i>
            <div>Prévisualisation non disponible.</div>
            <button id="wow-btn-download-2" class="wow-btn wow-btn--primary"><i class="fa-regular fa-download"></i> Télécharger</button>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="wow-split" id="wow-split" title="Redimensionner"></div>

    <aside class="wow-side" id="wow-side">
      <div class="wow-tabs">
        <button class="wow-tab is-active" data-tab="details"><i class="fa-regular fa-circle-info"></i><span>Détails</span></button>
        <button class="wow-tab" data-tab="metadata"><i class="fa-regular fa-tags"></i><span>Métadonnées</span></button>
        <button class="wow-tab" data-tab="ocr"><i class="fa-regular fa-file-lines"></i><span>OCR</span></button>
        <button class="wow-tab" data-tab="activity"><i class="fa-regular fa-clock-rotate-left"></i><span>Activité</span></button>
      </div>

      <div class="wow-panels">
        <!-- DETAILS -->
        <div class="wow-panel is-active" data-panel="details">
          <div class="wow-kv"><div class="k">Nom</div><div class="v ellipsis" title="<?= htmlspecialchars($original) ?>"><?= htmlspecialchars($original) ?></div></div>
          <div class="wow-kv"><div class="k">Type</div><div class="v"><span class="wow-chip"><?= htmlspecialchars($doc['type_name']) ?></span></div></div>
          <div class="wow-kv"><div class="k">Déposé par</div><div class="v ellipsis"><?= htmlspecialchars($doc['deposer']) ?></div></div>
          <div class="wow-kv"><div class="k">Déposé le</div><div class="v"><?= htmlspecialchars(DateTime::createFromFormat('Y-m-d H:i:s',$doc['deposit_date'])->format('d/m/Y H:i')) ?></div></div>
          <?php if ($isFacture): ?>
          <div class="wow-kv">
            <div class="k">Type de facture</div>
            <div class="v">
              <select id="wow-facture-type" class="form-select form-select-sm" style="max-width:240px;">
                <option value="">Non défini</option>
                <?php foreach (FACTURE_CATEGORIES as $cat): ?>
                  <option value="<?= htmlspecialchars($cat) ?>" <?= $typeFacture === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                <?php endforeach; ?>
              </select>
              <span id="wow-facture-type-status" class="text-muted small ms-2"></span>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <!-- METADATA (édition inline) -->
        <div class="wow-panel" data-panel="metadata">
          <form id="wow-meta-form">
            <input type="hidden" name="document_id" value="<?= (int)$doc['id'] ?>" />
            <div id="wow-meta-list">
              <?php if (!empty($metas)): foreach ($metas as $k=>$v): 
                $label = ucfirst(str_replace('_',' ',$k)); ?>
                <div class="wow-field" data-key="<?= htmlspecialchars($k) ?>">
                  <label><?= htmlspecialchars($label) ?></label>
                  <div class="wow-field__row">
                    <input class="wow-input" type="text" name="meta[<?= htmlspecialchars($k) ?>]" value="<?= htmlspecialchars((string)$v) ?>" disabled>
                    <button type="button" class="wow-iconbtn" data-edit="<?= htmlspecialchars($k) ?>"><i class="fa-regular fa-pen-to-square"></i></button>
                  </div>
                </div>
              <?php endforeach; else: ?>
                <div class="wow-empty-min">Aucune métadonnée.</div>
              <?php endif; ?>
            </div>
            <div class="wow-form-actions">
              <button id="wow-meta-save" type="submit" class="wow-btn wow-btn--primary" disabled><i class="fa-regular fa-floppy-disk"></i> Enregistrer</button>
              <button id="wow-meta-cancel" type="button" class="wow-btn wow-btn--ghost" disabled>Annuler</button>
            </div>
          </form>
        </div>

        <!-- OCR -->
        <div class="wow-panel" data-panel="ocr">
          <?php if (!empty($doc['ocr_text'])): ?>
            <textarea id="wow-ocr-text" readonly><?= htmlspecialchars($doc['ocr_text']) ?></textarea>
          <?php else: ?>
            <div class="wow-empty-min">Aucun texte OCR disponible.</div>
          <?php endif; ?>
        </div>

        <!-- ACTIVITÉ (placeholder pour la suite) -->
        <div class="wow-panel" data-panel="activity">
          <ul class="wow-timeline" id="wow-activity">
            <li><span class="t">Aujourd’hui</span><span class="d">Ouverture de la fiche</span></li>
            <li><span class="t"><?= htmlspecialchars(DateTime::createFromFormat('Y-m-d H:i:s',$doc['deposit_date'])->format('d/m/Y')) ?></span><span class="d">Dépôt du document</span></li>
          </ul>
        </div>
      </div>
    </aside>
  </section>
</main>

<!-- Modal Signature (réutilisée) -->
<?= /* on garde ta modale existante telle quelle */ '' ?>


<!-- Modal Signature -->
<div class="modal fade" id="signatureModal" tabindex="-1" aria-labelledby="signatureModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 id="signatureModalLabel" class="modal-title">Configuration de la signature</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
      </div>
      <div class="modal-body">
        <form id="signatureForm" method="post" action="process_signature.php" novalidate>
          <input type="hidden" name="document_id" value="<?= (int)$doc['id'] ?>">
          <input type="hidden" name="redirect" value="1">
          <p class="small text-muted">Sélectionnez les appartements concernés :</p>
          <?php
            $rs = $conn->query("SELECT id, `name` FROM apartments ORDER BY `name` ASC");
            while ($ap = $rs->fetch_assoc()):
          ?>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="signataires[]" value="<?= (int)$ap['id'] ?>" id="apt_<?= (int)$ap['id'] ?>">
            <label class="form-check-label" for="apt_<?= (int)$ap['id'] ?>"><?= htmlspecialchars($ap['name']) ?></label>
          </div>
          <?php endwhile; ?>
          <button type="submit" class="btn btn-primary mt-3 w-100">Valider</button>
        </form>
      </div>
    </div>
  </div>
</div>

<script id="doc-boot" type="application/json"><?= json_encode($BOOT, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?></script>

<!-- Libs -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr" defer></script>
<!-- JS page -->
<script src="js/document.js?v=<?= @filemtime(__DIR__.'/../js/document.js') ?: time() ?>" defer></script>

<?php include __DIR__.'/../footer.php'; ?>
