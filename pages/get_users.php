<?php
// Aucun espace ou ligne vide avant ce bloc
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start(); // Assure-toi que ceci est la première ligne
header('Content-Type: application/json');

require_once __DIR__.'/../db.php';

// Vérification de la session utilisateur
if (!isset($_SESSION['user_id']) && $_SESSION['user_id'] !== 0) {
    echo json_encode(['success' => false, 'message' => 'Utilisateur non connecté']);
    exit();
}

$query = "SELECT id, username FROM users";
$result = $conn->query($query);

$users = [];
while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}

echo json_encode(['success' => true, 'data' => $users]);
exit();
?>
