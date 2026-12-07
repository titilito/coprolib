<?php
require_once __DIR__.'/../db.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { header('Location: login.php'); exit; }

$documentId = isset($_GET['document_id']) ? intval($_GET['document_id']) : 0;
$userId = (int)$_SESSION['user_id'];

if ($documentId == 0) {
    die("Document non spécifié.");
}

// Vérifier si l'utilisateur doit signer ce document
$query = "
    SELECT ds.id, d.server_file_name, d.original_file_name, ds.apartment_id
    FROM document_signatures ds
    JOIN documents d ON ds.document_id = d.id
    JOIN user_apartment ua ON ds.apartment_id = ua.apartment_id
    WHERE ds.document_id = ? AND ua.user_id = ? AND ds.signed_at IS NULL AND d.is_deleted = 0
    LIMIT 1
";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $documentId, $userId);
$stmt->execute();
$document = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$document) {
    die("Vous n'avez pas de signature requise pour ce document.");
}

// Nom du signataire (pré-remplit la signature manuscrite)
$stmt = $conn->prepare("SELECT first_name, last_name, username FROM users WHERE id = ?");
$stmt->bind_param("i", $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc() ?: [];
$stmt->close();
$signerName = trim(($user['first_name'] ?? '').' '.($user['last_name'] ?? '')) ?: ($user['username'] ?? '');

// Le PDF est réécrit à chaque signature : la version dans l'URL évite d'afficher une copie en cache.
$pdfAbs = __DIR__.'/../'.ltrim($document['server_file_name'], '/');
$BOOT = [
    'docId'      => $documentId,
    'pdfUrl'     => '/'.ltrim($document['server_file_name'], '/').'?v='.(@filemtime($pdfAbs) ?: time()),
    'signerName' => $signerName,
    'embed'      => !empty($_GET['embed']),
    'closeUrl'   => 'document.php?id='.$documentId,
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Signature — <?= htmlspecialchars($document['original_file_name']) ?></title>
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Caveat:wght@400&family=Dancing+Script:wght@400&family=Great+Vibes&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/sign_document.css?v=<?= @filemtime(__DIR__.'/../css/sign_document.css') ?: time() ?>">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0/dist/signature_pad.umd.min.js" defer></script>
</head>
<!-- Écran de signature autonome (sans header du site) : plein écran, embarqué ou non dans une modale -->
<body class="sd-body">

<main class="sd">
    <div class="sd-toolbar">
        <div class="sd-title" title="<?= htmlspecialchars($document['original_file_name']) ?>">
            <i class="fa-regular fa-file-pdf"></i>
            <span><?= htmlspecialchars($document['original_file_name']) ?></span>
        </div>

        <div class="sd-group" aria-label="Pages">
            <button type="button" class="sd-btn" id="sd-prev" title="Page précédente"><i class="fa-solid fa-chevron-up"></i></button>
            <span class="sd-label"><span id="sd-page-cur">1</span> / <span id="sd-page-total">–</span></span>
            <button type="button" class="sd-btn" id="sd-next" title="Page suivante"><i class="fa-solid fa-chevron-down"></i></button>
        </div>

        <div class="sd-group" aria-label="Zoom">
            <button type="button" class="sd-btn" id="sd-zoom-out" title="Dézoomer"><i class="fa-solid fa-magnifying-glass-minus"></i></button>
            <span class="sd-label sd-label--zoom" id="sd-zoom-val">100%</span>
            <button type="button" class="sd-btn" id="sd-zoom-in" title="Zoomer"><i class="fa-solid fa-magnifying-glass-plus"></i></button>
            <button type="button" class="sd-btn" id="sd-zoom-fit" title="Ajuster à la largeur"><i class="fa-solid fa-arrows-left-right-to-line"></i></button>
        </div>

        <div class="sd-group sd-group--actions">
            <button type="button" class="sd-btn" id="sd-close" title="Fermer"><i class="fa-solid fa-xmark"></i><span>Fermer</span></button>
            <button type="button" class="sd-btn sd-btn--ghost" id="sd-create"><i class="fa-solid fa-signature"></i><span>Créer ma signature</span></button>
            <button type="button" class="sd-btn sd-btn--ghost d-none" id="sd-here" title="Amener la signature sur la page affichée"><i class="fa-solid fa-location-crosshairs"></i><span>Placer ici</span></button>
            <button type="button" class="sd-btn sd-btn--primary" id="sd-submit" disabled><i class="fa-solid fa-check"></i><span>Valider</span></button>
        </div>
    </div>

    <div class="sd-hint" id="sd-hint">Créez votre signature, puis placez-la sur le document.</div>

    <div class="sd-viewer" id="sd-viewer">
        <div class="sd-pages" id="sd-pages">
            <div class="sd-loading" id="sd-loading"><i class="fa-solid fa-spinner fa-spin"></i> Chargement du document…</div>
        </div>
    </div>
</main>

<!-- Création de la signature -->
<div class="modal fade" id="sd-modal" tabindex="-1" aria-labelledby="sd-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="sd-modal-title">Ma signature</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <div class="sd-tabs" role="tablist">
                    <button type="button" class="sd-tab is-active" data-mode="type" role="tab"><i class="fa-solid fa-font"></i> Écrire</button>
                    <button type="button" class="sd-tab" data-mode="draw" role="tab"><i class="fa-solid fa-pen-nib"></i> Dessiner</button>
                </div>

                <div class="sd-panel is-active" data-panel="type">
                    <label class="form-label small text-muted" for="sd-name">Nom affiché</label>
                    <input type="text" class="form-control mb-3" id="sd-name" maxlength="80" autocomplete="name">
                    <div class="sd-fonts" id="sd-fonts">
                        <label class="sd-font"><input type="radio" name="sd-font" value="Dancing Script"><span style="font-family:'Dancing Script'"></span></label>
                        <label class="sd-font"><input type="radio" name="sd-font" value="Great Vibes" checked><span style="font-family:'Great Vibes'"></span></label>
                        <label class="sd-font"><input type="radio" name="sd-font" value="Caveat"><span style="font-family:'Caveat'"></span></label>
                    </div>
                </div>

                <div class="sd-panel" data-panel="draw">
                    <div class="sd-padbox">
                        <canvas id="sd-pad"></canvas>
                        <div class="sd-padline"></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-2">
                        <span class="small text-muted">Signez dans le cadre avec la souris, le doigt ou un stylet.</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="sd-pad-clear"><i class="fa-solid fa-eraser"></i> Effacer</button>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-primary" id="sd-use"><i class="fa-solid fa-check"></i> Utiliser cette signature</button>
            </div>
        </div>
    </div>
</div>

<script id="sd-boot" type="application/json"><?= json_encode($BOOT, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<script type="module" src="js/sign_document.js?v=<?= @filemtime(__DIR__.'/../js/sign_document.js') ?: time() ?>"></script>

</body>
</html>
