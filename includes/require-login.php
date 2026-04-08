<?php
/**
 * Include at the top of any page that must only be visible when logged in.
 * Redirects to login.php with return URL if not authenticated.
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../api/auth.php';

if (!declanconcepts_is_logged_in()) {
  $return = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : 'index.php';
  header('Location: login.php?return=' . rawurlencode($return));
  exit;
}
