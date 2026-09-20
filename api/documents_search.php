<?php
// api/documents_search.php — recherche de documents (admin)
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);

$q = trim((string)($_GET['q'] ?? ''));
$typeId = (int)($_GET['type_id'] ?? 0);
$limit = (int)($_GET['limit'] ?? 20);
if ($limit <= 0) $limit = 20;
if ($limit > 50) $limit = 50;

$sql = "
  SELECT id, original_file_name, server_file_name, deposit_date, file_type
  FROM documents
  WHERE is_deleted = 0
";
$params = [];
$types = '';

if ($typeId > 0) {
  $sql .= " AND file_type = ?";
  $types .= 'i';
  $params[] = $typeId;
}

if ($q !== '') {
  $sql .= " AND (original_file_name LIKE ? OR ocr_text LIKE ?)";
  $like = '%'.$q.'%';
  $types .= 'ss';
  $params[] = $like;
  $params[] = $like;
}

$sql .= " ORDER BY deposit_date DESC LIMIT ?";
$types .= 'i';
$params[] = $limit;

$stmt = $conn->prepare($sql);
if (!$stmt) json(['success'=>false,'message'=>'Erreur SQL: '.$conn->error]);
if ($types !== '') {
  $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$res = $stmt->get_result();

$items = [];
while ($row = $res->fetch_assoc()) {
  $name = $row['original_file_name'];
  $ext = strtolower(pathinfo((string)$name, PATHINFO_EXTENSION));
  $path = '/'.ltrim((string)$row['server_file_name'], '/');
  $items[] = [
    'id' => (int)$row['id'],
    'name' => $name,
    'date' => $row['deposit_date'],
    'file_type' => (int)$row['file_type'],
    'file_url' => $path,
    'view_url' => 'document.php?id='.(int)$row['id'],
    'ext' => $ext
  ];
}
$stmt->close();

json(['success'=>true,'items'=>$items]);
