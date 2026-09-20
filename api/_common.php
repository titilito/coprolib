<?php
// api/_common.php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../db.php';

function json_fail(int $code, string $msg, array $extra = []) {
  http_response_code($code);
  echo json_encode(['success'=>false,'message'=>$msg] + $extra, JSON_UNESCAPED_UNICODE);
  exit;
}
function json_ok(array $data = []) {
  echo json_encode(['success'=>true] + $data, JSON_UNESCAPED_UNICODE);
  exit;
}

function require_user_id(): int {
  if (empty($_SESSION['user_id'])) json_fail(401, 'Non authentifié');
  return (int)$_SESSION['user_id'];
}

function get_input(): array {
  $raw = file_get_contents('php://input');
  $json = json_decode($raw, true);
  if (is_array($json)) return $json;
  return $_POST ?: $_GET;
}

/** Vérif CSRF si présent côté client ; on n’en fait pas une condition bloquante si tu ne l’envoies pas. */
function check_csrf_optional(): void {
  if (!empty($_SESSION['csrf_token'])) {
    $hdr = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($hdr !== '' && $hdr !== $_SESSION['csrf_token']) {
      json_fail(419, 'CSRF invalide');
    }
  }
}
