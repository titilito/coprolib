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
            $ppmCmd = 'pdftoppm -png -r 300 ' . escapeshellarg($resolved) . ' ' . escapeshellarg($prefix);
            [$ppmCode, $ppmOutput] = ocr_run_command($ppmCmd);
            if ($ppmCode === 0) {
                $images = glob($prefix . '-*.png') ?: glob($prefix . '.png');
                $combined = [];
                foreach ($images as $img) {
                    $imgCmd = 'tesseract ' . escapeshellarg($img) . ' stdout';
                    if ($lang !== '') $imgCmd .= ' -l ' . $lang;
                    $imgCmd .= ' --dpi 300';
                    [$imgCode, $imgOutput] = ocr_run_command($imgCmd);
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

    $cmd = 'tesseract ' . escapeshellarg($resolved) . ' stdout';
    if ($lang !== '') {
        $cmd .= ' -l ' . $lang;
    }
    $cmd .= ' --dpi 150';

    [$code, $output] = ocr_run_command($cmd);
    if ($code === 0 && trim($output) !== '') {
        return ['text' => $output, 'error' => null];
    }

    $errors[] = $code === 0 ? 'tesseract: sortie vide' : ($code === 127 ? 'tesseract introuvable (installez tesseract-ocr)' : 'tesseract (code ' . $code . '): ' . $output);

    $message = implode('; ', array_filter($errors)) ?: 'OCR vide';
    return ['text' => '', 'error' => $message];
}
