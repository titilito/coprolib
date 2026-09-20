<?php
header('Content-Type: application/json');
require_once __DIR__.'/../db.php';
session_start();
require_once __DIR__.'/../vendor/autoload.php';

use setasign\Fpdi\Fpdi;

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

// Récupération des données POST
$userId     = $_SESSION['user_id'];
$documentId = isset($_POST['document_id']) ? intval($_POST['document_id']) : 0;
$pageNumber = isset($_POST['page_number']) ? intval($_POST['page_number']) : 1;
$left       = isset($_POST['left'])   ? intval($_POST['left'])   : 50;
$top        = isset($_POST['top'])    ? intval($_POST['top'])    : 50;
$width      = isset($_POST['width'])  ? intval($_POST['width'])  : 60;
$height     = isset($_POST['height']) ? intval($_POST['height']) : 30;
$canvasWidth= isset($_POST['canvas_width']) ? intval($_POST['canvas_width']) : 800; // largeur en pixels du canvas
$signatureData = isset($_POST['signature']) ? $_POST['signature'] : '';

if ($documentId == 0 || empty($signatureData)) {
    echo json_encode(["success" => false, "error" => "Données invalides."]);
    exit;
}

// 🔹 Récupération du document
$query = "
    SELECT d.server_file_name, d.original_file_name, d.file_type 
    FROM documents d
    JOIN document_signatures ds ON ds.document_id = d.id
    JOIN user_apartment ua ON ds.apartment_id = ua.apartment_id
    WHERE d.id = ? AND ua.user_id = ?
";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $documentId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$document = $result->fetch_assoc();
$stmt->close();

if (!$document) {
    echo json_encode(["success" => false, "error" => "Document introuvable."]);
    exit;
}

$originalPath = ltrim($document['server_file_name'], '/');
$absolutePath = __DIR__ . '/../' . $originalPath;
if (!is_file($absolutePath)) {
    echo json_encode(["success" => false, "error" => "Fichier PDF introuvable sur le serveur."]);
    exit;
}

// Extraction des données de signature (découpage de la chaîne "data:image/png;base64,...")
$signatureParts = explode(",", $signatureData);
if(count($signatureParts) < 2) {
    echo json_encode(["success" => false, "error" => "Données de signature invalides."]);
    exit;
}
$signatureBase64 = $signatureParts[1];
$signaturePath = "signatures/signature_" . time() . ".png"; // stocké en DB, relatif à la racine
$signatureAbsPath = __DIR__ . '/../' . $signaturePath;

// 🔹 Enregistrement de la signature en image
if (!file_put_contents($signatureAbsPath, base64_decode($signatureBase64))) {
    echo json_encode(["success" => false, "error" => "Impossible d'enregistrer la signature."]);
    exit;
}

// 🔹 Ajout de la signature sur le PDF
$pdf = new FPDI();

// Définir le fichier source et récupérer le nombre de pages
$pageCount = $pdf->setSourceFile($absolutePath);

for ($i = 1; $i <= $pageCount; $i++) {
    $template = $pdf->importPage($i);
    $size     = $pdf->getTemplateSize($template);
    $orientation = ($size['width'] > $size['height']) ? 'L' : 'P';
    $pdf->AddPage($orientation, [$size['width'], $size['height']]);
    $pdf->useTemplate($template, 0, 0, $size['width'], $size['height']);
    if ($i == $pageNumber) {
        $pdf->Image($signatureAbsPath, 0, 0, $size['width'], $size['height'], "PNG");
    }
}

// 🔹 Écraser le fichier existant avec le document signé
$pdf->Output($absolutePath, 'F');

// 🔹 Mise à jour de la table document_signatures pour cet utilisateur
$query = "
    UPDATE document_signatures ds
    JOIN user_apartment ua ON ds.apartment_id = ua.apartment_id
    SET ds.signed_at = NOW(), ds.signature_path = ?
    WHERE ds.document_id = ? AND ua.user_id = ?
";
$stmt = $conn->prepare($query);
$stmt->bind_param("sii", $signaturePath, $documentId, $userId);
$stmt->execute();
$stmt->close();

// 🔹 Récupération de l'ID de l'appartement associé à la signature
$query = "
    SELECT ds.apartment_id
    FROM document_signatures ds
    JOIN user_apartment ua ON ds.apartment_id = ua.apartment_id
    WHERE ds.document_id = ? AND ua.user_id = ?
";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $documentId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$signatureInfo = $result->fetch_assoc();
$stmt->close();

if (!$signatureInfo) {
    echo json_encode(["success" => false, "error" => "Appartement non trouvé pour l'utilisateur."]);
    exit;
}

// 🔹 Association du document signé à l'appartement (sécurité)
if ($signatureInfo) {
    $apartmentId = (int)$signatureInfo['apartment_id'];
    if ($apartmentId > 0) {
        $insertQuery = "INSERT IGNORE INTO document_apartment (document_id, apartment_id) VALUES (?, ?)";
        $stmt = $conn->prepare($insertQuery);
        if ($stmt) {
            $stmt->bind_param("ii", $documentId, $apartmentId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

// 🔹 Retourner une réponse JSON
echo json_encode(["success" => true, "signed_document_id" => $documentId]);
exit;
