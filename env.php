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

// Identité de la copropriété (affichée un peu partout dans l'app) : évite de
// coder en dur son nom/adresse/e-mail dans le code versionné sur git.
if (!defined('COPRO_NAME'))         define('COPRO_NAME', getenv('COPRO_NAME') ?: 'Copropriété');
if (!defined('COPRO_STREET'))       define('COPRO_STREET', getenv('COPRO_STREET') ?: '');
if (!defined('COPRO_POSTAL_CODE'))  define('COPRO_POSTAL_CODE', getenv('COPRO_POSTAL_CODE') ?: '');
if (!defined('COPRO_CITY'))         define('COPRO_CITY', getenv('COPRO_CITY') ?: '');
if (!defined('COPRO_EMAIL'))        define('COPRO_EMAIL', getenv('COPRO_EMAIL') ?: '');
if (!defined('COPRO_CONTACT_EMAIL')) define('COPRO_CONTACT_EMAIL', getenv('COPRO_CONTACT_EMAIL') ?: '');

// Accès Enedis (via myelectricaldata.fr) pour le widget conso électrique des parties communes.
if (!defined('ENEDIS_PRM'))              define('ENEDIS_PRM', getenv('ENEDIS_PRM') ?: '');
if (!defined('MYELECTRICALDATA_TOKEN'))  define('MYELECTRICALDATA_TOKEN', getenv('MYELECTRICALDATA_TOKEN') ?: '');

// Accès Eau Île-de-France (via pyeauidf) pour le relevé officiel du compteur général.
if (!defined('EAUIDF_EMAIL'))    define('EAUIDF_EMAIL', getenv('EAUIDF_EMAIL') ?: '');
if (!defined('EAUIDF_PASSWORD')) define('EAUIDF_PASSWORD', getenv('EAUIDF_PASSWORD') ?: '');
