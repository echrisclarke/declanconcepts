<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';

if (session_status() === PHP_SESSION_NONE) {
  session_name(DECLANCONCEPTS_SESSION_NAME);
  session_start();
}

function declanconcepts_is_logged_in(): bool {
  // Session idle timeout: 30 minutes
  if (!empty($_SESSION['declanconcepts_last_activity'])) {
    if (time() - $_SESSION['declanconcepts_last_activity'] > 1800) {
      session_unset();
      session_destroy();
      return false;
    }
  }
  // Absolute timeout: 8 hours
  if (!empty($_SESSION['declanconcepts_login_time'])) {
    if (time() - $_SESSION['declanconcepts_login_time'] > 28800) {
      session_unset();
      session_destroy();
      return false;
    }
  }
  if (!empty($_SESSION['declanconcepts_authenticated'])) {
    $_SESSION['declanconcepts_last_activity'] = time();
    return true;
  }
  return false;
}

function declanconcepts_require_login(): void {
  if (!declanconcepts_is_logged_in()) {
    http_response_code(401);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
  }
}

function declanconcepts_csrf_token(): string {
  if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
  }
  return $_SESSION['csrf_token'];
}

function declanconcepts_verify_csrf(): void {
  $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
  if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
    exit;
  }
}
