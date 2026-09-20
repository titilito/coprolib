<?php
// api/bank_tx_search.php — MySQLi avec $conn, sans colonne "type" en DB
declare(strict_types=1);
ini_set('display_errors','1'); ini_set('display_startup_errors','1'); error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../db.php'; // adapte si besoin

try {
  if (!isset($conn) || !($conn instanceof mysqli)) {
    throw new RuntimeException('Database not initialized ($conn is null)');
  }

  // ---- Inputs
  $from = trim($_GET['from'] ?? '');
  $to   = trim($_GET['to']   ?? '');
  $type = trim($_GET['type'] ?? ''); // sera géré CÔTÉ PHP ('income'|'expense'|'adjustment'|'invoice' -> on ne gère que income/expense ici)
  $q    = trim($_GET['q']    ?? '');
  $min  = trim($_GET['min']  ?? '');
  $max  = trim($_GET['max']  ?? '');

  // ---- Build SQL (SEULEMENT colonnes existantes)
  // D'après /api/bank_tx_list.php on a au moins: id, op_date, label, amount
  $sql = "SELECT id, op_date, label, amount FROM bank_transactions WHERE 1=1";
  $types = '';
  $params = [];

  if ($from !== '') { $sql .= " AND op_date >= ?"; $types .= 's'; $params[] = $from; }
  if ($to   !== '') { $sql .= " AND op_date <= ?"; $types .= 's'; $params[] = $to; }
  if ($q    !== '') { $sql .= " AND label LIKE ?";  $types .= 's'; $params[] = '%'.$q.'%'; }
  if ($min !== '' && is_numeric($min)) { $sql .= " AND amount >= ?"; $types .= 'd'; $params[] = (float)$min; }
  if ($max !== '' && is_numeric($max)) { $sql .= " AND amount <= ?"; $types .= 'd'; $params[] = (float)$max; }

  // Tri ASC pour calcul du solde cumulatif
  $sql .= " ORDER BY op_date ASC, id ASC";

  // ---- Prepare/Bind/Exec
  $stmt = $conn->prepare($sql);
  if (!$stmt) { throw new RuntimeException('Prepare failed: '.$conn->error); }

  if ($params) {
    $bind = [$types];
    foreach ($params as $k => $v) { $bind[] = &$params[$k]; } // références obligatoires
    if (!call_user_func_array([$stmt, 'bind_param'], $bind)) {
      throw new RuntimeException('bind_param failed');
    }
  }

  if (!$stmt->execute()) { throw new RuntimeException('Execute failed: '.$stmt->error); }

  // ---- Sans mysqlnd : bind_result + fetch()
  $stmt->bind_result($id, $op_date, $label, $amount);

  // 1) Récup brut trié ASC
  $rows = [];
  while ($stmt->fetch()) {
    $rows[] = [
      'id'      => (string)$id,
      'op_date' => (string)$op_date,
      'label'   => (string)$label,
      'amount'  => (float)$amount,
    ];
  }
  $stmt->close();

  // 2) Déduire type (income/expense) puis **filtrer par type** côté PHP si demandé
  $allowedTypes = ['income','expense']; // on ne connaît pas 'adjustment'/'invoice' sans colonne
  $wantType = in_array($type, $allowedTypes, true) ? $type : '';

  $filtered = [];
  foreach ($rows as $r) {
    $t = ($r['amount'] >= 0) ? 'income' : 'expense';
    if ($wantType && $t !== $wantType) continue; // filtre type côté PHP
    $r['type'] = $t;
    $filtered[] = $r;
  }

  // 3) Calcul du solde cumulatif sur l’ensemble filtré (tri déjà ASC)
  $running = 0.0;
  $items = [];
  foreach ($filtered as $r) {
    $running += $r['amount'];
    $items[] = [
      'id'      => $r['id'],
      'op_date' => $r['op_date'],
      'label'   => $r['label'],
      'type'    => $r['type'],          // pour DataTables (badge)
      'amount'  => $r['amount'],
      'balance' => $running,
      'doc_id'  => null,                // pas en DB -> null
      'source'  => '',                  // pas en DB -> vide
    ];
  }

  echo json_encode(['success'=>true,'items'=>$items], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode([
    'success' => false,
    'message' => 'Server error',
    'detail'  => $e->getMessage()
  ], JSON_UNESCAPED_UNICODE);
}
