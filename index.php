<?php
require __DIR__ . '/app/bootstrap.php';
$user = require_login();

$stats = [
    'connections' => (int) db()->query('SELECT COUNT(*) FROM connections')->fetchColumn(),
    'reports' => (int) db()->query('SELECT COUNT(*) FROM reports')->fetchColumn(),
    'users' => (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'categories' => (int) db()->query("SELECT COUNT(DISTINCT category) FROM reports WHERE category <> ''")->fetchColumn(),
];

$recentReports = db()->query('SELECT r.id, r.title, r.category, r.updated_at, c.name AS connection_name
                              FROM reports r JOIN connections c ON c.id = r.connection_id
                              ORDER BY r.updated_at DESC LIMIT 6')->fetchAll();

$connections = db()->query('SELECT id, name, host, port, database_name FROM connections ORDER BY name COLLATE NOCASE LIMIT 8')->fetchAll();

$hour = (int) date('G');
$greeting = $hour < 12 ? 'Bom dia' : ($hour < 18 ? 'Boa tarde' : 'Boa noite');
$firstName = explode(' ', $user['name'])[0];

$pageTitle = 'Dashboard';
$pageSubtitle = 'Visão geral do seu ambiente de indicadores';
$active = 'dashboard';
require __DIR__ . '/app/partials/header.php';
?>

<section class="hero card">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-calendar3"></i> <?= e(date('d/m/Y')) ?></span>
        <h2><?= e($greeting) ?>, <?= e($firstName) ?>!</h2>
        <p>Acompanhe seus indicadores e gere relatórios a partir das suas bases de dados.</p>
        <div class="hero-actions">
            <a href="reports.php" class="btn btn-white"><i class="bi bi-file-earmark-bar-graph"></i> Ver relatórios</a>
            <?php if (is_admin()): ?>
                <a href="connections.php" class="btn btn-glass"><i class="bi bi-database-gear"></i> Configurar bancos</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="bars"><span></span><span></span><span></span><span></span><span></span><span></span></div>
    </div>
</section>

<section class="grid grid-stats">
    <div class="card stat stat-indigo">
        <div class="stat-icon"><i class="bi bi-database-fill"></i></div>
        <div><span class="stat-label">Conexões</span><strong class="stat-value" data-count="<?= $stats['connections'] ?>">0</strong></div>
    </div>
    <div class="card stat stat-cyan">
        <div class="stat-icon"><i class="bi bi-file-earmark-bar-graph-fill"></i></div>
        <div><span class="stat-label">Relatórios</span><strong class="stat-value" data-count="<?= $stats['reports'] ?>">0</strong></div>
    </div>
    <div class="card stat stat-pink">
        <div class="stat-icon"><i class="bi bi-tags-fill"></i></div>
        <div><span class="stat-label">Categorias</span><strong class="stat-value" data-count="<?= $stats['categories'] ?>">0</strong></div>
    </div>
    <div class="card stat stat-amber">
        <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
        <div><span class="stat-label">Usuários</span><strong class="stat-value" data-count="<?= $stats['users'] ?>">0</strong></div>
    </div>
</section>

<section class="grid grid-2">
    <div class="card">
        <div class="card-header">
            <h3><i class="bi bi-clock-history"></i> Relatórios recentes</h3>
            <a href="reports.php" class="link">Ver todos <i class="bi bi-chevron-right"></i></a>
        </div>
        <?php if (!$recentReports): ?>
            <div class="empty-inline">
                <i class="bi bi-file-earmark-plus"></i>
                <p>Nenhum relatório ainda.<?php if (is_admin()): ?> <a href="report_edit.php" class="link">Criar o primeiro</a><?php endif; ?></p>
            </div>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($recentReports as $r): ?>
                    <li>
                        <a href="report_view.php?id=<?= (int) $r['id'] ?>" class="list-item">
                            <div class="list-icon"><i class="bi bi-file-earmark-bar-graph"></i></div>
                            <div class="list-body">
                                <strong><?= e($r['title']) ?></strong>
                                <span><?= e($r['connection_name']) ?><?= $r['category'] ? ' · ' . e($r['category']) : '' ?></span>
                            </div>
                            <span class="list-meta"><?= e(format_datetime($r['updated_at'])) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="bi bi-activity"></i> Status das conexões</h3>
            <?php if (is_admin()): ?><a href="connections.php" class="link">Gerenciar <i class="bi bi-chevron-right"></i></a><?php endif; ?>
        </div>
        <?php if (!$connections): ?>
            <div class="empty-inline">
                <i class="bi bi-database-add"></i>
                <p>Nenhuma conexão configurada.<?php if (is_admin()): ?> <a href="connections.php" class="link">Configurar agora</a><?php endif; ?></p>
            </div>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($connections as $c): ?>
                    <li class="list-item">
                        <div class="list-icon list-icon-db"><i class="bi bi-database"></i></div>
                        <div class="list-body">
                            <strong><?= e($c['name']) ?></strong>
                            <span><?= e($c['host']) ?>:<?= (int) $c['port'] ?><?= $c['database_name'] ? ' / ' . e($c['database_name']) : '' ?></span>
                        </div>
                        <?php if (is_admin()): ?>
                            <span class="status-pill" data-status-for="<?= (int) $c['id'] ?>" data-autotest="<?= (int) $c['id'] ?>"><span class="dot"></span> Verificando…</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>

<?php
$inlineScript = 'Insight.initDashboard();';
require __DIR__ . '/app/partials/footer.php';
