<?php
/**
 * Declan Concepts — Setup & database check
 * URL: https://herbiecreative.com/declanconcepts/setup.php
 *
 * 1. Reports whether .env was found and what DB config is used
 * 2. Tests database connection and reports success or the exact error
 * 3. If connection works, creates tables and sets the app password
 * 4. Outputs the MySQL SQL you can run in phpMyAdmin instead
 */
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/config.php';

// Lock down: require SETUP_KEY env variable or authenticated session
$setupKey = getenv('DECLANCONCEPTS_SETUP_KEY') ?: ($_ENV['DECLANCONCEPTS_SETUP_KEY'] ?? '');
$providedKey = $_GET['key'] ?? '';
if ($setupKey && $providedKey !== $setupKey) {
  require_once __DIR__ . '/api/auth.php';
  if (!declanconcepts_is_logged_in()) {
    http_response_code(403);
    echo '<h1>Access denied</h1><p>Provide ?key=YOUR_SETUP_KEY or log in first.</p>';
    exit;
  }
}
require_once __DIR__ . '/includes/env.php';
require_once __DIR__ . '/api/db.php';

$docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
$envPaths = [
  dirname($docRoot) . '/private/.env',
  dirname(dirname($docRoot)) . '/private/.env',
];
$envPath = null;
foreach ($envPaths as $p) {
  if (file_exists($p)) { $envPath = $p; break; }
}
$env = declanconcepts_load_env();
$creds = declanconcepts_get_db_credentials();
$useMysql = !empty($creds['database']) && !empty($creds['username']);

$dbKeys = ['DECLANCONCEPTS_DB_NAME', 'DECLANCONCEPTS_DB_HOST', 'DECLANCONCEPTS_DB_USER', 'DECLANCONCEPTS_DB_PASS', 'DB_NAME', 'DB_HOST', 'DB_USER', 'DB_PASS', 'DB_PASSWORD'];
$dbKeysFound = array_filter($dbKeys, function ($k) use ($env) { return isset($env[$k]) && (string)$env[$k] !== ''; });

$passDisplay = $creds['password'] !== '' ? '••••••••' : '(empty)';

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Declan Concepts | Setup</title>
  <style>
    body { font-family: system-ui, sans-serif; max-width: 720px; margin: 1rem auto; padding: 0 1rem; }
    h1 { font-size: 1.35rem; }
    .section { margin: 1.25rem 0; padding: 1rem; background: #f5f5f5; border-radius: 8px; }
    .ok { color: #0a0; }
    .warn { color: #a60; }
    .err { color: #c00; }
    pre, code { background: #eee; padding: 0.2em 0.4em; border-radius: 4px; font-size: 0.9em; }
    pre { padding: 1rem; overflow-x: auto; white-space: pre-wrap; }
    .copy-hint { font-size: 0.85rem; color: #666; margin-top: 0.5rem; }
  </style>
</head>
<body>
  <h1>Declan Concepts | Setup</h1>

  <div class="section">
    <h2>1. Environment (.env)</h2>
    <?php if ($envPath): ?>
      <p class="ok">✓ .env file found: <code><?php echo htmlspecialchars($envPath); ?></code></p>
    <?php else: ?>
      <p class="warn">⚠ No .env file found at:</p>
      <ul>
        <?php foreach ($envPaths as $p): ?>
          <li><code><?php echo htmlspecialchars($p); ?></code></li>
        <?php endforeach; ?>
      </ul>
      <p>Using <strong>SQLite</strong> fallback (no MySQL). Tables will be in <code>data/concepts.db</code>.</p>
    <?php endif; ?>
  </div>

  <div class="section">
    <h2>2. Database configuration</h2>
    <?php if ($useMysql): ?>
      <p>Using <strong>MySQL</strong> from .env:</p>
      <ul>
        <li>Host: <code><?php echo htmlspecialchars($creds['host']); ?></code></li>
        <li>Database: <code><?php echo htmlspecialchars($creds['database']); ?></code></li>
        <li>User: <code><?php echo str_repeat('•', max(4, strlen($creds['username']))); ?></code></li>
        <li>Password: <code><?php echo $passDisplay; ?></code></li>
      </ul>
    <?php else: ?>
      <p>MySQL credentials not set in .env (need <code>DB_NAME</code> + <code>DB_USER</code>, or <code>DECLANCONCEPTS_DB_NAME</code> + <code>DECLANCONCEPTS_DB_USER</code>).</p>
      <?php if (!empty($dbKeysFound)): ?>
        <p>DB-related keys found in .env: <code><?php echo htmlspecialchars(implode(', ', $dbKeysFound)); ?></code></p>
        <p>Add <code>DB_NAME</code> and <code>DB_USER</code> (and <code>DB_HOST</code>, <code>DB_PASS</code> if needed), or the <code>DECLANCONCEPTS_DB_*</code> equivalents, to use MySQL.</p>
      <?php else: ?>
        <p>No DB-related keys found in .env. Add e.g. <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_HOST</code>, <code>DB_PASS</code> to use MySQL.</p>
      <?php endif; ?>
      <p>Using <strong>SQLite</strong>: <code><?php echo htmlspecialchars(DECLANCONCEPTS_DB_PATH); ?></code></p>
    <?php endif; ?>
  </div>

  <div class="section">
    <h2>3. Connection test</h2>
    <?php
    $connected = false;
    $connectionError = null;
    try {
      $pdo = declanconcepts_get_pdo();
      $pdo->query('SELECT 1');
      $connected = true;
    } catch (Throwable $e) {
      $connectionError = $e->getMessage();
    }
    ?>
    <?php if ($connected): ?>
      <p class="ok">✓ Database connection <strong>succeeded</strong>.</p>
    <?php else: ?>
      <p class="err">✗ Database connection <strong>failed</strong>.</p>
      <p><strong>Reason:</strong> <code><?php echo htmlspecialchars(preg_replace("/('([^']{0,2})[^']*')/", "'$2••••'", $connectionError)); ?></code></p>
      <p>Check .env values (host, database name, user, password) and that the MySQL user has access to the database.</p>
    <?php endif; ?>
  </div>

  <?php if ($connected): ?>
  <div class="section">
    <h2>4. Tables &amp; password</h2>
    <?php
    $initOk = false;
    $initError = null;
    try {
      $pdo = declanconcepts_get_pdo();
      $isMysql = declanconcepts_is_mysql();
      $settingsTable = declanconcepts_settings_table();
      $conceptTable = declanconcepts_concept_data_table();

      if ($isMysql) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$settingsTable} (`key` VARCHAR(191) PRIMARY KEY, value TEXT NOT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS {$conceptTable} (page_id VARCHAR(191) PRIMARY KEY, positions LONGTEXT NOT NULL, custom_items LONGTEXT NOT NULL, trash LONGTEXT NOT NULL, updated_at DATETIME NULL)");
      } else {
        $pdo->exec("CREATE TABLE IF NOT EXISTS settings (key TEXT PRIMARY KEY, value TEXT NOT NULL)");
        $pdo->exec("CREATE TABLE IF NOT EXISTS concept_data (page_id TEXT PRIMARY KEY, positions TEXT NOT NULL DEFAULT '{}', custom_items TEXT NOT NULL DEFAULT '[]', trash TEXT NOT NULL DEFAULT '[]', updated_at TEXT)");
      }
      $hasTrash = false;
      if ($isMysql) {
        $stmt = $pdo->query("SHOW COLUMNS FROM {$conceptTable} LIKE 'trash'");
        $hasTrash = $stmt && $stmt->fetch();
      } else {
        $stmt = $pdo->query("PRAGMA table_info(concept_data)");
        while ($stmt && ($row = $stmt->fetch(PDO::FETCH_ASSOC))) {
          if (isset($row['name']) && $row['name'] === 'trash') { $hasTrash = true; break; }
        }
      }
      if (!$hasTrash) {
        if ($isMysql) {
          $pdo->exec("ALTER TABLE {$conceptTable} ADD COLUMN trash LONGTEXT NOT NULL DEFAULT '[]'");
        } else {
          $pdo->exec("ALTER TABLE concept_data ADD COLUMN trash TEXT DEFAULT '[]'");
        }
      }

      $password = DECLANCONCEPTS_APP_PASSWORD;
      $hash = password_hash($password, PASSWORD_DEFAULT);
      if ($isMysql) {
        $stmt = $pdo->prepare("INSERT INTO {$settingsTable} (`key`, value) VALUES ('password_hash', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
      } else {
        $stmt = $pdo->prepare("INSERT OR REPLACE INTO {$settingsTable} (key, value) VALUES ('password_hash', ?)");
      }
      $stmt->execute([$hash]);
      $initOk = true;
    } catch (Throwable $e) {
      $initError = $e->getMessage();
    }
    ?>
    <?php if ($initOk): ?>
      <p class="ok">✓ Tables created/updated and app password set.</p>
    <?php else: ?>
      <p class="err">✗ Init failed: <code><?php echo htmlspecialchars($initError); ?></code></p>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="section">
    <h2>SQL for phpMyAdmin (MySQL only)</h2>
    <p>If you prefer to run SQL by hand, use the same database as in .env and run:</p>
    <pre id="sql-block">-- Declan Concepts tables (MySQL)
-- Use the database that matches your DB_NAME in .env

CREATE TABLE IF NOT EXISTS declanconcepts_settings (
  `key` VARCHAR(191) PRIMARY KEY,
  value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS declanconcepts_concept_data (
  page_id VARCHAR(191) PRIMARY KEY,
  positions LONGTEXT NOT NULL,
  custom_items LONGTEXT NOT NULL,
  updated_at DATETIME NULL
);

-- Password must be set via PHP so it is hashed.
-- Either run this setup page (setup.php) once, or generate a hash in PHP:
--   echo password_hash('YOUR_PASSWORD', PASSWORD_DEFAULT);
-- then run:
-- INSERT INTO declanconcepts_settings (`key`, value) VALUES ('password_hash', 'YOUR_HASH_HERE')
-- ON DUPLICATE KEY UPDATE value = 'YOUR_HASH_HERE';</pre>
    <p class="copy-hint">Copy the block above and run it in phpMyAdmin. After that, run this setup page once to set the password, or use the INSERT above with a hash from PHP.</p>
  </div>
</body>
</html>
