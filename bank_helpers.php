<?php

function notify_invoice_to_subscribers(mysqli $conn, int $doc_id, float $amount, string $label){
  // Table notifications (adaptée à ton header) — crée si besoin
  $conn->query("CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type VARCHAR(40) NOT NULL,
    title VARCHAR(120) NOT NULL,
    message TEXT,
    url VARCHAR(255),
    icon VARCHAR(64) DEFAULT 'fa-regular fa-file-invoice',
    color VARCHAR(16) DEFAULT '#10b4b4',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    INDEX(user_id, is_read, created_at)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

  $res = $conn->query("SELECT user_id FROM bank_user_prefs WHERE invoice_subscribe=1");
  while($u = $res->fetch_assoc()){
    $uid = (int)$u['user_id'];
    $msg = 'Nouvelle facture détectée : '.number_format($amount,2,',',' ').' €';
    $url = 'document.php?id='.$doc_id;
    $st = $conn->prepare("INSERT INTO notifications (user_id, type, title, message, url) VALUES (?, 'invoice', ?, ?, ?)");
    $title = 'Facture ajoutée';
    $st->bind_param('isss', $uid, $title, $msg, $url);
    $st->execute(); $st->close();
  }
}

function bank_on_document_uploaded(mysqli $conn, int $doc_id): void {
  // Récupérer le doc
  $q = $conn->prepare("SELECT id, file_type, original_file_name, server_file_name, deposit_date FROM documents WHERE id=? LIMIT 1");
  $q->bind_param('i',$doc_id); $q->execute();
  $d = $q->get_result()->fetch_assoc(); $q->close();
  if (!$d) return;

  // Option: ne traiter que les types 'facture' (à adapter à ta table document_types)
  // Ici on traite tout (tu peux filtrer par file_type)
  $path = $d['server_file_name'];
  if (!$path || !file_exists($path)) return;

  $txt = extract_text_from_file($path);
  if (!$txt) return;

  $amount = guess_ttc_amount($txt);
  if ($amount === null) return;

  // Débit = montant TTC négatif
  $amt = -abs((float)$amount);
  $label = 'Facture — '.($d['original_file_name'] ?? 'document');
  $date  = substr($d['deposit_date'] ?? '',0,10);
  if (!$date) $date = date('Y-m-d');

  $ins = $conn->prepare("INSERT INTO bank_transactions (account_id, op_date, label, amount, source, doc_id, meta)
                         VALUES (1, ?, ?, ?, 'invoice', ?, JSON_OBJECT('extracted', true))");
  $ins->bind_param('ssdi', $date, $label, $amt, $doc_id);
  $ins->execute();
  $ins->close();
  notify_invoice_to_subscribers($conn, $doc_id, abs($amt), $label);
}

// --- extraction texte
function extract_text_from_file(string $path): ?string {
  $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
  if ($ext === 'pdf'){
    // 1) si pdftotext dispo
    @exec("pdftotext -layout ".escapeshellarg($path)." -", $out, $ret);
    if ($ret===0 && !empty($out)) return implode("\n",$out);
    // 2) lib PDF (si installée) — sinon skip
    // require 'vendor/autoload.php'; use Smalot\PdfParser\Parser;
    // try { $parser = new Parser(); return $parser->parseFile($path)->getText(); } catch(\Throwable $e){}
  } else {
    // images → tesseract si dispo
    @exec('tesseract --version', $dummy, $ok);
    if ($ok===0){
      $tmp = tempnam(sys_get_temp_dir(), 'ocr_');
      @exec('tesseract '.escapeshellarg($path).' '.escapeshellarg($tmp).' -l fra 2>&1');
      $txt = @file_get_contents($tmp.'.txt');
      @unlink($tmp.'.txt'); @unlink($tmp);
      if ($txt) return $txt;
    }
  }
  return null;
}

// --- détection TTC robuste FR
function guess_ttc_amount(string $text): ?float {
  $t = preg_replace('/[ \s]+/u',' ', $text); // espaces insécables
  $t = str_replace(["\r","\n"], ' ', $t);

  // 1) Chercher libellés TTC
  $rx = '/(?:TOTAL\s*(?:TTC|à\s+payer)|TTC\s*:\s*|Montant\s+TTC)(?:[^0-9]|:){0,12}([0-9\s.,]+)\s?(?:€|EUR)?/iu';
  if (preg_match_all($rx, $t, $m) && !empty($m[1])){
    $cands = array_map('normalize_fr_amount', $m[1]);
    $cands = array_filter($cands, fn($x)=>$x!==null);
    if ($cands) return max($cands); // on prend le plus gros TTC
  }

  // 2) fallback : prendre le plus gros nombre euro du doc (souvent TTC)
  if (preg_match_all('/([0-9]{1,3}(?:[ .][0-9]{3})*(?:,[0-9]{2})?)/', $t, $m2)){
    $vals = array_map('normalize_fr_amount', $m2[1]);
    $vals = array_filter($vals, fn($x)=>$x!==null);
    if ($vals) return max($vals);
  }

  return null;
}

function normalize_fr_amount(string $s): ?float {
  $s = trim($s);
  $s = str_replace([' ','.'], ['',''], $s); // supprime séparateurs milliers
  $s = str_replace(',', '.', $s);
  if (!is_numeric($s)) return null;
  return round((float)$s, 2);
}
