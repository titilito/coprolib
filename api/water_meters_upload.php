<?php
// api/water_meters_upload.php
require_once __DIR__.'/_bootstrap.php';
must_admin($conn);
check_csrf();

header('Content-Type: application/json; charset=utf-8');

/** Helper mini JSON */
function out($ok, $data = []) {
  echo json_encode(array_merge(['success'=>$ok], $data));
  exit;
}

/** 1) Fichier présent ? (FilePond envoie "file" par défaut) */
$key = 'file';
if (!isset($_FILES[$key])) {
  // prend la première entrée trouvée (ex: "filepond")
  $first = array_key_first($_FILES);
  if ($first && isset($_FILES[$first])) {
    $key = $first;
  } else {
    http_response_code(400);
    out(false, ['message'=>'Aucun fichier reçu (clé "file" manquante)']);
  }
}
$f = $_FILES[$key];


/** 2) Erreur PHP ? */
$f = $_FILES['file'];
if (!is_array($f) || !isset($f['error'])) {
  http_response_code(400);
  out(false, ['message'=>'Payload upload invalide']);
}
if ($f['error'] !== UPLOAD_ERR_OK) {
  http_response_code(400);
  out(false, ['message'=>'Erreur upload: code '.$f['error']]);
}

/** 3) Taille & type (JPG/PNG, 5 Mo) */
$maxSize = 5 * 1024 * 1024;
if ($f['size'] > $maxSize) {
  http_response_code(400);
  out(false, ['message'=>'Fichier trop lourd (>5 Mo)']);
}

$mime = @mime_content_type($f['tmp_name']) ?: '';
$allowed = ['image/jpeg'=>'jpg', 'image/png'=>'png'];
if (!isset($allowed[$mime])) {
  http_response_code(400);
  out(false, ['message'=>'Type non autorisé (JPG/PNG uniquement)']);
}
$ext = $allowed[$mime];

/** 4) Dossier upload */
$dir = realpath(__DIR__ . '/../uploads');
if ($dir === false) {
  // crée /uploads si besoin
  @mkdir(__DIR__ . '/../uploads', 0755, true);
  $dir = realpath(__DIR__ . '/../uploads');
}
$sub = $dir . '/water_meters';
if (!is_dir($sub)) {
  @mkdir($sub, 0755, true);
}
if (!is_writable($sub)) {
  http_response_code(500);
  out(false, ['message'=>'Dossier non inscriptible: uploads/water_meters']);
}

/** 5) Génération nom & move */
$fn = 'wm_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
$path = $sub . '/' . $fn;

if (!move_uploaded_file($f['tmp_name'], $path)) {
  http_response_code(500);
  out(false, ['message'=>'Impossible d’enregistrer le fichier']);
}

/** 6) URL publique (relative) */
$url = 'uploads/water_meters/' . $fn;
out(true, ['url' => $url]);
