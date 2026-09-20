<?php
include(__DIR__.'/../db.php');

if (isset($_GET['id'])) {
    $notificationId = intval($_GET['id']);
    $query = "UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $notificationId);
    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => $stmt->error]);
    }
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'error' => 'ID manquant']);
}
?>