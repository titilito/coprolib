<?php
// Shared OCR helpers

declare(strict_types=1);

/**
 * Resolve a file path relative to project root if necessary.
 */
function ocr_resolve_path(string $path): string
{
    $path = trim($path);
    if ($path === '') {
        return '';
    }
    // Absolute paths (Unix)
    if ($path[0] === '/') {
        return $path;
    }
    // Windows drive paths (C:\...)
    if (preg_match('/^[A-Za-z]:\\\\/', $path) === 1) {
        return $path;
    }
    // Relatif à la racine du projet (ocr_helpers.php vit dans lib/)
    return __DIR__ . '/../' . ltrim($path, '/');
}

/**
 * Run a shell command and capture exit code and combined output.
 *
 * @return array{int,string} [exitCode, output]
 */
function ocr_run_command(string $command): array
{
    $output = [];
    $exitCode = 0;
    exec($command . ' 2>&1', $output, $exitCode);
    return [$exitCode, trim(implode("
", $output))];
}

function ocr_command_exists(string $cmd): bool
{
    $testCmd = sprintf('command -v %s', escapeshellarg($cmd));
    [$code, $output] = ocr_run_command($testCmd);
    return $code === 0 && trim($output) !== '';
}

/**
 * Prépare une image pour Tesseract : applique l'orientation EXIF (les photos de
 * téléphone sont stockées « couchées » avec un simple drapeau que Tesseract
 * ignore), passe en niveaux de gris et limite la taille.
 * Retourne le chemin d'un TIFF temporaire (à supprimer par l'appelant), ou null
 * si Imagick est indisponible ou échoue (on OCRise alors le fichier brut).
 */
function ocr_prepare_image(string $path): ?string
{
    if (!class_exists('Imagick')) return null;
    try {
        $img = new Imagick();
        $img->readImage($path . '[0]'); // 1re frame (TIFF/GIF multi-pages)
        $img->autoOrient();
        $img->setImageColorspace(Imagick::COLORSPACE_GRAY);
        $img->setImageDepth(8);
        $w = $img->getImageWidth();
        $h = $img->getImageHeight();
        $max = 4200;
        if (max($w, $h) > $max) {
            $img->resizeImage($w >= $h ? $max : 0, $h > $w ? $max : 0, Imagick::FILTER_TRIANGLE, 1);
        }
        $img->stripImage();
        // TIFF non compressé : ~50x plus rapide à écrire qu'un PNG sur le Raspberry.
        $img->setImageFormat('tiff');
        $img->setImageCompression(Imagick::COMPRESSION_NO);
        $tmp = sys_get_temp_dir() . '/ocr_' . uniqid('', true) . '.tif';
        $img->writeImage($tmp);
        $img->clear();
        return $tmp;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Détecte l'orientation du texte (OSD Tesseract) et redresse l'image en place
 * si nécessaire. Couvre les scans sans EXIF et les pages PDF à l'envers.
 */
function ocr_fix_rotation(string $png): void
{
    if (!class_exists('Imagick')) return;
    [$code, $out] = ocr_run_command('tesseract ' . escapeshellarg($png) . ' stdout --psm 0');
    if ($code !== 0) return; // trop peu de texte pour décider : on laisse tel quel
    if (!preg_match('/^Rotate:\s*(\d+)/m', $out, $mRot)) return;
    if (!preg_match('/^Orientation confidence:\s*([\d.]+)/m', $out, $mConf)) return;
    $rotate = (int)$mRot[1];
    if (!in_array($rotate, [90, 180, 270], true) || (float)$mConf[1] < 2.0) return;
    try {
        $img = new Imagick($png);
        $img->rotateImage('white', $rotate); // sens horaire, comme l'indique l'OSD
        $img->writeImage($png);
        $img->clear();
    } catch (Throwable $e) {
        // OCR sur l'image non redressée
    }
}

/** OCR d'une image (déjà préparée) avec correction d'orientation. */
function ocr_tesseract_image(string $png, string $lang, int $dpi): array
{
    ocr_fix_rotation($png);
    $cmd = 'tesseract ' . escapeshellarg($png) . ' stdout';
    if ($lang !== '') $cmd .= ' -l ' . $lang;
    $cmd .= ' --dpi ' . $dpi;
    return ocr_run_command($cmd);
}

/**
 * Extract text from a document using pdftotext or tesseract.
 *
 * @return array{text:string,error:?string}
 */
function ocr_extract_text(string $path, ?string $language = null): array
{
    $resolved = ocr_resolve_path($path);
    if ($resolved === '' || !is_file($resolved)) {
        return ['text' => '', 'error' => 'Fichier introuvable'];
    }

    $lang = $language ? escapeshellarg($language) : '';
    $ext = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
    $errors = [];

    if ($ext === 'pdf') {
        $cmd = 'pdftotext -nopgbrk -q ' . escapeshellarg($resolved) . ' -';
        [$code, $output] = ocr_run_command($cmd);
        if ($code === 0 && trim($output) !== '') {
            return ['text' => $output, 'error' => null];
        }
        $errors[] = $code === 0 ? 'pdftotext: aucune donnée lisible' : ($code === 127 ? 'pdftotext introuvable (installez poppler-utils)' : 'pdftotext (code ' . $code . '): ' . $output);

        $tmpBase = sys_get_temp_dir() . '/ocr_' . uniqid('', true);
        if (@mkdir($tmpBase, 0775, true)) {
            $prefix = $tmpBase . '/page';
            // -scale-to (longest côté, px) plutôt que -r (DPI) : certains PDF (scans iPhone)
            // déclarent une taille de page en points démesurée, ce qui ferait rendre -r 300
            // des images de 70+ mégapixels par page et met le Pi à genoux pendant des minutes.
            $ppmCmd = 'pdftoppm -png -scale-to 3000 ' . escapeshellarg($resolved) . ' ' . escapeshellarg($prefix);
            [$ppmCode, $ppmOutput] = ocr_run_command($ppmCmd);
            if ($ppmCode === 0) {
                $images = glob($prefix . '-*.png') ?: glob($prefix . '.png');
                $combined = [];
                foreach ($images as $img) {
                    [$imgCode, $imgOutput] = ocr_tesseract_image($img, $lang, 300);
                    if ($imgCode === 0 && trim($imgOutput) !== '') {
                        $combined[] = $imgOutput;
                    } else {
                        $errors[] = $imgCode === 0 ? 'tesseract (image): sortie vide' : ($imgCode === 127 ? 'tesseract introuvable' : 'tesseract (image, code ' . $imgCode . '): ' . $imgOutput);
                    }
                }
                foreach ($images as $img) @unlink($img);
                @rmdir($tmpBase);
                if (!empty($combined)) {
                    return ['text' => implode("\n", $combined), 'error' => null];
                }
            } else {
                $errors[] = $ppmCode === 127 ? 'pdftoppm introuvable (installez poppler-utils)' : 'pdftoppm (code ' . $ppmCode . '): ' . $ppmOutput;
            }
            foreach (glob($tmpBase . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($tmpBase);
        }
    }

    $prepared = ocr_prepare_image($resolved);
    if ($prepared !== null) {
        [$code, $output] = ocr_tesseract_image($prepared, $lang, 300);
        @unlink($prepared);
    } else {
        $cmd = 'tesseract ' . escapeshellarg($resolved) . ' stdout';
        if ($lang !== '') $cmd .= ' -l ' . $lang;
        $cmd .= ' --dpi 150';
        [$code, $output] = ocr_run_command($cmd);
    }
    if ($code === 0 && trim($output) !== '') {
        return ['text' => $output, 'error' => null];
    }

    $errors[] = $code === 0 ? 'tesseract: sortie vide' : ($code === 127 ? 'tesseract introuvable (installez tesseract-ocr)' : 'tesseract (code ' . $code . '): ' . $output);

    $message = implode('; ', array_filter($errors)) ?: 'OCR vide';
    return ['text' => '', 'error' => $message];
}
