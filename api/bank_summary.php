<?php
require_once __DIR__.'/_bootstrap.php';  // $conn, session, must_auth()
must_auth($conn);                         // crée-la si besoin, même logique que tes autres pages

// 1 compte (id=1)
$acc = $conn->query("SELECT id, label, opening_balance, opening_date, manual_balance, last_manual_at FROM bank_accounts WHERE id=1")->fetch_assoc();
if (!$acc) die(json_encode(['success'=>false,'message'=>'Aucun compte']));

// Solde calculé = opening_balance + Σ transactions
$stmt = $conn->prepare("SELECT COALESCE(SUM(amount),0) AS s FROM bank_transactions WHERE account_id=1");
$stmt->execute(); $s = ($stmt->get_result()->fetch_assoc()['s'] ?? 0); $stmt->close();
$calc = (float)$acc['opening_balance'] + (float)$s;

// Paramètres
$set = $conn->query("SELECT alert_threshold, alert_freq_days, is_enabled FROM bank_settings WHERE id=1")->fetch_assoc();
$th  = (float)($set['alert_threshold'] ?? 0);

// Dernières transactions
$tx = [];
$res = $conn->query("SELECT id, op_date, label, amount FROM bank_transactions WHERE account_id=1 ORDER BY op_date DESC, id DESC LIMIT 6");
while($row = $res->fetch_assoc()){ $tx[] = $row; }

echo json_encode([
  'success'=>true,
  'account'=>[
    'id'=>1,
    'label'=>$acc['label'],
    'calc_balance'=>$calc,
    'manual_balance'=>$acc['manual_balance'] !== null ? (float)$acc['manual_balance'] : null,
    'last_manual_at'=>$acc['last_manual_at'],
    'threshold'=>$th
  ],
  'txns'=>$tx,
  'alert'=>[
    'low' => ($calc < $th)
  ]
], JSON_UNESCAPED_UNICODE);
