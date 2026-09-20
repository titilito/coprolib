<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// Chemin vers le fichier PDF
$pdfPath = './documents/invoice-A-FR-2024-0000163322.pdf';

// Fonction principale
function processInvoice($pdfPath)
{
    if (!file_exists($pdfPath)) {
        die("Error: The PDF file does not exist.");
    }

    // Extraire le texte avec pdftotext
    $text = extractTextWithPdftotext($pdfPath);

    // Afficher le texte brut pour validation (décommenter pour debug)
    // echo nl2br($text); die();

    // Analyse des données
    $data = extractDataWithKeywords($text);
    // Retourner les données extraites
    return $data;
}

// Fonction pour extraire le texte avec pdftotext
function extractTextWithPdftotext($pdfPath)
{
    $outputFile = sys_get_temp_dir() . '/invoice_text.txt';
    $command = "pdftotext -layout " . escapeshellarg($pdfPath) . " " . escapeshellarg($outputFile);
    shell_exec($command);

    if (!file_exists($outputFile)) {
        die("Error: Failed to extract text with pdftotext.");
    }

    // Lire le contenu extrait
    $text = file_get_contents($outputFile);
    unlink($outputFile); // Nettoyer le fichier temporaire
    return $text;
}
function extractDataWithKeywords($text)
{
    $data = [];
    $text = normalizeText($text);

    // Correspondances par mot-clé
    $patterns = [
        // Date au format complet (inclut divers formats)
        'invoice_date' => '/\b(\d{4}-\d{2}-\d{2}|\d{2}[\/\- ]\d{2}[\/\- ]\d{4}|\d{1,2}[ ](?:janvier|février|mars|avril|mai|juin|juillet|août|septembre|octobre|novembre|décembre|jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[ ]\d{4}|(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\.?[ ]\d{1,2},?[ ]\d{4})\b/i',

        // Référence de facture
        'invoice_reference' => '/\b(?:numero|num|no|n)\s+(?:de\s+)?(?:facture|fct)?\s*:?[\s\-]*([A-Za-z0-9\-\/]+)/i',

        // SIRET (14 chiffres)
        'issuer_siret' => '/SIRET[:\s]+(\d{14})/i',

        // Montants principaux (HT, TVA, TTC)
        'amount_ht' => '/\bht[:\s]+(\d{1,3}(?:[.,]\d{3})*(?:[.,]\d{2})?)\s?(?:€|eur|euro|euros)?\b/i',
        'amount_ttc' => '/\bttc[:\s]+(\d{1,3}(?:[.,]\d{3})*(?:[.,]\d{2})?)\s?(?:€|eur|euro|euros)?\b/i',
    ];

    // Extraction des données principales
    foreach ($patterns as $key => $pattern) {
        if (preg_match($pattern, $text, $matches)) {
            $data[$key] = str_replace(',', '.', $matches[1]); // Convertir les virgules en points pour les nombres
        }
    }

    // Extraire tous les montants présents dans le texte
    $all_amounts = [];
    if (preg_match_all('/(\d{1,3}(?:[.,]\d{3})*(?:[.,]\d{2}))\s?(?:€|eur|euro|euros)?\b/i', $text, $matches)) {
        $all_amounts = array_map(fn($amount) => floatval(str_replace(',', '.', $amount)), $matches[1]);
    }

    // Filtrer les montants indésirables (par exemple, les dates formatées)
    $all_amounts = array_filter($all_amounts, function ($amount) {
        return $amount > 0.1 && $amount < 100000; // Exclut des valeurs absurdes ou non financières
    });

    // Obtenir la date actuelle au format jour.mois (par exemple, "14.07")
    $today = date('d.m');

    // Supprimer les montants qui correspondent à la date actuelle
    $all_amounts = array_filter($all_amounts, function ($amount) use ($today) {
        return number_format($amount, 2, '.', '') !== $today;
    });

    // Extraction du pourcentage de TVA
    if (preg_match('/\(\s*(\d{1,2}(?:[.,]\d{1,2})?)\s*%\s*\)/i', $text, $matches)) {
        $data['tva_rate'] = floatval(str_replace(',', '.', $matches[1])); // Pourcentage de TVA
        // Supprimer la TVA (exemple : 20) du tableau des montants
        $all_amounts = array_filter($all_amounts, fn($amount) => $amount != $data['tva_rate']);
    }

    // Mettre à jour les montants après filtrage
    $data['all_amounts'] = array_values($all_amounts); // Réindexer le tableau

    // Validation TTC : Vérifie si le montant le plus élevé correspond à HT + TVA
    if (count($all_amounts) >= 2) {
        $ht = min($all_amounts); // Montant HT (le plus petit)
        $ttc = max($all_amounts); // Montant TTC (le plus grand)
        $calculated_tva = $ht * (($data['tva_rate'] ?? 0) / 100); // Calcul de la TVA

        $data['is_ttc_valid'] = abs($ht + $calculated_tva - $ttc) < 0.01; // Tolérance de 0.01 pour les arrondis
    } else {
        $data['is_ttc_valid'] = false;
    }

    // Debugging pour validation
    echo "TVA Rate: " . ($data['tva_rate'] ?? 'Non trouvé') . "\n";
    echo "All amounts après filtrage: " . print_r($data['all_amounts'], true) . "\n";

    return $data;
}

function normalizeText($text)
{
    // Convertir en minuscule
    $text = mb_strtolower($text, 'UTF-8');

    // Supprimer les accents
    $text = iconv('UTF-8', 'ASCII//TRANSLIT', $text);

    // Remplacer '€' par 'eur' pour uniformiser
    $text = str_replace('€', 'eur', $text);
    echo "Texte normalisé :\n" . $text . "\n";

    return $text;
}




// Exécuter le traitement
$data = processInvoice($pdfPath);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice Extraction</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <h1 class="mb-4">Résultat de l'extraction de la facture</h1>
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th>Champ</th>
                    <th>Valeur</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Date de la facture</td>
                    <td><?= htmlspecialchars($data['invoice_date'] ?? 'Non trouvé') ?></td>
                </tr>
                <tr>
                    <td>Référence de la facture</td>
                    <td><?= htmlspecialchars($data['invoice_reference'] ?? 'Non trouvé') ?></td>
                </tr>
                <tr>
                    <td>SIRET</td>
                    <td><?= htmlspecialchars($data['issuer_siret'] ?? 'Non trouvé') ?></td>
                </tr>
                <tr>
                    <td>Montant HT</td>
                    <td><?= htmlspecialchars($data['amount_ht'] ?? 'Non trouvé') ?></td>
                </tr>
                <tr>
                    <td>Montant TVA</td>
                    <td><?= htmlspecialchars($data['amount_tva'] ?? 'Non trouvé') ?></td>
                </tr>
                <tr>
                    <td>Montant TTC</td>
                    <td><?= htmlspecialchars($data['amount_ttc'] ?? 'Non trouvé') ?></td>
                </tr>
                <tr>
                    <td>Validité TTC (HT + TVA = TTC)</td>
                    <td>
                        <?= isset($data['is_ttc_valid']) 
                            ? ($data['is_ttc_valid'] ? 'Valide' : 'Invalide') 
                            : 'Non calculé' ?>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</body>
</html>
