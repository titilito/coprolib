<?php
require __DIR__.'/../db.php'; // Connexion à la base

header('Content-Type: application/json');

$data = json_decode(file_get_contents("php://input"), true);
if (!isset($data['solde'])) {
    echo json_encode(['success' => false, 'error' => 'Données invalides']);
    exit;
}

$nouveauSolde = floatval($data['solde']);

// Enregistrer le solde en BDD
$stmt = $conn->prepare("INSERT INTO solde_historique (solde, date_saisie, admin_id) VALUES (?, NOW(), ?)");
$admin_id = 1; // Remplace par l'ID de l'admin connecté

if ($stmt->execute([$nouveauSolde, $admin_id])) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'error' => 'Erreur SQL']);
}
?>
