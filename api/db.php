<?php
/**
 * Database for Declan Concepts.
 * Uses MySQL from private/.env if DECLANCONCEPTS_DB_* or DB_* are set;
 * otherwise falls back to SQLite in data/concepts.db.
 * Credentials (e.g. app password) are stored in the DB, not in .env.
 *
 * Self-bootstrapping: tables are auto-created on first use.
 */
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/env.php';

function declanconcepts_get_pdo(): PDO {
  static $pdo = null;
  if ($pdo !== null) return $pdo;

  $creds = declanconcepts_get_db_credentials();
  if (!empty($creds['database']) && !empty($creds['username'])) {
    $dsn = "mysql:host={$creds['host']};dbname={$creds['database']};charset={$creds['charset']}";
    $pdo = new PDO($dsn, $creds['username'], $creds['password'], [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
  } else {
    $path = defined('DECLANCONCEPTS_DB_PATH') ? DECLANCONCEPTS_DB_PATH : (dirname(__DIR__) . '/data/concepts.db');
    $dir = dirname($path);
    if (!is_dir($dir)) {
      mkdir($dir, 0755, true);
    }
    $pdo = new PDO('sqlite:' . $path, null, null, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
  }
  return $pdo;
}

function declanconcepts_is_mysql(): bool {
  $creds = declanconcepts_get_db_credentials();
  return !empty($creds['database']) && !empty($creds['username']);
}

function declanconcepts_settings_table(): string {
  return declanconcepts_is_mysql() ? 'declanconcepts_settings' : 'settings';
}

function declanconcepts_concept_data_table(): string {
  return declanconcepts_is_mysql() ? 'declanconcepts_concept_data' : 'concept_data';
}

/**
 * Auto-create tables if they don't exist. Safe to call multiple times.
 */
function declanconcepts_ensure_tables(PDO $pdo = null): void {
  if (!$pdo) $pdo = declanconcepts_get_pdo();
  $isMysql = declanconcepts_is_mysql();
  $st = declanconcepts_settings_table();
  $ct = declanconcepts_concept_data_table();

  if ($isMysql) {
    $pdo->exec("CREATE TABLE IF NOT EXISTS {$st} (`key` VARCHAR(191) PRIMARY KEY, value TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS {$ct} (page_id VARCHAR(191) PRIMARY KEY, positions LONGTEXT NOT NULL, custom_items LONGTEXT NOT NULL, trash LONGTEXT NOT NULL, updated_at DATETIME NULL, version INT NOT NULL DEFAULT 1)");
  } else {
    $pdo->exec("CREATE TABLE IF NOT EXISTS {$st} (key TEXT PRIMARY KEY, value TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS {$ct} (page_id TEXT PRIMARY KEY, positions TEXT NOT NULL DEFAULT '{}', custom_items TEXT NOT NULL DEFAULT '[]', trash TEXT NOT NULL DEFAULT '[]', updated_at TEXT, version INTEGER NOT NULL DEFAULT 1)");
  }

  require_once dirname(__DIR__) . '/includes/migrations.php';
  declanconcepts_run_migrations($pdo);
}

/**
 * Ensure the password is set. Always updates to the current default.
 */
function declanconcepts_ensure_password(PDO $pdo = null): void {
  if (!$pdo) $pdo = declanconcepts_get_pdo();
  $st = declanconcepts_settings_table();
  $hash = password_hash(DECLANCONCEPTS_APP_PASSWORD, PASSWORD_DEFAULT);
  $isMysql = declanconcepts_is_mysql();
  if ($isMysql) {
    $ins = $pdo->prepare("INSERT INTO {$st} (`key`, value) VALUES ('password_hash', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
  } else {
    $ins = $pdo->prepare("INSERT OR REPLACE INTO {$st} (`key`, value) VALUES ('password_hash', ?)");
  }
  $ins->execute([$hash]);
}
