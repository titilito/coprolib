<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../db.php';

/* CSRF */
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$csrf = $_SESSION['csrf'];

/* Prefill (si connecté) */
$prefill_name  = $_SESSION['full_name'] ?? '';
$prefill_email = $_SESSION['email'] ?? '';

$name = $prefill_name;
$email = $prefill_email;
$phone = $subject = $message = '';

$toast = null;
$errors = [];

/* Upload config */
$UPLOAD_DIR = __DIR__ . '/../uploads/contact';
$MAX_SIZE   = 10 * 1024 * 1024; // 10 MB
$ALLOWED    = [
  'image/jpeg' => 'jpg',
  'image/png'  => 'png',
  'image/webp' => 'webp',
  'application/pdf' => 'pdf'
];
if (!is_dir($UPLOAD_DIR)) @mkdir($UPLOAD_DIR, 0775, true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $ok_csrf  = hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '');
  $honeypot = trim($_POST['website'] ?? '');

  $name    = trim($_POST['name'] ?? '');
  $email   = trim($_POST['email'] ?? '');
  $phone   = trim($_POST['phone'] ?? '');
  $subject = trim($_POST['subject'] ?? '');
  $message = trim($_POST['message'] ?? '');

  if (!$ok_csrf || $honeypot !== '') {
    $toast = ['type'=>'error','msg'=>'Requête invalide.'];
  } else {
    if ($name === '')  $errors['name'] = 'Indiquez votre nom.';
    if ($email === '') $errors['email'] = 'Indiquez votre e-mail.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Format d’e-mail invalide.';
    if ($message === '') $errors['message'] = 'Votre message est vide.';

    /* Traiter les pièces jointes (facultatif) */
    $saved_files = [];
    if (!empty($_FILES['attachments']) && is_array($_FILES['attachments']['name'])) {
      $fcount = count($_FILES['attachments']['name']);
      for ($i=0; $i<$fcount; $i++) {
        if (($_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $err = $_FILES['attachments']['error'][$i] ?? UPLOAD_ERR_OK;
        if ($err !== UPLOAD_ERR_OK) { $errors['attachments'] = 'Échec de téléversement pour un fichier.'; break; }

        $size = $_FILES['attachments']['size'][$i] ?? 0;
        if ($size <= 0 || $size > $MAX_SIZE) { $errors['attachments'] = 'Fichier trop volumineux (max 10 Mo).'; break; }

        $tmp  = $_FILES['attachments']['tmp_name'][$i] ?? '';
        $name_orig = $_FILES['attachments']['name'][$i] ?? 'fichier';
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->file($tmp) ?: 'application/octet-stream';
        if (!isset($ALLOWED[$mime])) { $errors['attachments'] = 'Type de fichier non autorisé (jpg, png, webp, pdf).'; break; }

        $ext = $ALLOWED[$mime];
        $base = pathinfo($name_orig, PATHINFO_FILENAME);
        $base = preg_replace('/[^a-z0-9_\- ]+/i','_', $base);
        $dest = $UPLOAD_DIR . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . $base . '.' . $ext;

        if (!move_uploaded_file($tmp, $dest)) { $errors['attachments'] = 'Impossible d’enregistrer un fichier.'; break; }

        $saved_files[] = 'uploads/contact/' . basename($dest);
      }
    }

    if (!$errors) {
      try {
        $ip  = $_SERVER['REMOTE_ADDR'] ?? null;
        $uid = $_SESSION['user_id'] ?? null;
        $attachments_json = $saved_files ? json_encode($saved_files, JSON_UNESCAPED_SLASHES) : null;

        // Table suggérée : contact_messages (+ colonne attachments TEXT NULL)
        // ALTER TABLE contact_messages ADD COLUMN attachments TEXT NULL AFTER message;

        if (isset($conn) && $conn instanceof mysqli) {
          $stmt = $conn->prepare("INSERT INTO contact_messages (user_id, name, email, phone, subject, message, ip, attachments) VALUES (?,?,?,?,?,?,?,?)");
          $stmt->bind_param("isssssss", $uid, $name, $email, $phone, $subject, $message, $ip, $attachments_json);
          $stmt->execute();
          $stmt->close();
        }
        $toast = ['type'=>'success','msg'=>'Merci ! Votre message a bien été envoyé.'];
        // Reset
        $name = $prefill_name; $email = $prefill_email; $phone = $subject = $message = '';
      } catch (Throwable $e) {
        $toast = ['type'=>'error','msg'=>"Une erreur est survenue. Réessayez plus tard."];
      }
    } else {
      $toast = ['type'=>'error','msg'=>'Merci de corriger les champs en surbrillance.'];
    }
  }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Contact — <?= htmlspecialchars(COPRO_NAME) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="css/header.css">
  <link rel="stylesheet" href="css/contact.css">
</head>
<body>
<?php include __DIR__.'/../header.php'; ?>

<main id="contact" class="with-fixed-header">
  <section class="container-xxl contact-wrap">
    <!-- Intro : ton “même esprit” mais palette légèrement différente -->
    <header class="contact-hero">
      <span class="pill"><i class="fa-solid fa-envelope"></i> Contact</span>
      <h1>
        Parlons-en 👋<br>
        Pour toute question, document, suivi d’intervention ou incident, <span class="gA">écrivez-nous</span>.
      </h1>
      <p class="lead">
        Vos messages arrivent au conseil syndical. Nous revenons vers vous rapidement avec un suivi clair.
        Joignez une photo ou un PDF si utile (devis, facture, constat).
      </p>
    </header>

    <?php if ($toast): ?>
      <div class="form-toast <?= $toast['type'] ?>">
        <span class="dot"></span>
        <span><?= htmlspecialchars($toast['msg']) ?></span>
      </div>
    <?php endif; ?>

    <form class="form-card" method="post" action="contact.php" novalidate id="contactForm" enctype="multipart/form-data">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">
      <input type="text" name="website" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">

      <div class="field <?= isset($errors['name'])?'has-error':'' ?>">
        <label for="f_name">Nom complet *</label>
        <input id="f_name" name="name" value="<?= htmlspecialchars($name) ?>" autocomplete="name">
        <?php if(isset($errors['name'])): ?><div class="error"><?= htmlspecialchars($errors['name']) ?></div><?php endif; ?>
      </div>

      <div class="row-2">
        <div class="field <?= isset($errors['email'])?'has-error':'' ?>">
          <label for="f_email">E-mail *</label>
          <input id="f_email" type="email" name="email" value="<?= htmlspecialchars($email) ?>" autocomplete="email">
          <?php if(isset($errors['email'])): ?><div class="error"><?= htmlspecialchars($errors['email']) ?></div><?php endif; ?>
        </div>
        <div class="field">
          <label for="f_phone">Téléphone</label>
          <input id="f_phone" name="phone" value="<?= htmlspecialchars($phone) ?>" autocomplete="tel">
        </div>
      </div>

      <div class="field">
        <label for="f_subject">Objet</label>
        <input id="f_subject" name="subject" value="<?= htmlspecialchars($subject) ?>">
      </div>

      <div class="field <?= isset($errors['message'])?'has-error':'' ?>">
        <label for="f_message">Message *</label>
        <textarea id="f_message" name="message" rows="7" maxlength="2000"><?= htmlspecialchars($message) ?></textarea>
        <div class="field-hint">
          <span class="muted">Détaillez si possible (adresse, étage, contexte…)</span>
          <span class="count"><span id="msgCount">0</span>/2000</span>
        </div>
        <?php if(isset($errors['message'])): ?><div class="error"><?= htmlspecialchars($errors['message']) ?></div><?php endif; ?>
      </div>

      <!-- Pièces jointes -->
      <div class="field <?= isset($errors['attachments'])?'has-error':'' ?>">
        <label>Pièces jointes (jpg, png, webp, pdf — 10 Mo max chacun)</label>
        <div class="dropzone" id="dz">
          <input type="file" id="fileInput" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf">
          <div class="dz-cta">
            <strong>Glissez-déposez</strong> vos fichiers ici ou
            <button type="button" class="btn-lite" id="pickFiles">Parcourir</button>
          </div>
        </div>
        <div class="previews" id="previews"></div>
        <?php if(isset($errors['attachments'])): ?><div class="error"><?= htmlspecialchars($errors['attachments']) ?></div><?php endif; ?>
      </div>

      <div class="actions">
        <button id="submitBtn" class="btn-primary" type="submit">Envoyer</button>
        <span class="muted small">* champs requis</span>
      </div>
    </form>
  </section>
</main>

<?php include(__DIR__.'/../footer.php') ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="js/contact.js" defer></script>
</body>
</html>
