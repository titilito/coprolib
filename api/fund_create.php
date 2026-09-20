<?php
// api/fund_create.php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

define('DEBUG', true); // <- passe à false en prod

try {
  if (empty($_SESSION['user_id']) || (($_SESSION['user_right'] ?? '') !== 'admin')) {
    http_response_code(403);
    echo json_encode(['ok'=>false,'error'=>'Accès refusé']); exit;
  }
  if (empty($_POST['csrf']) || $_POST['csrf'] !== ($_SESSION['csrf_token'] ?? null)) {
    http_response_code(400);
    echo json_encode(['ok'=>false,'error'=>'CSRF']); exit;
  }

  require_once __DIR__ . '/../db.php';
  if (!isset($pdo) || !($pdo instanceof PDO)) {
    throw new RuntimeException('PDO $pdo introuvable. Vérifie db.php');
  }

  // ADAPTE ICI si ta table ne s’appelle pas "periods"
  $TABLE = 'periods'; // colonnes: id,label,start_date,end_date,due_date,created_at

  // Vérifie que la table existe
  $chk = $pdo->query("SHOW TABLES LIKE '$TABLE'");
  if (!$chk || $chk->rowCount() === 0) {
    throw new RuntimeException("Table `$TABLE` inexistante. Adapte le nom dans fund_create.php.");
  }

  $label = trim($_POST['label'] ?? '');
  $start = trim($_POST['start'] ?? '');
  $end   = trim($_POST['end']   ?? '');
  $due   = trim($_POST['due']   ?? '');

  if ($label==='' || $start==='' || $end==='' || $due===''){
    echo json_encode(['ok'=>false,'error'=>'Champs manquants']); exit;
  }

  // existe déjà ?
  $sel = $pdo->prepare("SELECT id FROM $TABLE WHERE start_date=? AND end_date=? LIMIT 1");
  $sel->execute([$start, $end]);
  $exist = $sel->fetchColumn();

  if ($exist) {
    $upd = $pdo->prepare("UPDATE $TABLE SET label=?, due_date=? WHERE id=?");
    $upd->execute([$label, $due, $exist]);
    echo json_encode(['ok'=>true,'id'=>$exist]); exit;
  }

  // insert
  $ins = $pdo->prepare("INSERT INTO $TABLE (label,start_date,end_date,due_date,created_at) VALUES (?,?,?,?,NOW())");
  $ok = $ins->execute([$label,$start,$end,$due]);
  if (!$ok) throw new RuntimeException('Insert KO');

  echo json_encode(['ok'=>true,'id'=>$pdo->lastInsertId()]);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode([
    'ok'=>false,
    'error'=> DEBUG ? $e->getMessage() : 'Erreur serveur',
    'where'=> 'fund_create.php'
  ], JSON_UNESCAPED_UNICODE);
}
