<?php
require_once '../boot_api.php';

function overlap_frac($A1,$A2,$B1,$B2){
  $s=max(strtotime($A1),strtotime($B1));
  $e=min(strtotime($A2),strtotime($B2));
  if($e<$s) return 0.0;
  $len = (strtotime($A2)-strtotime($A1))+86400; // jours inclusifs
  $olen= ($e-$s)+86400;
  return $len>0? $olen/$len : 0.0;
}

$pid=(int)($_GET['period_id']??0);
$pct=(float)($_GET['water_pct']??10);

$p=$conn->query("SELECT * FROM call_periods WHERE id=$pid")->fetch_assoc();
if(!$p) json(['ok'=>false,'error'=>'Période inconnue']);

$start=$p['date_start']; $end=$p['date_end'];

/* 1) FACTURES par poste (avec prorata si fenêtre service renseignée) */
$fact = ['assurance'=>[], 'electricite'=>[], 'eau'=>[]];
$rs=$conn->query("SELECT id,poste,date_facture,service_start,service_end,montant,qty,imputable
                  FROM factures
                  WHERE poste IN ('assurance','electricite','eau') AND (imputable IS NULL OR imputable IN ('','copro','oui'))");
while($f=$rs->fetch_assoc()){
  $poste=$f['poste']; if(!$poste) continue;
  $frac=1.0;
  if($f['service_start'] && $f['service_end']){
    $frac = overlap_frac($start,$end,$f['service_start'],$f['service_end']);
    if($frac<=0) continue;
  } else {
    // sans bornes: on ne garde que si date_facture dans période
    if(!($f['date_facture'] >= $start && $f['date_facture'] <= $end)) continue;
  }
  $f['portion'] = round($f['montant'] * $frac, 2);
  $fact[$poste][]=$f;
}

/* 2) Totaux postes */
$S = ['assurance'=>0,'electricite'=>0,'eau'=>0];
foreach($fact as $poste=>$arr){ foreach($arr as $f){ $S[$poste] += $f['portion']; } }

/* 3) Jeux d'appartements */
$apts = []; // id => infos
$rs=$conn->query("SELECT id, tantieme, participe_assurance, participe_electricite, participe_eau FROM apartments ORDER BY id");
while($a=$rs->fetch_assoc()) $apts[$a['id']]=$a;

/* 4) Consommations eau (période) */
$water = []; $sum_m3eff=0;
$rs=$conn->query("SELECT apartment_id, m3 FROM water_consumptions WHERE period_id=$pid");
while($w=$rs->fetch_assoc()){
  $m3=(float)$w['m3']; $eff=$m3*(1+$pct/100);
  $water[$w['apartment_id']] = ['m3'=>$m3,'eff'=>$eff];
  $sum_m3eff += $eff;
}

/* 5) Denominators */
$sum_tantieme = 0;
foreach($apts as $a){ if($a['participe_assurance'] && $a['tantieme']>0) $sum_tantieme += $a['tantieme']; }
$elec_list = array_values(array_filter($apts, fn($a)=> (int)$a['participe_electricite']===1 ));
$n_elec = count($elec_list);

/* 6) Répartition par appart */
$lines = []; $totAss=0; $totElec=0; $totEau=0;
foreach($apts as $id=>$a){
  $ass = ($a['participe_assurance'] && $sum_tantieme>0) ? ($S['assurance'] * ($a['tantieme']/$sum_tantieme)) : 0;
  $ed  = ($a['participe_electricite'] && $n_elec>0)      ? ($S['electricite']/ $n_elec) : 0;
  $eau = 0;
  if($a['participe_eau'] && $sum_m3eff>0){
    $m3eff = $water[$id]['eff'] ?? 0;
    $eau = $S['eau'] * ($m3eff / $sum_m3eff);
  }
  $ass=round($ass,2); $ed=round($ed,2); $eau=round($eau,2);
  $lines[] = [
    'apartment_id'=>$id,
    'apartment_label'=>"Appt $id",
    'assurance'=>$ass,
    'electricite'=>$ed,
    'eau'=>$eau,
    'adjustment'=>0.0,
    'total'=> $ass+$ed+$eau
  ];
  $totAss += $ass; $totElec += $ed; $totEau += $eau;
}

json(['ok'=>true,'totaux'=>['assurance'=>$totAss,'electricite'=>$totElec,'eau'=>$totEau],'lines'=>$lines]);
