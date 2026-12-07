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

/* --- Signature en attente pour l'utilisateur courant sur ce document ? --- */
$stmt = $conn->prepare("
  SELECT 1 FROM document_signatures ds
  JOIN user_apartment ua ON ua.apartment_id = ds.apartment_id
  WHERE ds.document_id = ? AND ua.user_id = ? AND ds.signed_at IS NULL
  LIMIT 1
");
$stmt->bind_param('ii', $documentId, $userId);
$stmt->execute();
$hasPendingSignature = (bool)$stmt->get_result()->fetch_row();
$stmt->close();
$canSign = $ext === 'pdf' && $hasFile;

$depositDt    = DateTime::createFromFormat('Y-m-d H:i:s', (string)$doc['deposit_date']);
$depositLabel = $depositDt ? $depositDt->format('d/m/Y H:i') : (string)$doc['deposit_date'];
$depositDay   = $depositDt ? $depositDt->format('d/m/Y') : (string)$doc['deposit_date'];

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
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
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
  <link rel="stylesheet" href="css/ocr_fx.css?v=<?= @filemtime(__DIR__.'/../css/ocr_fx.css') ?: 1 ?>">
  
</head>
<body class="with-fixed-header">
<?php include __DIR__.'/../header.php'; ?>

<?php
  $fileUrl = '/'.$serverPath;
  $isPdf = ($ext === 'pdf');
  $isImg = in_array($ext, ['jpg','jpeg','png','gif','bmp','webp','tiff','tif']);
  $isTxt = in_array($ext, ['txt','csv','log','json','md']);
  $isVid = in_array($ext, ['mp4','webm','ogv']);
  $isAud = in_array($ext, ['mp3','wav','ogg']);
  $kind  = !$hasFile ? 'missing' : ($isPdf ? 'pdf' : ($isImg ? 'image' : ($isVid ? 'video' : ($isAud ? 'audio' : ($isTxt ? 'text' : 'other')))));
?>
<main class="wow-doc" data-file-ext="<?= htmlspecialchars($ext) ?>">
  <section class="doc-head">
    <a href="documents.php" id="wow-btn-close" class="doc-iconbtn doc-back" title="Retour à la liste" aria-label="Retour à la liste"><i class="fa-solid fa-arrow-left"></i></a>
    <div class="doc-filebadge" aria-hidden="true"><?= strtoupper(htmlspecialchars($ext ?: 'FILE')) ?></div>
    <div class="doc-head__titles">
      <h1 class="doc-title" title="<?= htmlspecialchars($original) ?>"><?= htmlspecialchars($original) ?></h1>
      <div class="doc-meta">
        <span class="doc-chip"><i class="fa-regular fa-folder-open"></i><?= htmlspecialchars($doc['type_name']) ?></span>
        <span><?= htmlspecialchars($doc['deposer'] ?: 'Inconnu') ?></span>
        <time datetime="<?= htmlspecialchars($doc['deposit_date']) ?>"><?= htmlspecialchars($depositLabel) ?></time>
      </div>
    </div>

    <!-- Actions : en ligne sur grand écran, barre fixe en bas sur mobile -->
    <nav class="doc-actions" aria-label="Actions sur le document">
      <button id="wow-btn-open" class="doc-btn"><i class="fa-solid fa-up-right-from-square"></i><span>Ouvrir</span></button>
      <?php if ($canSign && $hasPendingSignature): ?>
        <button id="wow-btn-download" class="doc-btn"><i class="fa-solid fa-download"></i><span>Télécharger</span></button>
        <a href="sign_document.php?document_id=<?= (int)$doc['id'] ?>" class="doc-btn doc-btn--primary"><i class="fa-solid fa-signature"></i><span>Signer</span></a>
      <?php else: ?>
        <button id="wow-btn-download" class="doc-btn doc-btn--primary"><i class="fa-solid fa-download"></i><span>Télécharger</span></button>
      <?php endif; ?>
      <?php if ($isAdmin): ?>
        <div class="doc-more" id="doc-more">
          <button type="button" class="doc-btn doc-more__toggle" id="doc-more-toggle" aria-haspopup="menu" aria-expanded="false" aria-controls="doc-more-menu">
            <i class="fa-solid fa-ellipsis"></i><span>Plus</span>
          </button>
          <div class="doc-more__backdrop" data-more-close></div>
          <div class="doc-more__menu" id="doc-more-menu" role="menu">
            <div class="doc-more__grip" aria-hidden="true"></div>
            <button id="wow-btn-share" class="doc-menuitem" role="menuitem"><i class="fa-solid fa-link"></i><span>Lien sécurisé</span></button>
            <?php if ($canSign && !$hasPendingSignature): ?>
              <button id="wow-btn-sign" class="doc-menuitem" role="menuitem"><i class="fa-solid fa-signature"></i><span>Demander une signature</span></button>
            <?php endif; ?>
            <button id="wow-btn-ocr" class="doc-menuitem" role="menuitem"><i class="fa-solid fa-arrows-rotate"></i><span>Relancer l’OCR</span></button>
            <button id="wow-btn-delete" class="doc-menuitem doc-menuitem--danger" role="menuitem"><i class="fa-regular fa-trash-can"></i><span>Supprimer</span></button>
          </div>
        </div>
      <?php endif; ?>
    </nav>
  </section>

  <!-- Grille avec split draggable -->
  <section class="wow-grid" id="wow-grid">
    <div class="wow-viewer" id="wow-viewer" data-kind="<?= $kind ?>">
      <?php if (!$hasFile): ?>
        <div class="wow-empty">
          <i class="fa-solid fa-triangle-exclamation"></i>
          <div>Fichier introuvable</div>
          <a class="doc-btn" href="documents.php"><i class="fa-solid fa-arrow-left"></i><span>Retour</span></a>
        </div>
      <?php else: ?>
        <?php $url = $fileUrl; ?>
        <?php if ($isPdf): ?>
          <iframe id="wow-frame" title="Aperçu du PDF" src="<?= 'pdfjs/web/viewer.html?file='.rawurlencode($url).'#zoom=page-width' ?>" loading="lazy"></iframe>
        <?php elseif ($isImg): ?>
          <img id="wow-image" src="<?= htmlspecialchars($url) ?>" alt="<?= htmlspecialchars($original) ?>" draggable="false" decoding="async"/>
        <?php elseif ($isVid): ?>
          <video id="wow-video" controls>
            <source src="<?= htmlspecialchars($url) ?>" type="video/<?= htmlspecialchars($ext) ?>">
          </video>
        <?php elseif ($isAud): ?>
          <audio id="wow-audio" controls>
            <source src="<?= htmlspecialchars($url) ?>" type="audio/<?= htmlspecialchars($ext) ?>">
          </audio>
        <?php elseif ($isTxt): ?>
          <iframe id="wow-frame" title="Aperçu du fichier" src="<?= htmlspecialchars($url) ?>" loading="lazy"></iframe>
        <?php else: ?>
          <div class="wow-unknown">
            <i class="fa-regular fa-file"></i>
            <div>Prévisualisation non disponible.</div>
            <button id="wow-btn-download-2" class="doc-btn doc-btn--primary"><i class="fa-solid fa-download"></i><span>Télécharger</span></button>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="wow-split" id="wow-split" title="Redimensionner"></div>

    <aside class="wow-side" id="wow-side">
      <div class="wow-tabs" role="tablist" aria-label="Informations du document">
        <button class="wow-tab is-active" role="tab" aria-selected="true" data-tab="details"><i class="fa-solid fa-circle-info"></i><span>Détails</span></button>
        <button class="wow-tab" role="tab" aria-selected="false" data-tab="metadata"><i class="fa-solid fa-tags"></i><span>Métadonnées</span></button>
        <button class="wow-tab" role="tab" aria-selected="false" data-tab="ocr"><i class="fa-regular fa-file-lines"></i><span>Texte</span></button>
        <button class="wow-tab" role="tab" aria-selected="false" data-tab="activity"><i class="fa-solid fa-clock-rotate-left"></i><span>Activité</span></button>
      </div>

      <div class="wow-panels">
        <!-- DETAILS -->
        <div class="wow-panel is-active" role="tabpanel" data-panel="details">
          <div class="wow-kv"><div class="k">Nom</div><div class="v ellipsis" title="<?= htmlspecialchars($original) ?>"><?= htmlspecialchars($original) ?></div></div>
          <div class="wow-kv"><div class="k">Type</div><div class="v"><span class="wow-chip"><?= htmlspecialchars($doc['type_name']) ?></span></div></div>
          <div class="wow-kv"><div class="k">Déposé par</div><div class="v ellipsis"><?= htmlspecialchars($doc['deposer']) ?></div></div>
          <div class="wow-kv"><div class="k">Déposé le</div><div class="v"><?= htmlspecialchars($depositLabel) ?></div></div>
          <?php if ($isFacture): ?>
          <div class="wow-kv">
            <div class="k">Type de facture</div>
            <div class="v">
              <select id="wow-facture-type" class="doc-select">
                <option value="">Non défini</option>
                <?php foreach (FACTURE_CATEGORIES as $cat): ?>
                  <option value="<?= htmlspecialchars($cat) ?>" <?= $typeFacture === $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
                <?php endforeach; ?>
              </select>
              <span id="wow-facture-type-status" class="doc-status" aria-live="polite"></span>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <!-- METADATA (édition inline) -->
        <div class="wow-panel" role="tabpanel" data-panel="metadata">
          <form id="wow-meta-form">
            <input type="hidden" name="document_id" value="<?= (int)$doc['id'] ?>" />
            <div id="wow-meta-list">
              <?php if (!empty($metas)): foreach ($metas as $k=>$v): 
                $label = ucfirst(str_replace('_',' ',$k)); ?>
                <div class="wow-field" data-key="<?= htmlspecialchars($k) ?>">
                  <label><?= htmlspecialchars($label) ?></label>
                  <div class="wow-field__row">
                    <input class="wow-input" type="text" name="meta[<?= htmlspecialchars($k) ?>]" value="<?= htmlspecialchars((string)$v) ?>" disabled>
                    <button type="button" class="wow-iconbtn" data-edit="<?= htmlspecialchars($k) ?>" aria-label="Modifier <?= htmlspecialchars($label) ?>"><i class="fa-regular fa-pen-to-square"></i></button>
                  </div>
                </div>
              <?php endforeach; else: ?>
                <div class="wow-empty-min">Aucune métadonnée.</div>
              <?php endif; ?>
            </div>
            <div class="wow-form-actions">
              <button id="wow-meta-save" type="submit" class="doc-btn doc-btn--primary" disabled><i class="fa-regular fa-floppy-disk"></i><span>Enregistrer</span></button>
              <button id="wow-meta-cancel" type="button" class="doc-btn" disabled><span>Annuler</span></button>
            </div>
          </form>
        </div>

        <!-- OCR -->
        <div class="wow-panel" role="tabpanel" data-panel="ocr">
          <?php if (!empty($doc['ocr_text'])): ?>
            <div class="doc-ocr__bar">
              <span class="doc-ocr__hint">Texte reconnu automatiquement (OCR)</span>
              <button type="button" id="wow-ocr-copy" class="doc-btn doc-btn--sm"><i class="fa-regular fa-copy"></i><span>Copier</span></button>
            </div>
            <textarea id="wow-ocr-text" readonly aria-label="Texte OCR"><?= htmlspecialchars($doc['ocr_text']) ?></textarea>
          <?php else: ?>
            <div class="wow-empty-min">Aucun texte OCR disponible.</div>
          <?php endif; ?>
        </div>

        <!-- ACTIVITÉ (placeholder pour la suite) -->
        <div class="wow-panel" role="tabpanel" data-panel="activity">
          <ul class="wow-timeline" id="wow-activity">
            <li><span class="t">Aujourd’hui</span><span class="d">Ouverture de la fiche</span></li>
            <li><span class="t"><?= htmlspecialchars($depositDay) ?></span><span class="d">Dépôt du document</span></li>
          </ul>
        </div>
      </div>
    </aside>
  </section>
</main>

<!-- Modal Signature -->
<div class="modal fade" id="signatureModal" tabindex="-1" aria-labelledby="signatureModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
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
<script src="js/ocr_fx.js?v=<?= @filemtime(__DIR__.'/../js/ocr_fx.js') ?: 1 ?>" defer></script>
<script src="js/document.js?v=<?= @filemtime(__DIR__.'/../js/document.js') ?: time() ?>" defer></script>

<?php include __DIR__.'/../footer.php'; ?>
