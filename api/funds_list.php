<?php
// api/funds_list.php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Content-Type: application/json; charset=utf-8');

define('DEBUG', true); // <- passe à false en prod

try {
  if (empty($_SESSION['user_id']) || (($_SESSION['user_right'] ?? '') !== 'admin')) {
    http_response_code(403);
    echo json_encode(['items'=>[], 'ok'=>false, 'error'=>'Accès refusé']); exit;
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
    throw new RuntimeException("Table `$TABLE` inexistante. Adapte le nom dans funds_list.php.");
  }

  $q  = trim($_GET['q']    ?? '');
  $yr = trim($_GET['year'] ?? '');

  $sql = "SELECT id,label,start_date,end_date,due_date,created_at
          FROM $TABLE WHERE 1=1";
  $prm = [];

  if ($yr !== '') {
    $sql .= " AND YEAR(start_date) = ?";
    $prm[] = $yr;
  }
  if ($q !== '') {
    $sql .= " AND (label LIKE ? OR DATE_FORMAT(start_date, '%Y-%m-%d') LIKE ? OR DATE_FORMAT(end_date, '%Y-%m-%d') LIKE ? OR DATE_FORMAT(due_date, '%Y-%m-%d') LIKE ?)";
    $like = '%'.$q.'%';
    array_push($prm, $like, $like, $like, $like);
  }
  $sql .= " ORDER BY start_date DESC LIMIT 200";

  $stmt = $pdo->prepare($sql);
  $stmt->execute($prm);
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

  $items = array_map(function($r){
    $r['semestre'] = (intval(date('n', strtotime($r['start_date']))) <= 5) ? 'S1' : 'S2';
    $r['apartments_count'] = null; // si tu l’as ailleurs, tu peux calculer ici
    $r['total_amount'] = null;     // idem
    $r['preview'] = [];            // idem
    return $r;
  }, $rows);

  echo json_encode(['ok'=>true, 'items'=>$items], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode([
    'ok'=>false,
    'error'=> DEBUG ? $e->getMessage() : 'Erreur serveur',
    'where'=> 'funds_list.php'
  ], JSON_UNESCAPED_UNICODE);
}
