<?php
declare(strict_types=1);

function asset_url(string $path): string {
    $fullPath = dirname(__DIR__) . '/' . $path;
    if (!file_exists($fullPath)) return $path;
    $hash = substr(md5_file($fullPath), 0, 8);
    return $path . '?v=' . $hash;
}
