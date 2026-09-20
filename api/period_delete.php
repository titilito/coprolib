<?php
// api/period_delete.php — supprime une période d'appel de fonds (brouillon uniquement)
require_once __DIR__.'/_bootstrap.php';

must_admin($conn);
check_csrf();

// Récupération de l'ID (JSON ou formulaire)
$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) {
  $data = $_POST ?: $_GET;
}

$id = isset($data['id']) ? (int)$data['id'] : 0;
if ($id <= 0) {
  json(['success'=>false,'message'=>'ID invalide']);
}

try {
  $conn->begin_transaction();

  // Vérifie que la période existe et n'est pas verrouillée
  $stmt = $conn->prepare('SELECT locked FROM fund_periods WHERE id = ? LIMIT 1');
  if (!$stmt) {
    throw new RuntimeException('Prep fund_periods: '.$conn->error);
  }
  $stmt->bind_param('i', $id);
  $stmt->execute();
  $row = $stmt->get_result()->fetch_assoc();
  $stmt->close();

  if (!$row) {
    $conn->rollback();
    json(['success'=>false,'message'=>'Période introuvable']);
  }
  if ((int)$row['locked'] === 1) {
    $conn->rollback();
    json(['success'=>false,'message'=>'Impossible de supprimer une période verrouillée']);
  }

  // Nettoyage éventuel des consommations d'eau liées à cette période
  if ($res = $conn->query("SHOW TABLES LIKE 'water_consumptions'")) {
    if ($res->num_rows > 0) {
      $stmtW = $conn->prepare('DELETE FROM water_consumptions WHERE period_id = ?');
      if ($stmtW) {
        $stmtW->bind_param('i', $id);
        $stmtW->execute();
        $stmtW->close();
      }
    }
    $res->close();
  }

  // Nettoyage des éventuels appels déjà calculés (fund_calls / fund_call_lines)
  if ($resC = $conn->query('SELECT id FROM fund_calls WHERE period_id = '.(int)$id)) {
    $callIds = [];
    while ($c = $resC->fetch_assoc()) {
      $callIds[] = (int)$c['id'];
    }
    $resC->close();

    if ($callIds) {
      $stmtL = $conn->prepare('DELETE FROM fund_call_lines WHERE call_id = ?');
      if ($stmtL) {
        foreach ($callIds as $cid) {
          $stmtL->bind_param('i', $cid);
          $stmtL->execute();
        }
        $stmtL->close();
      }
      $conn->query('DELETE FROM fund_calls WHERE period_id = '.(int)$id);
    }
  }

  // Suppression de la période elle-même
  $stmtDel = $conn->prepare('DELETE FROM fund_periods WHERE id = ? LIMIT 1');
  if (!$stmtDel) {
    throw new RuntimeException('Prep delete period: '.$conn->error);
  }
  $stmtDel->bind_param('i', $id);
  $stmtDel->execute();
  $stmtDel->close();

  $conn->commit();
  json(['success'=>true]);

} catch (Throwable $e) {
  $conn->rollback();
  error_log('[period_delete] '.$e->getMessage());
  json(['success'=>false,'message'=>'Erreur serveur']);
}

