<?php
require_once '../boot_api.php';
$pid=(int)($_GET['period_id']??0);
$items=[];
$q="SELECT a.id AS apartment_id, CONCAT('Appt ',a.id) AS label, COALESCE(w.m3,0) AS m3
    FROM apartments a
    LEFT JOIN water_consumptions w ON w.apartment_id=a.id AND w.period_id=$pid
    WHERE a.participe_eau=1
    ORDER BY a.id";
$rs=$conn->query($q); while($row=$rs->fetch_assoc()) $items[]=$row;
json(['ok'=>true,'items'=>$items]);
