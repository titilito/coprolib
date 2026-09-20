<?php
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);
check_csrf();

$userId = (int)($_POST['user_id'] ?? 0);
if ($userId <= 0) { json(['success'=>false,'message'=>'user_id invalide']); }

$checkUser = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
$checkUser->bind_param('i', $userId);
$checkUser->execute();
$exists = $checkUser->get_result()->fetch_assoc();
$checkUser->close();
if (!$exists) { json(['success'=>false,'message'=>'Utilisateur introuvable']); }

$aptIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['apartment_ids'] ?? [])), fn($id) => $id > 0)));

if (!empty($aptIds)) {
  $placeholders = implode(',', array_fill(0, count($aptIds), '?'));
  $types = str_repeat('i', count($aptIds));
  $validCheck = $conn->prepare("SELECT id FROM apartments WHERE id IN ($placeholders)");
  $validCheck->bind_param($types, ...$aptIds);
  $validCheck->execute();
  $validRows = $validCheck->get_result()->fetch_all(MYSQLI_ASSOC);
  $validCheck->close();
  $aptIds = array_map('intval', array_column($validRows, 'id'));
}

$conn->begin_transaction();
try {
  $del = $conn->prepare("DELETE FROM user_apartment WHERE user_id = ?");
  $del->bind_param('i', $userId);
  $del->execute();
  $del->close();

  if (!empty($aptIds)) {
    $ins = $conn->prepare("INSERT INTO user_apartment (user_id, apartment_id) VALUES (?, ?)");
    $aid = 0;
    $ins->bind_param('ii', $userId, $aid);
    foreach ($aptIds as $aid) {
      $ins->execute();
    }
    $ins->close();
  }

  $conn->commit();
} catch (Throwable $e) {
  $conn->rollback();
  error_log('user_apartments_save failed: ' . $e->getMessage());
  json(['success'=>false,'message'=>'Échec de l’enregistrement']);
}

json(['success'=>true,'apartment_ids'=>$aptIds]);
