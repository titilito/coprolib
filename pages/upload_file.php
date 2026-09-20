<?php
session_start();
require_once __DIR__.'/../db.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // Vérifie si un fichier a été téléchargé
    if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__.'/../files/';
        $originalFileName = $_FILES['file']['name']; // Le nom original du fichier
        $fileType = $_FILES['file']['type']; // Le type MIME du fichier
        $tmpPath = $_FILES['file']['tmp_name'];
        $sha256 = hash_file('sha256', $tmpPath);
        if (!$sha256) {
            echo "Erreur: Impossible de calculer l'empreinte du fichier.";
            exit();
        }

        // Vérifier que c'est bien un PDF
        if ($fileType !== 'application/pdf') {
            echo "Erreur: Le fichier doit être un PDF.";
            exit();
        }

        // Créer un nom unique pour le fichier sur le serveur
        $uniqueFileName = uniqid() . '-' . basename($originalFileName);
        $filePath = $uploadDir . $uniqueFileName;

        // Déplacer le fichier dans le dossier des fichiers
        $dupStmt = $conn->prepare("SELECT id FROM documents WHERE sha256 = ? AND is_deleted = 0 LIMIT 1");
        if ($dupStmt) {
            $dupStmt->bind_param('s', $sha256);
            $dupStmt->execute();
            $dup = $dupStmt->get_result()->fetch_assoc();
            $dupStmt->close();
            if ($dup) {
                echo "Alerte: Ce fichier est déjà présent.";
                exit();
            }
        }

        if (move_uploaded_file($tmpPath, $filePath)) {
            // Stocker les informations dans la base de données
            $userId = $_SESSION['user_id'];
            $dateDepot = date('Y-m-d H:i:s');
            
            $sql = "INSERT INTO documents (original_file_name, server_file_name, sha256, deposit_date, user_id, file_type)
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssssis", $originalFileName, $uniqueFileName, $sha256, $dateDepot, $userId, $fileType);

            if ($stmt->execute()) {
                echo "Le fichier a été téléchargé avec succès.";
            } else {
                echo "Erreur lors de l'enregistrement dans la base de données.";
            }
        } else {
            echo "Erreur lors du téléchargement du fichier.";
        }
    } else {
        echo "Aucun fichier téléchargé.";
    }
}
?>
