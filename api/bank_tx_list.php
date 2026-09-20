<?php
require_once __DIR__.'/_bootstrap.php';
must_auth($conn);

$items = [];
$res = $conn->query("SELECT id, op_date, label, amount, source, doc_id, meta FROM bank_transactions WHERE account_id=1 ORDER BY op_date DESC, id DESC");
while($row = $res->fetch_assoc()){ $items[] = $row; }

echo json_encode(['success'=>true, 'items'=>$items], JSON_UNESCAPED_UNICODE);
