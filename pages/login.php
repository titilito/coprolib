<?php
// ====== PHP (sécurité + traitement) ======
session_start();
require_once __DIR__.'/../db.php';

// Sécurise la session
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
    ini_set('session.cookie_secure', 1);
}

// Génère un CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Quelques headers utiles
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer-when-downgrade');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

function json_response($payload, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Anti-CSRF
    $posted_token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'], $posted_token)) {
        json_response(['success' => false, 'message' => 'Requête invalide (CSRF).'], 400);
    }

    // Rate limit simple
    $_SESSION['login_tries'] = ($_SESSION['login_tries'] ?? 0) + 1;
    if ($_SESSION['login_tries'] > 20) {
        json_response(['success' => false, 'message' => 'Trop de tentatives. Réessayez plus tard.'], 429);
    }

    $email = trim($_POST['email'] ?? '');
    $password_input = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password_input === '') {
        json_response(['success' => false, 'message' => 'Email ou mot de passe manquant.'], 400);
    }

    // Récupère l’utilisateur par email (avec champs de nom)
        $sql = "
        SELECT
            id,
            email,
            password,
            user_right,
            first_name,
            last_name,
            -- 'full_name' si tu l'as en base, sinon on le calculera
            full_name
        FROM users
        WHERE email = ?
        LIMIT 1
        ";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            json_response(['success' => false, 'message' => 'Erreur serveur (prep).'], 500);
        }
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();
        $user = $res->fetch_assoc();
        $stmt->close();

        if (!$user) {
            json_response(['success' => false, 'message' => 'Email ou mot de passe incorrect.'], 401);
        }

        $stored = $user['password'];
        $ok = password_verify($password_input, $stored);

        // Fallback MD5 (si besoin) — ta logique existante ici…

        if (!$ok) {
            json_response(['success' => false, 'message' => 'Email ou mot de passe incorrect.'], 401);
        }

        // -------- Succès : sécurise + hydrate la session --------
        session_regenerate_id(true);

        $_SESSION['user_id']     = (int)$user['id'];
        $_SESSION['user_right']  = $user['user_right'];
        $_SESSION['email']       = $user['email'] ?? '';

        // Normalise les noms (trim) pour éviter les espaces parasites
        $firstName = trim((string)($user['first_name'] ?? ''));
        $lastName  = trim((string)($user['last_name']  ?? ''));
        $fullName  = trim((string)($user['full_name']  ?? ''));

        // Si full_name est vide, on reconstruit à partir des 2
        if ($fullName === '') {
            $fullName = trim($firstName . ' ' . $lastName);
        }

        // Alimente la session
        $_SESSION['first_name']  = $firstName;
        $_SESSION['last_name']   = $lastName;
        $_SESSION['full_name']   = ($fullName !== '') ? $fullName : ($_SESSION['email'] ?: '');

        // reset rate limit
        $_SESSION['login_tries'] = 0;

        json_response(['success' => true, 'redirect' => 'index.php']);


}
?>
<!DOCTYPE html>
<html lang="fr" data-bs-theme="light">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>Espace copropriété – Connexion</title>

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- SweetAlert2 -->
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">

    <!-- Font Awesome (icônes) -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">

    <!-- CSS custom -->
    <link href="css/login.css" rel="stylesheet">
</head>
<body>
    <div class="bg-orbs" aria-hidden="true">
        <div class="orb"></div>
        <div class="orb"></div>
        <div class="orb"></div>
    </div>

    <main class="login-wrap">
        <section class="login-card">
            <!-- Panneau gauche : identité -->
            <div class="visual">
                <div class="brand">
                    <div class="logo"></div>
                    <div class="brand-text">
                        <strong>Espace Copropriété</strong>
                        <span class="sub"><?= htmlspecialchars(COPRO_NAME) ?> · <?= htmlspecialchars(COPRO_POSTAL_CODE) ?>, <?= htmlspecialchars(COPRO_CITY) ?></span>
                    </div>
                </div>
                <h1>Bienvenue</h1>
                <p class="muted">
                    Connectez‑vous pour accéder aux documents, informations et outils de la copropriété.
                </p>
            </div>

            <!-- Panneau droit : formulaire -->
            <div class="form-side">
                <h2 class="title">Connexion</h2>
                <div class="subtitle">Identifiez‑vous pour continuer.</div>

                <form id="loginForm" class="needs-validation" novalidate>
                    <div class="form-floating mb-3">
                        <input type="email" class="form-control" id="email" name="email" placeholder="nom@domaine.tld" required autocomplete="username">
                        <label for="email"><i class="fa-regular fa-envelope"></i> Email</label>
                        <div class="invalid-feedback">Veuillez entrer un email valide.</div>
                    </div>

                    <div class="input-group mb-1">
                        <span class="input-group-text" id="pw-addon"><i class="fa-solid fa-key"></i></span>
                        <div class="form-floating flex-grow-1">
                            <input type="password" class="form-control" id="password" name="password" placeholder="••••••••" required autocomplete="current-password" aria-describedby="pwHelp">
                            <label for="password">Mot de passe</label>
                            <div class="invalid-feedback">Le mot de passe est requis.</div>
                        </div>
                        <button class="input-group-text" type="button" id="togglePw" aria-label="Afficher le mot de passe">
                            <i class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                    <div id="capsWarn" class="caps-warning"><i class="fa-solid fa-triangle-exclamation"></i> Verr. Maj activé.</div>

                    <div class="meta-row">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="" id="remember">
                            <label class="form-check-label" for="remember">Se souvenir de moi</label>
                        </div>
                        <a href="#" class="link-muted">Mot de passe oublié ?</a>
                    </div>

                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" />

                    <button id="submitBtn" type="submit" class="btn btn-brand w-100">
                        <span class="btn-text"><i class="fa-solid fa-right-to-bracket"></i> Se connecter</span>
                        <span class="btn-spinner d-none"><i class="fa-solid fa-circle-notch fa-spin"></i> Connexion…</span>
                    </button>

                    <div class="footer-note text-center">
                        Accès privé — copropriété.
                    </div>
                </form>
            </div>
        </section>
    </main>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11" defer></script>

    <!-- JS custom -->
    <script src="js/login.js" defer></script>
</body>
</html>
