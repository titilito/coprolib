<?php
session_start();
require_once __DIR__.'/../db.php';

if (!isset($_GET['token']) || !isset($_GET['doc_id'])) {
    die("Lien invalide.");
}

$token = $_GET['token'];
$documentId = intval($_GET['doc_id']);

// Vérifier le token et le statut du signataire
$query = "SELECT * FROM signatures WHERE token = ? AND document_id = ? AND status = 'pending'";
$stmt = $conn->prepare($query);
$stmt->bind_param('si', $token, $documentId);
$stmt->execute();
$result = $stmt->get_result();
$signature = $result->fetch_assoc();

if (!$signature) {
    die("Ce lien a déjà été utilisé ou est invalide.");
}

// Récupérer le document
$queryDoc = "SELECT server_file_name FROM documents WHERE id = ?";
$stmtDoc = $conn->prepare($queryDoc);
$stmtDoc->bind_param('i', $documentId);
$stmtDoc->execute();
$resultDoc = $stmtDoc->get_result();
$document = $resultDoc->fetch_assoc();

if (!$document) {
    die("Document introuvable.");
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Signer le document</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.14.305/pdf.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/interactjs@1.10.11/dist/interact.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
<div class="container mt-5">
    <h2>Signer le document</h2>
    <div id="pdfContainer">
        <canvas id="pdfCanvas"></canvas>
        <div id="signatureBox" contenteditable="true">Signature</div>
    </div>
    <button onclick="submitSignature()">Signer</button>
</div>

<script>
let pdfDoc, canvas, ctx;
const signatureBox = document.getElementById('signatureBox');

document.addEventListener('DOMContentLoaded', async function () {
    const pdfPath = 'documents/<?= htmlspecialchars($document['server_file_name']); ?>';
    await loadPDF(pdfPath);
});

async function loadPDF(url) {
    const loadingTask = pdfjsLib.getDocument(url);
    pdfDoc = await loadingTask.promise;
    canvas = document.getElementById('pdfCanvas');
    ctx = canvas.getContext('2d');
    const page = await pdfDoc.getPage(1);
    const viewport = page.getViewport({ scale: 1.5 });
    canvas.width = viewport.width;
    canvas.height = viewport.height;
    const renderContext = {
        canvasContext: ctx,
        viewport: viewport
    };
    await page.render(renderContext);
}

async function submitSignature() {
    const signatureData = {
        x: signatureBox.offsetLeft,
        y: signatureBox.offsetTop,
        width: signatureBox.offsetWidth,
        height: signatureBox.offsetHeight,
        content: signatureBox.innerText
    };

    try {
        const response = await fetch('save_signature.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                token: '<?= $token ?>',
                documentId: <?= $documentId ?>,
                signatureData
            })
        });
        const result = await response.json();
        if (result.success) {
            Swal.fire('Succès', 'Signature enregistrée avec succès.', 'success').then(() => {
                window.location.reload();
            });
        } else {
            Swal.fire('Erreur', result.error, 'error');
        }
    } catch (error) {
        console.error('Erreur:', error);
    }
}
</script>
</body>
</html>
