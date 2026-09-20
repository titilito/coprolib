<?php
$output = null;
$return_var = null;

// Commande pour démarrer ou redémarrer Tesseract (à adapter en fonction du serveur)
exec('sudo service tesseract restart', $output, $return_var);

// Préparation du message et du type d'alerte en fonction du résultat
if ($return_var === 0) {
    $message = "Tesseract a été redémarré avec succès.";
    $icon = "success";
} else {
    $message = "Échec du redémarrage de Tesseract.";
    $icon = "error";
}

// Rediriger vers la page admin.php avec les paramètres du message et de l'icône
header("Location: admin.php?message=" . urlencode($message) . "&icon=" . $icon);
exit();
?>
