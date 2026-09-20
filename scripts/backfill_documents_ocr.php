<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../ocr_helpers.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "CLI uniquement.\n";
    exit(1);
}

set_time_limit(0);

$dryRun = in_array('--dry-run', $argv, true);
$includeDeleted = in_array('--include-deleted', $argv, true);
$verbose = in_array('--verbose', $argv, true);
$lang = 'fra';
$limit = 0;
$ids = [];

foreach ($argv as $arg) {
    if (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = (int)$m[1];
        continue;
    }
    if (preg_match('/^--lang=(.+)$/', $arg, $m)) {
        $lang = trim($m[1]);
        continue;
    }
    if (preg_match('/^--ids=([0-9,]+)$/', $arg, $m)) {
        $ids = array_filter(array_map('intval', explode(',', $m[1])));
        continue;
    }
}

$sql = "SELECT id, server_file_name FROM documents WHERE (ocr_text IS NULL OR TRIM(ocr_text) = '')";
if (!$includeDeleted) {
    $sql .= " AND is_deleted = 0";
}
if (!empty($ids)) {
    $sql .= " AND id IN (" . implode(',', array_map('intval', $ids)) . ")";
}
if ($limit > 0) {
    $sql .= " LIMIT " . $limit;
}

$stmt = $conn->prepare($sql);
$stmt->execute();
$res = $stmt->get_result();
$stmt->close();

$text = '';
$docId = 0;
$updateStmt = $conn->prepare("UPDATE documents SET ocr_text = ? WHERE id = ?");
$updateStmt->bind_param('si', $text, $docId);

$baseDir = realpath(__DIR__ . '/..');
$resolvePath = static function (string $serverFileName) use ($baseDir): ?string {
    $serverFileName = ltrim($serverFileName, '/');
    $candidates = [
        $baseDir . '/' . $serverFileName,
        $baseDir . '/documents/' . $serverFileName,
        $baseDir . '/files/' . $serverFileName,
    ];
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
    }
    return null;
};

$total = 0;
$updated = 0;
$skipped = 0;
$missing = 0;
$empty = 0;
$errors = 0;

while ($row = $res->fetch_assoc()) {
    $total++;
    $docId = (int)$row['id'];
    $path = $resolvePath($row['server_file_name'] ?? '');
    if (!$path) {
        $missing++;
        if ($verbose) {
            fwrite(STDERR, "[MISS] id={$docId} path introuvable\n");
        }
        continue;
    }

    $result = ocr_extract_text($path, $lang);
    $content = trim($result['text'] ?? '');
    if ($content === '') {
        if (!empty($result['error'])) {
            $errors++;
            if ($verbose) {
                $err = trim((string)$result['error']);
                fwrite(STDERR, "[ERR] id={$docId} {$err}\n");
            }
        } else {
            $empty++;
            if ($verbose) {
                fwrite(STDERR, "[EMPTY] id={$docId} OCR vide\n");
            }
        }
        continue;
    }

    if ($dryRun) {
        $skipped++;
        continue;
    }

    $text = $content;
    $updateStmt->execute();
    $updated++;
}

$updateStmt->close();

$mode = $dryRun ? 'DRY-RUN' : 'OK';
echo "[$mode] docs: {$total}, OCR maj: {$updated}, ignorés: {$skipped}, introuvables: {$missing}, vides: {$empty}, erreurs: {$errors}\n";
