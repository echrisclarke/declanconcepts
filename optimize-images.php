<?php
declare(strict_types=1);

/**
 * Batch image optimization script.
 * Run from CLI: php optimize-images.php
 * Or via browser (authenticated only).
 *
 * For each image in assets/img/ and uploads/:
 * - Generates a .webp version
 * - Generates a .thumb.webp thumbnail (400px wide)
 * - Skips files that already have up-to-date optimized versions
 */

if (php_sapi_name() !== 'cli') {
    require_once __DIR__ . '/api/auth.php';
    if (!declanconcepts_is_logged_in()) {
        http_response_code(403);
        echo 'Access denied. Log in first.';
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$dirs = [
    __DIR__ . '/assets/img',
    __DIR__ . '/uploads',
];

$extensions = ['jpg', 'jpeg', 'png', 'gif'];
$processed = 0;
$skipped = 0;
$errors = 0;
$savedBytes = 0;

function optimizeImage(string $path): array {
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $webpPath = preg_replace('/\.[^.]+$/', '.webp', $path);
    $thumbPath = preg_replace('/\.[^.]+$/', '.thumb.webp', $path);
    $results = [];

    // Skip if already optimized and newer than source
    if (file_exists($webpPath) && filemtime($webpPath) >= filemtime($path)) {
        return ['skipped' => true];
    }

    $image = null;
    switch ($ext) {
        case 'jpg':
        case 'jpeg':
            $image = @imagecreatefromjpeg($path);
            break;
        case 'png':
            $image = @imagecreatefrompng($path);
            break;
        case 'gif':
            $image = @imagecreatefromgif($path);
            break;
    }

    if (!$image) return ['error' => 'Cannot read image'];

    imagesavealpha($image, true);
    $origSize = filesize($path);

    imagewebp($image, $webpPath, 82);
    $webpSize = filesize($webpPath);
    $results['saved'] = max(0, $origSize - $webpSize);

    $w = imagesx($image);
    $h = imagesy($image);
    $thumbW = min(400, $w);
    $thumbH = (int) round($h * ($thumbW / $w));
    $thumb = imagecreatetruecolor($thumbW, $thumbH);
    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);
    imagecopyresampled($thumb, $image, 0, 0, 0, 0, $thumbW, $thumbH, $w, $h);
    imagewebp($thumb, $thumbPath, 75);
    imagedestroy($thumb);

    imagedestroy($image);
    $results['skipped'] = false;
    return $results;
}

foreach ($dirs as $baseDir) {
    if (!is_dir($baseDir)) continue;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($baseDir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $file) {
        $ext = strtolower($file->getExtension());
        if (!in_array($ext, $extensions, true)) continue;
        $path = $file->getPathname();
        $result = optimizeImage($path);
        if (!empty($result['skipped'])) {
            $skipped++;
        } elseif (!empty($result['error'])) {
            $errors++;
            echo "ERROR: {$path} - {$result['error']}\n";
        } else {
            $processed++;
            $savedBytes += $result['saved'] ?? 0;
            echo "OK: {$path} (saved " . number_format($result['saved'] ?? 0) . " bytes)\n";
        }
    }
}

echo "\n--- Summary ---\n";
echo "Processed: {$processed}\n";
echo "Skipped (up-to-date): {$skipped}\n";
echo "Errors: {$errors}\n";
echo "Total savings: " . number_format($savedBytes) . " bytes (" . number_format($savedBytes / 1024, 1) . " KB)\n";
