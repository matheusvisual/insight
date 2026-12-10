<?php
/**
 * Web App Manifest dinâmico (PWA).
 */
require __DIR__ . '/app/bootstrap.php';

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$base = rtrim($scriptDir, '/');
if ($base === '') {
    $base = '';
}
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$origin = $scheme . '://' . $host . $base;

$manifest = [
    'id' => $base . '/',
    'name' => APP_NAME . ' — ' . APP_TAGLINE,
    'short_name' => APP_NAME,
    'description' => APP_TAGLINE . ' · v' . app_version(),
    'lang' => 'pt-BR',
    'dir' => 'ltr',
    'start_url' => $base . '/index.php',
    'scope' => $base . '/',
    'display' => 'standalone',
    'display_override' => ['window-controls-overlay', 'standalone'],
    'orientation' => 'any',
    'background_color' => '#0f172a',
    'theme_color' => '#6366f1',
    'categories' => ['business', 'finance', 'productivity'],
    'icons' => [
        [
            'src' => $base . '/assets/icons/icon-192.png',
            'sizes' => '192x192',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        [
            'src' => $base . '/assets/icons/icon-512.png',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'any',
        ],
        [
            'src' => $base . '/assets/icons/icon-512.png',
            'sizes' => '512x512',
            'type' => 'image/png',
            'purpose' => 'maskable',
        ],
    ],
    'shortcuts' => [
        [
            'name' => 'Relatórios',
            'url' => $base . '/reports.php',
            'icons' => [['src' => $base . '/assets/icons/icon-192.png', 'sizes' => '192x192']],
        ],
        [
            'name' => 'Ajustes Fiscais',
            'url' => $base . '/ajustes_fiscais.php',
            'icons' => [['src' => $base . '/assets/icons/icon-192.png', 'sizes' => '192x192']],
        ],
    ],
];

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
