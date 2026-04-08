<?php
/**
 * GET -> { concepts: [ { id, name, thumbnail } ] }
 * Lists subdirectories of assets/img/. Thumbnail (cover) is chosen by section priority:
 * Final designs > Drafts > Colors > References; falls back to first directory image or null.
 * Requires login.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';

declanconcepts_require_login();

header('Content-Type: application/json');

$imgBase = __DIR__ . '/../assets/img';
$allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$coverPriority = ['final', 'drafts', 'colors', 'references'];
$concepts = [];
$pdo = null;
$table = null;

function concepts_get_cover_for_page($pageId, $imgBase, $allowedExt, $coverPriority, $pdo, $table) {
  $fallbackThumb = null;
  $imgDir = $imgBase . DIRECTORY_SEPARATOR . $pageId;
  if (is_dir($imgDir)) {
    foreach (scandir($imgDir) as $name) {
      if ($name === '.' || $name === '..') continue;
      $path = $imgDir . DIRECTORY_SEPARATOR . $name;
      if (!is_file($path)) continue;
      $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
      if (in_array($ext, $allowedExt, true)) {
        $fallbackThumb = 'assets/img/' . $pageId . '/' . $name;
        break;
      }
    }
  }

  $positions = [];
  $customItems = [];
  $trash = [];
  if ($pdo && $table) {
    try {
      $stmt = $pdo->prepare("SELECT positions, custom_items, trash FROM {$table} WHERE page_id = ?");
      $stmt->execute([$pageId]);
      $row = $stmt->fetch(PDO::FETCH_ASSOC);
      if ($row) {
        $positions = isset($row['positions']) ? json_decode($row['positions'], true) : [];
        $customItems = isset($row['custom_items']) ? json_decode($row['custom_items'], true) : [];
        $trash = isset($row['trash']) ? json_decode($row['trash'], true) : [];
      }
    } catch (Throwable $e) {
      try {
        $stmt = $pdo->prepare("SELECT positions, custom_items FROM {$table} WHERE page_id = ?");
        $stmt->execute([$pageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
          $positions = isset($row['positions']) ? json_decode($row['positions'], true) : [];
          $customItems = isset($row['custom_items']) ? json_decode($row['custom_items'], true) : [];
        }
      } catch (Throwable $e2) {
        return $fallbackThumb;
      }
    }
  }
  if (!is_array($positions)) $positions = [];
  if (!is_array($customItems)) $customItems = [];
  if (!is_array($trash)) $trash = [];

  $inTrash = function ($id) use ($trash) {
    foreach ($trash as $t) {
      if (isset($t['id']) && $t['id'] === $id) return true;
      if (isset($t['data']['id']) && $t['data']['id'] === $id) return true;
    }
    return false;
  };

  $getSection = function ($id) use ($positions) {
    $p = isset($positions[$id]) && is_array($positions[$id]) ? $positions[$id] : null;
    return ($p && isset($p['section'])) ? $p['section'] : null;
  };

  $bySection = array_fill_keys($coverPriority, null);
  foreach ($coverPriority as $sec) {
    $bySection[$sec] = [];
  }

  $folderSectionMap = ['finals' => 'final', 'final' => 'final', 'drafts' => 'drafts', 'draft' => 'drafts', 'references' => 'references', 'influences' => 'references', 'colors' => 'colors'];
  $scanCoverDir = function ($dir, $baseUrl, $subPath, $autoSec) use (&$scanCoverDir, $allowedExt, $inTrash, $getSection, &$bySection, $pageId, $folderSectionMap) {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $name) {
      if ($name === '.' || $name === '..' || $name === '.gitkeep') continue;
      $full = $dir . DIRECTORY_SEPARATOR . $name;
      if (is_dir($full)) {
        $k = strtolower($name);
        if (preg_match('/^(psd|ai|source|originals?)\b/i', $name)) continue;
        $sec = isset($folderSectionMap[$k]) ? $folderSectionMap[$k] : $autoSec;
        $scanCoverDir($full, $baseUrl, $subPath . $name . '/', $sec);
        continue;
      }
      $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
      if (!in_array($ext, $allowedExt, true)) continue;
      $relPath = $subPath . $name;
      $id = 'dir-' . $relPath;
      if ($inTrash($id)) continue;
      $section = $getSection($id) ?: $autoSec;
      $url = 'assets/img/' . $pageId . '/' . $relPath;
      if ($section && isset($bySection[$section])) {
        $bySection[$section][] = $url;
      } else {
        $bySection['references'][] = $url;
      }
    }
  };
  $scanCoverDir($imgDir, 'assets/img/' . $pageId . '/', '', null);

  foreach ($customItems as $item) {
    $id = isset($item['id']) ? $item['id'] : null;
    if (!$id || $inTrash($id)) continue;
    $src = isset($item['src']) ? trim($item['src']) : '';
    if ($src === '' || (isset($item['type']) && $item['type'] !== 'image')) continue;
    $section = $getSection($id);
    if ($section && isset($bySection[$section])) {
      $bySection[$section][] = $src;
    } else {
      $bySection['references'][] = $src;
    }
  }

  foreach ($coverPriority as $sec) {
    if (!empty($bySection[$sec])) {
      return $bySection[$sec][0];
    }
  }

  return $fallbackThumb;
}

if (is_dir($imgBase)) {
  try {
    $pdo = declanconcepts_get_pdo();
    $table = declanconcepts_concept_data_table();
  } catch (Throwable $e) {
    $pdo = null;
    $table = null;
  }

  foreach (scandir($imgBase) as $dir) {
    if ($dir === '.' || $dir === '..') continue;
    $path = $imgBase . DIRECTORY_SEPARATOR . $dir;
    if (!is_dir($path)) continue;
    if (!preg_match('/^[a-z0-9_-]+$/i', $dir)) continue;
    $thumbnail = concepts_get_cover_for_page($dir, $imgBase, $allowedExt, $coverPriority, $pdo, $table);
    $name = ucwords(str_replace(['-', '_'], ' ', $dir));
    $concepts[] = ['id' => $dir, 'name' => $name, 'thumbnail' => $thumbnail];
  }
}

usort($concepts, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
echo json_encode(['concepts' => $concepts]);
