<?php
require_once __DIR__.'/../db.php';

// Sélectionner les événements et la couleur de l'utilisateur associé
$sql = "SELECT e.id, e.name, e.start_date, e.end_date, e.description, u.color 
        FROM events e
        JOIN users u ON e.added_by = u.id
        WHERE e.is_deleted = 0";
$result = $conn->query($sql);

$events = array();

if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $events[] = array(
            'id' => $row['id'],
            'title' => $row['name'],
            'start' => $row['start_date'],
            'end'   => $row['end_date'],
            'description' => $row['description'],
            'color' => $row['color'] // Assigner la couleur de l'utilisateur
        );
    }
}

echo json_encode($events);

$conn->close();
?>
