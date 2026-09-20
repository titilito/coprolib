<?php
// contacts_vcard.php?id=123
require_once __DIR__.'/../db.php';
session_start();
if (empty($_SESSION['user_id'])) { http_response_code(403); exit; }

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id<=0) { http_response_code(400); exit('Bad id'); }

$stmt = $conn->prepare("SELECT name, company, category, phone, email, website, address, notes
                        FROM useful_contacts WHERE id=? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$res) { http_response_code(404); exit('Not found'); }

$name = $res['name'];
$org  = $res['company'] ?: $res['category'];
$tel  = preg_replace('/\s+/', '', (string)$res['phone']);
$email= $res['email'] ?: '';
$url  = $res['website'] ?: '';
$adr  = $res['address'] ?: '';
$note = $res['notes'] ?: '';

$fn   = preg_replace('/[^a-z0-9\-\_]+/i','_', $name).'.vcf';

header('Content-Type: text/vcard; charset=utf-8');
header('Content-Disposition: attachment; filename="'.$fn.'"');

echo "BEGIN:VCARD\r\n";
echo "VERSION:3.0\r\n";
echo "FN:".str_replace(["\r","\n"],' ', $name)."\r\n";
if ($org)  echo "ORG:".str_replace(["\r","\n"],' ', $org)."\r\n";
if ($tel)  echo "TEL;TYPE=CELL,VOICE:$tel\r\n";
if ($email)echo "EMAIL;TYPE=INTERNET:$email\r\n";
if ($url)  echo "URL:$url\r\n";
if ($adr)  echo "ADR;TYPE=WORK:;;".str_replace(["\r","\n"],' ', $adr).";;;;\r\n";
if ($note) echo "NOTE:".str_replace(["\r","\n"],' ', $note)."\r\n";
echo "END:VCARD\r\n";
