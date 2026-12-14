<?php
/** @var string $pageTitle */
/** @var string $active */
$user = current_user();
$pageSubtitle = $pageSubtitle ?? '';

$nav = [
    'Principal' => [
        ['key' => 'dashboard', 'href' => 'index.php', 'icon' => 'bi-grid-1x2-fill', 'label' => 'Dashboard'],
        ['key' => 'reports', 'href' => 'reports.php', 'icon' => 'bi-file-earmark-bar-graph-fill', 'label' => 'Relatórios'],
        ['key' => 'consulta_produto', 'href' => 'consulta_produto.php', 'icon' => 'bi-box-seam', 'label' => 'Consulta produto'],
        ['key' => 'consultor', 'href' => 'consultor.php', 'icon' => 'bi-robot', 'label' => 'Consultor IA'],
        ['key' => 'install', 'href' => 'instalar.php', 'icon' => 'bi-box-arrow-in-down', 'label' => 'Instalar app'],
    ],
    'Ajustes Fiscais' => [
        ['key' => 'ajustes_fiscais', 'href' => 'ajustes_fiscais.php', 'icon' => 'bi-receipt-cutoff', 'label' => 'Visão geral'],
        ['key' => 'consulta_rapida', 'href' => 'consulta_rapida.php', 'icon' => 'bi-search', 'label' => 'Consulta rápida'],
        ['key' => 'mix_fiscal', 'href' => 'mix_fiscal.php', 'icon' => 'bi-boxes', 'label' => 'Mix Fiscal'],
    ],
];
if (is_admin()) {
    $nav['Configurações'] = [
        ['key' => 'connections', 'href' => 'connections.php', 'icon' => 'bi-database-fill-gear', 'label' => 'Conexões de banco'],
        ['key' => 'companies', 'href' => 'companies.php', 'icon' => 'bi-buildings-fill', 'label' => 'Empresas'],
        ['key' => 'users', 'href' => 'users.php', 'icon' => 'bi-people-fill', 'label' => 'Usuários'],
        ['key' => 'update', 'href' => 'update.php', 'icon' => 'bi-cloud-download', 'label' => 'Atualizar'],
    ];
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#6366f1">
    <meta name="application-name" content="<?= e(APP_NAME) ?>">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="<?= e(APP_NAME) ?>">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <script>document.documentElement.dataset.theme = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');</script>
    <link rel="manifest" href="manifest.php">
    <link rel="icon" type="image/png" sizes="32x32" href="assets/icons/icon-32.png">
    <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/app.css?v=59">
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <div class="brand-logo"><i class="bi bi-bar-chart-line-fill"></i></div>
            <div class="brand-text">
                <strong><?= e(APP_NAME) ?></strong>
                <span><?= e(APP_TAGLINE) ?> · v<?= e(app_version()) ?></span>
            </div>
        </div>

        <nav class="nav">
            <?php foreach ($nav as $section => $items): ?>
                <div class="nav-section"><?= e($section) ?></div>
                <?php foreach ($items as $item): ?>
                    <a href="<?= e($item['href']) ?>" class="nav-link<?= $active === $item['key'] ? ' active' : '' ?>">
                        <i class="bi <?= e($item['icon']) ?>"></i>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-user">
            <div class="avatar"><?= e(initials($user['name'])) ?></div>
            <div class="sidebar-user-info">
                <strong><?= e($user['name']) ?></strong>
                <span><?= e($user['email']) ?></span>
            </div>
            <a href="logout.php" class="icon-btn" title="Sair"><i class="bi bi-box-arrow-right"></i></a>
        </div>
    </aside>
    <div class="sidebar-backdrop" data-sidebar-close></div>

    <main class="main">
        <header class="topbar">
            <button class="icon-btn menu-toggle" type="button" data-sidebar-toggle aria-label="Abrir menu">
                <i class="bi bi-list"></i>
            </button>
            <div class="topbar-title">
                <h1><?= e($pageTitle) ?></h1>
                <?php if ($pageSubtitle): ?><p><?= e($pageSubtitle) ?></p><?php endif; ?>
            </div>
            <div class="topbar-actions">
                <button class="btn btn-soft btn-sm" type="button" data-pwa-install hidden title="Instalar aplicativo">
                    <i class="bi bi-download"></i> Instalar
                </button>
                <a class="icon-btn" href="instalar.php" title="Instalar no Windows">
                    <i class="bi bi-box-arrow-in-down"></i>
                </a>
                <button class="icon-btn" type="button" data-theme-toggle title="Alternar tema">
                    <i class="bi bi-moon-stars-fill theme-icon-dark"></i>
                    <i class="bi bi-sun-fill theme-icon-light"></i>
                </button>
            </div>
        </header>

        <div class="content">
            <?php foreach (take_flashes() as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?>" data-autohide>
                    <i class="bi <?= $f['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill' ?>"></i>
                    <span><?= e($f['message']) ?></span>
                    <button type="button" class="alert-close" data-dismiss-alert>&times;</button>
                </div>
            <?php endforeach; ?>
