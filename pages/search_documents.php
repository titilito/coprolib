<?php
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) { http_response_code(403); header('Content-Type: application/json'); echo '[]'; exit(); }
require_once __DIR__.'/../db.php';

header('Content-Type: application/json; charset=utf-8');

$userId = (int)($_SESSION['user_id'] ?? 0);
$q = trim($_GET['q'] ?? '');
if ($q === '') { echo json_encode([]); exit(); }
$limit = max(1, min((int)($_GET['limit'] ?? 12), 50));

// On recherche : nom original, nom de type, texte OCR
// On restreint aux appartements de l’utilisateur + documents non supprimés
$sql = "
  SELECT d.id,
         d.original_file_name,
         d.deposit_date,
         dt.type_name AS type_name
  FROM (
    SELECT MAX(d.id) AS id
    FROM documents d
    INNER JOIN document_types dt ON dt.id = d.file_type
    INNER JOIN document_apartment da ON da.document_id = d.id
    INNER JOIN user_apartment ua ON ua.apartment_id = da.apartment_id
    WHERE ua.user_id = ?
      AND d.is_deleted = 0
      AND (
        d.original_file_name LIKE ? OR
        dt.type_name LIKE ? OR
        d.metadatas LIKE ? OR
        d.ocr_text LIKE ?
      )
    GROUP BY COALESCE(d.sha256, CONCAT('id:', d.id))
  ) pick
  INNER JOIN documents d ON d.id = pick.id
  INNER JOIN document_types dt ON dt.id = d.file_type
  ORDER BY d.deposit_date DESC
  LIMIT ?
";

$like = "%{$q}%";
$stmt = $conn->prepare($sql);
$stmt->bind_param("issssi", $userId, $like, $like, $like, $like, $limit);
$stmt->execute();
$res = $stmt->get_result();

$out = [];
while ($row = $res->fetch_assoc()) {
  $out[] = [
    'id'   => (int)$row['id'],
    'name' => $row['original_file_name'],
    'type' => $row['type_name'],
    'date' => date('d/m/Y H:i', strtotime($row['deposit_date'])),
    'url'  => 'document.php?id='.$row['id'],
  ];
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
