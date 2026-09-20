<?php
// File: bills_series.php
ini_set('display_errors', 1); error_reporting(E_ALL);
require_once __DIR__.'/../db.php';

header('Content-Type: application/json; charset=utf-8');

// Fenêtre = 6 prochains mois (incluant le mois courant)
$start = date('Y-m-01');
$end   = date('Y-m-t', strtotime('+5 months'));

// Récupère les factures “à prévoir” (ex: statut pending ou scheduled) dans la fenêtre
// 👉 Adapte la table et les colonnes : amount(DECIMAL), due_date(DATE), status(VARCHAR)
$sql = "SELECT amount, due_date
        FROM bills
        WHERE due_date BETWEEN ? AND ?
          AND (status IN ('pending','scheduled') OR status IS NULL)";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $start, $end);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Init labels (mois FR) + valeurs à zéro
$labels = []; $values = [];
for ($i=0; $i<6; $i++){
  $ts = strtotime("+$i month", strtotime($start));
  $labels[] = strftime('%b', $ts);
  $values[] = 0.0;
}

// Somme par mois d'échéance
foreach ($rows as $r){
  $idx = (int)floor((strtotime(substr($r['due_date'],0,10)) - strtotime($start)) / (30*24*3600));
  if ($idx >= 0 && $idx < 6){
    $values[$idx] += (float)$r['amount'];
  }
}

// Arrondis
$values = array_map(fn($v)=>round($v,2), $values);

echo json_encode(['labels'=>$labels, 'values'=>$values], JSON_UNESCAPED_UNICODE);
