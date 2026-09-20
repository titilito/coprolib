<?php
header('Content-Type: application/json');
require_once __DIR__.'/../db.php';

if (isset($_POST['id']) && isset($_POST['column']) && isset($_POST['value'])) {
    $id = $_POST['id'];
    $column = $_POST['column'];
    $value = $_POST['value'];

    // Mise à jour de la colonne spécifique
    $stmt = $conn->prepare("UPDATE users SET $column = ? WHERE id = ?");
    $stmt->bind_param('si', $value, $id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }

    $stmt->close();
} elseif (isset($_POST['id']) && isset($_POST['full_name']) && isset($_POST['email']) && isset($_POST['username']) && isset($_POST['right'])) {
    $id = $_POST['id'];
    $full_name = $_POST['full_name'];
    $email = $_POST['email'];
    $username = $_POST['username'];
    $right = $_POST['right'];

    // Mise à jour de toutes les colonnes pour un utilisateur donné
    $stmt = $conn->prepare("UPDATE users SET full_name = ?, email = ?, username = ?, `right` = ? WHERE id = ?");
    $stmt->bind_param('ssssi', $full_name, $email, $username, $right, $id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }

    $stmt->close();
} else {
    echo json_encode(['success' => false, 'error' => 'Paramètres manquants']);
}
?>
