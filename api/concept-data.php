<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../includes/concept-repo.php';

declanconcepts_require_login();
header('Content-Type: application/json');

$rawBody = file_get_contents('php://input');
$page = isset($_GET['page']) ? trim($_GET['page']) : '';
if ($page === '') {
    $input = json_decode($rawBody, true);
    $page = isset($input['page']) ? trim($input['page']) : '';
}
$page = preg_replace('/[^a-z0-9_-]/i', '', $page) ?: 'index';

$pdo = declanconcepts_get_pdo();
declanconcepts_ensure_tables($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $data = loadConceptData($pdo, $page);

    $folderSectionMap = [
        'finals' => 'final', 'final' => 'final',
        'drafts' => 'drafts', 'draft' => 'drafts',
        'references' => 'references', 'reference' => 'references', 'influences' => 'references',
        'colors' => 'colors', 'colour' => 'colors', 'colours' => 'colors',
    ];

    $directoryImages = [];
    $imgDir = __DIR__ . '/../assets/img/' . $page;
    if (is_dir($imgDir)) {
        $baseUrl = 'assets/img/' . $page . '/';
        $directoryImages = scanConceptDir($imgDir, $baseUrl, ['jpg', 'jpeg', 'png', 'gif', 'webp'], $folderSectionMap);
    }

    echo json_encode([
        'positions' => $data['positions'],
        'customItems' => $data['customItems'],
        'trash' => $data['trash'],
        'directoryImages' => $directoryImages
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    declanconcepts_verify_csrf();
    $input = json_decode($rawBody, true);
    if (!is_array($input)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        exit;
    }

    try {
        saveConceptData(
            $pdo,
            $page,
            is_array($input['positions'] ?? null) ? $input['positions'] : [],
            is_array($input['customItems'] ?? null) ? $input['customItems'] : [],
            is_array($input['trash'] ?? null) ? $input['trash'] : []
        );
        echo json_encode(['ok' => true]);
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Save failed']);
    }
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
