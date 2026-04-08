<?php
/**
 * POST multipart/form-data with "image" file. Returns JSON { url: "..." } or error.
 * Requires login. Saves to declanconcepts/uploads/
 */
require_once __DIR__ . '/auth.php';

declanconcepts_require_login();

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  http_response_code(405);
  echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
  exit;
}

declanconcepts_verify_csrf();

$file = $_FILES['image'] ?? null;
if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
  $err = $file ? $file['error'] : 'no file';
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Upload failed', 'code' => $err]);
  exit;
}

$allowedImages = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$allowedPdf = ['application/pdf'];
$allowed = array_merge($allowedImages, $allowedPdf);
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = $finfo->file($file['tmp_name']);
if (!in_array($mime, $allowed, true)) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'Invalid file type. Allowed: images and PDF.']);
  exit;
}

$isPdf = in_array($mime, $allowedPdf, true);
$maxSize = $isPdf ? 25 * 1024 * 1024 : 10 * 1024 * 1024;
if ($file['size'] > $maxSize) {
  http_response_code(400);
  echo json_encode(['ok' => false, 'error' => 'File too large (max ' . ($isPdf ? '25' : '10') . 'MB)']);
  exit;
}

$page = isset($_POST['page']) ? preg_replace('/[^a-z0-9_-]/i', '', trim($_POST['page'])) : '';
if ($page === '') {
  $page = isset($_GET['page']) ? preg_replace('/[^a-z0-9_-]/i', '', trim($_GET['page'])) : '';
}

$ext = pathinfo($file['name'], PATHINFO_EXTENSION) ?: ($isPdf ? 'pdf' : 'jpg');
$ext = preg_replace('/[^a-z0-9]/i', '', $ext) ?: ($isPdf ? 'pdf' : 'jpg');
$originalName = pathinfo($file['name'], PATHINFO_FILENAME);
$name = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.' . strtolower($ext);

if ($page !== '') {
  $base = dirname(__DIR__) . '/assets/img/' . $page;
  if (!is_dir($base)) {
    mkdir($base, 0755, true);
  }
  $path = $base . '/' . $name;
  if (!move_uploaded_file($file['tmp_name'], $path)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Save failed']);
    exit;
  }
  $url = 'assets/img/' . $page . '/' . $name;
  $resp = ['ok' => true, 'url' => $url, 'directoryId' => 'dir-' . $name];
  if ($isPdf) { $resp['isPdf'] = true; $resp['originalName'] = $originalName . '.' . strtolower($ext); }
  else { optimizeUploadedImage($path, $resp); }
  echo json_encode($resp);
} else {
  $base = dirname(__DIR__) . '/uploads';
  if (!is_dir($base)) {
    mkdir($base, 0755, true);
  }
  $path = $base . '/' . $name;
  if (!move_uploaded_file($file['tmp_name'], $path)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Save failed']);
    exit;
  }
  $url = 'uploads/' . $name;
  $resp = ['ok' => true, 'url' => $url];
  if ($isPdf) { $resp['isPdf'] = true; $resp['originalName'] = $originalName . '.' . strtolower($ext); }
  else { optimizeUploadedImage($path, $resp); }
  echo json_encode($resp);
}

function optimizeUploadedImage(string $path, array &$resp): void {
  $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
  $image = null;
  switch ($ext) {
    case 'jpg': case 'jpeg': $image = @imagecreatefromjpeg($path); break;
    case 'png': $image = @imagecreatefrompng($path); break;
    case 'gif': $image = @imagecreatefromgif($path); break;
    case 'webp': $image = @imagecreatefromwebp($path); break;
  }
  if (!$image) return;

  imagesavealpha($image, true);

  $webpPath = preg_replace('/\.[^.]+$/', '.webp', $path);
  imagewebp($image, $webpPath, 82);
  $resp['webpUrl'] = preg_replace('/\.[^.]+$/', '.webp', $resp['url']);

  $w = imagesx($image);
  $h = imagesy($image);
  if ($w > 400) {
    $thumbW = 400;
    $thumbH = (int) round($h * (400 / $w));
    $thumb = imagecreatetruecolor($thumbW, $thumbH);
    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);
    imagecopyresampled($thumb, $image, 0, 0, 0, 0, $thumbW, $thumbH, $w, $h);
    $thumbPath = preg_replace('/\.[^.]+$/', '.thumb.webp', $path);
    imagewebp($thumb, $thumbPath, 75);
    imagedestroy($thumb);
    $resp['thumbUrl'] = preg_replace('/\.[^.]+$/', '.thumb.webp', $resp['url']);
  }

  imagedestroy($image);
}
