<?php
/**
 * Unified trash endpoint — aggregates trash from ALL concepts.
 *
 * GET             -> { ok, items: [ { ...trashEntry, pageId, pageName } ] }
 * POST { action: "restore",        pageId, itemId }  -> restores item to its concept
 * POST { action: "delete_forever",  pageId, itemId }  -> permanently removes from trash
 * POST { action: "empty_all" }                        -> empties all trash site-wide
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

declanconcepts_require_login();
header('Content-Type: application/json');

try {
  $pdo = declanconcepts_get_pdo();
  declanconcepts_ensure_tables($pdo);
  $table = declanconcepts_concept_data_table();
  $isMysql = declanconcepts_is_mysql();

  $TRASH_EXPIRE_DAYS = 15;
  $cutoff = date('Y-m-d H:i:s', time() - $TRASH_EXPIRE_DAYS * 86400);

  // ── GET: return all trash items across all concepts ──
  if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query("SELECT page_id, trash FROM {$table}")->fetchAll(PDO::FETCH_ASSOC);
    $allItems = [];
    $changed = []; // page_ids that need saving after auto-expire

    foreach ($rows as $row) {
      $pageId = $row['page_id'];
      $trash = json_decode($row['trash'] ?? '[]', true);
      if (!is_array($trash)) $trash = [];

      $pageName = ucwords(str_replace(['-', '_'], ' ', $pageId));
      $kept = [];
      foreach ($trash as $t) {
        // Auto-expire
        if (isset($t['trashedAt']) && $t['trashedAt'] < $cutoff) {
          if (!isset($changed[$pageId])) $changed[$pageId] = [];
          continue; // skip expired
        }
        $t['pageId'] = $pageId;
        $t['pageName'] = $pageName;
        $allItems[] = $t;
        $kept[] = $t;
      }
      // If items were expired, save back
      if (count($kept) < count($trash)) {
        // Clean pageId/pageName before saving back
        $cleanKept = array_map(function ($item) {
          unset($item['pageId'], $item['pageName']);
          return $item;
        }, $kept);
        $trashJson = json_encode(array_values($cleanKept));
        if ($isMysql) {
          $stmt = $pdo->prepare("UPDATE {$table} SET trash = ?, updated_at = NOW() WHERE page_id = ?");
        } else {
          $stmt = $pdo->prepare("UPDATE {$table} SET trash = ?, updated_at = datetime('now') WHERE page_id = ?");
        }
        $stmt->execute([$trashJson, $pageId]);
      }
    }

    // Sort newest first
    usort($allItems, function ($a, $b) {
      $aTime = isset($a['trashedAt']) ? $a['trashedAt'] : '';
      $bTime = isset($b['trashedAt']) ? $b['trashedAt'] : '';
      return strcmp($bTime, $aTime);
    });

    echo json_encode(['ok' => true, 'items' => $allItems]);
    exit;
  }

  // ── POST: restore, delete_forever, empty_all ──
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    declanconcepts_verify_csrf();
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input) || empty($input['action'])) {
      http_response_code(400);
      echo json_encode(['ok' => false, 'error' => 'Missing action']);
      exit;
    }

    $action = $input['action'];

    // ── empty_all: clear all trash across all concepts ──
    if ($action === 'empty_all') {
      if ($isMysql) {
        $pdo->exec("UPDATE {$table} SET trash = '[]', updated_at = NOW()");
      } else {
        $pdo->exec("UPDATE {$table} SET trash = '[]', updated_at = datetime('now')");
      }
      echo json_encode(['ok' => true]);
      exit;
    }

    // For restore and delete_forever, we need pageId and itemId
    $pageId = isset($input['pageId']) ? preg_replace('/[^a-z0-9_-]/i', '', trim($input['pageId'])) : '';
    $itemId = isset($input['itemId']) ? trim($input['itemId']) : '';

    if ($pageId === '' || $itemId === '') {
      http_response_code(400);
      echo json_encode(['ok' => false, 'error' => 'Missing pageId or itemId']);
      exit;
    }

    // Load the concept's data
    try {
      $stmt = $pdo->prepare("SELECT positions, custom_items, trash FROM {$table} WHERE page_id = ?");
      $stmt->execute([$pageId]);
      $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
      $stmt = $pdo->prepare("SELECT positions, custom_items FROM {$table} WHERE page_id = ?");
      $stmt->execute([$pageId]);
      $row = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$row) {
      http_response_code(404);
      echo json_encode(['ok' => false, 'error' => 'Concept not found']);
      exit;
    }

    $positions = json_decode($row['positions'] ?? '{}', true) ?: [];
    $customItems = json_decode($row['custom_items'] ?? '[]', true) ?: [];
    $trash = json_decode($row['trash'] ?? '[]', true) ?: [];

    // Find the trash entry
    $found = null;
    $foundIdx = -1;
    foreach ($trash as $i => $t) {
      if ((isset($t['id']) && $t['id'] === $itemId) ||
          (isset($t['data']['id']) && $t['data']['id'] === $itemId)) {
        $found = $t;
        $foundIdx = $i;
        break;
      }
    }

    if ($found === null) {
      http_response_code(404);
      echo json_encode(['ok' => false, 'error' => 'Item not found in trash']);
      exit;
    }

    // Remove from trash
    array_splice($trash, $foundIdx, 1);

    if ($action === 'restore') {
      // Restore: add back to customItems and positions
      $restoredPos = isset($found['position']) && is_array($found['position'])
        ? $found['position']
        : ['x' => 400, 'y' => 300, 'section' => 'unassigned'];
      if (!isset($restoredPos['section'])) $restoredPos['section'] = 'unassigned';

      $restoredId = $itemId;

      if ($found['type'] === 'directory-image') {
        // Directory images just need their position restored
        $positions[$restoredId] = $restoredPos;
      } else if (isset($found['data']) && is_array($found['data'])) {
        // Custom items: add back to customItems
        $data = $found['data'];
        if (!isset($data['id'])) $data['id'] = $restoredId;
        $customItems[] = $data;
        $positions[$data['id']] = $restoredPos;
      }
    }
    // For delete_forever, we just leave it removed from trash

    // Save back
    $trashJson = json_encode(array_values($trash));
    $positionsJson = json_encode($positions);
    $customItemsJson = json_encode($customItems);
    $updated = date('Y-m-d H:i:s');

    if ($isMysql) {
      $stmt = $pdo->prepare("UPDATE {$table} SET positions = ?, custom_items = ?, trash = ?, updated_at = ? WHERE page_id = ?");
    } else {
      $stmt = $pdo->prepare("UPDATE {$table} SET positions = ?, custom_items = ?, trash = ?, updated_at = ? WHERE page_id = ?");
    }
    $stmt->execute([$positionsJson, $customItemsJson, $trashJson, $updated, $pageId]);

    $pageName = ucwords(str_replace(['-', '_'], ' ', $pageId));
    echo json_encode(['ok' => true, 'pageId' => $pageId, 'pageName' => $pageName]);
    exit;
  }

  http_response_code(405);
  echo json_encode(['ok' => false, 'error' => 'Method not allowed']);

} catch (Throwable $e) {
  error_log('Declan Concepts trash error: ' . $e->getMessage());
  http_response_code(500);
  echo json_encode(['ok' => false, 'error' => 'Server error']);
}
