<?php
// api/fund_call_pdf.php — génère un PDF d'appel de fonds pour un appartement
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
  if (($_SESSION['user_right'] ?? '') !== 'admin') {
    http_response_code(403); echo json_encode(['ok'=>false,'error'=>'forbidden']); exit;
  }
  if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf'] ?? '')) {
    http_response_code(400); echo json_encode(['ok'=>false,'error'=>'csrf']); exit;
  }

  $root = dirname(__DIR__, 1);
  require_once $root.'/db.php';
  require_once $root.'/lib/funds_call_helpers.php';
  require_once $root.'/vendor/autoload.php';

  $pid = (int)($_POST['period_id'] ?? 0);
  $aid = (int)($_POST['apartment_id'] ?? 0);
  if ($pid <= 0 || $aid <= 0) {
    echo json_encode(['ok'=>false,'error'=>'params']); exit;
  }

  $opts = [];
  foreach (['target_date','last_water_start','last_water_end','last_water_amount','macif_annual','edf_monthly','water_total'] as $k) {
    if (isset($_POST[$k]) && $_POST[$k] !== '') $opts[$k] = $_POST[$k];
  }
  $solde = isset($_POST['solde']) ? (float)$_POST['solde'] : 0.0;

  $data = fund_call_forecast($conn, $pid, $opts);
  $period = $data['period'] ?? [];
  $apartments = $data['apartments'] ?? [];

  $ap = null;
  foreach ($apartments as $a) {
    if ((int)$a['id'] === $aid) { $ap = $a; break; }
  }
  if (!$ap) { echo json_encode(['ok'=>false,'error'=>'apartment']); exit; }

  $year = (int)($period['year'] ?? date('Y'));
  $sem  = (string)($period['sem_label'] ?? '');
  $label = (string)($period['label'] ?? '');
  $due = (string)($period['due_date'] ?? '');

  $recip = $ap['recipients'][0] ?? null;
  $attn = $recip ? ($recip['full_name'] ?: trim(($recip['first_name'] ?? '').' '.($recip['last_name'] ?? ''))) : '';

  $fmtEur = function($v){ return number_format((float)$v, 2, ',', ' ').' €'; };
  $txt = function($s){ return iconv('UTF-8', 'ISO-8859-1//TRANSLIT', (string)$s); };

  $pdf = new FPDF();
  $pdf->AddPage();
  $pdf->SetAutoPageBreak(true, 18);

  // Header
  $pdf->SetFillColor(15, 183, 183);
  $pdf->Rect(10, 10, 190, 14, 'F');
  $pdf->SetTextColor(255, 255, 255);
  $pdf->SetFont('Arial', 'B', 12);
  $pdf->SetXY(12, 12.5);
  $pdf->Cell(0, 8, $txt('Copropriété ' . COPRO_NAME . ' — Appel de fonds'), 0, 1);

  $pdf->SetTextColor(15, 32, 49);
  $pdf->SetFont('Arial', 'B', 14);
  $pdf->SetXY(10, 28);
  $pdf->Cell(0, 8, $txt("Appartement n°".$ap['id']." — ".$ap['name']), 0, 1);

  $pdf->SetFont('Arial', '', 11);
  if ($attn !== '') {
    $pdf->Cell(0, 6, $txt("À l'attention de $attn"), 0, 1);
  }
  $pdf->Cell(0, 6, $txt("Objet : Provision de charges pour le $sem $year"), 0, 1);
  if ($label !== '') $pdf->Cell(0, 6, $txt("Référence : $label"), 0, 1);
  if ($due !== '') $pdf->Cell(0, 6, $txt("Échéance : ".date('d/m/Y', strtotime($due))), 0, 1);
  $pdf->Ln(3);

  // Table
  $pdf->SetFillColor(240, 245, 251);
  $pdf->SetTextColor(15, 32, 49);
  $pdf->SetFont('Arial', 'B', 10);
  $w = [80, 30, 45, 30];
  $pdf->Cell($w[0], 8, $txt('POSTES À RÉPARTIR'), 1, 0, 'L', true);
  $pdf->Cell($w[1], 8, $txt('MONTANT'), 1, 0, 'R', true);
  $pdf->Cell($w[2], 8, $txt('BASE DE RÉPARTITION'), 1, 0, 'L', true);
  $pdf->Cell($w[3], 8, $txt('QUOTE-PART'), 1, 1, 'R', true);

  $overrides = [];
  $customLines = [];
  if (isset($_POST['overrides'])) {
    $tmp = json_decode((string)$_POST['overrides'], true);
    if (is_array($tmp)) {
      foreach ($tmp as $o) {
        if (!empty($o['code'])) $overrides[$o['code']] = $o;
      }
    }
  }
  if (isset($_POST['custom_lines'])) {
    $tmp = json_decode((string)$_POST['custom_lines'], true);
    if (is_array($tmp)) $customLines = $tmp;
  }
  $pdf->SetFont('Arial', '', 10);
  $totalPrev = 0.0;
  foreach (($ap['lines'] ?? []) as $line) {
    $code = $line['code'] ?? '';
    $ov = $code && isset($overrides[$code]) ? $overrides[$code] : null;
    $label = $ov['label'] ?? ($line['label'] ?? '');
    $share = isset($ov['share']) ? (float)$ov['share'] : (float)($line['share'] ?? 0);
    $baseLabel = trim(($line['base_label'] ?? '').' '.(($line['base'] ?? null) !== null ? '('.number_format((float)$line['base'], 2, ',', ' ').')' : ''));
    $pdf->Cell($w[0], 7, $txt($label), 1);
    $pdf->Cell($w[1], 7, $txt($fmtEur($line['total'] ?? 0)), 1, 0, 'R');
    $pdf->Cell($w[2], 7, $txt($baseLabel), 1);
    $pdf->Cell($w[3], 7, $txt($fmtEur($share)), 1, 1, 'R');
    $totalPrev += $share;
  }
  foreach ($customLines as $cl) {
    $label = trim((string)($cl['label'] ?? 'Ligne libre'));
    $amount = isset($cl['amount']) ? (float)$cl['amount'] : 0.0;
    $pdf->Cell($w[0], 7, $txt($label), 1);
    $pdf->Cell($w[1], 7, $txt($fmtEur($amount)), 1, 0, 'R');
    $pdf->Cell($w[2], 7, $txt('Libre'), 1);
    $pdf->Cell($w[3], 7, $txt($fmtEur($amount)), 1, 1, 'R');
    $totalPrev += $amount;
  }
  $totalCall = $totalPrev + $solde;

  $pdf->SetFont('Arial', 'B', 10);
  $pdf->Cell($w[0], 7, $txt('TOTAL DÉPENSES PRÉVISIONNELLES'), 1);
  $pdf->Cell($w[1], 7, '', 1);
  $pdf->Cell($w[2], 7, '', 1);
  $pdf->Cell($w[3], 7, $txt($fmtEur($totalPrev)), 1, 1, 'R');

  $pdf->SetFont('Arial', '', 10);
  $pdf->Cell($w[0], 7, $txt('SOLDE '.($year-1)), 1);
  $pdf->Cell($w[1], 7, '', 1);
  $pdf->Cell($w[2], 7, '', 1);
  $pdf->Cell($w[3], 7, $txt($fmtEur($solde)), 1, 1, 'R');

  $pdf->SetFont('Arial', 'B', 10);
  $pdf->Cell($w[0], 7, $txt("TOTAL DE L'APPEL"), 1);
  $pdf->Cell($w[1], 7, '', 1);
  $pdf->Cell($w[2], 7, '', 1);
  $pdf->Cell($w[3], 7, $txt($fmtEur($totalCall)), 1, 1, 'R');

  // Sauvegarde du PDF
  $dir = $root.'/documents';
  if (!is_dir($dir)) mkdir($dir, 0775, true);
  $safeLabel = preg_replace('/[^A-Za-z0-9_\\-]+/', '_', $label ?: ('appel_'.$year));
  $fileName = $safeLabel.'_apt_'.$aid.'.pdf';
  $serverPath = 'documents/'.uniqid('fund_call_', true).'.pdf';
  $absPath = $root.'/'.$serverPath;
  $pdf->Output('F', $absPath);

  // Enregistrement document
  $userId = (int)($_SESSION['user_id'] ?? 0);
  $docType = 8; // Provision de charge

  $conn->begin_transaction();
  $stmt = $conn->prepare("INSERT INTO documents (original_file_name, server_file_name, deposit_date, user_id, file_type) VALUES (?,?,NOW(),?,?)");
  $stmt->bind_param('ssii', $fileName, $serverPath, $userId, $docType);
  $stmt->execute();
  $docId = (int)$stmt->insert_id;
  $stmt->close();

  $stmtA = $conn->prepare("INSERT INTO document_apartment (document_id, apartment_id) VALUES (?,?)");
  $stmtA->bind_param('ii', $docId, $aid);
  $stmtA->execute();
  $stmtA->close();

  $conn->commit();

  echo json_encode([
    'ok'=>true,
    'document_id'=>$docId,
    'file_url'=>'/'.$serverPath,
    'view_url'=>'document.php?id='.$docId
  ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  error_log('[fund_call_pdf] '.$e->getMessage());
  if (isset($conn)) {
    $conn->rollback();
  }
  http_response_code(500);
  echo json_encode(['ok'=>false,'error'=>'server_error','hint'=>$e->getMessage()]);
}
