
<?php
require_once __DIR__.'/../db.php';
if (session_status() === PHP_SESSION_NONE) session_start();

$userId = $_SESSION['user_id'] ?? 0;
$isAdmin = ($_SESSION['user_right'] ?? '') === 'admin';
$documentId = isset($_POST['document_id']) ? (int)$_POST['document_id'] : 0;
$selectedApartments = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['signataires'] ?? [])))));
$shouldRedirect = !empty($_POST['redirect']);

// Un appel fetch() demande du JSON : on ne doit jamais lui renvoyer une redirection HTML.
$wantsJson = !$shouldRedirect || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

if ($wantsJson) {
    header('Content-Type: application/json; charset=utf-8');
}

$respond = static function(array $payload, bool $asJson, ?int $redirectDocId = null) use ($documentId) {
    if ($asJson) {
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if (!empty($payload['success']) && $redirectDocId) {
        header('Location: sign_document.php?document_id=' . $redirectDocId);
        exit;
    }

    if (empty($payload['success'])) {
        $msg = $payload['error'] ?? 'Une erreur est survenue.';
        error_log('process_signature error: ' . $msg);
        $_SESSION['flash'] = [
            'type' => 'error',
            'title' => 'Signature',
            'text'  => $msg
        ];
        header('Location: document.php?id=' . ($redirectDocId ?: $documentId));
        exit;
    }

    header('Location: sign_document.php?document_id=' . ($redirectDocId ?: $documentId));
    exit;
};

if ($userId <= 0 || !$isAdmin) {
    if ($wantsJson) http_response_code(403);
    $respond(['success' => false, 'error' => 'Accès refusé.'], $wantsJson, null);
}

if ($documentId <= 0 || empty($selectedApartments)) {
    error_log('process_signature invalid data: doc=' . $documentId . ' user=' . $userId . ' apartments=' . json_encode($selectedApartments));
    $respond(['success' => false, 'error' => 'Données invalides.'], $wantsJson, null);
}

$stmt = $conn->prepare('SELECT original_file_name, server_file_name, file_type, user_id FROM documents WHERE id = ? AND is_deleted = 0');
if (!$stmt) {
    $respond(['success' => false, 'error' => 'Requête invalide.'], $wantsJson, null);
}
$stmt->bind_param('i', $documentId);
$stmt->execute();
$result   = $stmt->get_result();
$document = $result->fetch_assoc();
$stmt->close();

if (!$document) {
    $respond(['success' => false, 'error' => 'Document introuvable.'], $wantsJson, null);
}

$originalPath = ltrim($document['server_file_name'], '/');
$originalAbs  = __DIR__ . '/../' . $originalPath;
if (!is_file($originalAbs)) {
    $respond(['success' => false, 'error' => 'Fichier source introuvable.'], $wantsJson, null);
}
if (strtolower(pathinfo($originalAbs, PATHINFO_EXTENSION)) !== 'pdf') {
    $respond(['success' => false, 'error' => 'Seuls les documents PDF peuvent être signés.'], $wantsJson, null);
}

// Nom unique : deux configurations du même document ne doivent pas partager (et écraser) le même fichier.
$signedFileName   = 'signed_' . uniqid('', true) . '.pdf';
$signedPath       = 'documents/' . $signedFileName;
$signedAbs        = __DIR__ . '/../' . $signedPath;

if (!is_dir(dirname($signedAbs))) {
    mkdir(dirname($signedAbs), 0775, true);
}

if (!copy($originalAbs, $signedAbs)) {
    $respond(['success' => false, 'error' => "Impossible de copier le fichier."], $wantsJson, null);
}

$sha256 = hash_file('sha256', $signedAbs);
if (!$sha256) {
    @unlink($signedAbs);
    $respond(['success' => false, 'error' => "Impossible de calculer l'empreinte du fichier signé."], $wantsJson, null);
}

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare('INSERT INTO documents (original_file_name, server_file_name, sha256, deposit_date, user_id, file_type) VALUES (?, ?, ?, NOW(), ?, ?)');
    if (!$stmt) {
        throw new RuntimeException('Préparation insertion document échouée: ' . $conn->error);
    }
    $newFileName = 'signed_' . $document['original_file_name'];
    $stmt->bind_param('sssii', $newFileName, $signedPath, $sha256, $userId, $document['file_type']);
    if (!$stmt->execute()) {
        throw new RuntimeException('Insertion document signé échouée: ' . $stmt->error);
    }
    $signedDocumentId = (int)$stmt->insert_id;
    $stmt->close();

    $existingApartments = [];
    $aptStmt = $conn->prepare('SELECT apartment_id FROM document_apartment WHERE document_id = ?');
    if ($aptStmt) {
        $aptStmt->bind_param('i', $documentId);
        $aptStmt->execute();
        $aptRes = $aptStmt->get_result();
        while ($row = $aptRes->fetch_assoc()) {
            $existingApartments[] = (int)$row['apartment_id'];
        }
        $aptStmt->close();
    }
    $targetApartments = array_unique(array_filter(array_map('intval', array_merge($existingApartments, $selectedApartments))));

    if (!empty($targetApartments)) {
        $linkDocApt = $conn->prepare('INSERT INTO document_apartment (document_id, apartment_id) VALUES (?, ?)');
        if (!$linkDocApt) {
            throw new RuntimeException('Préparation document/appartement échouée: ' . $conn->error);
        }
        $aid = 0;
        $linkDocApt->bind_param('ii', $signedDocumentId, $aid);
        foreach ($targetApartments as $apartmentId) {
            $aid = (int)$apartmentId;
            if ($aid <= 0) {
                continue;
            }
            if (!$linkDocApt->execute()) {
                throw new RuntimeException('Association document/appartement échouée: ' . $linkDocApt->error);
            }
        }
        $linkDocApt->close();
    }

    $stmt = $conn->prepare('INSERT INTO document_signatures (document_id, apartment_id, configured_by, created_at) VALUES (?, ?, ?, NOW())');
    if (!$stmt) {
        throw new RuntimeException('Préparation signatures échouée: ' . $conn->error);
    }
    $aid = 0;
    $stmt->bind_param('iii', $signedDocumentId, $aid, $userId);
    foreach ($selectedApartments as $apartmentId) {
        $aid = (int)$apartmentId;
        if ($aid <= 0) {
            continue;
        }
        if (!$stmt->execute()) {
            throw new RuntimeException('Insertion signature échouée: ' . $stmt->error);
        }
    }
    $stmt->close();

    $conn->commit();
} catch (Throwable $e) {
    $conn->rollback();
    @unlink($signedAbs);
    $respond(['success' => false, 'error' => $e->getMessage()], $wantsJson, null);
}

$payload = ['success' => true, 'signed_document_id' => $signedDocumentId];
$respond($payload, $wantsJson, $signedDocumentId);
