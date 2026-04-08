<?php
/**
 * One-time setup: create tables and set the app password in the database.
 * Uses MySQL from private/.env if DB credentials are set; otherwise SQLite in data/concepts.db.
 * Run once: open in browser or php init-db.php
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/api/db.php';

$pdo = declanconcepts_get_pdo();
$isMysql = declanconcepts_is_mysql();
$settingsTable = declanconcepts_settings_table();
$conceptTable = declanconcepts_concept_data_table();

if ($isMysql) {
  $pdo->exec("
    CREATE TABLE IF NOT EXISTS {$settingsTable} (
      `key` VARCHAR(191) PRIMARY KEY,
      value TEXT NOT NULL
    )
  ");
  $pdo->exec("
    CREATE TABLE IF NOT EXISTS {$conceptTable} (
      page_id VARCHAR(191) PRIMARY KEY,
      positions LONGTEXT NOT NULL,
      custom_items LONGTEXT NOT NULL,
      trash LONGTEXT NOT NULL,
      updated_at DATETIME NULL
    )
  ");
} else {
  $pdo->exec("
    CREATE TABLE IF NOT EXISTS settings (
      key TEXT PRIMARY KEY,
      value TEXT NOT NULL
    )
  ");
  $pdo->exec("
    CREATE TABLE IF NOT EXISTS concept_data (
      page_id TEXT PRIMARY KEY,
      positions TEXT NOT NULL DEFAULT '{}',
      custom_items TEXT NOT NULL DEFAULT '[]',
      trash TEXT NOT NULL DEFAULT '[]',
      updated_at TEXT
    )
  ");
}

$password = DECLANCONCEPTS_APP_PASSWORD;
$hash = password_hash($password, PASSWORD_DEFAULT);
if ($isMysql) {
  $stmt = $pdo->prepare("INSERT INTO {$settingsTable} (`key`, value) VALUES ('password_hash', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
} else {
  $stmt = $pdo->prepare("INSERT OR REPLACE INTO {$settingsTable} (key, value) VALUES ('password_hash', ?)");
}
$stmt->execute([$hash]);

echo "OK: Database initialized. App password has been set.\n";
