<?php
require_once __DIR__.'/../db.php';
include(__DIR__.'/../header.php');
session_start();

$documentId = isset($_GET['document_id']) ? intval($_GET['document_id']) : 0;
$userId = $_SESSION['user_id'];

if ($documentId == 0) {
    die("Document non spécifié.");
}

// Vérifier si l'utilisateur doit signer ce document
$query = "
    SELECT ds.id, d.server_file_name, d.original_file_name, ds.apartment_id
    FROM document_signatures ds
    JOIN documents d ON ds.document_id = d.id
    JOIN user_apartment ua ON ds.apartment_id = ua.apartment_id
    WHERE ds.document_id = ? AND ua.user_id = ? AND ds.signed_at IS NULL
";
$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $documentId, $userId);
$stmt->execute();
$result = $stmt->get_result();
$document = $result->fetch_assoc();

if (!$document) {
    die("Vous n'avez pas de signature requise pour ce document.");
}

$documentPath = "/" . $document['server_file_name'];

?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Signature électronique</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/2.11.338/pdf.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/signature_pad@4.0.0"></script>
    <style>
        body {
            background-color: #f8f9fa;
            text-align: center;
        }

        .pdf-wrapper {
            position: relative;  /* inchangé */
            width: 80%;         /* inchangé */
            margin: 0 auto;     /* inchangé */
            height: 80vh;       /* ajouté */
        }

        #pdf-container {
            position: relative;
            width: 100%;
            height: 100%;       /* modifié */
            margin: 0;
            padding: 0;
            border: none;
            background: white;
            overflow: auto;
        }

        #pdf-canvas, #signature-pad {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
        }
        .controls {
            margin-top: 15px;
        }

        .btn-clear, .btn-save {
            margin: 5px;
        }
    </style>
</head>
<body>

    <h2>Signature du document</h2>
    <p>Document: <b><?= htmlspecialchars($document['original_file_name']) ?></b></p>

    <div class="pdf-wrapper">
        <div id="pdf-container">
            <canvas id="pdf-canvas"></canvas>
            <canvas id="signature-pad"></canvas>
        </div>
    </div>

    <div class="controls">
        <button class="btn btn-primary" id="prev-page">⬅️ Page précédente</button>
        <span id="page-info"></span>
        <button class="btn btn-primary" id="next-page">Page suivante ➡️</button>
        <button class="btn btn-danger btn-clear">❌ Effacer</button>
        <button class="btn btn-success btn-save">✅ Valider</button>
    </div>
    <script>
    // ✅ Récupérer l'ID du document depuis PHP
    let documentId = <?= json_encode($documentId) ?>;

    let pdfUrl = "<?= $documentPath ?>";
    let pdfDoc = null, pageNum = 1;
    const pdfCanvas = document.getElementById("pdf-canvas");
    const signatureCanvas = document.getElementById("signature-pad");
    let pdfCtx = pdfCanvas.getContext("2d");

    const signatureOptions = {
        minWidth: 1,
        maxWidth: 3,
        penColor: "black",
        throttle: 0, // Ajouter ceci pour plus de précision
        velocityFilterWeight: 0.2 // Ajouter ceci pour un meilleur rendu
    };
    let signaturePad = new SignaturePad(signatureCanvas, signatureOptions);

    function fitCanvases(viewport) {
        let ratio = Math.max(window.devicePixelRatio || 1, 1);
        const width = viewport.width;
        const height = viewport.height;

        pdfCanvas.width = width * ratio;
        pdfCanvas.height = height * ratio;
        pdfCanvas.style.width = width + "px";
        pdfCanvas.style.height = height + "px";
        pdfCtx = pdfCanvas.getContext("2d");
        pdfCtx.setTransform(ratio, 0, 0, ratio, 0, 0);

        signatureCanvas.width = width * ratio;
        signatureCanvas.height = height * ratio;
        signatureCanvas.style.width = width + "px";
        signatureCanvas.style.height = height + "px";
        const sigCtx = signatureCanvas.getContext("2d");
        sigCtx.setTransform(ratio, 0, 0, ratio, 0, 0);

        signaturePad = new SignaturePad(signatureCanvas, signatureOptions);
    }

    function renderPage(num) {
        pdfDoc.getPage(num).then(function(page) {
            let container = document.getElementById("pdf-container");
            let containerWidth = container.clientWidth;
            
            let viewport = page.getViewport({ scale: containerWidth / page.getViewport({ scale: 1 }).width });

            fitCanvases(viewport);
            signaturePad.clear();

            let renderContext = { canvasContext: pdfCtx, viewport: viewport };
            page.render(renderContext).promise.then(() => {
                signaturePad.clear();
            });
            
            document.getElementById("page-info").innerText = `Page ${num} / ${pdfDoc.numPages}`;
        });
    }

    pdfjsLib.getDocument(pdfUrl).promise.then(function(pdf) {
        pdfDoc = pdf;
        renderPage(pageNum);
    });

    window.addEventListener("resize", () => {
        if (pdfDoc) {
            renderPage(pageNum);
        }
    });

    // Navigation entre les pages
    document.getElementById("prev-page").addEventListener("click", function() {
        if (pageNum > 1) {
            signaturePad.clear();
            pageNum--;
            renderPage(pageNum);
        }
    });

    document.getElementById("next-page").addEventListener("click", function() {
        if (pageNum < pdfDoc.numPages) {
            signaturePad.clear();
            pageNum++;
            renderPage(pageNum);
        }
    });

    // Effacer la signature
    document.querySelector(".btn-clear").addEventListener("click", function() {
        signaturePad.clear();
    });

    document.querySelector(".btn-save").addEventListener("click", function() {
        if (signaturePad.isEmpty()) {
            Swal.fire("Erreur", "Veuillez signer avant de valider.", "error");
            return;
        }

        Swal.fire({
            title: "Signature en cours...",
            text: "Veuillez patienter pendant que votre signature est appliquée au document.",
            allowOutsideClick: false,
            allowEscapeKey: false,
            didOpen: () => { Swal.showLoading(); }
        });

        // Récupération du conteneur PDF
        let container = document.getElementById("pdf-container");
        let containerRect = container.getBoundingClientRect();
        let signatureRect = signatureCanvas.getBoundingClientRect();
        
        // Calcul des coordonnées relatives par rapport au conteneur
        let leftValue = signatureRect.left - containerRect.left;
        let topValue  = signatureRect.top - containerRect.top;

        console.log("Container rect:", containerRect);
        console.log("Signature rect:", signatureRect);
        console.log("leftValue:", leftValue, "topValue:", topValue);
        console.log("canvasWidth:", container.clientWidth);

        
        // Récupération de la largeur et hauteur réelles de la signature (en pixels)
        let desiredWidth  = signatureRect.width;
        let desiredHeight = signatureRect.height;
        
        // Récupérer la largeur du conteneur pour la conversion en unités PDF
        let canvasWidth = container.clientWidth;
        
        // Préparation des données à envoyer
        let formData = new FormData();
        formData.append("document_id", documentId);
        formData.append("page_number", pageNum);
        formData.append("signature", signaturePad.toDataURL());
        formData.append("left", leftValue);
        formData.append("top", topValue);
        formData.append("width", desiredWidth);
        formData.append("height", desiredHeight);
        formData.append("canvas_width", canvasWidth); // Important pour la conversion côté PHP

        fetch("save_signature.php", {
            method: "POST",
            body: formData
        })
        .then(response => response.text())
        .then(text => {
            console.log("Réponse brute:", text);
            try {
                let data = JSON.parse(text);
                if (data.success) {
                    Swal.fire({
                        title: "✅ Signature enregistrée",
                        text: "Votre signature a été ajoutée au document.",
                        icon: "success"
                    }).then(() => {
                        window.location.href = "index.php";
                    });
                } else {
                    Swal.fire("Erreur", data.error, "error");
                }
            } catch (error) {
                console.error("Erreur JSON:", error);
                Swal.fire("Erreur", "Problème technique. Vérifiez la console.", "error");
            }
        });
    });

</script>


</body>

<?php   
include(__DIR__.'/../footer.php');
?>
</html>
