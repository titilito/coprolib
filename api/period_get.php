<?php
// api/period_get.php — récupère une période d'appel (admin)
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) json(['success'=>false,'message'=>'id']);

$stmt = $conn->prepare("SELECT id, label, start_date, end_date, due_date, locked FROM fund_periods WHERE id = ? LIMIT 1");
if (!$stmt) json(['success'=>false,'message'=>'Erreur SQL: '.$conn->error]);
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) json(['success'=>false,'message'=>'not_found']);

json(['success'=>true,'item'=>$row]);
