<?php
// api/contacts_search.php
require_once __DIR__.'/../db.php';
header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
$limit = max(1, min( (int)($_GET['limit'] ?? 6), 25 ));

$items = [];
if ($q !== '') {
  $like = '%'.$q.'%';
  $sql = "SELECT id, name, company, category, phone, email
          FROM useful_contacts
          WHERE (name LIKE ? OR company LIKE ? OR category LIKE ? OR phone LIKE ? OR email LIKE ?)
          ORDER BY name ASC
          LIMIT ?";
  $st = $conn->prepare($sql);
  $st->bind_param('sssssi', $like,$like,$like,$like,$like,$limit);
  $st->execute();
  $rs = $st->get_result();
  while ($row = $rs->fetch_assoc()) {
    $items[] = [
      'id'       => (int)$row['id'],
      'name'     => $row['name'],
      'company'  => $row['company'],
      'category' => $row['category'],
      'phone'    => $row['phone'],
      'email'    => $row['email'],
    ];
  }
  $st->close();
}

echo json_encode(['items'=>$items], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
