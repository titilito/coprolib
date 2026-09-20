<?php
require __DIR__.'/../db.php';
session_start();
$userId = $_SESSION['user_id'];

$sql = "SELECT widget_id, position_x, position_y, width, height FROM user_widgets WHERE user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $userId);
$stmt->execute();
$result = $stmt->get_result();

$widgets = [];
while ($row = $result->fetch_assoc()) {
    $widgets[] = $row;
}

echo json_encode($widgets);
?>
