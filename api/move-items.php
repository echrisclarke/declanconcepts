<?php
/**
 * POST JSON { targetPage: "tapestry", items: [ { type, data, position } ] }
 * Adds items to the target concept's customItems and positions.
 * Returns { ok: true, targetName: "Tapestry" }
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

declanconcepts_require_login();

header('Content-Type: application/json');

try {
  if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
  }

  declanconcepts_verify_csrf();

  $rawBody = file_get_contents('php://input');
  $input = json_decode($rawBody, true);

  if (!is_array($input) || empty($input['targetPage']) || !is_array($input['items'])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid request']);
    exit;
  }

  $targetPage = preg_replace('/[^a-z0-9_-]/i', '', trim($input['targetPage']));
  if ($targetPage === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid target page']);
    exit;
  }

  $allowedSections = ['references', 'colors', 'drafts', 'final', 'unassigned'];
  $targetSection = isset($input['targetSection']) ? trim($input['targetSection']) : 'unassigned';
  if (!in_array($targetSection, $allowedSections, true)) $targetSection = 'unassigned';

  $pdo = declanconcepts_get_pdo();
  declanconcepts_ensure_tables($pdo);
  $table = declanconcepts_concept_data_table();

  // Load existing data for target page
  $positions = [];
  $customItems = [];
  $trash = [];

  try {
    $stmt = $pdo->prepare("SELECT positions, custom_items, trash FROM {$table} WHERE page_id = ?");
    $stmt->execute([$targetPage]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
  } catch (Throwable $e) {
    $stmt = $pdo->prepare("SELECT positions, custom_items FROM {$table} WHERE page_id = ?");
    $stmt->execute([$targetPage]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
  }

  if ($row) {
    $positions = isset($row['positions']) ? json_decode($row['positions'], true) : [];
    $customItems = isset($row['custom_items']) ? json_decode($row['custom_items'], true) : [];
    $trash = isset($row['trash']) ? json_decode($row['trash'], true) : [];
  }
  if (!is_array($positions)) $positions = [];
  if (!is_array($customItems)) $customItems = [];
  if (!is_array($trash)) $trash = [];

  // Generate stagger offset so items don't all overlap
  $offsetY = 0;

  foreach ($input['items'] as $incoming) {
    if (!is_array($incoming) || !isset($incoming['data']) || !is_array($incoming['data'])) continue;

    $data = $incoming['data'];
    $type = isset($incoming['type']) ? $incoming['type'] : (isset($data['type']) ? $data['type'] : 'image');

    // Generate a unique ID for the new item in the target concept
    $newId = 'moved-' . bin2hex(random_bytes(6));
    $data['id'] = $newId;
    if (!isset($data['type'])) $data['type'] = $type;

    $customItems[] = $data;

    // Position: place in the target section with a slight stagger
    $pos = ['x' => 100 + rand(0, 200), 'y' => 100 + $offsetY, 'section' => $targetSection];
    $positions[$newId] = $pos;
    $offsetY += 60;
  }

  // Save updated target data
  $positionsJson = json_encode($positions);
  $customItemsJson = json_encode($customItems);
  $trashJson = json_encode($trash);
  $updated = date('Y-m-d H:i:s');

  if (declanconcepts_is_mysql()) {
    $stmt = $pdo->prepare("
      INSERT INTO {$table} (page_id, positions, custom_items, trash, updated_at)
      VALUES (?, ?, ?, ?, ?)
      ON DUPLICATE KEY UPDATE positions = VALUES(positions), custom_items = VALUES(custom_items), trash = VALUES(trash), updated_at = VALUES(updated_at)
    ");
    $stmt->execute([$targetPage, $positionsJson, $customItemsJson, $trashJson, $updated]);
  } else {
    $stmt = $pdo->prepare("
      INSERT INTO {$table} (page_id, positions, custom_items, trash, updated_at)
      VALUES (?, ?, ?, ?, ?)
      ON CONFLICT(page_id) DO UPDATE SET positions = excluded.positions, custom_items = excluded.custom_items, trash = excluded.trash, updated_at = excluded.updated_at
    ");
    $stmt->execute([$targetPage, $positionsJson, $customItemsJson, $trashJson, $updated]);
  }

  $targetName = ucwords(str_replace(['-', '_'], ' ', $targetPage));
  $sectionLabels = ['references' => 'References', 'colors' => 'Colors', 'drafts' => 'Drafts', 'final' => 'Final designs', 'unassigned' => 'Hub'];
  $sectionLabel = isset($sectionLabels[$targetSection]) ? $sectionLabels[$targetSection] : $targetSection;
  echo json_encode(['ok' => true, 'targetName' => $targetName, 'sectionLabel' => $sectionLabel]);

} catch (Throwable $e) {
  error_log('Declan Concepts move-items error: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'Server error']);
}
