<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
  if (($_SESSION['user_right'] ?? '') !== 'admin') {
    http_response_code(403); echo json_encode(['ok'=>false,'error'=>'forbidden']); exit;
  }

  // db.php à la racine du site (../ depuis /api)
  $root = dirname(__DIR__, 1);
  require_once $root.'/db.php';

  $period_id = isset($_GET['period_id']) ? (int)$_GET['period_id'] : 0;
  $usePrevYear = isset($_GET['prev_year']) && (string)$_GET['prev_year'] === '1';
  if ($period_id <= 0) { echo json_encode(['ok'=>true,'items'=>[]]); exit; }

  // Récupère la période
  $stmt = $conn->prepare("SELECT id, label, start_date, end_date FROM fund_periods WHERE id=? LIMIT 1");
  $stmt->bind_param('i', $period_id);
  $stmt->execute();
  $p = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if (!$p) { echo json_encode(['ok'=>true,'items'=>[]]); exit; }

  $ps = $p['start_date'];
  $pe = $p['end_date'];

  if ($usePrevYear) {
    $psDt = new DateTimeImmutable($ps);
    $peDt = new DateTimeImmutable($pe);
    $ps = $psDt->modify('-1 year')->format('Y-m-d');
    $pe = $peDt->modify('-1 year')->format('Y-m-d');
  }

  // On prend les factures qui "chevauchent" la période :
  // (s_start <= pe) AND (s_end >= ps)
  // Si s_start/s_end NULL -> fallback = date_facture
  // On répare les inversions s_start > s_end
  $sql = "
    SELECT
      f.id, f.`type`, f.emetteur, f.poste, f.date_facture,
      f.service_start, f.service_end, f.montant, f.qty, f.imputable, f.notes, f.created_at,
      f.document_id, f.validated,
      d.server_file_name, d.original_file_name, d.file_type, d.is_deleted
    FROM factures f
    LEFT JOIN documents d ON d.id = f.document_id
    WHERE f.`type`='facture'
      AND (
        COALESCE(f.service_start, f.date_facture) <= ?
        AND COALESCE(f.service_end,   f.date_facture) >= ?
      )
    ORDER BY f.date_facture DESC, f.id DESC
  ";
  $stmt = $conn->prepare($sql);
  $stmt->bind_param('ss', $pe, $ps);
  $stmt->execute();
  $res = $stmt->get_result();

  $items = [];
  while ($f = $res->fetch_assoc()) {
    // Normalise les dates de service
    $s = $f['service_start'] ?: $f['date_facture'];
    $e = $f['service_end']   ?: $f['date_facture'];
    if ($s && $e && $s > $e) { [$s,$e] = [$e,$s]; } // inversion -> swap

    // Poste normalisé si vide
    $poste = trim((string)$f['poste']);
    if ($poste === '') {
      $em = strtolower((string)$f['emetteur']);
      if (str_contains($em, 'veolia')) $poste = 'eau';
      elseif (str_contains($em, 'edf')) $poste = 'electricite';
      elseif (str_contains($em, 'macif')) $poste = 'assurance';
      else $poste = 'autre';
    }

    $docUrl = null;
    $docName = null;
    $docExt = null;
    if (!empty($f['document_id']) && (int)$f['is_deleted'] === 0) {
      $docName = $f['original_file_name'];
      $docExt = strtolower(pathinfo((string)$docName, PATHINFO_EXTENSION));
      $docPath = (string)($f['server_file_name'] ?? '');
      if ($docPath !== '') {
        $docUrl = '/'.ltrim($docPath, '/');
      }
    }

    $items[] = [
      'id'            => (int)$f['id'],
      'emetteur'      => $f['emetteur'],
      'poste'         => $poste,
      'date_facture'  => $f['date_facture'],
      'service_start' => $s,
      'service_end'   => $e,
      'montant'       => (float)$f['montant'],
      'qty'           => $f['qty'] !== null ? (float)$f['qty'] : null,
      'imputable'     => $f['imputable'],
      'notes'         => $f['notes'],
      'validated'     => (int)($f['validated'] ?? 0),
      'include'       => (int)($f['validated'] ?? 0),
      'document_id'   => $f['document_id'] !== null ? (int)$f['document_id'] : null,
      'doc_url'       => $docUrl,
      'doc_name'      => $docName,
      'doc_ext'       => $docExt,
    ];
  }
  $stmt->close();

  echo json_encode(['ok'=>true,'items'=>$items]);
} catch (Throwable $e) {
  error_log('[factures_list] '.$e->getMessage());
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'server_error','hint'=>$e->getMessage()]);
}
