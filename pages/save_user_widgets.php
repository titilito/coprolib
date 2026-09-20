<?php
require __DIR__.'/../db.php';
session_start();
$userId = $_SESSION['user_id'];
$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    $data = [];
}

// On simplifie : on remplace complètement la disposition de l'utilisateur
$del = $conn->prepare("DELETE FROM user_widgets WHERE user_id = ?");
if ($del) {
    $del->bind_param("i", $userId);
    $del->execute();
    $del->close();
}

if (!empty($data)) {
    $sql = "INSERT INTO user_widgets (user_id, widget_id, position_x, position_y, width, height)
            VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        foreach ($data as $widget) {
            $widgetId = isset($widget['widget_id']) ? (string)$widget['widget_id'] : '';
            $px = isset($widget['position_x']) ? (int)$widget['position_x'] : 0;
            $py = isset($widget['position_y']) ? (int)$widget['position_y'] : 0;
            $w  = isset($widget['width']) ? (int)$widget['width'] : 1;
            $h  = isset($widget['height']) ? (int)$widget['height'] : 1;
            $stmt->bind_param("isiiii", $userId, $widgetId, $px, $py, $w, $h);
            $stmt->execute();
        }
        $stmt->close();
    }
}

echo json_encode(["success" => true]);
?>
