<?php
session_start();
require_once __DIR__.'/../db.php';

$user_id = $_SESSION['user_id']; // Récupère l'ID de l'utilisateur connecté

// Récupérer l'appartement associé à l'utilisateur
$sql = "SELECT a.id AS apartment_id 
        FROM apartments a
        JOIN user_apartment ua ON a.id = ua.apartment_id
        WHERE ua.user_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$apartment = $result->fetch_assoc();

if ($apartment) {
    $apartment_id = $apartment['apartment_id'];

    // Récupérer les compteurs associés à cet appartement
    $sql = "SELECT wm.id AS water_meter_id, wm.reference 
            FROM water_meters wm
            JOIN apartment_water_meter awm ON wm.id = awm.water_meter_id
            WHERE awm.apartment_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $apartment_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $meters = [];
    while ($row = $result->fetch_assoc()) {
        $meters[] = $row;
    }

    // Récupérer les données de consommation pour chaque compteur
    $data = [];
    foreach ($meters as $meter) {
        $sql = "SELECT meter_value, reading_date 
                FROM water_consumption 
                WHERE water_meter_id = ? 
                ORDER BY reading_date";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $meter['water_meter_id']);
        $stmt->execute();
        $result = $stmt->get_result();

        $consumption = [];
        while ($row = $result->fetch_assoc()) {
            $consumption[] = $row;
        }

        $data[] = [
            'meter_id' => $meter['water_meter_id'],
            'reference' => $meter['reference'],
            'consumption' => $consumption
        ];
    }

    // Retourner les données sous format JSON
    echo json_encode($data);
} else {
    echo json_encode(['error' => 'No apartment found for this user.']);
}
?>
