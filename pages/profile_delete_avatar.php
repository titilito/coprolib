<?php
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../db.php';
if (empty($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['success'=>false]); exit; }
header('Content-Type: application/json');

$userId = (int)$_SESSION['user_id'];
$old = null;
$st = $conn->prepare("SELECT profile_picture FROM users WHERE id=?");
$st->bind_param("i",$userId); $st->execute(); $st->bind_result($old); $st->fetch(); $st->close();

if ($old && is_file(__DIR__.'/../'.$old)) @unlink(__DIR__.'/../'.$old);

$st = $conn->prepare("UPDATE users SET profile_picture=NULL WHERE id=?");
$st->bind_param("i",$userId);
$ok = $st->execute();
$st->close();

echo json_encode(['success'=>$ok]);
