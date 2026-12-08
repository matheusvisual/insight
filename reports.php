<?php
require __DIR__ . '/app/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    require_csrf();
    if (($_POST['action'] ?? '') === 'delete') {
        if (!report_delete_password_ok($_POST['admin_password'] ?? null)) {
            flash('error', 'Senha de administrador inválida. O relatório não foi excluído.');
            redirect('reports.php');
        }
        $id = (int) ($_POST['id'] ?? 0);
        db()->prepare('DELETE FROM report_tabs WHERE report_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM report_connections WHERE report_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM reports WHERE id = ?')->execute([$id]);
        flash('success', 'Relatório excluído.');
    }
    redirect('reports.php');
}

$reports = db()->query("SELECT r.*, u.name AS author,
                            (SELECT GROUP_CONCAT(c.name, ' · ') FROM report_connections rc JOIN connections c ON c.id = rc.connection_id
                             WHERE rc.report_id = r.id) AS connection_name,
                            (SELECT COUNT(*) FROM report_tabs t WHERE t.report_id = r.id) AS tabs_count
                        FROM reports r
                        LEFT JOIN users u ON u.id = r.created_by
                        WHERE NOT (
                            -- Esconde só atalhos de suíte (ex.: \"Ordens de Serviço – Serviços\"),
                            -- não relatórios independentes da mesma categoria.
                            NOT EXISTS (SELECT 1 FROM report_tabs t WHERE t.report_id = r.id)
                            AND EXISTS (
                                SELECT 1 FROM reports p
                                WHERE p.category = r.category AND p.id <> r.id
                                  AND EXISTS (SELECT 1 FROM report_tabs t WHERE t.report_id = p.id)
                                  AND (
                                    LOWER(r.title) LIKE LOWER(p.title) || ' – %'
                                    OR LOWER(r.title) LIKE LOWER(p.title) || ' - %'
                                    OR LOWER(r.title) LIKE LOWER(p.title) || ' · %'
                                  )
                            )
                        )
                        ORDER BY r.category COLLATE NOCASE, r.title COLLATE NOCASE")->fetchAll();

$grouped = [];
foreach ($reports as $r) {
    $cat = trim((string) ($r['category'] ?? '')) ?: 'Outros';
    $grouped[$cat][] = $r;
}
$categoryOrder = ['Financeiro', 'Vendas', 'Comercial', 'Compras', 'Fiscal', 'Logística', 'Ordens de Serviço'];
uksort($grouped, static function (string $a, string $b) use ($categoryOrder): int {
    $ia = array_search($a, $categoryOrder, true);
    $ib = array_search($b, $categoryOrder, true);
    $ia = $ia === false ? 1000 + strcasecmp($a, $b) : $ia;
    $ib = $ib === false ? 1000 + strcasecmp($a, $b) : $ib;
    return $ia <=> $ib;
});
$categories = array_keys($grouped);

$pageTitle = 'Relatórios';
$pageSubtitle = 'Consultas e indicadores disponíveis';
$active = 'reports';
require __DIR__ . '/app/partials/header.php';
?>

<div class="page-actions">
    <div class="search-box">
        <i class="bi bi-search"></i>
        <input type="search" placeholder="Buscar relatório..." data-filter=".report-card">
    </div>
    <?php if ($categories): ?>
        <div class="chips" data-chip-filter=".report-card">
            <button type="button" class="chip active" data-chip="">Todos</button>
            <?php foreach ($categories as $cat):
                $theme = category_theme($cat); ?>
                <button type="button" class="chip chip-cat" data-chip="<?= e(mb_strtolower($cat)) ?>"
                        style="--cat-color: <?= e($theme['color']) ?>; --cat-bg: <?= e($theme['bg']) ?>">
                    <?= e($cat) ?>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (is_admin()): ?>
        <a href="report_edit.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Novo relatório</a>
    <?php endif; ?>
</div>

<?php if (!$reports): ?>
    <div class="empty-state card">
        <div class="empty-icon"><i class="bi bi-file-earmark-bar-graph"></i></div>
        <h3>Nenhum relatório criado</h3>
        <?php if (is_admin()): ?>
            <p class="muted">Crie um relatório escrevendo uma consulta SQL sobre uma das suas conexões.</p>
            <a href="report_edit.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Criar relatório</a>
        <?php else: ?>
            <p class="muted">Peça a um administrador para cadastrar relatórios.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="report-sections">
        <?php foreach ($grouped as $cat => $items):
            $theme = category_theme($cat); ?>
            <section class="report-section"
                     data-report-section
                     data-chip-value="<?= e(mb_strtolower($cat)) ?>"
                     style="--cat-color: <?= e($theme['color']) ?>; --cat-bg: <?= e($theme['bg']) ?>">
                <header class="report-section-head">
                    <h2>
                        <span class="report-section-dot"></span>
                        <?= e($cat) ?>
                    </h2>
                    <span class="badge badge-cat"><?= count($items) ?> relatório<?= count($items) === 1 ? '' : 's' ?></span>
                </header>
                <div class="grid grid-cards">
                    <?php foreach ($items as $r):
                        $params = array_merge(sql_params(sql_expand_all_options($r['sql_query'])), array_keys(sql_choices($r['sql_query'])));
                        $hasPeriod = parse_date_fields($r['date_fields']) !== [];
                        $cardTheme = $r['category'] ? category_theme((string) $r['category']) : $theme; ?>
                        <article class="card report-card"
                                 data-search="<?= e(mb_strtolower($r['title'] . ' ' . $r['description'] . ' ' . $r['category'] . ' ' . $r['connection_name'])) ?>"
                                 data-chip-value="<?= e(mb_strtolower($cat)) ?>"
                                 data-cat="<?= e($cardTheme['slug']) ?>"
                                 style="--cat-color: <?= e($cardTheme['color']) ?>; --cat-bg: <?= e($cardTheme['bg']) ?>">
                            <div class="report-head">
                                <div class="report-icon"><i class="bi bi-bar-chart-fill"></i></div>
                                <?php if ($r['category']): ?><span class="badge badge-cat"><?= e($r['category']) ?></span><?php endif; ?>
                            </div>
                            <h3><?= e($r['title']) ?></h3>
                            <p class="muted report-desc"><?= e($r['description'] ?: 'Sem descrição.') ?></p>
                            <div class="report-meta">
                                <span><i class="bi bi-database"></i> <?= e($r['connection_name']) ?></span>
                                <?php if (!empty($r['tabs_count'])): ?><span><i class="bi bi-layout-three-columns"></i> <?= (int) $r['tabs_count'] ?> abas</span><?php endif; ?>
                                <?php if ($hasPeriod): ?><span><i class="bi bi-calendar-range"></i> Período</span><?php endif; ?>
                                <?php if ($params): ?><span><i class="bi bi-funnel"></i> <?= count($params) ?> filtro(s)</span><?php endif; ?>
                            </div>
                            <div class="card-actions">
                                <a href="report_view.php?id=<?= (int) $r['id'] ?>" class="btn btn-primary btn-sm"><i class="bi bi-play-fill"></i> Executar</a>
                                <?php if (is_admin()): ?>
                                    <a href="report_edit.php?id=<?= (int) $r['id'] ?>" class="btn btn-ghost btn-sm"><i class="bi bi-pencil"></i> Editar</a>
                                    <button class="btn btn-ghost btn-sm btn-danger-text" type="button"
                                            data-delete-report="<?= (int) $r['id'] ?>"
                                            data-delete-title="<?= e($r['title']) ?>"
                                            title="Excluir relatório">
                                        <i class="bi bi-trash3"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (is_admin()): ?>
<div class="modal" id="delete-report-modal" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <form class="modal-dialog modal-sm" method="post" autocomplete="off">
        <div class="modal-header">
            <div>
                <h2>Excluir relatório</h2>
                <p class="muted">Esta ação não pode ser desfeita.</p>
            </div>
            <button type="button" class="icon-btn" data-modal-close><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="" data-delete-id>
            <p class="delete-report-name">Você está excluindo: <strong data-delete-label></strong></p>
            <label class="field">
                <span>Senha do administrador</span>
                <div class="input-icon">
                    <i class="bi bi-shield-lock"></i>
                    <input type="password" name="admin_password" required placeholder="Digite a senha de exclusão" autocomplete="off">
                </div>
            </label>
        </div>
        <div class="modal-footer">
            <div class="spacer"></div>
            <button type="button" class="btn btn-ghost" data-modal-close>Cancelar</button>
            <button type="submit" class="btn btn-danger"><i class="bi bi-trash3"></i> Excluir</button>
        </div>
    </form>
</div>
<?php
$inlineScript = <<<'JS'
(() => {
    const modal = document.getElementById('delete-report-modal');
    if (!modal) return;
    const form = modal.querySelector('form');
    const open = (id, title) => {
        form.querySelector('[data-delete-id]').value = id;
        form.querySelector('[data-delete-label]').textContent = title;
        form.admin_password.value = '';
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        setTimeout(() => form.admin_password.focus(), 120);
    };
    document.querySelectorAll('[data-delete-report]').forEach((btn) => {
        btn.addEventListener('click', () => open(btn.dataset.deleteReport, btn.dataset.deleteTitle || ''));
    });
})();
JS;
endif;
require __DIR__ . '/app/partials/footer.php';

