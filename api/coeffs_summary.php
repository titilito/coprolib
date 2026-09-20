<?php
require_once '../boot_api.php';
$sumT=0; $nElec=0;
$rs=$conn->query("SELECT SUM(tantieme) s FROM apartments WHERE tantieme>0 AND participe_assurance=1");
$sumT=(float)($rs->fetch_assoc()['s']??0);
$rs=$conn->query("SELECT COUNT(*) n FROM apartments WHERE participe_electricite=1");
$nElec=(int)($rs->fetch_assoc()['n']??0);
json(['ok'=>true,'summary'=>"Assurance: Σ tantièmes = $sumT ; EDF: $nElec participants (parts égales)"]);
