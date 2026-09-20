<?php
require_once '../boot_api.php'; csrfValidate();

$pid=(int)($_POST['period_id']??0);
$adj=json_decode($_POST['adjustments']??'[]',true);
if(!$pid) json(['ok'=>false,'error'=>'pid']);

$conn->begin_transaction();
// 1) compute courant (pour les bases)
ob_start(); $_GET['period_id']=$pid; $_GET['water_pct']=$_POST['water_pct']??10;
include 'compute_call.php'; $out=ob_get_clean(); $data=json_decode($out,true);
if(!$data || !$data['ok']){ $conn->rollback(); json(['ok'=>false,'error'=>'recalc']); }

// 2) upsert fund_calls (draft)
$rs=$conn->query("SELECT id FROM fund_calls WHERE period_id=$pid LIMIT 1");
if($row=$rs->fetch_assoc()) $call_id=(int)$row['id'];
else { $conn->query("INSERT INTO fund_calls(period_id,created_by,total,status) VALUES($pid,".(int)$_SESSION['user_id'].",0,'draft')"); $call_id=$conn->insert_id; }

// 3) clear lines + insert
$conn->query("DELETE FROM fund_call_lines WHERE call_id=$call_id");
$mapAdj=[]; foreach($adj as $a){ $mapAdj[(int)$a['apartment_id']] = (float)$a['adjustment']; }

$tot=0;
$stmt=$conn->prepare("INSERT INTO fund_call_lines(call_id,apartment_id,poste,base_amount,adjustments,total_amount,share_basis,share_coeff,water_m3,water_m3_eff)
                      VALUES(?,?,?,?,?,?,?,?,?,?)");

foreach($data['lines'] as $L){
  $aid=(int)$L['apartment_id'];
  $adjA=(float)($mapAdj[$aid] ?? 0);

  // Assurance
  $base=$L['assurance']; $totLineA = $base; 
  $stmt->bind_param('ii sddd s ddd',
    $call_id,$aid,$poste='assurance',$base,$adj=0,$total=$totLineA,$basis='tantieme',$coeff=null,$w=null,$we=null
  ); $stmt->execute();

  // EDF
  $base=$L['electricite']; $totLineE = $base; 
  $stmt->bind_param('ii sddd s ddd',
    $call_id,$aid,$poste='electricite',$base,$adj=0,$total=$totLineE,$basis='egalitaire',$coeff=1.0,$w=null,$we=null
  ); $stmt->execute();

  // Eau (ajustement applique ici par simplicité)
  $base=$L['eau']; $totLineW = $base + $adjA;
  $stmt->bind_param('ii sddd s ddd',
    $call_id,$aid,$poste='eau',$base,$adjA,$total=$totLineW,$basis='consommation',$coeff=null,$w=null,$we=null
  ); $stmt->execute();

  $tot += ($totLineA + $totLineE + $totLineW);
}
$stmt->close();

// 4) total header
$conn->query("UPDATE fund_calls SET total=".round($tot,2)." WHERE id=$call_id");
$conn->commit();
json(['ok'=>true,'call_id'=>$call_id,'total'=>$tot]);
