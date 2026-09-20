<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dépôt de Facture</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h1 class="text-center">Déposer une Facture</h1>

        <form id="uploadForm" enctype="multipart/form-data" method="POST" action="process_invoice.php">
            <!-- Dépôt de fichier -->
            <div class="mb-3">
                <label for="file" class="form-label">Sélectionner la facture (PDF ou image)</label>
                <input type="file" class="form-control" id="file" name="file" required>
            </div>

            <!-- Informations extraites automatiquement (LAD) -->
            <div class="mb-3">
                <label for="type" class="form-label">Type de facture (extrait automatiquement)</label>
                <input type="text" class="form-control" id="type" name="type" value="<?= $_GET['type'] ?? '' ?>" readonly>
            </div>

            <div class="mb-3">
                <label for="montant" class="form-label">Montant total (extrait automatiquement)</label>
                <input type="text" class="form-control" id="montant" name="montant" value="<?= $_GET['montant'] ?? '' ?>" readonly>
            </div>

            <div class="mb-3">
                <label for="date_facture" class="form-label">Date de la facture (extraite automatiquement)</label>
                <input type="date" class="form-control" id="date_facture" name="date_facture" value="<?= $_GET['date_facture'] ?? '' ?>" readonly>
            </div>

            <!-- Champs à remplir manuellement par l'utilisateur -->
            <div class="mb-3">
                <label for="etage_1_conso" class="form-label">Consommation 1er étage (en m³)</label>
                <input type="number" step="0.01" class="form-control" id="etage_1_conso" name="etage_1_conso" required>
            </div>

            <div class="mb-3">
                <label for="etage_2_conso" class="form-label">Consommation 2ème étage (en m³)</label>
                <input type="number" step="0.01" class="form-control" id="etage_2_conso" name="etage_2_conso" required>
            </div>

            <div class="mb-3">
                <label for="rdc_conso" class="form-label">Consommation RDC (en m³)</label>
                <input type="number" step="0.01" class="form-control" id="rdc_conso" name="rdc_conso" required>
            </div>

            <div class="mb-3">
                <label for="maison_conso" class="form-label">Consommation Maison indépendante (en m³)</label>
                <input type="number" step="0.01" class="form-control" id="maison_conso" name="maison_conso" required>
            </div>

            <button type="submit" class="btn btn-primary">Déposer la facture</button>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
