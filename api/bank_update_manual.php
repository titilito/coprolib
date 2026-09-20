<?php
require_once __DIR__.'/_bootstrap.php';
must_auth($conn);

$payload = json_decode(file_get_contents('php://input'), true);
$amount  = isset($payload['amount']) ? (float)$payload['amount'] : null;
if ($amount === null) { echo json_encode(['success'=>false,'message'=>'Montant manquant']); exit; }

$stmt = $conn->prepare("UPDATE bank_accounts SET manual_balance=?, last_manual_at=NOW() WHERE id=1");
$stmt->bind_param('d', $amount);
$ok = $stmt->execute(); $stmt->close();

echo json_encode([ 'success'=>$ok ]);
