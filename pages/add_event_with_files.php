<?php
session_start();
require_once __DIR__.'/../db.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Fonction pour enregistrer les logs dans un fichier
function logMessage($message) {
    $logFile = __DIR__ . '/../event_upload.log';  // Nom du fichier log
    $currentDateTime = date('Y-m-d H:i:s');
    $logMessage = "[" . $currentDateTime . "] " . $message . "\n";
    file_put_contents($logFile, $logMessage, FILE_APPEND);
}

// Vérifier si la requête est bien de type POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    logMessage("Requête POST reçue");

    // Récupérer les données du formulaire
    $eventName = $_POST['eventName'] ?? null;
    $startDate = $_POST['startDate'] ?? null;
    $endDate = $_POST['endDate'] ?? null;
    $description = $_POST['eventDescription'] ?? '';
    $userId = $_SESSION['user_id'] ?? null;

    if (!$eventName || !$startDate || !$endDate || !$userId) {
        logMessage("Erreur: Un des champs requis est vide.");
        echo "Erreur: Un des champs requis est vide.";
        exit();
    }

    logMessage("Données reçues: Nom de l'événement = $eventName, Date de début = $startDate, Date de fin = $endDate, Description = $description, Utilisateur ID = $userId");

    // Insérer l'événement dans la table "events"
    $sql = "INSERT INTO events (name, start_date, end_date, description, user_id) VALUES (?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        logMessage("Erreur de préparation de la requête d'insertion de l'événement: " . $conn->error);
        exit("Erreur lors de l'insertion de l'événement.");
    }
    $stmt->bind_param("ssssi", $eventName, $startDate, $endDate, $description, $userId);

    if ($stmt->execute()) {
        $eventId = $stmt->insert_id;  // Récupérer l'ID de l'événement nouvellement créé
        logMessage("Événement inséré avec succès avec ID = $eventId");
    } else {
        logMessage("Erreur lors de l'exécution de la requête d'insertion de l'événement: " . $stmt->error);
        exit("Erreur lors de l'insertion de l'événement.");
    }

    // Gestion des fichiers joints
    if (isset($_FILES['files'])) {
        logMessage("Fichiers détectés. Début de la gestion des fichiers...");

        $uploadDir = __DIR__.'/../files/';  // Dossier de destination pour les fichiers

        // Vérifier si le dossier de destination est accessible
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            logMessage("Erreur: Le dossier de destination '$uploadDir' n'existe pas ou n'est pas accessible en écriture.");
            exit("Erreur lors de la gestion des fichiers.");
        }

        foreach ($_FILES['files']['name'] as $key => $fileName) {
            $fileTmp = $_FILES['files']['tmp_name'][$key];
            $fileType = $_FILES['files']['type'][$key];
            $fileError = $_FILES['files']['error'][$key];

            logMessage("Fichier reçu: Nom = $fileName, Type = $fileType, Erreur = $fileError");

            // Vérifier s'il y a une erreur de téléchargement
            if ($fileError !== UPLOAD_ERR_OK) {
                logMessage("Erreur lors du téléchargement du fichier $fileName: Code erreur = $fileError");
                continue;
            }

            // Vérifie le chemin temporaire du fichier
            logMessage("Chemin temporaire du fichier: $fileTmp");

            if ($fileType === 'application/pdf') {
                $sha256 = hash_file('sha256', $fileTmp);
                if (!$sha256) {
                    logMessage("Impossible de calculer le SHA256 pour $fileName.");
                    continue;
                }
                $dupStmt = $conn->prepare("SELECT id FROM documents WHERE sha256 = ? AND is_deleted = 0 LIMIT 1");
                if ($dupStmt) {
                    $dupStmt->bind_param('s', $sha256);
                    $dupStmt->execute();
                    $dup = $dupStmt->get_result()->fetch_assoc();
                    $dupStmt->close();
                    if ($dup) {
                        logMessage("Fichier $fileName ignoré: déjà présent.");
                        continue;
                    }
                }
                $uniqueFileName = uniqid() . '-' . basename($fileName);  // Générer un nom de fichier unique
                $filePath = $uploadDir . $uniqueFileName;

                // Tenter de déplacer le fichier téléchargé
                if (move_uploaded_file($fileTmp, $filePath)) {
                    logMessage("Fichier $fileName téléchargé avec succès et enregistré sous le nom $uniqueFileName à l'emplacement : " . realpath($filePath));

                    // Insertion des informations du fichier dans la table "documents"
                    $sql = "INSERT INTO documents (original_file_name, server_file_name, sha256, deposit_date, user_id, file_type, event_id) 
                            VALUES (?, ?, ?, NOW(), ?, ?, ?)";
                    $stmt = $conn->prepare($sql);
                    if (!$stmt) {
                        logMessage("Erreur de préparation de la requête d'insertion du fichier: " . $conn->error);
                        continue;
                    }
                    $stmt->bind_param("sssisi", $fileName, $uniqueFileName, $sha256, $userId, $fileType, $eventId);

                    if ($stmt->execute()) {
                        logMessage("Fichier $fileName inséré dans la base de données avec succès.");
                    } else {
                        logMessage("Erreur lors de l'insertion du fichier $fileName dans la base de données: " . $stmt->error);
                    }
                } else {
                    logMessage("Erreur lors du déplacement du fichier $fileName.");
                }
            } else {
                logMessage("Fichier $fileName rejeté car il n'est pas au format PDF.");
            }
        }
    } else {
        logMessage("Aucun fichier détecté dans la requête.");
    }

    logMessage("Traitement de la requête terminé avec succès.");
    echo 'Événement et fichiers ajoutés avec succès.';
} else {
    logMessage("Requête non valide (pas une requête POST).");
    exit("Requête invalide.");
}
?>
