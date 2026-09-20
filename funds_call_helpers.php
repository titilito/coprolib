<?php
// funds_call_helpers.php
// Estimation des appels de fonds à partir des paramètres (eau/EDF/MACIF).

function fund_call_forecast(mysqli $conn, int $periodId, array $opts = []): array {
  $stmt = $conn->prepare("SELECT id, label, start_date, end_date, due_date FROM fund_periods WHERE id=? LIMIT 1");
  if (!$stmt) throw new RuntimeException('Prep fund_periods: '.$conn->error);
  $stmt->bind_param('i', $periodId);
  $stmt->execute();
  $period = $stmt->get_result()->fetch_assoc();
  $stmt->close();
  if (!$period) throw new RuntimeException('Période inconnue');

  $periodStart = $period['start_date'];
  $periodEnd   = $period['end_date'];

  $year = (int)substr($periodStart, 0, 4);
  $month = (int)substr($periodStart, 5, 2);
  $semLabel = $month <= 5 ? '1er semestre' : '2nd semestre';

  // Dernière facture d'eau
  $lastWater = null;
  $rsW = $conn->query("
    SELECT service_start, service_end, date_facture, montant
    FROM factures
    WHERE type='facture' AND poste='eau'
    ORDER BY COALESCE(service_end, date_facture) DESC
    LIMIT 1
  ");
  if ($rsW && ($row = $rsW->fetch_assoc())) {
    $start = $row['service_start'] ?: $row['date_facture'];
    $end   = $row['service_end']   ?: $row['date_facture'];
    if ($start && $end && $start > $end) { [$start,$end] = [$end,$start]; }
    $lastWater = [
      'start' => $start,
      'end'   => $end,
      'amount'=> $row['montant'] !== null ? (float)$row['montant'] : null,
    ];
  }
  if ($rsW) $rsW->close();

  $lastStart = $opts['last_water_start'] ?? ($lastWater['start'] ?? null);
  $lastEnd   = $opts['last_water_end'] ?? ($lastWater['end'] ?? null);
  $lastAmt   = isset($opts['last_water_amount']) ? (float)$opts['last_water_amount'] : ($lastWater['amount'] ?? 0.0);

  if (!$lastStart || !$lastEnd) {
    $lastStart = $periodStart;
    $lastEnd = $periodStart;
  }

  $targetDate = $opts['target_date'] ?? null;
  if (!$targetDate) {
    $dt = new DateTimeImmutable($periodEnd);
    $targetDate = $dt->modify('+1 day')->format('Y-m-d');
  }

  $startDt = new DateTimeImmutable($lastStart);
  $endDt   = new DateTimeImmutable($lastEnd);
  if ($startDt > $endDt) { [$startDt, $endDt] = [$endDt, $startDt]; }

  $invoiceDays = (int)$endDt->diff($startDt)->format('%a') + 1;
  $targetDt = new DateTimeImmutable($targetDate);
  $daysToTarget = (int)$targetDt->diff($endDt)->format('%a');
  if ($targetDt <= $endDt) $daysToTarget = 0;

  // Période N-1 pour conso eau
  $prevStart = $endDt->modify('-1 year')->format('Y-m-d');
  $prevEnd   = $targetDt->modify('-1 year')->format('Y-m-d');

  // Mois entre début période et date cible
  $pStart = new DateTimeImmutable($periodStart);
  $months = ((int)$targetDt->format('Y') - (int)$pStart->format('Y')) * 12 + ((int)$targetDt->format('m') - (int)$pStart->format('m'));
  if ((int)$targetDt->format('d') < (int)$pStart->format('d')) $months -= 1;
  if ($months < 0) $months = 0;

  $macifAnnual = isset($opts['macif_annual']) ? (float)$opts['macif_annual'] : 839.95;
  $edfMonthly  = isset($opts['edf_monthly']) ? (float)$opts['edf_monthly'] : 22.0;

  $macifTotal = round($macifAnnual * ($months / 12.0), 2);
  $edfTotal   = round($edfMonthly * $months, 2);

  $waterTotal = isset($opts['water_total']) ? (float)$opts['water_total'] : 0.0;
  if (!isset($opts['water_total'])) {
    if ($invoiceDays > 0) {
      $waterTotal = round($lastAmt * ($daysToTarget / $invoiceDays), 2);
    }
  }

  // Appartements
  $apts = [];
  $sumTantiemes = 0.0;
  $elecList = [];

  $rsA = $conn->query("SELECT id, name, tantiemes, participe_assurance, participe_electricite, participe_eau FROM apartments ORDER BY id");
  while ($a = $rsA->fetch_assoc()) {
    $id = (int)$a['id'];
    $apts[$id] = [
      'id' => $id,
      'name' => $a['name'],
      'tantiemes' => (float)($a['tantiemes'] ?? 0),
      'part_ass' => (int)($a['participe_assurance'] ?? 0),
      'part_elec' => (int)($a['participe_electricite'] ?? 0),
      'part_eau'  => (int)($a['participe_eau'] ?? 0),
    ];
    if ($apts[$id]['part_ass'] && $apts[$id]['tantiemes'] > 0) {
      $sumTantiemes += $apts[$id]['tantiemes'];
    }
    if ($apts[$id]['part_elec']) {
      $elecList[] = $id;
    }
  }
  $rsA->close();
  $nElec = count($elecList);

  // Eau: conso N-1 par appartement
  $m3ByApt = [];
  $sumM3 = 0.0;
  $warnings = [];

  $stmtRead = $conn->prepare("
    SELECT meter_value, reading_date
    FROM water_consumption
    WHERE water_meter_id = ? AND reading_date <= ?
    ORDER BY reading_date DESC
    LIMIT 1
  ");
  if (!$stmtRead) throw new RuntimeException('Prep water_reading: '.$conn->error);

  $sqlMeters = "
    SELECT a.id AS apartment_id, wm.id AS meter_id
    FROM apartments a
    JOIN apartment_water_meter awm ON awm.apartment_id = a.id
    JOIN water_meters wm ON wm.id = awm.water_meter_id
    WHERE a.participe_eau = 1
    ORDER BY a.id ASC, wm.id ASC
  ";
  $rsM = $conn->query($sqlMeters);
  while ($m = $rsM->fetch_assoc()) {
    $aid = (int)$m['apartment_id'];
    $mid = (int)$m['meter_id'];
    $sVal = null;
    $eVal = null;

    $stmtRead->bind_param('is', $mid, $prevStart);
    $stmtRead->execute();
    $rS = $stmtRead->get_result()->fetch_assoc();
    if ($rS) $sVal = (float)$rS['meter_value'];

    $stmtRead->bind_param('is', $mid, $prevEnd);
    $stmtRead->execute();
    $rE = $stmtRead->get_result()->fetch_assoc();
    if ($rE) $eVal = (float)$rE['meter_value'];

    if ($sVal === null || $eVal === null) {
      $warnings[] = "Compteur $mid : relevé manquant pour N-1.";
      continue;
    }
    $m3 = max(0.0, $eVal - $sVal);
    if (!isset($m3ByApt[$aid])) $m3ByApt[$aid] = 0.0;
    $m3ByApt[$aid] += $m3;
  }
  $rsM->close();
  $stmtRead->close();

  foreach ($m3ByApt as $aid => $m3) $sumM3 += $m3;

  // Destinataires
  $recipients = [];
  $rsU = $conn->query("
    SELECT ua.apartment_id, u.id, u.full_name, u.first_name, u.last_name, u.email
    FROM user_apartment ua
    JOIN users u ON u.id = ua.user_id
  ");
  while ($u = $rsU->fetch_assoc()) {
    $aid = (int)$u['apartment_id'];
    if (!isset($recipients[$aid])) $recipients[$aid] = [];
    $recipients[$aid][] = [
      'id'        => (int)$u['id'],
      'full_name' => $u['full_name'] ?: trim(($u['first_name'] ?? '').' '.($u['last_name'] ?? '')),
      'email'     => $u['email'],
      'first_name'=> $u['first_name'],
      'last_name' => $u['last_name'],
    ];
  }
  $rsU->close();

  // Répartition
  $apartments = [];
  foreach ($apts as $id => $a) {
    $ass = 0.0;
    if ($a['part_ass'] && $sumTantiemes > 0) {
      $ass = $macifTotal * ($a['tantiemes'] / $sumTantiemes);
    }

    $elec = 0.0;
    if ($a['part_elec'] && $nElec > 0) {
      $elec = $edfTotal / $nElec;
    }

    $eau = 0.0;
    $m3 = $m3ByApt[$id] ?? 0.0;
    if ($a['part_eau'] && $sumM3 > 0) {
      $eau = $waterTotal * ($m3 / $sumM3);
    }

    $ass = round($ass, 2);
    $elec = round($elec, 2);
    $eau = round($eau, 2);

    $totalPrev = $ass + $elec + $eau;

    $apartments[] = [
      'id'    => $id,
      'name'  => $a['name'],
      'tantiemes' => $a['tantiemes'],
      'recipients' => $recipients[$id] ?? [],
      'lines' => [
        [
          'code'   => 'electricite',
          'label'  => 'PROVISION POUR CHARGES EDF',
          'total'  => $edfTotal,
          'base'   => $nElec,
          'share'  => $elec,
          'base_label' => 'Appartements 1er + 2nd',
        ],
        [
          'code'   => 'eau',
          'label'  => 'PROVISION EAU FROIDE',
          'total'  => $waterTotal,
          'base'   => $sumM3,
          'share'  => $eau,
          'base_label' => 'm³ (année N-1)',
          'base_apartment' => $m3,
        ],
        [
          'code'   => 'assurance',
          'label'  => 'PROVISION ASSURANCES (MACIF)',
          'total'  => $macifTotal,
          'base'   => $sumTantiemes,
          'share'  => $ass,
          'base_label' => 'Tantièmes',
        ],
      ],
      'total_previsionnel' => $totalPrev,
      'solde_annee_prec'   => 0.0,
      'total_appel'        => $totalPrev,
    ];
  }

  return [
    'period' => [
      'id'         => (int)$period['id'],
      'label'      => $period['label'],
      'start_date' => $periodStart,
      'end_date'   => $periodEnd,
      'due_date'   => $period['due_date'],
      'year'       => $year,
      'sem_label'  => $semLabel,
    ],
    'forecast' => [
      'target_date' => $targetDate,
      'months' => $months,
      'last_water_start' => $startDt->format('Y-m-d'),
      'last_water_end' => $endDt->format('Y-m-d'),
      'last_water_amount' => $lastAmt,
      'invoice_days' => $invoiceDays,
      'days_to_target' => $daysToTarget,
      'prev_start' => $prevStart,
      'prev_end' => $prevEnd,
      'water_total' => $waterTotal,
      'macif_annual' => $macifAnnual,
      'edf_monthly' => $edfMonthly,
    ],
    'apartments' => $apartments,
    'warnings'   => $warnings,
  ];
}
