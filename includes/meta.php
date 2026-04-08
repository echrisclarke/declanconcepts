<?php
declare(strict_types=1);

function declanconcepts_meta_tags(string $title = 'Declan Concepts', string $description = 'Design collaboration artboard for creative projects', string $image = ''): string {
    $url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/');
    $themeColor = '#7ba3c9';

    $html = '';
    $html .= '<meta name="description" content="' . htmlspecialchars($description) . '">' . "\n";
    $html .= '<meta name="theme-color" content="' . $themeColor . '" media="(prefers-color-scheme: light)">' . "\n";
    $html .= '<meta name="theme-color" content="#121218" media="(prefers-color-scheme: dark)">' . "\n";
    $html .= '<link rel="canonical" href="' . htmlspecialchars($url) . '">' . "\n";
    $html .= '<meta name="robots" content="noindex, nofollow">' . "\n";

    // Open Graph
    $html .= '<meta property="og:title" content="' . htmlspecialchars($title) . '">' . "\n";
    $html .= '<meta property="og:description" content="' . htmlspecialchars($description) . '">' . "\n";
    $html .= '<meta property="og:url" content="' . htmlspecialchars($url) . '">' . "\n";
    $html .= '<meta property="og:type" content="website">' . "\n";
    if ($image) {
        $html .= '<meta property="og:image" content="' . htmlspecialchars($image) . '">' . "\n";
    }

    // Twitter Card
    $html .= '<meta name="twitter:card" content="summary">' . "\n";
    $html .= '<meta name="twitter:title" content="' . htmlspecialchars($title) . '">' . "\n";
    $html .= '<meta name="twitter:description" content="' . htmlspecialchars($description) . '">' . "\n";

    return $html;
}
