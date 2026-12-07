<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once 'db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId    = (int)$_SESSION['user_id'];
$userRight = $_SESSION['user_right'] ?? 'user';

// ---------- Appartement de l’utilisateur ----------
$sql  = "SELECT apartment_id FROM user_apartment WHERE user_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) die("Erreur de préparation (apartment): ".$conn->error);
$stmt->bind_param("i", $userId);
$stmt->execute();
$r   = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$r) die("Aucun appartement associé.");
$apartmentId = (int)$r['apartment_id'];

// ---------- Compteurs de l’appartement ----------
$sql = "SELECT wm.id AS meter_id, wm.reference, wm.description
        FROM water_meters wm
        JOIN apartment_water_meter awm ON wm.id = awm.water_meter_id
        WHERE awm.apartment_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) die("Erreur de préparation (compteurs): ".$conn->error);
$stmt->bind_param("i", $apartmentId);
$stmt->execute();
$water_meters = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- Semestre courant ----------
$current_year  = date("Y");
$current_month = date("n");
if ($current_month <= 6) {
    $semester_start = "$current_year-01-01";
    $semester_end   = "$current_year-06-30";
    $semester_label = "S1";
} else {
    $semester_start = "$current_year-07-01";
    $semester_end   = "$current_year-12-31";
    $semester_label = "S2";
}

// ---------- Override manuel du rappel eau ----------
$water_semester_declared = false;
if ($result = $conn->query("SHOW TABLES LIKE 'settings'")) {
    $hasSettings = $result->num_rows > 0;
    $result->close();
    if ($hasSettings) {
        $key = sprintf('water_%d_%s_declared', $current_year, $semester_label);
        $stmtDecl = $conn->prepare('SELECT `value` FROM settings WHERE `key` = ? LIMIT 1');
        if ($stmtDecl) {
            $stmtDecl->bind_param('s', $key);
            $stmtDecl->execute();
            $resDecl = $stmtDecl->get_result()->fetch_assoc();
            $stmtDecl->close();
            if ($resDecl && isset($resDecl['value']) && $resDecl['value'] !== '' && $resDecl['value'] !== '0') {
                $water_semester_declared = true;
            }
        }
    }
}

// ---------- Compteurs sans relevé ce semestre ----------
$missing_entries = [];
if (!$water_semester_declared) {
    foreach ($water_meters as $m) {
        $meter_id = (int)$m['meter_id'];

        $stmt2 = $conn->prepare("
            SELECT COUNT(*) AS count_readings,
                   MAX(reading_date) AS last_reading_date,
                   (SELECT meter_value
                      FROM water_consumption
                     WHERE water_meter_id = ?
                     ORDER BY reading_date DESC
                     LIMIT 1) AS last_meter_value
            FROM water_consumption
            WHERE water_meter_id = ? AND reading_date BETWEEN ? AND ?
        ");
        if (!$stmt2) {
            // En cas d'erreur de préparation, on ignore ce compteur
            continue;
        }
        $stmt2->bind_param("iiss", $meter_id, $meter_id, $semester_start, $semester_end);
        $stmt2->execute();
        $res2 = $stmt2->get_result()->fetch_assoc();
        $stmt2->close();

        if ((int)$res2['count_readings'] === 0) {
            $missing_entries[] = [
                "meter_id"          => $meter_id,
                "reference"         => $m['reference'],
                "description"       => $m['description'],
                "last_meter_value"  => $res2['last_meter_value'] ?: null,
                "last_reading_date" => $res2['last_reading_date'] ?: null,
                "missing_semesters" => $semester_label
            ];
        }
    }
}

// ---------- Documents NON LUS par l'utilisateur ----------
$limit = 8;

$sqlUnread = "
SELECT d.id, d.original_file_name, d.deposit_date, d.server_file_name,
       dt.type_name AS file_type, u.username AS deposer
FROM documents d
JOIN document_types dt  ON dt.id = d.file_type
JOIN users u            ON u.id  = d.user_id
JOIN document_apartment da ON da.document_id = d.id
JOIN user_apartment ua     ON ua.apartment_id = da.apartment_id AND ua.user_id = ?
LEFT JOIN user_document_views v
       ON v.document_id = d.id AND v.user_id = ?
WHERE d.is_deleted = 0
  AND v.document_id IS NULL
ORDER BY d.deposit_date DESC
LIMIT ?
";
$stmt = $conn->prepare($sqlUnread);
if ($stmt) {
    $stmt->bind_param("iii", $userId, $userId, $limit);
    $stmt->execute();
    $unreadDocuments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $unreadDocuments = [];
}

// Compteur global des non-lus (pour KPI)
$sqlUnreadCount = "
SELECT COUNT(*) AS cnt
FROM documents d
JOIN document_apartment da ON da.document_id = d.id
JOIN user_apartment ua     ON ua.apartment_id = da.apartment_id AND ua.user_id = ?
LEFT JOIN user_document_views v
       ON v.document_id = d.id AND v.user_id = ?
WHERE d.is_deleted = 0
  AND v.document_id IS NULL
";
$stmt = $conn->prepare($sqlUnreadCount);
if ($stmt) {
    $stmt->bind_param("ii", $userId, $userId);
    $stmt->execute();
    $unreadCount = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();
} else {
    $unreadCount = 0;
}

// ---------- 10 derniers documents visibles par l'utilisateur ----------
$sqlLatest = "
SELECT DISTINCT
  d.id,
  d.original_file_name,
  d.server_file_name,
  d.deposit_date,
  dt.type_name   AS file_type,
  u.username     AS deposer
FROM documents d
JOIN document_types    dt ON dt.id = d.file_type
JOIN users             u  ON u.id  = d.user_id
JOIN document_apartment da ON da.document_id = d.id
JOIN user_apartment     ua ON ua.apartment_id = da.apartment_id
WHERE ua.user_id = ? AND d.is_deleted = 0
ORDER BY d.deposit_date DESC, d.id DESC
LIMIT 10";
$stmt = $conn->prepare($sqlLatest);
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $latestDocs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $latestDocs = [];
}


// ---------- Messages non lus ----------
$sql = "
  SELECT m.id, m.title, m.message, m.created_at,
         m.sender_user_id,
         s.username AS sender_username,
         s.first_name, s.last_name,
         s.profile_picture AS avatar_url
  FROM user_messages m
  LEFT JOIN users s ON s.id = m.sender_user_id
  WHERE m.user_id = ? AND m.status = 'unread'
  ORDER BY m.id DESC
  LIMIT 5
";
$st = $conn->prepare($sql);
if ($st) {
    $st->bind_param('i', $userId);
    $st->execute();
    $unreadMsgs = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
} else {
    $unreadMsgs = [];
}

function display_name_msg($row) {
  $fn = $row['first_name'] ?? '';
  $ln = $row['last_name'] ?? '';
  $nm = trim("$fn $ln");
  return $nm !== '' ? $nm : ($row['sender_username'] ?? 'Message');
}


// ---------- Docs en attente de signature ----------
$q = "SELECT
        ds.document_id,
        d.original_file_name,
        GROUP_CONCAT(DISTINCT a.name ORDER BY a.name SEPARATOR ', ') AS apartments
      FROM document_signatures ds
      JOIN documents d       ON ds.document_id = d.id
      JOIN apartments a      ON ds.apartment_id = a.id
      JOIN user_apartment ua ON ds.apartment_id = ua.apartment_id
      WHERE ua.user_id = ? AND ds.signed_at IS NULL AND d.is_deleted = 0
      GROUP BY ds.document_id, d.original_file_name
      ORDER BY MIN(ds.created_at) ASC";
$stmt = $conn->prepare($q);
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $pendingDocuments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $pendingDocuments = [];
}

// Message "annonce" éventuel : on prend le premier message non lu comme source
$unreadMessage = $unreadMsgs[0] ?? null;

// ---------- Boot JSON pour le front ----------
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$boot = [
    'csrf' => $_SESSION['csrf_token'],
    'user' => ['id' => $userId, 'right' => $userRight, 'apartment_id' => $apartmentId],
    'missingEntries'   => $missing_entries,
    'unreadDocuments'  => $unreadDocuments,   // ← au lieu de 'documents'
    'pendingDocuments' => $pendingDocuments,
    'unreadMessage'    => $unreadMessage,
  ];

?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Espace Copro — Accueil</title>

  <!-- Bootstrap -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Fonts & Icons -->
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
  <!-- Vendors CSS -->
  <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.14/index.global.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css" rel="stylesheet">
  <link rel="stylesheet" href="css/flatpickr-theme.css">
  <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css" rel="stylesheet">
  <!-- GridStack (grille de widgets déplaçables / redimensionnables) -->
  <link href="https://cdn.jsdelivr.net/npm/gridstack@10.3.1/dist/gridstack.min.css" rel="stylesheet">

  <!-- App CSS (iOS‑style, contenu des widgets) -->
  <link href="css/home.css?v=<?= filemtime(__DIR__.'/css/home.css') ?>" rel="stylesheet" />
  <!-- App CSS (dashboard neuf : KPI, board, GridStack) -->
  <link href="css/dashboard.css?v=3" rel="stylesheet" />
</head>
<body>
  <?php include('header.php'); ?>

  <?php if (!empty($unreadMsgs)): ?>
    <section class="section container-xl">
      <div class="row g-3">
        <div class="col-12">
          <div class="card-ios msg-mini">
            <div class="mm-head">
              <div class="mm-title">
                <i class="fa-regular fa-envelope"></i>
                <span>Messages non lus</span>
                <span class="mm-badge"><?= count($unreadMsgs) ?></span>
              </div>
              <a class="mm-link" href="messages.php"><i class="fa-solid fa-inbox me-1"></i>Tout voir</a>
            </div>

            <div class="mm-list">
              <?php foreach ($unreadMsgs as $m):
                $name  = htmlspecialchars(display_name_msg($m));
                $title = htmlspecialchars($m['title'] ?? '(sans titre)');
                $text  = htmlspecialchars(mb_strimwidth($m['message'] ?? '', 0, 180, '…'));
                $time  = htmlspecialchars(date('d/m H:i', strtotime($m['created_at'] ?? 'now')));
                $avatar = htmlspecialchars($m['avatar_url'] ?? '');
              ?>
              <article class="mm-item is-unread" data-id="<?= (int)$m['id'] ?>">
                <div class="mm-av">
                  <?php if ($avatar): ?>
                    <img src="<?= htmlspecialchars($avatar) ?>" alt="" width="40" height="40" />
                  <?php else: $init = mb_strtoupper(mb_substr($name,0,1,'UTF-8')); ?>
                    <span class="mm-initial"><?= $init ?></span>
                  <?php endif; ?>
                </div>
                <div class="mm-body">
                  <div class="mm-row">
                    <strong class="mm-name"><?= $name ?></strong>
                    <span class="mm-time"><?= $time ?></span>
                  </div>
                  <div class="mm-titleline"><?= $title ?></div>
                  <div class="mm-text"><?= $text ?></div>
                </div>
                <div class="mm-actions">
                  <button class="btn btn-soft btn-sm js-reply" 
                          data-msgid="<?= (int)$m['id'] ?>"
                          data-to="<?= (int)($m['sender_user_id'] ?? 0) ?>"
                          data-title="<?= htmlspecialchars($m['title'] ?? '', ENT_QUOTES) ?>">
                    <i class="fa-solid fa-reply me-1"></i>
                  </button>
                  <button class="btn btn-ghost btn-sm text-success js-mark-seen" data-msgid="<?= (int)$m['id'] ?>">
                    <i class="fa-solid fa-check me-1"></i>
                  </button>
                </div>
              </article>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Modal réponse -->
    <div class="modal fade" id="replyModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <form id="replyForm" class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title"><i class="fa-solid fa-reply me-2"></i>Répondre</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <input type="hidden" name="original_message_id" id="replyMsgId">
            <div class="mb-2 small text-muted" id="replyContext"></div>
            <textarea class="form-control" name="reply" id="replyText" rows="5" placeholder="Votre réponse…"></textarea>
          </div>
          <div class="modal-footer">
            <button class="btn btn-light" data-bs-dismiss="modal" type="button">Annuler</button>
            <button class="btn btn-primary" type="submit"><i class="fa-regular fa-paper-plane me-1"></i>Envoyer</button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

  <!-- KPIs row -->
  <section class="dash-shell" style="padding-bottom:0">
    <div class="kpi-grid">

      <?php
      function kpi_card(int $val, string $icon, string $title, string $bgClass, ?string $href = null): string {
        if ($val <= 0) return '';
        $link = $href ? '<a class="stretched-link" href="'.htmlspecialchars($href, ENT_QUOTES).'" aria-label="'.htmlspecialchars($title, ENT_QUOTES).'"></a>' : '';
        return '
        <div class="kpi-tile">
          <div class="kpi-tile-icon '.$bgClass.'"><i class="'.$icon.'"></i></div>
          <div>
            <div class="kpi-tile-title">'.htmlspecialchars($title).'</div>
            <div class="kpi-tile-val">'.$val.'</div>
          </div>
          '.$link.'
        </div>';
      }


      $kpis = [];
      $kpis[] = kpi_card($unreadCount,            'fa-regular fa-file-lines', 'Docs non lus',          'bg-1', $unreadCount ? 'documents.php?unread=1' : null);
      $kpis[] = kpi_card(count($pendingDocuments),'fa-solid fa-pen-to-square','Signatures en attente', 'bg-2', count($pendingDocuments) ? '#signatureCard' : null);
      $kpis[] = kpi_card(count($missing_entries), 'fa-solid fa-gauge-high',   'Compteurs sans relevé', 'bg-3');
      $kpis[] = kpi_card(!empty($unreadMessage)?1:0, 'fa-regular fa-bell',    'Annonce non lue',       'bg-4');


      $kpis = array_filter($kpis); // retire les vides
      echo implode("\n", $kpis); ?>

    </div>
  </section>

  


  <!-- Tableau de bord (widgets déplaçables / redimensionnables — GridStack) -->
  <section class="dash-shell">
    <div class="board-toolbar">
      <div>
        <h2><i class="fa-solid fa-table-cells-large me-2"></i>Mon tableau de bord</h2>
        <p>Glissez un en-tête pour déplacer un widget, tirez son bord pour le redimensionner.</p>
      </div>
      <div class="board-toolbar-actions">
        <button type="button" id="widgetAddToggle" class="board-btn">
          <i class="fa-solid fa-plus"></i><span>Ajouter un widget</span>
        </button>
      </div>
    </div>

    <div class="grid-stack" id="widgetBoard">

      <div class="grid-stack-item" gs-id="calendar" gs-x="0" gs-y="0" gs-w="8" gs-h="11" gs-min-w="4" gs-min-h="6" data-cat="infos">
        <div class="grid-stack-item-content">
          <div class="card-ios">
            <div class="card-hd">
              <a class="card-link-head" href="calendar.php" aria-label="Ouvrir le calendrier">
                <h3><i class="fa-regular fa-calendar"></i> Calendrier</h3>
                <span class="head-caret" aria-hidden="true"></span>
              </a>
            </div>
            <div class="card-bd"><div id="calendar" class="fc-compact"></div></div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="water" gs-x="8" gs-y="0" gs-w="4" gs-h="11" gs-min-w="3" gs-min-h="5" data-cat="confort">
        <div class="grid-stack-item-content">
          <div class="card-ios waterCard" id="waterCard">
            <div class="card-hd">
              <a class="card-link-head" href="water_consumption.php" aria-label="Voir la consommation d’eau">
                <h3><i class="fa-solid fa-faucet-drip"></i> Consommation d’eau</h3>
                <span class="head-caret" aria-hidden="true"></span>
              </a>
            </div>
            <div class="card-bd"><canvas id="waterChart" height="180"></canvas></div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="electricity" gs-x="8" gs-y="11" gs-w="4" gs-h="9" gs-min-w="3" gs-min-h="5" data-cat="confort">
        <div class="grid-stack-item-content">
          <div class="card-ios electricityCard" id="electricityCard">
            <div class="card-hd">
              <a class="card-link-head" href="electricity_consumption.php" aria-label="Voir la consommation électrique">
                <h3><i class="fa-solid fa-bolt"></i> Électricité — parties communes</h3>
                <span class="head-caret" aria-hidden="true"></span>
              </a>
            </div>
            <div class="card-bd"><canvas id="electricityChart" height="180"></canvas></div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="latestDocs" gs-x="0" gs-y="11" gs-w="8" gs-h="9" gs-min-w="4" gs-min-h="5" data-cat="infos">
        <div class="grid-stack-item-content">
          <div class="card-ios">
            <div class="card-hd">
              <a class="card-link-head" href="documents.php" aria-label="Ouvrir le calendrier">
                <h3><i class="fa-regular fa-file-lines"></i> Derniers documents</h3>
                <span class="head-caret" aria-hidden="true"></span>
              </a>
            </div>
            <div class="card-bd">
              <div class="table-responsive">
                <table id="documentsTable" class="table table-hover align-middle mb-0" style="width:100%">
                  <thead>
                    <tr>
                      <th>Type</th>
                      <th class="col-doc-name">Nom</th>
                      <th>Déposé par</th>
                      <th>Le</th>
                      <th class="text-end">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php if (!empty($latestDocs)): ?>
                      <?php foreach ($latestDocs as $d): ?>
                        <tr>
                          <td><span class="badge bg-light text-dark"><?= htmlspecialchars($d['file_type']) ?></span></td>
                          <td class="col-doc-name text-truncate" title="<?= htmlspecialchars($d['original_file_name']) ?>">
                            <a href="document.php?id=<?= (int)$d['id'] ?>" class="text-decoration-none">
                              <?= htmlspecialchars($d['original_file_name']) ?>
                            </a>
                          </td>
                          <td><?= htmlspecialchars($d['deposer']) ?></td>
                          <td>
                            <?php
                              $dt = DateTime::createFromFormat('Y-m-d H:i:s', $d['deposit_date']);
                              echo $dt ? $dt->format('d/m/Y H:i') : htmlspecialchars($d['deposit_date']);
                            ?>
                          </td>
                          <td class="text-end">
                            <a class="btn btn-sm btn-outline-secondary me-1" href="document.php?id=<?= (int)$d['id'] ?>" title="Ouvrir">
                              <i class="fa-regular fa-eye"></i>
                            </a>
                            <?php
                              $href = (substr($d['server_file_name'],0,1)==='/' ? '' : '/') . $d['server_file_name'];
                            ?>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= htmlspecialchars($href) ?>" download title="Télécharger">
                              <i class="fa-solid fa-download"></i>
                            </a>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    <?php else: ?>
                      <tr>
                        <td colspan="5" class="text-muted small py-3">Aucun document récemment déposé.</td>
                      </tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="signatures" gs-x="0" gs-y="20" gs-w="4" gs-h="7" gs-min-w="3" gs-min-h="4" data-cat="infos">
        <div class="grid-stack-item-content">
          <div class="card-ios" id="signatureCard">
            <div class="card-hd d-flex align-items-center justify-content-between">
              <h3 class="mb-0"><i class="fa-solid fa-pen-to-square me-2"></i> Signatures en attente</h3>
              <span class="badge bg-primary" id="signatureCount"><?= count($pendingDocuments) ?></span>
            </div>
            <div class="card-bd">
              <ul class="list-group list-group-flush<?php if (empty($pendingDocuments)): ?> d-none<?php endif; ?>" id="signatureList">
                <?php foreach ($pendingDocuments as $doc): ?>
                <li class="list-group-item d-flex justify-content-between align-items-start gap-3">
                  <div class="flex-grow-1">
                    <div class="fw-semibold"><?= htmlspecialchars($doc['original_file_name']) ?></div>
                    <?php if (!empty($doc['apartments'])): ?>
                      <div class="text-muted small"><?= htmlspecialchars($doc['apartments']) ?></div>
                    <?php endif; ?>
                  </div>
                  <div class="btn-group btn-group-sm">
                    <a class="btn btn-outline-secondary" href="document.php?id=<?= (int)$doc['document_id'] ?>" title="Ouvrir">
                      <i class="fa-regular fa-eye"></i>
                    </a>
                    <a class="btn btn-primary js-open-signature" data-document="<?= (int)$doc['document_id'] ?>" href="sign_document.php?document_id=<?= (int)$doc['document_id'] ?>">
                      Signer
                    </a>
                  </div>
                </li>
                <?php endforeach; ?>
              </ul>
              <p class="text-muted small mb-0<?php if (!empty($pendingDocuments)): ?> d-none<?php endif; ?>" id="signatureEmpty">Aucune signature requise.</p>
            </div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="contacts" gs-x="4" gs-y="20" gs-w="4" gs-h="7" gs-min-w="3" gs-min-h="4" data-cat="infos">
        <div class="grid-stack-item-content">
          <div class="card-ios">
            <div class="card-hd">
              <h3><i class="fa-solid fa-address-book"></i> Contacts utiles</h3>
            </div>
            <div class="card-bd">
              <div class="contacts-toolbar mb-2">
                <input type="search" id="contactsSearch" class="form-control form-control-sm" placeholder="Rechercher un contact…">
                <div id="contactsCats" class="contacts-cats mt-2"></div>
              </div>
              <div id="contactsGrid" class="contacts-grid"></div>
            </div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="bank" gs-x="8" gs-y="20" gs-w="4" gs-h="7" gs-min-w="3" gs-min-h="4" data-cat="infos">
        <div class="grid-stack-item-content">
          <div class="card-ios bank-card" id="bankCard">
            <div class="card-hd">
              <a class="card-link-head" href="bank.php" aria-label="Ouvrir le compte bancaire">
                <h3><i class="fa-solid fa-building-columns"></i> Compte bancaire</h3>
                <span class="head-caret"></span>
              </a>
              <div class="d-flex align-items-center gap-2">
                <button class="btn btn-sm btn-outline-secondary" id="bankSubBtn" title="M’abonner aux nouvelles factures">
                  <i class="fa-regular fa-bell"></i>
                </button>
                <button class="btn btn-sm btn-outline-secondary" id="bankManualBtn" title="Déclarer un solde réel">
                  <i class="fa-solid fa-scale-balanced me-1"></i> Déclarer
                </button>
                <button class="btn btn-sm btn-outline-secondary" id="bankRefresh" title="Rafraîchir">
                  <i class="fa-solid fa-rotate"></i>
                </button>
              </div>
            </div>
            <div class="card-bd">
              <div class="bank-row">
                <div class="bank-balance">
                  <div class="bank-amount">
                    <span id="bankAmount">—</span> €
                  </div>
                  <div class="bank-sub text-muted small">
                    <span>Calculé</span> •
                    <span>Écart <strong id="bankDelta">—</strong></span>
                    <span class="ms-2 badge" id="bankStatus">—</span>
                  </div>
                </div>
                <div class="bank-gauge">
                  <svg viewBox="0 0 36 36" class="ring">
                    <path class="bg" d="M18 2.0845
                        a 15.9155 15.9155 0 0 1 0 31.831
                        a 15.9155 15.9155 0 0 1 0 -31.831"/>
                    <path class="fg" id="bankRing" stroke-dasharray="0, 100"
                          d="M18 2.0845
                          a 15.9155 15.9155 0 0 1 0 31.831
                          a 15.9155 15.9155 0 0 1 0 -31.831"/>
                    <text x="18" y="20.35" class="ring-text" id="bankRingText">—%</text>
                  </svg>
                </div>
              </div>

              <div class="bank-last small text-muted">
                <span>Dernière déclaration : <span id="bankManualWhen">—</span></span>
                <span class="ms-2">Seuil alerte : <strong id="bankThreshold">— €</strong></span>
              </div>

              <div class="bank-list" id="bankLastTx">
                <!-- 3 dernières transactions -->
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="transport" gs-x="0" gs-y="27" gs-w="4" gs-h="9" gs-min-w="3" gs-min-h="5" data-cat="transport">
        <div class="grid-stack-item-content">
          <div class="card-ios" id="transportCard">
            <div class="card-hd">
              <h3>🚆 Transports</h3>
              <span class="tr-stamp" id="trUpdated" title="Dernière mise à jour des horaires"></span>
              <div class="tr-hd-actions">
                <button type="button" class="tr-iconbtn" id="trEdit" title="Réorganiser / supprimer" aria-pressed="false" hidden><i class="fa-solid fa-pen"></i></button>
                <button type="button" class="tr-iconbtn" id="trRefresh" title="Actualiser"><i class="fa-solid fa-rotate"></i></button>
                <button type="button" class="tr-addbtn" id="trAdd"><i class="fa-solid fa-plus"></i><span>Ligne</span></button>
              </div>
            </div>
            <div class="card-bd">
              <div id="trBoard" class="tr-board"></div>
            </div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="weather" gs-x="4" gs-y="27" gs-w="4" gs-h="9" gs-min-w="3" gs-min-h="5" data-cat="confort">
        <div class="grid-stack-item-content">
          <div class="card-ios weather-card" id="weatherCard"
              data-lat="48.795846" data-lon="2.285273">
            <div class="wc-bg"></div>
            <div class="wc-hd">
              <div class="wc-left">
                <div class="wc-place">
                  <i class="fa-solid fa-location-dot me-1"></i>
                  <span class="wc-city">Local</span>
                </div>
                <div class="wc-time small text-muted"></div>
              </div>
              <div class="wc-actions">
                <button class="btn btn-sm btn-outline-light wc-geo" title="Géolocaliser">
                  <i class="fa-solid fa-crosshairs"></i>
                </button>
                <button class="btn btn-sm btn-outline-light wc-unit" title="Basculer °C/°F">°C</button>
                <button class="btn btn-sm btn-outline-light wc-reload" title="Rafraîchir">
                  <i class="fa-solid fa-rotate"></i>
                </button>
              </div>
            </div>

            <div class="wc-body">
              <div class="wc-now">
                <div class="wc-icon" aria-hidden="true"></div>
                <div class="wc-temp">
                  <div class="wc-t-main">
                    <span class="wc-t">--</span><span class="wc-unit-suffix">°C</span>
                  </div>
                  <div class="wc-desc text-muted">—</div>
                </div>
                <div class="wc-minmax">
                  <div class="wc-chip"><i class="fa-solid fa-arrow-down"></i> <span class="wc-min">--</span>°</div>
                  <div class="wc-chip"><i class="fa-solid fa-arrow-up"></i> <span class="wc-max">--</span>°</div>
                </div>
              </div>

              <div class="wc-meta small">
                <div><i class="fa-solid fa-wind me-1"></i>Vent <span class="wc-wind">--</span> km/h</div>
                <div><i class="fa-solid fa-umbrella me-1"></i>Pluie <span class="wc-pop">--</span>%</div>
                <div><i class="fa-regular fa-sun me-1"></i>Lever <span class="wc-sunrise">--:--</span></div>
                <div><i class="fa-regular fa-moon me-1"></i>Coucher <span class="wc-sunset">--:--</span></div>
              </div>

              <div class="wc-chart">
                <canvas id="weatherSpark" height="100"></canvas>
              </div>

              <div class="wc-days" id="weatherDays"><!-- 7 puces J+ --></div>
            </div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="rss" gs-x="8" gs-y="27" gs-w="4" gs-h="9" gs-min-w="3" gs-min-h="5" data-cat="infos">
        <div class="grid-stack-item-content">
          <div class="card-ios rss-card">
            <div class="card-hd">
              <div class="d-flex align-items-center justify-content-between w-100">
                <a class="card-link-head" href="https://www.fontenay-aux-roses.fr/actualites" target="_blank" rel="noopener">
                  <h3><i class="fa-solid fa-rss"></i> Actus de la Ville</h3>
                  <span class="head-caret"></span>
                </a>
                <div class="d-flex align-items-center gap-2">
                  <input id="rssSearch" class="form-control form-control-sm" placeholder="Rechercher…" style="width: 220px;">
                  <button id="rssRefresh" class="btn btn-sm btn-outline-secondary" title="Rafraîchir">
                    <i class="fa-solid fa-rotate"></i>
                  </button>
                </div>
              </div>
            </div>
            <div class="card-bd">
              <div class="rss-scroll">
                <div id="rssList" class="rss-list"></div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="trash" gs-x="0" gs-y="36" gs-w="4" gs-h="5" gs-min-w="3" gs-min-h="3" data-cat="confort">
        <div class="grid-stack-item-content">
          <div class="card-ios">
            <div class="card-hd"><h3>🗑️ Poubelles à sortir demain</h3></div>
            <div class="card-bd"><div id="trash-cards" class="trash-list"></div></div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="announce" gs-x="4" gs-y="36" gs-w="4" gs-h="5" gs-min-w="3" gs-min-h="3" data-cat="infos">
        <div class="grid-stack-item-content">
          <div class="card-ios">
            <div class="card-hd"><h3><i class="fa-solid fa-bullhorn"></i> Annonces</h3></div>
            <div class="card-bd"><div id="announcement" class="announce"></div></div>
          </div>
        </div>
      </div>

      <div class="grid-stack-item" gs-id="calc" gs-x="8" gs-y="36" gs-w="4" gs-h="10" gs-min-w="3" gs-min-h="6" data-cat="outils">
        <div class="grid-stack-item-content">
          <div class="card-ios calc-card">
            <div class="card-hd">
              <div class="d-flex align-items-center justify-content-between w-100">
                <h3><i class="fa-solid fa-calculator"></i> Calculette</h3>
                <div class="d-flex align-items-center gap-2">
                  <button class="btn btn-sm btn-outline-secondary" id="calcToggleHistory" title="Historique">
                    <i class="fa-regular fa-clock"></i>
                  </button>
                  <button class="btn btn-sm btn-outline-secondary" id="calcClearHistory" title="Vider l’historique">
                    <i class="fa-regular fa-trash-can"></i>
                  </button>
                </div>
              </div>
            </div>
            <div class="card-bd">
              <div class="calc-ios" id="calcWidget" data-user="<?= (int)$userId ?>">
                <div class="calc-display">
                  <div class="calc-sub" id="calcSub"> </div>
                  <div class="calc-main" id="calcMain">0</div>
                </div>

                <div class="calc-body">
                  <div class="calc-pad">
                    <!-- rangée 1 -->
                    <button class="calc-key util" data-key="AC">AC</button>
                    <button class="calc-key util" data-key="±">±</button>
                    <button class="calc-key util" data-key="%">%</button>
                    <button class="calc-key op"   data-key="÷">÷</button>
                    <!-- rangée 2 -->
                    <button class="calc-key" data-key="7">7</button>
                    <button class="calc-key" data-key="8">8</button>
                    <button class="calc-key" data-key="9">9</button>
                    <button class="calc-key op" data-key="×">×</button>
                    <!-- rangée 3 -->
                    <button class="calc-key" data-key="4">4</button>
                    <button class="calc-key" data-key="5">5</button>
                    <button class="calc-key" data-key="6">6</button>
                    <button class="calc-key op" data-key="−">−</button>
                    <!-- rangée 4 -->
                    <button class="calc-key" data-key="1">1</button>
                    <button class="calc-key" data-key="2">2</button>
                    <button class="calc-key" data-key="3">3</button>
                    <button class="calc-key op" data-key="+">+</button>
                    <!-- rangée 5 -->
                    <button class="calc-key zero" data-key="0">0</button>
                    <button class="calc-key" data-key=",">,</button>
                    <button class="calc-key eq" data-key="=">=</button>
                  </div>

                  <div class="calc-history" id="calcHistory" aria-hidden="true">
                    <div class="hist-head">
                      <span><i class="fa-regular fa-clock me-1"></i> Historique</span>
                      <button class="btn btn-sm btn-outline-light" id="calcCloseHistory">
                        <i class="fa-regular fa-circle-xmark"></i>
                      </button>
                    </div>
                    <ul class="hist-list" id="calcHistList"></ul>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </section>

  <!-- Signature modal : plein écran, la page de signature porte ses propres actions -->
  <div class="modal fade" id="signatureModal" tabindex="-1" aria-label="Signature du document" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen">
      <div class="modal-content sign-modal">
        <iframe id="signatureFrame" src="about:blank" title="Signature du document"></iframe>
      </div>
    </div>
  </div>

  <!-- Document modal -->
  <div class="modal fade" id="modalDocumentViewer" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen">
      <div class="modal-content modal-ios">
        <div class="modal-header border-0">
          <button class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-0">
          <iframe id="iframeDocumentViewer" src="" frameborder="0" style="width:100%;height:100vh;border:0;"></iframe>
        </div>
      </div>
    </div>
  </div>

  <!-- Event modal -->
  <div class="modal fade modal-event" id="eventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content modal-ios">
        <div class="modal-header">
          <div class="d-flex align-items-center gap-2">
            <span class="ev-badge"></span>
            <h5 class="modal-title">Nouvel événement</h5>
          </div>
          <button class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <form id="eventForm" class="row g-3" enctype="multipart/form-data" novalidate>
            <div class="col-12">
              <div class="form-floating has-icon">
                <input type="text" class="form-control" id="eventName" name="eventName" placeholder=" " required>
                <label for="eventName"><i class="fa-regular fa-note-sticky me-1"></i> Titre</label>
                <div class="invalid-feedback">Le titre est requis.</div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating has-icon">
                <input type="text" class="form-control flatpickr" id="startDate" name="startDate" placeholder=" " required>
                <label for="startDate"><i class="fa-regular fa-calendar me-1"></i> Début</label>
                <div class="invalid-feedback">La date de début est requise.</div>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-floating has-icon">
                <input type="text" class="form-control flatpickr" id="endDate" name="endDate" placeholder=" " required>
                <label for="endDate"><i class="fa-regular fa-calendar me-1"></i> Fin</label>
                <div class="invalid-feedback">La date de fin est requise.</div>
              </div>
            </div>
            <div class="col-12">
              <div class="form-floating">
                <textarea class="form-control" id="eventDescription" name="eventDescription" style="height: 90px" placeholder=" "></textarea>
                <label for="eventDescription">Description (facultatif)</label>
              </div>
            </div>
            <div class="col-12">
              <label class="form-label mb-1">Pièces jointes (PDF)</label>
              <div id="dropZone" class="dropzone dz-modern" role="button">
                <i class="fa-regular fa-file-pdf me-2"></i> Glissez vos PDF ici ou cliquez pour sélectionner
                <input type="file" id="files" name="files[]" class="d-none" accept=".pdf" multiple>
              </div>
              <ul id="fileList" class="list-group list-group-flush mt-2"></ul>
            </div>
            <input type="hidden" id="userId" name="userId" value="<?= htmlspecialchars($userId, ENT_QUOTES) ?>">
          </form>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline-light" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" id="saveEventButton">
            <span class="save-text"><i class="fa-solid fa-floppy-disk me-1"></i> Enregistrer</span>
            <span class="save-spin d-none"><i class="fa-solid fa-circle-notch fa-spin me-1"></i> Enregistrement…</span>
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- Widget store modal -->
  <div class="modal fade" id="widgetStoreModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content modal-ios">
        <div class="modal-header">
          <div class="d-flex align-items-center gap-2">
            <span class="ev-badge"></span>
            <h5 class="modal-title">Bibliothèque de widgets</h5>
          </div>
          <button class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-0">
          <div class="ws-store">
            <aside class="ws-store-sidebar">
              <nav class="ws-store-nav">
                <button type="button" class="ws-cat is-active" data-filter="all">Tous les widgets</button>
                <button type="button" class="ws-cat" data-filter="infos">Informations</button>
                <button type="button" class="ws-cat" data-filter="transport">Transports</button>
                <button type="button" class="ws-cat" data-filter="confort">Confort</button>
                <button type="button" class="ws-cat" data-filter="outils">Outils</button>
              </nav>
            </aside>
            <div class="ws-store-main">
              <div class="ws-search">
                <span class="ws-search-ico"><i class="fa-solid fa-magnifying-glass"></i></span>
                <input type="search" id="widgetStoreSearch" class="ws-search-input" placeholder="Rechercher des widgets">
              </div>
              <div class="ws-store-content">
                <div id="widgetStoreGrid" class="ws-cards"></div>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn btn-outline-light" data-bs-dismiss="modal">Annuler</button>
          <button class="btn btn-primary" id="widgetStoreApply">Appliquer</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Boot JSON pour le JS -->
  <!-- Ajout d'un favori transport (ligne → arrêt → sens) -->
  <div class="modal fade tr-modal" id="trAddModal" tabindex="-1" aria-labelledby="trAddTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down">
      <div class="modal-content">
        <div class="modal-header">
          <button type="button" class="tr-back" id="trBack" aria-label="Étape précédente" hidden><i class="fa-solid fa-arrow-left"></i></button>
          <div class="tr-modal__titles">
            <h5 class="modal-title" id="trAddTitle">Ajouter une ligne</h5>
            <ol class="tr-steps" aria-label="Étapes"><li class="is-on">Ligne</li><li>Arrêt</li><li>Sens</li></ol>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
        </div>
        <div class="modal-body" id="trBody"></div>
        <div class="modal-footer" id="trFoot" hidden>
          <button type="button" class="tr-save" id="trSave"><i class="fa-solid fa-star"></i> Ajouter aux favoris</button>
        </div>
      </div>
    </div>
  </div>

  <script id="boot-data" type="application/json">
<?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
  </script>

  <!-- Vendors JS -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/fr.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.14/index.global.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js" defer></script>
  <script src="https://code.jquery.com/jquery-3.7.1.min.js" defer></script>
  <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js" defer></script>
  <script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js" defer></script>
  <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js" defer></script>
  <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.bootstrap5.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/animejs@3.2.2/lib/anime.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/gridstack@10.3.1/dist/gridstack-all.js" defer></script>

  <!-- App JS -->
  <script src="js/home.js?v=<?= filemtime(__DIR__.'/js/home.js') ?>" defer></script>
  <script src="js/transport_widget.js?v=<?= filemtime(__DIR__.'/js/transport_widget.js') ?>" defer></script>
  <script src="js/dashboard.js?v=<?= filemtime(__DIR__.'/js/dashboard.js') ?>" defer></script>

<?php include('footer.php'); ?>
</body>
</html>
