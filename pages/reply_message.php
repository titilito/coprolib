<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user_id'])) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Non authentifié']); exit; }
require_once __DIR__.'/../db.php';

$in = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$msgId = (int)($in['message_id'] ?? 0);
$body  = trim((string)($in['body'] ?? ''));
$uid   = (int)$_SESSION['user_id'];
if ($msgId<=0 || $body===''){ http_response_code(400); echo json_encode(['success'=>false,'message'=>'Paramètres manquants']); exit; }

// Vérifier que le message appartient à l'utilisateur
$st = $conn->prepare("SELECT 1 FROM user_messages WHERE id=? AND user_id=? LIMIT 1");
$st->bind_param('ii', $msgId, $uid); $st->execute();
$ok = (bool)$st->get_result()->fetch_row(); $st->close();
if (!$ok){ http_response_code(403); echo json_encode(['success'=>false,'message'=>'Accès refusé']); exit; }

// Créer la table si absente (léger filet de sécurité)
$conn->query("CREATE TABLE IF NOT EXISTS user_message_replies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  message_id INT NOT NULL,
  user_id INT NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(message_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Insérer la réponse
$st2 = $conn->prepare("INSERT INTO user_message_replies (message_id, user_id, body) VALUES (?,?,?)");
$st2->bind_param('iis', $msgId, $uid, $body);
$ok2 = $st2->execute(); $st2->close();

// (Optionnel) marquer le message comme 'answered'
$conn->query("UPDATE user_messages SET status = IF(status='unread','read',status) WHERE id=".$msgId." AND user_id=".$uid);

echo json_encode(['success'=>$ok2]);
