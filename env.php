<?php
// Charge les variables de /var/www/html/.env (fichier non versionné) dans getenv().
function loadEnv(string $path): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    if (!is_file($path)) {
        die("Fichier de configuration manquant : $path. Copiez .env.example vers .env et remplissez les valeurs.");
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        $value = trim($value, "\"'");
        if (getenv($key) === false) {
            putenv("$key=$value");
        }
    }
    $loaded = true;
}

loadEnv(__DIR__ . '/.env');
