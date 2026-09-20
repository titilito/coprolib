<?php
require_once __DIR__ . '/../db.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "CLI uniquement.\n";
    exit(1);
}

set_time_limit(0);

$dryRun = in_array('--dry-run', $argv, true);
$includeDeleted = in_array('--include-deleted', $argv, true);
$limit = 0;
foreach ($argv as $arg) {
    if (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = (int)$m[1];
        break;
    }
}

$sql = "SELECT id, server_file_name FROM documents WHERE (sha256 IS NULL OR sha256 = '')";
if (!$includeDeleted) {
    $sql .= " AND is_deleted = 0";
}
if ($limit > 0) {
    $sql .= " LIMIT " . $limit;
}

$stmt = $conn->prepare($sql);
$stmt->execute();
$res = $stmt->get_result();
$stmt->close();

$hash = '';
$docId = 0;
$updateStmt = $conn->prepare("UPDATE documents SET sha256 = ? WHERE id = ?");
$updateStmt->bind_param('si', $hash, $docId);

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

while ($row = $res->fetch_assoc()) {
    $total++;
    $docId = (int)$row['id'];
    $path = $resolvePath($row['server_file_name'] ?? '');
    if (!$path) {
        $missing++;
        continue;
    }

    $hashValue = hash_file('sha256', $path);
    if (!$hashValue) {
        $missing++;
        continue;
    }

    if ($dryRun) {
        $skipped++;
        continue;
    }

    $hash = $hashValue;
    $updateStmt->execute();
    $updated++;
}

$updateStmt->close();

$mode = $dryRun ? 'DRY-RUN' : 'OK';

echo "[$mode] documents traités: {$total}, mis à jour: {$updated}, ignorés: {$skipped}, introuvables: {$missing}\n";
