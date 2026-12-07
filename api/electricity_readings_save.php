<?php
// api/electricity_readings_save.php — déclare manuellement une consommation
// (ex: relevé Linky affiché à domicile, ou conso lue sur une facture EDF)
// sur une période donnée. Réservé aux admins (compteur des parties communes,
// pas un compteur d'appartement).
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../lib/electricity_helpers.php';

must_admin($conn);
check_csrf();
electricity_ensure_schema($conn);

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!is_array($data)) $data = $_POST ?: $_GET;

$periodStart = trim((string)($data['period_start'] ?? ''));
$periodEnd   = trim((string)($data['period_end'] ?? ''));
$kwh         = $data['kwh'] ?? null;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodStart) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $periodEnd)) {
    json(['success' => false, 'message' => 'Dates invalides.']);
}
if ($periodStart > $periodEnd) {
    json(['success' => false, 'message' => 'La date de fin doit être après la date de début.']);
}
if ($kwh === null || !is_numeric($kwh) || (float)$kwh < 0) {
    json(['success' => false, 'message' => 'Consommation (kWh) invalide.']);
}
$kwhF = (float)$kwh;

$meterId = (int)($data['meter_id'] ?? 0);
if ($meterId <= 0) {
    $res = $conn->query('SELECT id FROM electricity_meters ORDER BY id ASC LIMIT 1');
    $row = $res ? $res->fetch_assoc() : null;
    if ($row) {
        $meterId = (int)$row['id'];
    } else {
        $ref  = 'manual-communes';
        $desc = 'Compteur parties communes';
        $stmt = $conn->prepare("INSERT INTO electricity_meters (reference, description, provider) VALUES (?, ?, 'manual')");
        $stmt->bind_param('ss', $ref, $desc);
        $stmt->execute();
        $meterId = (int)$stmt->insert_id;
        $stmt->close();
    }
}

$stmt = $conn->prepare("INSERT INTO electricity_consumption (electricity_meter_id, period_start, period_end, kwh, source)
                         VALUES (?, ?, ?, ?, 'manual')
                         ON DUPLICATE KEY UPDATE kwh = VALUES(kwh)");
if (!$stmt) json(['success' => false, 'message' => 'Erreur SQL: ' . $conn->error]);
$stmt->bind_param('issd', $meterId, $periodStart, $periodEnd, $kwhF);
if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    json(['success' => false, 'message' => 'Erreur SQL: ' . $err]);
}
$stmt->close();

json(['success' => true]);
