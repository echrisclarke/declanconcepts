<?php
declare(strict_types=1);

function declanconcepts_run_migrations(PDO $pdo): void {
    $st = declanconcepts_settings_table();
    $ct = declanconcepts_concept_data_table();
    $isMysql = declanconcepts_is_mysql();

    // Get current schema version
    $version = 0;
    try {
        $stmt = $pdo->prepare("SELECT value FROM {$st} WHERE `key` = 'schema_version'");
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) $version = (int) $row['value'];
    } catch (\Throwable $e) {
        // Table might not exist yet
    }

    // Migration 1: Add version column for optimistic locking
    if ($version < 1) {
        try {
            if ($isMysql) {
                $pdo->exec("ALTER TABLE {$ct} ADD COLUMN version INT NOT NULL DEFAULT 1");
            } else {
                $pdo->exec("ALTER TABLE {$ct} ADD COLUMN version INTEGER NOT NULL DEFAULT 1");
            }
        } catch (\Throwable $e) {
            // Column may already exist
        }
        setSchemaVersion($pdo, $st, 1, $isMysql);
        $version = 1;
    }
}

function setSchemaVersion(PDO $pdo, string $table, int $version, bool $isMysql): void {
    $v = (string) $version;
    if ($isMysql) {
        $pdo->prepare("INSERT INTO {$table} (`key`, value) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")->execute([$v]);
    } else {
        $pdo->prepare("INSERT OR REPLACE INTO {$table} (`key`, value) VALUES ('schema_version', ?)")->execute([$v]);
    }
}
