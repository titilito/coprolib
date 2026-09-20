<?php
// water_series.php — renvoie les relevés "index total appartement" (somme des compteurs) au fil du temps
ini_set('display_errors',1); ini_set('display_startup_errors',1); error_reporting(E_ALL);
session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['error'=>'auth']); exit; }
require_once __DIR__.'/../db.php';

$userId = (int)$_SESSION['user_id'];

/* --- Appartement --- */
$sql  = "SELECT apartment_id FROM user_apartment WHERE user_id = ?";
$stmt = $conn->prepare($sql); if(!$stmt){ http_response_code(500); echo json_encode(['error'=>$conn->error]); exit; }
$stmt->bind_param("i",$userId); $stmt->execute();
$r = $stmt->get_result()->fetch_assoc(); $stmt->close();
if(!$r){ echo json_encode(['readings'=>[]]); exit; }
$apartmentId = (int)$r['apartment_id'];

/* --- Compteurs de l’appartement --- */
$sql = "SELECT wm.id AS meter_id
        FROM water_meters wm
        JOIN apartment_water_meter awm ON wm.id = awm.water_meter_id
        WHERE awm.apartment_id = ?
        ORDER BY wm.reference ASC";
$stmt = $conn->prepare($sql); if(!$stmt){ http_response_code(500); echo json_encode(['error'=>$conn->error]); exit; }
$stmt->bind_param("i",$apartmentId); $stmt->execute();
$meters = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

if (empty($meters)) { echo json_encode(['readings'=>[]]); exit; }

$meterIds = array_map(fn($m)=>(int)$m['meter_id'], $meters);

/* --- Fenêtre: on laisse le JS gérer le 12 mois glissant.
       Ici on charge TOUT jusqu'à fin du mois courant pour avoir un "précédent" valide. --- */
$end = new DateTime('last day of this month');
$endStr = $end->format('Y-m-d');

/* --- Tous les relevés de ces compteurs <= fin de fenêtre --- */
$placeholders = implode(',', array_fill(0, count($meterIds), '?'));
$types = str_repeat('i', count($meterIds));
$sql = "SELECT water_meter_id, reading_date, meter_value
        FROM water_consumption
        WHERE water_meter_id IN ($placeholders)
          AND reading_date <= ?
        ORDER BY reading_date ASC, water_meter_id ASC";
$stmt = $conn->prepare($sql); if(!$stmt){ http_response_code(500); echo json_encode(['error'=>$conn->error]); exit; }
$params = array_merge($meterIds, [$endStr]);
$stmt->bind_param($types.'s', ...$params);
$stmt->execute();
$res = $stmt->get_result();

/* --- On parcourt chronologiquement et on maintient l'index courant de CHAQUE compteur.
       A chaque relevé, on met à jour le compteur concerné, puis on émet un point:
       total = somme des index courants (non décroissants compteur par compteur). --- */
$current = [];              // meter_id => float (dernier index connu)
$lastPerMeter = [];         // meter_id => float (pour bloquer les baisses)
$totalByDate = [];          // 'YYYY-MM-DD' => total (on écrase si plusieurs relevés le même jour)

while ($row = $res->fetch_assoc()) {
  $mid  = (int)$row['water_meter_id'];
  $date = $row['reading_date'];     // YYYY-MM-DD
  $val  = (float)$row['meter_value'];

  // Sécurité: un compteur ne doit pas "baisser" (remise à zéro / saisie erronée)
  if (isset($lastPerMeter[$mid]) && $val < $lastPerMeter[$mid]) {
    // on ignore cette baisse: on garde l'ancienne valeur
    $val = $lastPerMeter[$mid];
  }
  $lastPerMeter[$mid] = $val;
  $current[$mid] = $val;

  // Somme des index connus à cette date
  $sum = 0.0;
  foreach ($current as $v) { $sum += (float)$v; }

  // Si plusieurs relevés le même jour (compteurs différents), on garde le dernier total du jour
  $totalByDate[$date] = $sum;
}
$stmt->close();

/* --- Transforme en liste triée --- */
ksort($totalByDate); // par date croissante
$readings = [];
foreach ($totalByDate as $d => $v) {
  $readings[] = ['date' => $d, 'value' => round((float)$v, 2)];
}

echo json_encode(['readings' => $readings], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
