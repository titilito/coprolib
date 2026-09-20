<?php
require_once __DIR__.'/_bootstrap.php';


header('Content-Type: application/json; charset=utf-8');

$rs = $conn->query("
  SELECT id, name, company, category, phone, email, website, address, notes, photo_url
  FROM useful_contacts
  ORDER BY category ASC, name ASC
");

$cats = [];
$items = [];
while ($r = $rs->fetch_assoc()) {
  $items[] = [
    'id'       => (int)$r['id'],
    'name'     => $r['name'],
    'company'  => $r['company'],
    'category' => $r['category'],
    'phone'    => $r['phone'],
    'email'    => $r['email'],
    'website'  => $r['website'],
    'address'  => $r['address'],
    'notes'    => $r['notes'],
    'photo_url'=> $r['photo_url']
  ];
  $cats[$r['category']] = true;
}
echo json_encode([
  'success'=>true,
  'items'=>$items,
  'categories'=>array_keys($cats)
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
