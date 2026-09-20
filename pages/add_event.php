<?php
session_start();
require_once __DIR__.'/../db.php';

// Activer l'affichage des erreurs
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Fonction de log pour enregistrer des messages
function logMessage($message) {
    $logFile = __DIR__ . '/../event_upload.log';  // Chemin du fichier de log
    $currentDateTime = date('Y-m-d H:i:s');
    $logMessage = "[" . $currentDateTime . "] " . $message . "\n";
    file_put_contents($logFile, $logMessage, FILE_APPEND);
}

// Log pour savoir quelles données sont reçues
logMessage("Données POST reçues : " . print_r($_POST, true));

// Vérifier que la requête est bien en POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupérer les données
    $eventName = $_POST['eventName'] ?? null;
    $startDate = $_POST['startDate'] ?? null;
    $endDate = $_POST['endDate'] ?? null;
    $description = $_POST['eventDescription'] ?? '';
    $addedBy = $_SESSION['user_id'] ?? null; // Utiliser added_by

    // Vérification des champs obligatoires
    if (!$eventName || !$startDate || !$endDate || !$addedBy) {
        logMessage("Erreur: Un des champs requis est vide.");
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Un des champs requis est vide.']);
        exit();
    }

    // Log des données reçues
    logMessage("Données reçues: Nom = $eventName, Début = $startDate, Fin = $endDate, Description = $description, Utilisateur ajouté par = $addedBy");

    // Insérer l'événement dans la base de données avec added_by
    $sql = "INSERT INTO events (name, start_date, end_date, description, added_by) VALUES (?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        logMessage("Erreur préparation de la requête : " . $conn->error);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => "Erreur lors de l'insertion de l'événement."]);
        exit();
    }
    $stmt->bind_param("ssssi", $eventName, $startDate, $endDate, $description, $addedBy);

    if ($stmt->execute()) {
        $eventId = $stmt->insert_id;  // Récupérer l'ID de l'événement inséré
        logMessage("Événement inséré avec succès avec ID = $eventId");
    } else {
        logMessage("Erreur lors de l'insertion de l'événement : " . $stmt->error);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => "Erreur lors de l'insertion de l'événement."]);
        exit();
    }

    // Gestion des fichiers joints
    if (isset($_FILES['files']) && count($_FILES['files']['name']) > 0) {
        logMessage("Fichiers détectés. Début du traitement des fichiers...");

        $uploadDir = __DIR__.'/../files/';  // Dossier où les fichiers seront stockés

        // Vérifier que le dossier est accessible
        if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
            logMessage("Erreur : Le dossier '$uploadDir' n'existe pas ou n'est pas accessible.");
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Erreur de dossier pour les fichiers.']);
            exit();
        }

        foreach ($_FILES['files']['name'] as $key => $fileName) {
            $fileTmp = $_FILES['files']['tmp_name'][$key];
            $fileType = $_FILES['files']['type'][$key];
            $fileError = $_FILES['files']['error'][$key];

            logMessage("Fichier reçu : Nom = $fileName, Type = $fileType, Erreur = $fileError");

            if ($fileError === UPLOAD_ERR_OK && $fileType === 'application/pdf') {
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
                $uniqueFileName = uniqid() . '-' . basename($fileName);  // Créer un nom unique
                $filePath = $uploadDir . $uniqueFileName;

                // Déplacer le fichier vers le dossier
                if (move_uploaded_file($fileTmp, $filePath)) {
                    logMessage("Fichier téléchargé avec succès : $uniqueFileName");

                    // Insertion dans la table documents
                    $sql = "INSERT INTO documents (original_file_name, server_file_name, sha256, deposit_date, user_id, file_type)
                            VALUES (?, ?, ?, NOW(), ?, ?)";
                    $stmt = $conn->prepare($sql);
                    if (!$stmt) {
                        logMessage("Erreur lors de la préparation de l'insertion de fichier : " . $conn->error);
                        continue;
                    }
                    $stmt->bind_param("sssis", $fileName, $uniqueFileName, $sha256, $addedBy, $fileType);

                    if ($stmt->execute()) {
                        logMessage("Fichier $fileName inséré dans la base de données avec succès.");
                    } else {
                        logMessage("Erreur d'insertion du fichier $fileName dans la base : " . $stmt->error);
                    }
                } else {
                    logMessage("Erreur lors du déplacement du fichier $fileName.");
                }
            } else {
                logMessage("Le fichier $fileName est rejeté. Erreur ou mauvais format.");
            }
        }
    } else {
        logMessage("Aucun fichier joint détecté.");
    }

    logMessage("Événement ajouté avec succès.");
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'event_id' => $eventId]);
} else {
    logMessage("Requête non valide (pas POST).");
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Requête invalide.']);
    exit();
}
?>
