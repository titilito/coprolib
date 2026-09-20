<?php
require_once __DIR__.'/_bootstrap.php';
must_auth($conn);

$items = [];
$res = $conn->query("
  SELECT bt.id, bt.op_date, bt.label, bt.amount, bt.source, bt.doc_id, bt.meta,
         d.original_file_name AS doc_name, d.server_file_name AS doc_file
  FROM bank_transactions bt
  LEFT JOIN documents d ON d.id = bt.doc_id AND d.is_deleted = 0
  WHERE bt.account_id=1
  ORDER BY bt.op_date DESC, bt.id DESC
");
while($row = $res->fetch_assoc()){ $items[] = $row; }

echo json_encode(['success'=>true, 'items'=>$items], JSON_UNESCAPED_UNICODE);
