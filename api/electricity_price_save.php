<?php
// api/electricity_price_save.php — enregistre le prix du kWh (global).
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../lib/electricity_helpers.php';

must_admin($conn);
check_csrf();

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) $data = $_POST ?: $_GET;

$value = isset($data['value']) ? trim((string)$data['value']) : '';
if ($value === '' || !is_numeric($value) || (float)$value < 0) {
    json(['success' => false, 'message' => 'Valeur invalide']);
}

$val = number_format((float)$value, 4, '.', '');
if (!electricity_set_setting($conn, 'electricity_eur_per_kwh', $val)) {
    json(['success' => false, 'message' => 'Erreur SQL: ' . $conn->error]);
}

json(['success' => true, 'value' => $val]);
