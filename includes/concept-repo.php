<?php
declare(strict_types=1);

function loadConceptData(PDO $pdo, string $pageId): array {
    $table = declanconcepts_concept_data_table();
    $positions = [];
    $customItems = [];
    $trash = [];

    try {
        $stmt = $pdo->prepare("SELECT positions, custom_items, trash FROM {$table} WHERE page_id = ?");
        $stmt->execute([$pageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (\Throwable $e) {
        $stmt = $pdo->prepare("SELECT positions, custom_items FROM {$table} WHERE page_id = ?");
        $stmt->execute([$pageId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if ($row) {
        $positions = json_decode($row['positions'] ?? '{}', true) ?: [];
        $customItems = json_decode($row['custom_items'] ?? '[]', true) ?: [];
        $trash = json_decode($row['trash'] ?? '[]', true) ?: [];
    }

    return ['positions' => $positions, 'customItems' => $customItems, 'trash' => $trash];
}

function saveConceptData(PDO $pdo, string $pageId, array $positions, array $customItems, array $trash): void {
    $table = declanconcepts_concept_data_table();
    $positionsJson = json_encode($positions);
    $customItemsJson = json_encode($customItems);
    $trashJson = json_encode($trash);
    $updated = date('Y-m-d H:i:s');

    try {
        if (declanconcepts_is_mysql()) {
            $stmt = $pdo->prepare("
                INSERT INTO {$table} (page_id, positions, custom_items, trash, updated_at)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE positions = VALUES(positions), custom_items = VALUES(custom_items), trash = VALUES(trash), updated_at = VALUES(updated_at)
            ");
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO {$table} (page_id, positions, custom_items, trash, updated_at)
                VALUES (?, ?, ?, ?, ?)
                ON CONFLICT(page_id) DO UPDATE SET positions = excluded.positions, custom_items = excluded.custom_items, trash = excluded.trash, updated_at = excluded.updated_at
            ");
        }
        $stmt->execute([$pageId, $positionsJson, $customItemsJson, $trashJson, $updated]);
    } catch (\Throwable $e) {
        error_log("saveConceptData error for {$pageId}: " . $e->getMessage());
        throw $e;
    }
}

function formatPageName(string $pageId): string {
    return ucwords(str_replace(['-', '_'], ' ', $pageId));
}

function scanConceptDir(string $dir, string $baseUrl, array $allowedExt, array $folderSectionMap, string $subPath = '', ?string $autoSection = null): array {
    $results = [];
    if (!is_dir($dir)) return $results;

    foreach (scandir($dir) as $name) {
        if ($name === '.' || $name === '..' || $name === '.gitkeep') continue;
        $fullPath = $dir . DIRECTORY_SEPARATOR . $name;

        if (is_dir($fullPath)) {
            $folderKey = strtolower($name);
            if (preg_match('/^(psd|ai|source|originals?)\b/i', $name)) continue;
            $sec = $folderSectionMap[$folderKey] ?? $autoSection;
            $results = array_merge($results, scanConceptDir($fullPath, $baseUrl, $allowedExt, $folderSectionMap, $subPath . $name . '/', $sec));
            continue;
        }

        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) continue;
        if (str_ends_with(strtolower($name), '.thumb.webp')) continue;
        if ($ext === 'webp') {
            $baseName = pathinfo($name, PATHINFO_FILENAME);
            foreach (['jpg', 'jpeg', 'png', 'gif'] as $origExt) {
                if (file_exists($dir . DIRECTORY_SEPARATOR . $baseName . '.' . $origExt)) continue 2;
            }
        }
        $relPath = $subPath . $name;
        $results[] = [
            'id' => 'dir-' . $relPath,
            'src' => $baseUrl . $relPath,
            'autoSection' => $autoSection,
        ];
    }
    return $results;
}
