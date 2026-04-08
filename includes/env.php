<?php
/**
 * Environment loader for Declan Concepts.
 * Same pattern as /openai/env.php and /cardobot/includes/env.php:
 * Loads from private/.env (outside public_html). Supports subdirectory DOCUMENT_ROOT.
 */
function declanconcepts_load_env(): array {
  $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? '';
  $possiblePaths = [];
  $possiblePaths[] = dirname($docRoot) . '/private/.env';
  if (strpos($docRoot, '/public_html/') !== false || strpos($docRoot, '\\public_html\\') !== false) {
    $parts = preg_split('/[\/\\\\]public_html[\/\\\\]?/', $docRoot);
    if (!empty($parts[0])) {
      $possiblePaths[] = $parts[0] . '/private/.env';
    }
  }
  $possiblePaths[] = dirname(dirname($docRoot)) . '/private/.env';

  foreach ($possiblePaths as $tryPath) {
    if (file_exists($tryPath)) {
      // Try parse_ini_file first
      $env = @parse_ini_file($tryPath, false, INI_SCANNER_RAW);
      if (is_array($env) && count($env) > 0) return $env;
      // Fallback: manual line-by-line parser (handles BOM, encoding issues, # comments)
      return declanconcepts_parse_env_manual($tryPath);
    }
  }
  return [];
}

/** Manual .env parser — resilient to BOM, encoding issues, # comments */
function declanconcepts_parse_env_manual(string $path): array {
  $contents = @file_get_contents($path);
  if ($contents === false) return [];
  // Strip BOM if present
  $contents = ltrim($contents, "\xEF\xBB\xBF");
  $env = [];
  foreach (explode("\n", $contents) as $line) {
    $line = trim($line, "\r\n\t ");
    if ($line === '' || $line[0] === '#' || $line[0] === ';') continue;
    $eqPos = strpos($line, '=');
    if ($eqPos === false) continue;
    $key = trim(substr($line, 0, $eqPos));
    $val = trim(substr($line, $eqPos + 1));
    // Strip surrounding quotes
    if (strlen($val) >= 2 && (($val[0] === '"' && $val[strlen($val)-1] === '"') || ($val[0] === "'" && $val[strlen($val)-1] === "'"))) {
      $val = substr($val, 1, -1);
    }
    // Strip inline comment (only for unquoted values)
    if (strpos($val, ' #') !== false && $val[0] !== '"' && $val[0] !== "'") {
      $val = trim(explode(' #', $val, 2)[0]);
    }
    $env[$key] = $val;
  }
  return $env;
}

/** Get DB credentials from .env (DECLANCONCEPTS_DB_* or generic DB_*) */
function declanconcepts_get_db_credentials(): array {
  $env = declanconcepts_load_env();
  $dbName = $env['DECLANCONCEPTS_DB_NAME'] ?? $env['DB_NAME'] ?? '';
  $dbHost = $env['DECLANCONCEPTS_DB_HOST'] ?? $env['DB_HOST'] ?? 'localhost';
  $dbUser = $env['DECLANCONCEPTS_DB_USER'] ?? $env['DB_USER'] ?? '';
  $dbPass = $env['DECLANCONCEPTS_DB_PASS'] ?? $env['DECLANCONCEPTS_DB_PASSWORD'] ?? $env['DB_PASS'] ?? $env['DB_PASSWORD'] ?? '';
  $dbCharset = $env['DECLANCONCEPTS_DB_CHARSET'] ?? $env['DB_CHARSET'] ?? 'utf8mb4';
  return [
    'host' => $dbHost,
    'database' => $dbName,
    'username' => $dbUser,
    'password' => $dbPass,
    'charset' => $dbCharset,
  ];
}

function declanconcepts_has_env_db(): bool {
  $c = declanconcepts_get_db_credentials();
  return !empty($c['database']) && !empty($c['username']);
}
