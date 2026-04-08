<?php
/**
 * Declan Concepts — example config
 *
 * Copy to config.php (untracked) and set DECLANCONCEPTS_APP_PASSWORD, or define the
 * constant before including this file. Never commit config.php.
 */
define('DECLANCONCEPTS_DB_PATH', __DIR__ . '/data/concepts.db');
define('DECLANCONCEPTS_SESSION_NAME', 'declanconcepts_auth');
if (!defined('DECLANCONCEPTS_APP_PASSWORD')) {
  $pw = getenv('DECLANCONCEPTS_APP_PASSWORD');
  define(
    'DECLANCONCEPTS_APP_PASSWORD',
    ($pw !== false && $pw !== '') ? $pw : 'change-me-run-init-db-after-setting'
  );
}
