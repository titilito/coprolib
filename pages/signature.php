<?php
require_once __DIR__.'/../db.php';

$sessionId = isset($_GET['session']) ? $_GET['session'] : die("Session invalide.");
$query = "SELECT document_id FROM signature_sessions WHERE session_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("s", $sessionId);
$stmt->execute();
$result = $stmt->get_result();
$sessionData = $result->fetch_assoc();

if (!$sessionData) {
    die("Session de signature non trouvée.");
}

$documentId = $sessionData['document_id'];
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Signature électronique</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/signature_pad/4.0.0/signature_pad.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <h2>Signature du document</h2>
    <canvas id="signature-pad" style="border: 1px solid black; width: 100%; height: 200px;"></canvas>
    <button onclick="clearSignature()">Effacer</button>
    <button onclick="signDocument()">Signer</button>

    <script>
        let signaturePad = new SignaturePad(document.getElementById("signature-pad"));

        function clearSignature() {
            signaturePad.clear();
        }

        function signDocument() {
            if (signaturePad.isEmpty()) {
                Swal.fire("Erreur", "Veuillez signer avant de valider.", "error");
                return;
            }

            let signatureData = signaturePad.toDataURL();

            fetch("save_signature.php", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    session_id: "<?= $sessionId ?>",
                    signature: signatureData
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire("Succès", "Signature enregistrée.", "success")
                        .then(() => window.location.href = "document.php?id=<?= $documentId ?>");
                } else {
                    Swal.fire("Erreur", "Impossible d'enregistrer la signature.", "error");
                }
            });
        }
    </script>
</body>
</html>
