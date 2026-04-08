<?php
/**
 * One-time restore: reset Seersucker concept data to default layout.
 * Restores all built-in items (img1–img7, note1–note6) so items that
 * disappeared during drag/drop testing show again. Requires login.
 * Visit in browser: .../declanconcepts/api/restore-seersucker.php
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

declanconcepts_require_login();

header('Content-Type: application/json');

$page = 'seersucker';

$defaultPositions = [
  'img1' => ['x' => 30, 'y' => 20, 'section' => 'colors'],
  'img2' => ['x' => 30, 'y' => 20, 'section' => 'drafts'],
  'img3' => ['x' => 310, 'y' => 20, 'section' => 'drafts'],
  'img4' => ['x' => 590, 'y' => 20, 'section' => 'drafts'],
  'img5' => ['x' => 30, 'y' => 240, 'section' => 'unassigned'],
  'img6' => ['x' => 250, 'y' => 240, 'section' => 'unassigned'],
  'img7' => ['x' => 30, 'y' => 20, 'section' => 'references'],
  'note1' => ['x' => 320, 'y' => 20, 'section' => 'references'],
  'note2' => ['x' => 580, 'y' => 20, 'section' => 'references'],
  'note3' => ['x' => 320, 'y' => 220, 'section' => 'references'],
  'note4' => ['x' => 470, 'y' => 240, 'section' => 'unassigned'],
  'note5' => ['x' => 30, 'y' => 400, 'section' => 'drafts'],
  'note6' => ['x' => 580, 'y' => 220, 'section' => 'references'],
];

$positionsJson = json_encode($defaultPositions);
$customItemsJson = '[]';
$trashJson = '[]';
$updated = date('Y-m-d H:i:s');

$pdo = declanconcepts_get_pdo();
$table = declanconcepts_concept_data_table();

try {
  if (declanconcepts_is_mysql()) {
    $stmt = $pdo->prepare("
      INSERT INTO {$table} (page_id, positions, custom_items, trash, updated_at)
      VALUES (?, ?, ?, ?, ?)
      ON DUPLICATE KEY UPDATE positions = VALUES(positions), custom_items = VALUES(custom_items), trash = VALUES(trash), updated_at = VALUES(updated_at)
    ");
    $stmt->execute([$page, $positionsJson, $customItemsJson, $trashJson, $updated]);
  } else {
    $stmt = $pdo->prepare("
      INSERT INTO {$table} (page_id, positions, custom_items, trash, updated_at)
      VALUES (?, ?, ?, ?, ?)
      ON CONFLICT(page_id) DO UPDATE SET positions = excluded.positions, custom_items = excluded.custom_items, trash = excluded.trash, updated_at = excluded.updated_at
    ");
    $stmt->execute([$page, $positionsJson, $customItemsJson, $trashJson, $updated]);
  }
} catch (Throwable $e) {
  if (declanconcepts_is_mysql()) {
    $stmt = $pdo->prepare("
      INSERT INTO {$table} (page_id, positions, custom_items, updated_at)
      VALUES (?, ?, ?, ?)
      ON DUPLICATE KEY UPDATE positions = VALUES(positions), custom_items = VALUES(custom_items), updated_at = VALUES(updated_at)
    ");
    $stmt->execute([$page, $positionsJson, $customItemsJson, $updated]);
  } else {
    $stmt = $pdo->prepare("
      INSERT INTO {$table} (page_id, positions, custom_items, updated_at)
      VALUES (?, ?, ?, ?)
      ON CONFLICT(page_id) DO UPDATE SET positions = excluded.positions, custom_items = excluded.custom_items, updated_at = excluded.updated_at
    ");
    $stmt->execute([$page, $positionsJson, $customItemsJson, $updated]);
  }
}

echo json_encode(['ok' => true, 'message' => 'Seersucker restored to default layout. Reload the hub and section pages.']);
