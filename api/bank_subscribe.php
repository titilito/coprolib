<?php
require_once __DIR__.'/_bootstrap.php';
must_auth($conn);
$uid = (int)$_SESSION['user_id'];

$conn->query("CREATE TABLE IF NOT EXISTS bank_user_prefs (
  user_id INT PRIMARY KEY,
  invoice_subscribe TINYINT(1) NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if ($_SERVER['REQUEST_METHOD'] === 'GET'){
  $r = $conn->query("SELECT invoice_subscribe FROM bank_user_prefs WHERE user_id={$uid}")->fetch_assoc();
  $sub = (int)($r['invoice_subscribe'] ?? 0) === 1;
  echo json_encode(['subscribed'=>$sub]);
  exit;
}

$payload = json_decode(file_get_contents('php://input'), true);
$want = !empty($payload['subscribe']) ? 1 : 0;

$stmt = $conn->prepare("INSERT INTO bank_user_prefs (user_id, invoice_subscribe)
                        VALUES (?, ?)
                        ON DUPLICATE KEY UPDATE invoice_subscribe=VALUES(invoice_subscribe)");
$stmt->bind_param('ii', $uid, $want);
$ok = $stmt->execute(); $stmt->close();

echo json_encode(['success'=>$ok]);
