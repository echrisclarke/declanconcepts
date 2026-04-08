<?php
/**
 * POST JSON { url: "https://example.com" }
 * Returns { ok, title, description, image, favicon, domain }
 * Fetches the URL and extracts Open Graph / meta tags for a link preview.
 */
require_once __DIR__ . '/auth.php';
declanconcepts_require_login();
header('Content-Type: application/json');

try {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
  }

  $input = json_decode(file_get_contents('php://input'), true);
  $url = isset($input['url']) ? trim($input['url']) : '';

  if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid URL']);
    exit;
  }

  $parsed = parse_url($url);
  $domain = isset($parsed['host']) ? $parsed['host'] : '';
  $scheme = isset($parsed['scheme']) ? $parsed['scheme'] : 'https';

  // Fetch the page
  $html = '';
  $headers = [
    'User-Agent: Mozilla/5.0 (compatible; DeclanConcepts/1.0)',
    'Accept: text/html,application/xhtml+xml',
    'Accept-Language: en-US,en;q=0.9',
  ];

  if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_FOLLOWLOCATION => true,
      CURLOPT_MAXREDIRS => 5,
      CURLOPT_TIMEOUT => 10,
      CURLOPT_CONNECTTIMEOUT => 5,
      CURLOPT_HTTPHEADER => $headers,
      CURLOPT_SSL_VERIFYPEER => true,
      CURLOPT_ENCODING => '',
    ]);
    $html = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($httpCode < 200 || $httpCode >= 400) {
      $html = '';
    }
  } else {
    $ctx = stream_context_create([
      'http' => [
        'header' => implode("\r\n", $headers),
        'timeout' => 10,
        'follow_location' => true,
        'max_redirects' => 5,
      ],
      'ssl' => ['verify_peer' => true],
    ]);
    $html = @file_get_contents($url, false, $ctx);
  }

  $title = '';
  $description = '';
  $image = '';
  $favicon = $scheme . '://' . $domain . '/favicon.ico';

  if ($html && strlen($html) > 0) {
    // Limit parsing to first 50KB
    $html = substr($html, 0, 50000);

    // Extract Open Graph tags
    if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']*)["\']|<meta[^>]+content=["\']([^"\']*)["\'][^>]+property=["\']og:title["\']/i', $html, $m)) {
      $title = $m[1] ?: ($m[2] ?? '');
    }
    if (preg_match('/<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']*)["\']|<meta[^>]+content=["\']([^"\']*)["\'][^>]+property=["\']og:description["\']/i', $html, $m)) {
      $description = $m[1] ?: ($m[2] ?? '');
    }
    if (preg_match('/<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']*)["\']|<meta[^>]+content=["\']([^"\']*)["\'][^>]+property=["\']og:image["\']/i', $html, $m)) {
      $image = $m[1] ?: ($m[2] ?? '');
    }

    // Fallback: <title>
    if ($title === '' && preg_match('/<title[^>]*>([^<]+)<\/title>/i', $html, $m)) {
      $title = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
    }

    // Fallback: meta description
    if ($description === '' && preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']|<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/i', $html, $m)) {
      $description = $m[1] ?: ($m[2] ?? '');
    }

    // Fallback: twitter:image
    if ($image === '' && preg_match('/<meta[^>]+name=["\']twitter:image["\'][^>]+content=["\']([^"\']*)["\']|<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']twitter:image["\']/i', $html, $m)) {
      $image = $m[1] ?: ($m[2] ?? '');
    }

    // Better favicon: look for <link rel="icon">
    if (preg_match('/<link[^>]+rel=["\'](?:shortcut )?icon["\'][^>]+href=["\']([^"\']+)["\']/i', $html, $m)) {
      $fav = $m[1];
      // Resolve relative URLs
      if (strpos($fav, '//') === 0) $fav = $scheme . ':' . $fav;
      elseif (strpos($fav, '/') === 0) $fav = $scheme . '://' . $domain . $fav;
      elseif (strpos($fav, 'http') !== 0) $fav = $scheme . '://' . $domain . '/' . $fav;
      $favicon = $fav;
    }

    // Resolve relative image URL
    if ($image !== '' && strpos($image, 'http') !== 0) {
      if (strpos($image, '//') === 0) $image = $scheme . ':' . $image;
      elseif (strpos($image, '/') === 0) $image = $scheme . '://' . $domain . $image;
      else $image = $scheme . '://' . $domain . '/' . $image;
    }
  }

  // Clean up
  $title = mb_substr(html_entity_decode($title, ENT_QUOTES, 'UTF-8'), 0, 200);
  $description = mb_substr(html_entity_decode($description, ENT_QUOTES, 'UTF-8'), 0, 300);

  if ($title === '') $title = $domain;

  echo json_encode([
    'ok' => true,
    'title' => $title,
    'description' => $description,
    'image' => $image,
    'favicon' => $favicon,
    'domain' => $domain,
  ]);

} catch (Throwable $e) {
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'Server error: ' . $e->getMessage()]);
}
