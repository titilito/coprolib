<?php
require_once '../boot_api.php'; csrfValidate();
$pid=(int)($_POST['period_id']??0);
$items=json_decode($_POST['items']??'[]',true);
if(!$pid) json(['ok'=>false,'error'=>'pid']);

$stmt=$conn->prepare("INSERT INTO water_consumptions(period_id,apartment_id,m3) VALUES(?,?,?)
                      ON DUPLICATE KEY UPDATE m3=VALUES(m3)");
foreach($items as $it){
  $aid=(int)$it['apartment_id']; $m3=(float)$it['m3'];
  $stmt->bind_param('iid',$pid,$aid,$m3); $stmt->execute();
}
$stmt->close();
json(['ok'=>true]);
