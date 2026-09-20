<?php
require_once __DIR__.'/../db.php';

$documentId = isset($_GET['document_id']) ? intval($_GET['document_id']) : 0;

if ($documentId == 0) {
    die("Document non spécifié.");
}

// Récupérer la liste des appartements
$query = "SELECT id, `name` FROM apartments";
$result = $conn->query($query);
$apartments = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Configuration de la signature</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body>
    <div class="container mt-5">
        <h2>Sélection des appartements</h2>
        <p>Sélectionnez les appartements concernés :</p>

        <form id="signatureForm">
            <input type="hidden" name="document_id" value="<?= $documentId ?>">

            <?php foreach ($apartments as $apartment): ?>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="signataires[]" value="<?= $apartment['id'] ?>" id="apt_<?= $apartment['id'] ?>">
                    <label class="form-check-label" for="apt_<?= $apartment['id'] ?>">
                        <?= htmlspecialchars($apartment['name']); ?>
                    </label>
                </div>
            <?php endforeach; ?>

            <button type="submit" class="btn btn-primary mt-3">Valider</button>
        </form>
    </div>

    <script>
        document.getElementById("signatureForm").addEventListener("submit", function(e) {
            e.preventDefault();

            let formData = new FormData(this);

            fetch("process_signature.php", {
                method: "POST",
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        title: "Enregistré",
                        text: "Les appartements ont été enregistrés pour la signature.",
                        icon: "success"
                    }).then(() => {
                        window.location.href = "document.php?id=<?= $documentId ?>";
                    });
                } else {
                    Swal.fire("Erreur", "Impossible d'enregistrer les appartements.", "error");
                }
            });
        });
    </script>
</body>
</html>
