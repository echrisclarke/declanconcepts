<?php
/**
 * Development reset: clear stored concept data so the app re-initializes from
 * defaults and directory scans. Requires login.
 *
 * GET ?page=seersucker  -> reset only that concept
 * GET (no page)        -> reset all concepts
 *
 * Visit in browser while logged in, e.g.:
 *   .../api/reset-concept-data.php
 *   .../api/reset-concept-data.php?page=seersucker
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

declanconcepts_require_login();

header('Content-Type: application/json');

$page = isset($_GET['page']) ? trim($_GET['page']) : '';
$page = preg_replace('/[^a-z0-9_-]/i', '', $page);

$pdo = declanconcepts_get_pdo();
$table = declanconcepts_concept_data_table();

try {
  if ($page !== '') {
    $stmt = $pdo->prepare("DELETE FROM {$table} WHERE page_id = ?");
    $stmt->execute([$page]);
    $deleted = $stmt->rowCount();
    echo json_encode([
      'ok' => true,
      'message' => 'Concept data reset for "' . $page . '". Reload the concept and index to see defaults and fresh directory scan.',
      'deleted' => $deleted
    ]);
  } else {
    $stmt = $pdo->prepare("DELETE FROM {$table}");
    $stmt->execute();
    $deleted = $stmt->rowCount();
    echo json_encode([
      'ok' => true,
      'message' => 'All concept data reset. Reload index and concept pages to see defaults and fresh directory scan.',
      'deleted' => $deleted
    ]);
  }
} catch (Throwable $e) {
  error_log('Declan Concepts reset error: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'Server error']);
}
