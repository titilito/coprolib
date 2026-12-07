<?php
// bank.php
ini_set('display_errors', 1); ini_set('display_startup_errors', 1); error_reporting(E_ALL);
session_start();
require_once __DIR__.'/../db.php';

// --- Auth light ---
if (empty($_SESSION['user_id'])) {
  header('Location: login.php'); exit;
}
$userId = (int)$_SESSION['user_id'];
$userRight = $_SESSION['user_right'] ?? 'user';

// Helpers
function e($s){ return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Compte bancaire</title>

  <!-- Vendors -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/flatpickr-theme.css">
  <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">

  <!-- App CSS -->
  <link href="css/home.css?v=1" rel="stylesheet" />
  <link href="css/bank.css?v=1" rel="stylesheet" />
</head>
<body>
<?php include __DIR__.'/../header.php'; ?>

<main class="section container-xl">
  <!-- Bandeau résumé -->
  <section class="card-ios bank-hero">
    <div class="bank-hero-left">
      <div class="bh-line">
        <h3 class="mb-0"><i class="fa-solid fa-building-columns me-2"></i>Compte bancaire</h3>
        <span class="badge text-bg-light ms-2" id="bhStatus">—</span>
      </div>
      <div class="bh-amount">
        <span id="bhAmount">0,00</span> <small>€</small>
      </div>
      <div class="bh-sub text-muted small">
        Seuil&nbsp;: <span id="bhThreshold">—</span> • Écart vs réel&nbsp;: <span id="bhDelta">—</span>
      </div>
    </div>
    <div class="bank-hero-right">
      <div class="ring-wrap">
        <svg viewBox="0 0 36 36" class="ring">
          <path class="ring-bg" d="M18 2 a 16 16 0 0 1 0 32 a 16 16 0 0 1 0 -32"></path>
          <path id="bhRing" class="ring-fg" stroke-dasharray="0,100"
                d="M18 2 a 16 16 0 0 1 0 32 a 16 16 0 0 1 0 -32"></path>
        </svg>
        <div class="ring-text" id="bhRingText">0%</div>
      </div>
      <div class="d-flex gap-2">
        <button class="btn btn-sm btn-outline-secondary" id="bnkDeclare">
          <i class="fa-solid fa-scale-balanced me-1"></i> Déclarer solde réel
        </button>
        <button class="btn btn-sm btn-outline-secondary" id="bnkExport">
          <i class="fa-solid fa-file-csv me-1"></i> Export CSV
        </button>
      </div>
    </div>
  </section>

  <!-- Filtres + tableau -->
  <section class="bank-grid">
    <aside class="bank-filters card-ios">
      <div class="card-hd"><h3><i class="fa-solid fa-sliders me-2"></i>Filtres</h3></div>
      <div class="card-bd vstack gap-3">
        <div>
          <label class="form-label small mb-1">Période</label>
          <div class="input-group">
            <input id="fltFrom" class="form-control form-control-sm flatpickr" placeholder="Du" />
            <span class="input-group-text">→</span>
            <input id="fltTo" class="form-control form-control-sm flatpickr" placeholder="Au" />
          </div>
        </div>

        <div>
          <label class="form-label small mb-1">Type</label>
          <select id="fltType" class="form-select form-select-sm">
            <option value="">Tous</option>
            <option value="income">Entrée</option>
            <option value="expense">Sortie</option>
            <option value="adjustment">Ajustement</option>
            <option value="invoice">Facture (auto)</option>
          </select>
        </div>

        <div>
          <label class="form-label small mb-1">Montant</label>
          <div class="input-group">
            <input id="fltMin" type="number" step="0.01" class="form-control form-control-sm" placeholder="Min">
            <span class="input-group-text">€</span>
          </div>
          <div class="input-group mt-1">
            <input id="fltMax" type="number" step="0.01" class="form-control form-control-sm" placeholder="Max">
            <span class="input-group-text">€</span>
          </div>
        </div>

        <div>
          <label class="form-label small mb-1">Recherche</label>
          <input id="fltQ" class="form-control form-control-sm" placeholder="Libellé, pièce jointe…">
        </div>

        <div class="d-grid">
          <button class="btn btn-primary btn-sm" id="btnApply"><i class="fa-solid fa-filter me-1"></i>Appliquer</button>
          <button class="btn btn-light btn-sm mt-1" id="btnReset"><i class="fa-solid fa-rotate-left me-1"></i>Réinitialiser</button>
        </div>
      </div>
    </aside>

    <section class="bank-table card-ios">
      <div class="card-hd d-flex align-items-center justify-content-between">
        <h3 class="mb-0"><i class="fa-solid fa-list"></i> Opérations</h3>
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-primary" id="btnAddTx">
            <i class="fa-regular fa-plus me-1"></i> Ajouter
            </button>
            <button class="btn btn-sm btn-outline-secondary" id="btnRefresh">
            <i class="fa-solid fa-rotate"></i>
            </button>
        </div>
        </div>

      <div class="card-bd">
        <div class="table-responsive">
          <table id="bankTable" class="table table-hover align-middle" style="width:100%">
            <thead>
              <tr>
                <th>Date</th>
                <th>Libellé</th>
                <th>Type</th>
                <th class="text-end">Montant</th>
                <th class="text-end">Solde</th>
                <th>Pièce</th>
              </tr>
            </thead>
            <tbody>
              <!-- rempli par JS -->
            </tbody>
          </table>
        </div>
      </div>
    </section>
  </section>
  <!-- Modal: Ajouter une opération -->
    <div class="modal fade" id="txAddModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="txAddForm" class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fa-regular fa-plus me-2"></i>Nouvelle opération</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body vstack gap-3">
            <input type="hidden" id="txId" name="id">
            <div>
            <label class="form-label small mb-1">Date</label>
            <input type="text" class="form-control flatpickr" id="txDate" name="op_date" placeholder="YYYY-MM-DD" required>
            </div>
            <div>
            <label class="form-label small mb-1">Libellé</label>
            <input type="text" class="form-control" id="txLabel" name="label" required>
            </div>
            <div class="row g-2">
            <div class="col-6">
                <label class="form-label small mb-1">Type</label>
                <select class="form-select" id="txType" name="type" required>
                <option value="expense">Sortie</option>
                <option value="income">Entrée</option>
                <option value="adjustment">Ajustement</option>
                <option value="invoice">Facture (auto)</option>
                </select>
            </div>
            <div class="col-6">
                <label class="form-label small mb-1">Montant (€)</label>
                <input type="number" step="0.01" class="form-control" id="txAmount" name="amount" required>
            </div>
            </div>
            <div>
            <label class="form-label small mb-1">ID du justificatif (facultatif)</label>
            <div class="input-group">
                <input type="number" class="form-control" id="txDocId" name="doc_id" placeholder="ex: 104">
                <a class="btn btn-outline-secondary" target="_blank" id="txDocLink" href="#" style="display:none">
                <i class="fa-solid fa-link"></i> Ouvrir
                </a>
            </div>
            <div class="form-text">Le lien ira vers <code>document.php?id=ID</code>.</div>
            </div>
            <div id="txDocPreview" class="tx-doc-preview d-none">
            <div class="tx-doc-preview-head">
                <i class="fa-regular fa-file-lines me-1"></i>
                <span id="txDocPreviewName" class="small text-truncate"></span>
            </div>
            <div class="tx-doc-preview-body">
                <img id="txDocPreviewImg" class="d-none" alt="Aperçu du document" />
                <iframe id="txDocPreviewFrame" class="d-none" title="Aperçu du document"></iframe>
                <div id="txDocPreviewEmpty" class="text-muted small d-none">Aperçu non disponible pour ce type de fichier.</div>
            </div>
            </div>
            <div>
            <label class="form-label small mb-1">Notes (facultatif)</label>
            <textarea class="form-control" id="txNotes" name="notes" rows="2"></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-light" data-bs-dismiss="modal" type="button">Annuler</button>
            <button class="btn btn-primary" type="submit">
            <span class="save-text"><i class="fa-regular fa-floppy-disk me-1"></i> Enregistrer</span>
            <span class="save-spin d-none"><i class="fa-solid fa-circle-notch fa-spin me-1"></i> Enregistrement…</span>
            </button>
        </div>
        </form>
    </div>
    </div>

</main>

<!-- Vendors -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr" defer></script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" defer></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js" defer></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js" defer></script>

<!-- App -->
<script src="js/bank.js?v=<?= @filemtime(__DIR__ . '/../js/bank.js') ?: 1 ?>" defer></script>
<?php include __DIR__.'/../footer.php'; ?>
</body>
</html>
