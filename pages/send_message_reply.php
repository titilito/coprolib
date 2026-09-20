<?php
// send_message_reply.php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['success'=>false,'msg'=>'Unauth']); exit; }
require_once __DIR__.'/../db.php';

$userId = (int)$_SESSION['user_id'];
$body   = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$origId = isset($body['original_message_id']) ? (int)$body['original_message_id'] : 0;
$reply  = trim($body['reply'] ?? '');

if ($origId <= 0 || $reply === '') { http_response_code(400); echo json_encode(['success'=>false,'msg'=>'Bad input']); exit; }

// Récupérer le message d’origine (et vérifier qu’il appartient bien à l’utilisateur)
$sql = "SELECT id, title, sender_user_id FROM user_messages WHERE id = ? AND user_id = ? LIMIT 1";
$st = $conn->prepare($sql);
$st->bind_param('ii', $origId, $userId);
$st->execute();
$m = $st->get_result()->fetch_assoc();
$st->close();

if (!$m) { http_response_code(404); echo json_encode(['success'=>false,'msg'=>'Not found']); exit; }
$toUser = (int)($m['sender_user_id'] ?? 0);
if ($toUser <= 0) { http_response_code(400); echo json_encode(['success'=>false,'msg'=>'Pas d’expéditeur sur le message initial']); exit; }

$title = 'Re: '.($m['title'] ?? '');
$q = $conn->prepare("INSERT INTO user_messages (user_id, sender_user_id, title, message, status, created_at) VALUES (?, ?, ?, ?, 'unread', NOW())");
$q->bind_param('iiss', $toUser, $userId, $title, $reply);
$ok = $q->execute();
$q->close();

echo json_encode(['success'=>$ok]);
