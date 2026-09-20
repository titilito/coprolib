<?php
require(__DIR__.'/../fpdf/fpdf.php');
require_once __DIR__.'/../db.php';

$documentId = $_GET['doc_id'];
$query = "SELECT * FROM signatures WHERE document_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $documentId);
$stmt->execute();
$result = $stmt->get_result();
$signatures = $result->fetch_all(MYSQLI_ASSOC);

$pdf = new FPDF();
$pdf->AddPage();

foreach ($signatures as $signature) {
    $data = json_decode($signature['signature_data'], true);
    $pdf->SetXY($data['x'], $data['y']);
    $pdf->Cell($data['width'], $data['height'], $data['content']);
}

$pdfPath = __DIR__ . '/../documents/signed_' . $documentId . '.pdf';
$pdf->Output('F', $pdfPath);

echo "Document signé généré avec succès : $pdfPath";
?>
