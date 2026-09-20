<?php 
$file = 'documents/test.txt';
$content = "Test d'écriture dans le dossier.\n";

if (file_put_contents($file, $content) !== false) {
    echo "✅ Écriture réussie dans le dossier.";
} else {
    echo "❌ Erreur : Impossible d'écrire dans le dossier.";
}

 ?>