<?php
// Endpoint JSON : aucune sortie parasite (warning, notice) ne doit polluer la réponse.
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__.'/../db.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../vendor/autoload.php';

use setasign\Fpdi\Fpdi;

function respond(array $payload, int $status = 200): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$userId = (int)($_SESSION['user_id'] ?? 0);
if ($userId <= 0) {
    respond(["success" => false, "error" => "Session expirée, reconnectez-vous."], 401);
}

// Récupération des données POST
$documentId    = isset($_POST['document_id']) ? intval($_POST['document_id']) : 0;
$pageNumber    = isset($_POST['page_number']) ? intval($_POST['page_number']) : 1;
$signatureData = $_POST['signature'] ?? '';
// Position et largeur en fraction de la page (origine en haut à gauche)
$posX = isset($_POST['pos_x']) ? (float)$_POST['pos_x'] : -1;
$posY = isset($_POST['pos_y']) ? (float)$_POST['pos_y'] : -1;
$posW = isset($_POST['pos_w']) ? (float)$_POST['pos_w'] : 0;

if ($documentId <= 0 || $signatureData === '') {
    respond(["success" => false, "error" => "Données invalides."], 400);
}
if ($posX < 0 || $posX >= 1 || $posY < 0 || $posY >= 1 || $posW <= 0 || $posW > 1) {
    respond(["success" => false, "error" => "Position de la signature invalide."], 400);
}

// 🔹 Le document doit avoir une signature en attente pour l'utilisateur
$query = "
    SELECT d.server_file_name
    FROM documents d
    JOIN document_signatures ds ON ds.document_id = d.id
    JOIN user_apartment ua ON ds.apartment_id = ua.apartment_id
    WHERE d.id = ? AND ua.user_id = ? AND ds.signed_at IS NULL AND d.is_deleted = 0
    LIMIT 1
";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $documentId, $userId);
$stmt->execute();
$document = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$document) {
    respond(["success" => false, "error" => "Aucune signature en attente pour ce document."], 404);
}

$absolutePath = __DIR__ . '/../' . ltrim($document['server_file_name'], '/');
if (!is_file($absolutePath)) {
    respond(["success" => false, "error" => "Fichier PDF introuvable sur le serveur."], 404);
}

// 🔹 Décodage de la signature ("data:image/png;base64,...")
if (!preg_match('#^data:image/png;base64,(.+)$#', $signatureData, $m)) {
    respond(["success" => false, "error" => "Données de signature invalides."], 400);
}
$signatureBin = base64_decode($m[1], true);
if ($signatureBin === false || strncmp($signatureBin, "\x89PNG\r\n\x1a\n", 8) !== 0) {
    respond(["success" => false, "error" => "Image de signature invalide."], 400);
}

$signaturePath    = "signatures/signature_" . $documentId . "_" . $userId . "_" . uniqid() . ".png"; // relatif à la racine
$signatureAbsPath = __DIR__ . '/../' . $signaturePath;
if (file_put_contents($signatureAbsPath, $signatureBin) === false) {
    respond(["success" => false, "error" => "Impossible d'enregistrer la signature."], 500);
}
$imgSize = @getimagesize($signatureAbsPath);
if (!$imgSize || $imgSize[0] <= 0) {
    @unlink($signatureAbsPath);
    respond(["success" => false, "error" => "Image de signature illisible."], 400);
}
$imgRatio = $imgSize[1] / $imgSize[0]; // hauteur / largeur

// 🔹 Verrou : plusieurs copropriétaires peuvent signer en même temps le même PDF
$lock = fopen($absolutePath . '.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX)) {
    @unlink($signatureAbsPath);
    respond(["success" => false, "error" => "Document verrouillé, réessayez."], 503);
}

$tmpPath = $absolutePath . '.tmp';
try {
    $pdf = new Fpdi();
    $pageCount = $pdf->setSourceFile($absolutePath);
    if ($pageNumber < 1 || $pageNumber > $pageCount) {
        throw new RuntimeException("Page $pageNumber inexistante.");
    }

    for ($i = 1; $i <= $pageCount; $i++) {
        $template = $pdf->importPage($i);
        $size     = $pdf->getTemplateSize($template);
        $orientation = ($size['width'] > $size['height']) ? 'L' : 'P';
        $pdf->AddPage($orientation, [$size['width'], $size['height']]);
        $pdf->useTemplate($template, 0, 0, $size['width'], $size['height']);
        if ($i === $pageNumber) {
            $w = min($posW * $size['width'], $size['height'] / $imgRatio);
            $h = $w * $imgRatio;
            $x = min($posX * $size['width'], $size['width'] - $w);
            $y = min($posY * $size['height'], $size['height'] - $h);
            $pdf->Image($signatureAbsPath, max(0, $x), max(0, $y), $w, $h, "PNG");
        }
    }

    // Écriture dans un fichier temporaire puis remplacement atomique : pas de PDF corrompu en cas d'échec.
    $pdf->Output('F', $tmpPath);
    if (!rename($tmpPath, $absolutePath)) {
        throw new RuntimeException("Impossible de remplacer le PDF.");
    }
} catch (Throwable $e) {
    @unlink($tmpPath);
    @unlink($signatureAbsPath);
    flock($lock, LOCK_UN);
    fclose($lock);
    error_log('save_signature: ' . $e->getMessage());
    respond(["success" => false, "error" => "Impossible d'apposer la signature sur le PDF : " . $e->getMessage()], 500);
}
flock($lock, LOCK_UN);
fclose($lock);

// 🔹 Mise à jour de l'empreinte du fichier modifié
$sha256 = hash_file('sha256', $absolutePath);
$stmt = $conn->prepare("UPDATE documents SET sha256 = ? WHERE id = ?");
$stmt->bind_param("si", $sha256, $documentId);
$stmt->execute();
$stmt->close();

// 🔹 Marque comme signées les demandes de tous les appartements de l'utilisateur
$query = "
    UPDATE document_signatures ds
    JOIN user_apartment ua ON ds.apartment_id = ua.apartment_id
    SET ds.signed_at = NOW(), ds.signature_path = ?
    WHERE ds.document_id = ? AND ua.user_id = ? AND ds.signed_at IS NULL
";
$stmt = $conn->prepare($query);
$stmt->bind_param("sii", $signaturePath, $documentId, $userId);
$stmt->execute();
$stmt->close();

respond(["success" => true, "signed_document_id" => $documentId]);
