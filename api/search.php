<?php
// api/search.php — recherche globale (barre du header, panneau mobile, page search.php)
//
//   GET q=texte  [scope=all|docs|events|contacts|bank|news|announces|pages]  [limit=6]
//
// - multi-mots : chaque mot doit apparaître (ET), dans n'importe quel champ
// - insensible à la casse et aux accents (collation *_general_ci côté SQL,
//   Normalizer côté PHP pour le surlignage)
// - résultats classés par pertinence (titre > type/métadonnées > contenu OCR)
// - droits : documents limités aux appartements de l'utilisateur,
//   annonces limitées à ses propres messages.
//
// Réponse : { success, query, terms, groups: [{ key, label, icon, total, items:[...] }] }
// Les champs *_html sont déjà échappés (seules les balises <mark> sont ajoutées).

require_once __DIR__ . '/_bootstrap.php';
must_auth($conn);

$userId  = (int)$_SESSION['user_id'];
$isAdmin = ($_SESSION['user_right'] ?? '') === 'admin';

$q     = trim((string)($_GET['q'] ?? ''));
$scope = (string)($_GET['scope'] ?? 'all');
$limit = max(1, min((int)($_GET['limit'] ?? 6), 50));

if (mb_strlen($q) > 120) $q = mb_substr($q, 0, 120);

/* ---------- Utilitaires texte ---------- */

/** Minuscule + sans accents (pour comparer des mots courts). */
function s_fold(string $s): string
{
    $s = mb_strtolower($s, 'UTF-8');
    if (class_exists('Normalizer')) {
        $d = Normalizer::normalize($s, Normalizer::FORM_D);
        if ($d !== false) $s = preg_replace('/\p{Mn}+/u', '', $d);
    }
    return $s;
}

/** Découpe la requête en mots (≥ 2 caractères, ou chiffres), sans doublons. */
function s_terms(string $q): array
{
    // Une virgule entre deux chiffres fait partie d'un montant (« 823,97 »)
    $parts = preg_split('/(?:[\s;:!?«»"\'()\[\]]|,(?!\d)|(?<!\d),)+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    static $stop = ['de','la','le','les','des','du','et','en','un','une','au','aux','pour','par','sur','dans','avec','l','d'];
    $terms = [];
    $stops = [];
    foreach ($parts as $p) {
        $p = trim($p, "'’.-");
        if ($p === '' || (mb_strlen($p) < 2 && !ctype_digit($p))) continue;
        $f = s_fold($p);
        if (in_array($f, $stop, true)) { $stops[$f] = $p; continue; }
        $terms[$f] = $p;
    }
    // Mots vides gardés seulement s'ils sont la seule chose tapée
    if (!$terms) $terms = $stops;
    return array_slice(array_values($terms), 0, 8);
}

function s_like(string $t): string
{
    return '%' . addcslashes($t, '%_\\') . '%';
}

/**
 * Motif regex d'un terme, insensible aux accents : « electricite » trouve
 * « Électricité ». Un nombre ne correspond qu'à un nombre entier (« 120 » ne
 * trouve pas « 02112026 »).
 */
function s_term_regex(string $t): string
{
    static $variants = [
        'a' => 'aàáâãäå', 'c' => 'cç', 'e' => 'eèéêë', 'i' => 'iìíîï', 'n' => 'nñ',
        'o' => 'oòóôõö', 'u' => 'uùúûü', 'y' => 'yýÿ',
    ];
    $out = '';
    foreach (mb_str_split(s_fold($t)) as $ch) {
        $out .= isset($variants[$ch]) ? '[' . $variants[$ch] . ']' : preg_quote($ch, '/');
    }
    return ctype_digit($t) ? '(?<!\d)' . $out . '(?!\d)' : $out;
}

function s_regex(array $terms): string
{
    // Les termes longs d'abord, pour que « vaccination » l'emporte sur « vaccin »
    usort($terms, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    return '/(' . implode('|', array_map('s_term_regex', $terms)) . ')/iu';
}

/** Échappe $text et entoure chaque occurrence des termes de <mark>. */
function s_highlight(string $text, array $terms): string
{
    $parts = preg_split(s_regex($terms), $text, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($parts === false) return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    $html = '';
    foreach ($parts as $i => $part) {
        $e = htmlspecialchars($part, ENT_QUOTES, 'UTF-8');
        $html .= ($i % 2) ? '<mark>' . $e . '</mark>' : $e;
    }
    return $html;
}

/** Extrait de ~$width caractères autour de la première occurrence d'un terme. */
function s_snippet(?string $text, array $terms, int $width = 160): ?string
{
    if ($text === null || $text === '') return null;
    if (!preg_match(s_regex($terms), $text, $m, PREG_OFFSET_CAPTURE)) return null;
    // On travaille sur une fenêtre en octets autour du match, puis on nettoie.
    $byte  = $m[0][1];
    $from  = max(0, $byte - 400);
    $win   = mb_strcut($text, $from, 1200, 'UTF-8');
    $win   = preg_replace('/\s+/u', ' ', $win);
    $pre   = mb_strcut($text, $from, $byte - $from, 'UTF-8');
    $pos   = mb_strlen(preg_replace('/\s+/u', ' ', $pre));
    $start = max(0, $pos - (int)($width * 0.35));
    if ($start > 0) {
        $sp = mb_strpos($win, ' ', $start);
        if ($sp !== false && $sp < $pos) $start = $sp + 1;
    }
    $chunk = trim(mb_substr($win, $start, $width));
    $more  = ($from + strlen($win)) < strlen($text) || $start + $width < mb_strlen($win);
    return (($from > 0 || $start > 0) ? '… ' : '') . s_highlight($chunk, $terms) . ($more ? ' …' : '');
}

/** Bonus si la requête entière apparaît telle quelle (mots consécutifs). */
function s_phrase_bonus(?string $text, string $q, float $weight): float
{
    if ($text === null || $text === '') return 0.0;
    $words = preg_split('/[\s\p{P}]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($words) < 2) return 0.0;
    $re = '/' . implode('[\s\p{P}]+', array_map('s_term_regex', $words)) . '/iu';
    return preg_match($re, $text) ? $weight : 0.0;
}

/** Score : termes présents dans chaque champ, pondérés ; bonus en début de mot. */
function s_score(array $fields, array $terms): float
{
    $score = 0.0;
    foreach ($fields as [$text, $weight]) {
        if ($text === null || $text === '') continue;
        foreach ($terms as $t) {
            $re = s_term_regex($t);
            if (!preg_match('/' . $re . '/iu', (string)$text)) continue;
            $score += $weight;
            if (preg_match('/(?<![\p{L}\p{N}])' . $re . '/iu', (string)$text)) $score += $weight * 0.5;
        }
    }
    return $score;
}

/** Condition SQL : chaque terme présent dans au moins une des colonnes. */
function s_where(array $cols, array $terms, string &$types, array &$params): string
{
    $and = [];
    foreach ($terms as $t) {
        $or = [];
        foreach ($cols as $c) {
            $or[] = "$c LIKE ?";
            $types .= 's';
            $params[] = s_like($t);
        }
        $and[] = '(' . implode(' OR ', $or) . ')';
    }
    return implode(' AND ', $and);
}

function s_fetch_all(mysqli $conn, string $sql, string $types, array $params): array
{
    $st = $conn->prepare($sql);
    if (!$st) return [];
    if ($types !== '') $st->bind_param($types, ...$params);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    return $rows;
}

function s_table_exists(mysqli $conn, string $t): bool
{
    $t = $conn->real_escape_string($t);
    $r = $conn->query("SHOW TABLES LIKE '$t'");
    return $r && $r->num_rows > 0;
}

function s_rank(array $items, int $limit): array
{
    usort($items, fn($a, $b) => [$b['_score'], $b['_ts']] <=> [$a['_score'], $a['_ts']]);
    $total = count($items);
    $items = array_slice($items, 0, $limit);
    foreach ($items as &$it) unset($it['_score'], $it['_ts']);
    return [$items, $total];
}

function s_date_fr(?string $d, bool $time = false): string
{
    if (!$d) return '';
    $ts = strtotime($d);
    return $ts ? date($time ? 'd/m/Y H:i' : 'd/m/Y', $ts) : '';
}

/* ---------- Requête ---------- */

$terms = s_terms($q);
if (!$terms) {
    json(['success' => true, 'query' => $q, 'terms' => [], 'groups' => []]);
}

$want = fn(string $k) => $scope === 'all' || $scope === $k;
// Sur la vue « tout », on récupère plus de candidats que l'on n'en affiche
// pour pouvoir classer correctement et annoncer un total.
$cand = 200;
$groups = [];

/* Pages / fonctionnalités (mots-clés et synonymes) */
if ($want('pages')) {
    $pages = [
        ['Accueil — tableau de bord', 'index.php', 'fa-solid fa-house', 'accueil tableau bord dashboard widgets'],
        ['Documents', 'documents.php', 'fa-regular fa-folder-open', 'documents fichiers factures pdf devis contrats archives'],
        ['Calendrier', 'calendar.php', 'fa-regular fa-calendar', 'calendrier agenda evenements rendez-vous planning'],
        ['Consommation d’eau', 'water_consumption.php', 'fa-solid fa-faucet-drip', 'eau compteur consommation releve sedif m3 litres'],
        ['Électricité — parties communes', 'electricity_consumption.php', 'fa-solid fa-bolt', 'electricite edf enedis linky kwh consommation compteur lumiere'],
        ['Compte bancaire', 'bank.php', 'fa-solid fa-building-columns', 'banque compte solde transactions paiements virement depenses'],
        ['Appels de fonds', 'funds_home.php', 'fa-solid fa-coins', 'appels fonds charges budget tantiemes provisions'],
        ['Assemblée générale', 'ag_2026.php', 'fa-solid fa-people-group', 'assemblee generale ag vote resolutions convocation'],
        ['Messages', 'messages.php', 'fa-regular fa-comments', 'messages messagerie conversation discussion'],
        ['Mon profil', 'profile.php', 'fa-regular fa-user', 'profil compte mot passe photo avatar'],
    ];
    if ($isAdmin) $pages[] = ['Paramètres (admin)', 'admin.php', 'fa-solid fa-gear', 'parametres administration admin utilisateurs reglages configuration'];

    $items = [];
    foreach ($pages as [$label, $url, $icon, $kw]) {
        $hay = $label . ' ' . $kw;
        $ok = true;
        foreach ($terms as $t) if (!preg_match('/' . s_term_regex($t) . '/iu', $hay)) { $ok = false; break; }
        if (!$ok) continue;
        $items[] = [
            'title_html' => s_highlight($label, $terms),
            'url' => $url, 'icon' => $icon,
            '_score' => s_score([[$label, 3], [$kw, 1]], $terms), '_ts' => 0,
        ];
    }
    [$items, $total] = s_rank($items, $limit);
    if ($items) $groups[] = ['key' => 'pages', 'label' => 'Fonctionnalités', 'icon' => 'fa-solid fa-compass', 'total' => $total, 'items' => $items];
}

/* Documents (périmètre : appartements de l'utilisateur ; dédoublonnés par contenu) */
if ($want('docs')) {
    $types = 'i'; $params = [$userId];
    $where = s_where(['d.original_file_name', 'dt.type_name', 'd.metadatas', 'd.ocr_text'], $terms, $types, $params);
    $sql = "
      SELECT d.id, d.original_file_name, d.deposit_date, d.metadatas, d.ocr_text,
             dt.type_name,
             EXISTS(SELECT 1 FROM document_signatures ds
                    JOIN user_apartment ua2 ON ua2.apartment_id = ds.apartment_id
                    WHERE ds.document_id = d.id AND ua2.user_id = $userId AND ds.signed_at IS NULL) AS to_sign
      FROM documents d
      JOIN document_types dt ON dt.id = d.file_type
      WHERE d.is_deleted = 0
        AND d.id IN (
          SELECT MAX(d2.id) FROM documents d2
          JOIN document_apartment da ON da.document_id = d2.id
          JOIN user_apartment ua ON ua.apartment_id = da.apartment_id
          WHERE ua.user_id = ? AND d2.is_deleted = 0
          GROUP BY COALESCE(d2.sha256, CONCAT('id:', d2.id))
        )
        AND $where
      ORDER BY d.deposit_date DESC
      LIMIT $cand";
    $rows = s_fetch_all($conn, $sql, $types, $params);

    $items = [];
    foreach ($rows as $r) {
        $metas = json_decode((string)$r['metadatas'], true);
        $metaText = is_array($metas) ? implode(' · ', array_filter(array_map('strval', $metas), 'strlen')) : '';
        $ext = strtolower(pathinfo((string)$r['original_file_name'], PATHINFO_EXTENSION));
        // Où a-t-on trouvé ? Le contenu OCR n'est montré que si le titre ne suffit pas.
        $inTitle = s_score([[$r['original_file_name'], 1]], $terms) > 0;
        $snippet = $inTitle ? null : s_snippet($r['ocr_text'], $terms);
        if ($snippet === null && !$inTitle && $metaText !== '') $snippet = s_snippet($metaText, $terms);
        // Le LIKE SQL est plus large que nos règles (nombres) : on revérifie chaque terme.
        $all = $r['original_file_name'] . ' ' . $r['type_name'] . ' ' . $metaText . ' ' . $r['ocr_text'];
        foreach ($terms as $t) if (!preg_match('/' . s_term_regex($t) . '/iu', $all)) continue 2;
        $items[] = [
            'id' => (int)$r['id'],
            'title_html' => s_highlight((string)$r['original_file_name'], $terms),
            'snippet_html' => $snippet,
            'badge' => $r['type_name'],
            'badge2' => $r['to_sign'] ? 'À signer' : null,
            'meta' => s_date_fr($r['deposit_date']),
            'ext' => $ext,
            'url' => 'document.php?id=' . (int)$r['id'],
            'icon' => in_array($ext, ['jpg','jpeg','png','gif','webp','heic','tif','tiff'], true) ? 'fa-regular fa-file-image'
                    : ($ext === 'pdf' ? 'fa-regular fa-file-pdf' : 'fa-regular fa-file-lines'),
            '_score' => s_score([[$r['original_file_name'], 6], [$r['type_name'], 3], [$metaText, 2], [$r['ocr_text'], 1]], $terms)
                        + s_phrase_bonus($r['original_file_name'], $q, 8) + s_phrase_bonus($r['ocr_text'], $q, 3)
                        + ($r['to_sign'] ? 0.5 : 0),
            '_ts' => strtotime((string)$r['deposit_date']) ?: 0,
        ];
    }
    [$items, $total] = s_rank($items, $limit);
    if ($items) $groups[] = ['key' => 'docs', 'label' => 'Documents', 'icon' => 'fa-regular fa-file-lines', 'total' => $total, 'items' => $items,
                             'more_url' => 'documents.php?q=' . rawurlencode($q)];
}

/* Calendrier */
if ($want('events') && s_table_exists($conn, 'events')) {
    $types = ''; $params = [];
    $where = s_where(['name', 'description'], $terms, $types, $params);
    $rows = s_fetch_all($conn, "SELECT id, name, description, start_date, end_date FROM events
                                WHERE is_deleted = 0 AND $where ORDER BY start_date DESC LIMIT $cand", $types, $params);
    $now = time();
    $items = [];
    foreach ($rows as $r) {
        $ts = strtotime((string)$r['start_date']) ?: 0;
        $items[] = [
            'title_html' => s_highlight((string)$r['name'], $terms),
            'snippet_html' => s_snippet($r['description'], $terms),
            'meta' => s_date_fr($r['start_date'], substr((string)$r['start_date'], 11, 5) !== '00:00'),
            'badge' => $ts >= strtotime('today') ? 'À venir' : null,
            'url' => 'calendar.php?date=' . substr((string)$r['start_date'], 0, 10),
            'icon' => 'fa-regular fa-calendar',
            // Les événements à venir proches passent devant
            '_score' => s_score([[$r['name'], 3], [$r['description'], 1]], $terms) + ($ts >= $now ? 1 : 0),
            '_ts' => $ts >= $now ? PHP_INT_MAX - $ts : $ts,
        ];
    }
    [$items, $total] = s_rank($items, $limit);
    if ($items) $groups[] = ['key' => 'events', 'label' => 'Calendrier', 'icon' => 'fa-regular fa-calendar', 'total' => $total, 'items' => $items, 'more_url' => 'calendar.php'];
}

/* Contacts utiles */
if ($want('contacts') && s_table_exists($conn, 'useful_contacts')) {
    $types = ''; $params = [];
    $where = s_where(['name', 'company', 'category', 'phone', 'email', 'address', 'notes'], $terms, $types, $params);
    $rows = s_fetch_all($conn, "SELECT id, name, company, category, phone, email, address, notes FROM useful_contacts
                                WHERE $where ORDER BY name LIMIT $cand", $types, $params);
    $items = [];
    foreach ($rows as $r) {
        $sub = implode(' · ', array_filter([$r['company'], $r['phone'], $r['email']]));
        $items[] = [
            'title_html' => s_highlight((string)$r['name'], $terms),
            'sub_html' => $sub !== '' ? s_highlight($sub, $terms) : null,
            'snippet_html' => s_score([[$r['name'] . ' ' . $sub, 1]], $terms) > 0 ? null : s_snippet(trim($r['address'] . ' ' . $r['notes']), $terms),
            'badge' => $r['category'] ?: null,
            'url' => 'index.php?csearch=' . rawurlencode((string)$r['name']) . '#contactsCard',
            'icon' => 'fa-regular fa-address-card',
            'actions' => array_values(array_filter([
                $r['phone'] ? ['icon' => 'fa-solid fa-phone', 'label' => 'Appeler', 'url' => 'tel:' . preg_replace('/[^\d+]/', '', $r['phone'])] : null,
                $r['email'] ? ['icon' => 'fa-regular fa-envelope', 'label' => 'E-mail', 'url' => 'mailto:' . $r['email']] : null,
            ])),
            '_score' => s_score([[$r['name'], 4], [$r['company'], 3], [$r['category'], 2], [$sub, 1], [$r['notes'], 1]], $terms),
            '_ts' => 0,
        ];
    }
    [$items, $total] = s_rank($items, $limit);
    if ($items) $groups[] = ['key' => 'contacts', 'label' => 'Contacts utiles', 'icon' => 'fa-solid fa-address-book', 'total' => $total, 'items' => $items];
}

/* Compte bancaire (mêmes droits que le widget : tout utilisateur connecté) */
if ($want('bank') && s_table_exists($conn, 'bank_transactions')) {
    $types = ''; $params = [];
    $cols = ['bt.label', 'd.original_file_name'];
    // Un montant tapé (« 120,50 ») cherche aussi dans les montants
    $amountTerms = [];
    foreach ($terms as $t) {
        $n = str_replace([' ', ','], ['', '.'], $t);
        if (preg_match('/^-?\d+(\.\d{1,2})?$/', $n)) $amountTerms[] = $n;
    }
    $and = [];
    foreach ($terms as $t) {
        $n = str_replace([' ', ','], ['', '.'], $t);
        $or = [];
        foreach ($cols as $c) { $or[] = "$c LIKE ?"; $types .= 's'; $params[] = s_like($t); }
        if (in_array($n, $amountTerms, true)) { $or[] = "CAST(ABS(bt.amount) AS CHAR) LIKE ?"; $types .= 's'; $params[] = s_like(ltrim($n, '-')); }
        $and[] = '(' . implode(' OR ', $or) . ')';
    }
    $rows = s_fetch_all($conn, "SELECT bt.id, bt.op_date, bt.label, bt.amount, d.original_file_name AS doc_name
                                FROM bank_transactions bt
                                LEFT JOIN documents d ON d.id = bt.doc_id AND d.is_deleted = 0
                                WHERE bt.account_id = 1 AND " . implode(' AND ', $and) . "
                                ORDER BY bt.op_date DESC, bt.id DESC LIMIT $cand", $types, $params);
    $items = [];
    foreach ($rows as $r) {
        $amt = (float)$r['amount'];
        $items[] = [
            'title_html' => s_highlight((string)$r['label'], $terms),
            'sub_html' => $r['doc_name'] ? s_highlight('Pièce : ' . $r['doc_name'], $terms) : null,
            'meta' => s_date_fr($r['op_date']),
            'amount' => ($amt >= 0 ? '+' : '−') . number_format(abs($amt), 2, ',', ' ') . ' €',
            'amount_sign' => $amt >= 0 ? 'pos' : 'neg',
            'url' => 'bank.php?q=' . rawurlencode((string)$r['label']),
            'icon' => 'fa-solid fa-money-bill-transfer',
            '_score' => s_score([[$r['label'], 3], [$r['doc_name'], 1]], $terms) + ($amountTerms ? 1 : 0) + s_phrase_bonus($r['label'], $q, 3),
            '_ts' => strtotime((string)$r['op_date']) ?: 0,
        ];
    }
    [$items, $total] = s_rank($items, $limit);
    if ($items) $groups[] = ['key' => 'bank', 'label' => 'Compte bancaire', 'icon' => 'fa-solid fa-building-columns', 'total' => $total, 'items' => $items,
                             'more_url' => 'bank.php?q=' . rawurlencode($q)];
}

/* Annonces (messages adressés à l'utilisateur) */
if ($want('announces') && s_table_exists($conn, 'user_messages')) {
    $types = 'i'; $params = [$userId];
    $where = s_where(['title', 'message'], $terms, $types, $params);
    $rows = s_fetch_all($conn, "SELECT id, title, message, created_at FROM user_messages
                                WHERE user_id = ? AND $where ORDER BY created_at DESC LIMIT $cand", $types, $params);
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'title_html' => s_highlight((string)($r['title'] ?: 'Annonce'), $terms),
            'snippet_html' => s_snippet($r['message'], $terms) ?? htmlspecialchars(mb_substr((string)$r['message'], 0, 140)),
            'meta' => s_date_fr($r['created_at']),
            'url' => 'index.php#announcement',
            'icon' => 'fa-solid fa-bullhorn',
            '_score' => s_score([[$r['title'], 3], [$r['message'], 1]], $terms),
            '_ts' => strtotime((string)$r['created_at']) ?: 0,
        ];
    }
    [$items, $total] = s_rank($items, $limit);
    if ($items) $groups[] = ['key' => 'announces', 'label' => 'Annonces', 'icon' => 'fa-solid fa-bullhorn', 'total' => $total, 'items' => $items];
}

/* Actualités de la ville (cache du flux RSS du widget) */
if ($want('news')) {
    $raw = @file_get_contents(__DIR__ . '/_cache/rss_fontenay.json');
    $all = $raw ? (json_decode($raw, true)['items'] ?? []) : [];
    $items = [];
    foreach (is_array($all) ? $all : [] as $it) {
        $title = (string)($it['title'] ?? '');
        $text  = trim(strip_tags((string)($it['text'] ?? '')));
        $hay = $title . ' ' . $text;
        $ok = true;
        foreach ($terms as $t) if (!preg_match('/' . s_term_regex($t) . '/iu', $hay)) { $ok = false; break; }
        if (!$ok) continue;
        $link = (string)($it['link'] ?? '');
        if (!preg_match('#^https?://#i', $link)) $link = '#';
        $items[] = [
            'title_html' => s_highlight($title ?: 'Sans titre', $terms),
            'snippet_html' => s_snippet($text, $terms),
            'meta' => isset($it['date']) ? s_date_fr($it['date']) : '',
            'url' => $link, 'external' => true,
            'icon' => 'fa-solid fa-rss',
            '_score' => s_score([[$title, 3], [$text, 1]], $terms),
            '_ts' => isset($it['date']) ? (strtotime((string)$it['date']) ?: 0) : 0,
        ];
    }
    [$items, $total] = s_rank($items, $limit);
    if ($items) $groups[] = ['key' => 'news', 'label' => 'Actualités de la ville', 'icon' => 'fa-solid fa-rss', 'total' => $total, 'items' => $items];
}

// Ordre des groupes : pertinence perçue (pages et documents d'abord)
$order = ['pages' => 0, 'docs' => 1, 'events' => 2, 'contacts' => 3, 'bank' => 4, 'announces' => 5, 'news' => 6];
usort($groups, fn($a, $b) => $order[$a['key']] <=> $order[$b['key']]);

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['success' => true, 'query' => $q, 'terms' => $terms, 'groups' => $groups],
                 JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
