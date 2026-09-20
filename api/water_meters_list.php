<?php
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);

$rs = $conn->query("SELECT id, reference, description, photo_url FROM water_meters ORDER BY id DESC");
$items = [];
while ($m = $rs->fetch_assoc()){
  $mid = (int)$m['id'];
  $q = $conn->prepare("
    SELECT a.id, a.name
    FROM apartment_water_meter awm
    JOIN apartments a ON a.id = awm.apartment_id
    WHERE awm.water_meter_id = ?
    ORDER BY a.id ASC
  ");
  $q->bind_param('i',$mid);
  $q->execute();
  $r2 = $q->get_result();
  $apts = [];
  while($a = $r2->fetch_assoc()){ $apts[] = ['id'=>(int)$a['id'], 'name'=>$a['name']]; }
  $q->close();

  $items[] = [
    'id'=>$mid,
    'reference'=>$m['reference'],
    'description'=>$m['description'],
    'photo_url'=>$m['photo_url'],
    'apartments'=>$apts
  ];
}
$rs->close();
json(['success'=>true,'items'=>$items]);
