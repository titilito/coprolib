<?php
// mark_document_view.php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__.'/../db.php';

// --------- Logging setup ---------
$logDir  = __DIR__ . '/../logs';
$logFile = $logDir . '/mark_document_view.log';
if (!is_dir($logDir)) @mkdir($logDir, 0775, true);
@ini_set('log_errors', '1');
@ini_set('error_log', $logFile);

function logx(string $msg, array $ctx = []): void {
  $line = date('c') . ' ' . $msg . ' ' . json_encode($ctx, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  error_log($line);
}

// Correlation id
$reqId  = $_SERVER['HTTP_X_REQUEST_ID'] ?? bin2hex(random_bytes(8));
$debug  = ($_SERVER['HTTP_X_DEBUG'] ?? '0') === '1';

// --------- Auth ---------
if (empty($_SESSION['user_id'])) {
  logx('401 unauth', ['rid'=>$reqId, 'ip'=>$_SERVER['REMOTE_ADDR']??'']);
  http_response_code(401);
  echo json_encode(['success'=>false,'message'=>'Non authentifié','request_id'=>$reqId]);
  exit;
}

$input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$docId  = isset($input['document_id']) ? (int)$input['document_id'] : 0;
$userId = (int)$_SESSION['user_id'];
$userRight = $_SESSION['user_right'] ?? 'user';

if ($docId <= 0) {
  logx('400 bad docId', ['rid'=>$reqId, 'uid'=>$userId, 'doc'=>$docId]);
  http_response_code(400);
  echo json_encode(['success'=>false,'message'=>'document_id manquant','request_id'=>$reqId]);
  exit;
}

logx('hit', ['rid'=>$reqId, 'uid'=>$userId, 'doc'=>$docId, 'role'=>$userRight, 'ip'=>$_SERVER['REMOTE_ADDR']??'']);

// --------- Access check (bypass admin) ---------
$hasAccess = ($userRight === 'admin');
if (!$hasAccess) {
  $sql = "
    SELECT 1
    FROM document_apartment da
    JOIN user_apartment ua ON ua.apartment_id = da.apartment_id
    WHERE da.document_id = ? AND ua.user_id = ?
    LIMIT 1
  ";
  $st = $conn->prepare($sql);
  if (!$st) {
    logx('prep fail access', ['rid'=>$reqId,'err'=>$conn->error]);
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'Erreur serveur','request_id'=>$reqId]);
    exit;
  }
  $st->bind_param('ii', $docId, $userId);
  $st->execute();
  $hasAccess = (bool)$st->get_result()->fetch_row();
  $st->close();
}
if (!$hasAccess) {
  logx('403 no access', ['rid'=>$reqId,'uid'=>$userId,'doc'=>$docId]);
  http_response_code(403);
  echo json_encode(['success'=>false,'message'=>'Accès refusé','request_id'=>$reqId]);
  exit;
}

// --------- Upsert view ---------
$sql2 = "
  INSERT INTO user_document_views (user_id, document_id)
  VALUES (?, ?)
  ON DUPLICATE KEY UPDATE
    view_count = view_count + 1,
    last_view_at = CURRENT_TIMESTAMP
";
$st2 = $conn->prepare($sql2);
if (!$st2) {
  logx('prep fail upsert', ['rid'=>$reqId,'err'=>$conn->error]);
  http_response_code(500);
  echo json_encode(['success'=>false,'message'=>'Erreur serveur','request_id'=>$reqId]);
  exit;
}
$st2->bind_param('ii', $userId, $docId);
$ok = $st2->execute();
if (!$ok) {
  logx('exec fail upsert', ['rid'=>$reqId,'err'=>$st2->error]);
  http_response_code(500);
  echo json_encode(['success'=>false,'message'=>'Échec enregistrement','request_id'=>$reqId]);
  $st2->close();
  exit;
}
$affected = $st2->affected_rows;
$st2->close();

logx('200 ok', ['rid'=>$reqId,'uid'=>$userId,'doc'=>$docId,'affected'=>$affected]);
echo json_encode(['success'=>true,'request_id'=>$reqId]);
