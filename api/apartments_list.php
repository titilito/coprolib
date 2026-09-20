<?php
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);

$rs = $conn->query('SELECT id, name FROM apartments ORDER BY id ASC');
$items = [];
while($row = $rs->fetch_assoc()){ $items[] = ['id'=>(int)$row['id'], 'name'=>$row['name']]; }
$rs->close();
json(['success'=>true,'items'=>$items]);