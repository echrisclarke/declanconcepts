<?php
declare(strict_types=1);

header('Content-Type: application/json');

try {
  require_once __DIR__ . '/auth.php';
  require_once __DIR__ . '/db.php';

  if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
  }

  // Rate limiting: max 5 attempts per IP per 15 minutes
  $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
  $rateKey = 'login_attempts_' . md5($ip);
  if (!isset($_SESSION[$rateKey])) $_SESSION[$rateKey] = ['count' => 0, 'window_start' => time()];
  $rate = &$_SESSION[$rateKey];
  if (time() - $rate['window_start'] > 900) {
    $rate = ['count' => 0, 'window_start' => time()];
  }
  if ($rate['count'] >= 5) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Too many attempts. Please wait a few minutes.']);
    exit;
  }

  $input = json_decode(file_get_contents('php://input'), true);
  $password = isset($input['password']) ? (string) $input['password'] : '';

  if ($password === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Password is required']);
    exit;
  }

  $pdo = declanconcepts_get_pdo();
  declanconcepts_ensure_tables($pdo);
  declanconcepts_ensure_password($pdo);

  $settingsTable = declanconcepts_settings_table();
  $stmt = $pdo->prepare("SELECT value FROM {$settingsTable} WHERE `key` = 'password_hash'");
  $stmt->execute();
  $row = $stmt->fetch();
  $storedHash = $row ? $row['value'] : null;

  if (!$storedHash || !password_verify($password, $storedHash)) {
    $rate['count']++;
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid password']);
    exit;
  }

  // Success: reset rate limit, regenerate session
  $rate['count'] = 0;
  session_regenerate_id(true);
  $_SESSION['declanconcepts_authenticated'] = true;
  $_SESSION['declanconcepts_login_time'] = time();
  $_SESSION['declanconcepts_last_activity'] = time();
  echo json_encode(['ok' => true]);

} catch (\Throwable $e) {
  http_response_code(500);
  error_log('declanconcepts login error: ' . $e->getMessage());
  echo json_encode(['ok' => false, 'error' => 'A server error occurred. Please try again later.']);
}
