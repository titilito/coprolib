<?php
declare(strict_types=1);
session_start();
header('Content-Type: application/json; charset=utf-8');

// ----- durcir mysqli pour voir les vraies erreurs -----
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // ---- auth ----
    if (($_SESSION['user_right'] ?? '') !== 'admin') {
        http_response_code(403);
        echo json_encode(['ok'=>false,'error'=>'forbidden']); exit;
    }

    // ---- chemins robustes ----
    $root = dirname(__DIR__, 1); // /api -> remonte d'un cran
    $dbPath = $root . DIRECTORY_SEPARATOR . 'db.php';
    if (!is_file($dbPath)) {
        throw new RuntimeException("db.php introuvable à $dbPath (vérifie l’arborescence)");
    }
    require_once $dbPath;

    // ---- CSRF ----
    $csrf = $_POST['csrf'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        http_response_code(400);
        echo json_encode(['ok'=>false,'error'=>'csrf']); exit;
    }

    // ---- inputs ----
    $label = trim((string)($_POST['label'] ?? ''));
    $start = (string)($_POST['start'] ?? '');
    $end   = (string)($_POST['end'] ?? '');
    $due   = (string)($_POST['due'] ?? '');

    if ($label === '' || $start === '' || $end === '' || $due === '') {
        http_response_code(400);
        echo json_encode(['ok'=>false,'error'=>'Champs manquants (label, start, end, due)']); exit;
    }

    // ---- sécurité table/colonnes ----
    // attend un schéma fund_periods(id PK, label, start_date, end_date, due_date, locked TINYINT)
    // adapte si besoin ici
    $check = $conn->query("SHOW COLUMNS FROM fund_periods");
    $cols = [];
    while ($c = $check->fetch_assoc()) $cols[] = $c['Field'];
    $needed = ['id','label','start_date','end_date','due_date','locked'];
    foreach ($needed as $col) {
        if (!in_array($col, $cols, true)) {
            throw new RuntimeException("Colonne manquante dans fund_periods: `$col`");
        }
    }

    // ---- existe déjà ? ----
    $stmt = $conn->prepare("SELECT id FROM fund_periods WHERE label=? AND start_date=? AND end_date=? LIMIT 1");
    $stmt->bind_param('sss', $label, $start, $end);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($existing) {
        echo json_encode(['ok'=>true,'period_id'=>(int)$existing['id'],'label'=>$label,'mode'=>'existing']); exit;
    }

    // ---- créer ----
    $locked = 0;
    $stmt = $conn->prepare("INSERT INTO fund_periods(label,start_date,end_date,due_date,locked) VALUES (?,?,?,?,?)");
    $stmt->bind_param('ssssi', $label, $start, $end, $due, $locked);
    $stmt->execute();
    $pid = (int)$stmt->insert_id;
    $stmt->close();

    echo json_encode(['ok'=>true,'period_id'=>$pid,'label'=>$label,'mode'=>'created']); exit;

} catch (Throwable $e) {
    // log serveur + réponse JSON claire
    error_log("[period_create_or_get] ".$e->getMessage()." @ ".$e->getFile().":".$e->getLine());
    http_response_code(500);
    echo json_encode([
        'ok'=>false,
        'error'=>'server_error',
        'hint'=>$e->getMessage() // <-- à retirer en prod si tu veux
    ]);
    exit;
}
