<?php
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/consultor.php';
require_login();

consultor_ensure_schema();
$consultorCfg = consultor_config();
$consultorReady = !empty($consultorCfg['enabled']) && !empty($consultorCfg['has_api_key']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare('SELECT * FROM reports WHERE id = ?');
$stmt->execute([$id]);
$report = $stmt->fetch();
if (!$report) {
    flash('error', 'Relatório não encontrado.');
    redirect('reports.php');
}

$parent = report_suite_parent($report);
$tabs = report_tabs((int) $parent['id']);
$activeTabSlug = (string) ($_GET['tab'] ?? '');
if ($tabs) {
    if ($id !== (int) $parent['id']) {
        // Atalhos (ex.: relatório de serviços) abrem a aba correspondente no relatório pai
        $guess = null;
        foreach ($tabs as $t) {
            if (str_contains(mb_strtolower($report['title']), mb_strtolower($t['title']))) {
                $guess = $t['slug'];
                break;
            }
        }
        $q = $_GET;
        $q['id'] = (int) $parent['id'];
        $q['tab'] = $activeTabSlug ?: ($guess ?: $tabs[0]['slug']);
        redirect('report_view.php?' . http_build_query($q));
    }
    $validSlugs = array_column($tabs, 'slug');
    if ($activeTabSlug === '' || !in_array($activeTabSlug, $validSlugs, true)) {
        $activeTabSlug = $tabs[0]['slug'];
    }
}
$activeTab = $activeTabSlug ? report_tab((int) $parent['id'], $activeTabSlug) : null;
$report = $parent;
$id = (int) $parent['id'];

$result = null;
$error = null;
try {
    $request = report_request($report, $_GET + ['tab' => $activeTabSlug], $activeTab['sql_query'] ?? null);
} catch (Throwable $e) {
    flash('error', $e->getMessage());
    redirect(is_admin() ? 'report_edit.php?id=' . $id : 'reports.php');
}
$choices = sql_choices($request['sql']);
$periodParams = $request['date_fields'] ? ['data_inicio', 'data_fim'] : [];
$otherParams = array_diff_key($request['params'], array_flip($periodParams));
$connectionNames = db()->query('SELECT id, name FROM connections')->fetchAll(PDO::FETCH_KEY_PAIR);
$companies = companies_for_connections($request['all_connections']);
$facetOptions = ($request['uses_status_os'] || $request['uses_categorias'])
    ? os_filter_options($request['connections'] ?: $request['all_connections'])
    : ['status_os' => [], 'categorias' => []];
$produtoFacets = $request['uses_produto_facets']
    ? produto_filter_options($request['connections'] ?: $request['all_connections'])
    : ['secoes' => [], 'grupos' => [], 'subgrupos' => [], 'marcas' => []];
$fornecedorFacets = $request['uses_fornecedores']
    ? fornecedor_filter_options($request['connections'] ?: $request['all_connections'])
    : [];

try {
    $result = run_report($request['sql'], $request, REPORT_VIEW_LIMIT);
    if (!$companies) {
        $companies = companies_for_connections($request['all_connections']);
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$exportQuery = report_query_string($id, $request, $activeTabSlug ?: null);
$failed = array_filter($result['sources'] ?? [], static fn ($s) => $s['error']);

$pageTitle = $report['title'] . ($activeTab ? ' · ' . $activeTab['title'] : '');
$pageSubtitle = $report['description'] ?: 'Relatório';
$active = 'reports';
require __DIR__ . '/app/partials/header.php';
?>

<div class="view-top">
    <a href="reports.php" class="back-link"><i class="bi bi-arrow-left"></i> Relatórios</a>
    <div class="view-tags">
        <?php if ($report['category']):
            $catTheme = category_theme((string) $report['category']); ?>
            <span class="badge badge-cat"
                  style="--cat-color: <?= e($catTheme['color']) ?>; --cat-bg: <?= e($catTheme['bg']) ?>">
                <?= e($report['category']) ?>
            </span>
        <?php endif; ?>
        <button type="button" class="btn btn-soft btn-sm" data-open-report-consultor
                title="<?= $consultorReady ? 'Perguntar à IA sobre este relatório' : 'Configure o Consultor IA (chave Anthropic)' ?>"
                <?= $consultorReady ? '' : 'disabled' ?>>
            <i class="bi bi-robot"></i> IA
        </button>
        <?php if (is_admin()): ?>
            <a href="report_edit.php?id=<?= $id ?>" class="btn btn-ghost btn-sm"><i class="bi bi-pencil"></i> Editar</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($tabs): ?>
    <nav class="report-tabs" aria-label="Abas do relatório">
        <?php foreach ($tabs as $t):
            $q = $_GET;
            $q['id'] = $id;
            $q['tab'] = $t['slug'];
            ?>
            <a class="report-tab<?= $t['slug'] === $activeTabSlug ? ' active' : '' ?>" href="report_view.php?<?= e(http_build_query($q)) ?>">
                <i class="bi <?= e($t['icon'] ?: 'bi-table') ?>"></i>
                <span><?= e($t['title']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<form class="card filters" method="get" id="filters-form">
    <input type="hidden" name="id" value="<?= $id ?>">
    <?php if ($activeTabSlug): ?><input type="hidden" name="tab" value="<?= e($activeTabSlug) ?>"><?php endif; ?>
    <?php if ($request['date_fields']): ?>
        <div class="filters-title"><i class="bi bi-calendar-range-fill"></i> Período</div>
        <div class="period-panel">
            <label class="field">
                <span>Data a considerar</span>
                <select name="c[periodo]">
                    <?php foreach (array_keys($request['date_fields']) as $label): ?>
                        <option value="<?= e($label) ?>" <?= $request['period'] === (string) $label ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span>Data inicial</span>
                <input type="date" name="p[data_inicio]" value="<?= e($request['params']['data_inicio'] ?? '') ?>" data-period-start required>
            </label>
            <label class="field">
                <span>Data final</span>
                <input type="date" name="p[data_fim]" value="<?= e($request['params']['data_fim'] ?? '') ?>" data-period-end required>
            </label>
            <div class="period-presets">
                <button type="button" class="chip" data-preset="today">Hoje</button>
                <button type="button" class="chip" data-preset="yesterday">Ontem</button>
                <button type="button" class="chip" data-preset="week">Esta semana</button>
                <button type="button" class="chip" data-preset="month">Este mês</button>
                <button type="button" class="chip" data-preset="last_month">Mês passado</button>
                <button type="button" class="chip" data-preset="last30">Últimos 30 dias</button>
                <button type="button" class="chip" data-preset="quarter">Trimestre</button>
                <button type="button" class="chip" data-preset="year">Este ano</button>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($choices || $otherParams): ?>
        <div class="filters-title"><i class="bi bi-funnel-fill"></i> Filtros</div>
    <?php endif; ?>

    <div class="filters-fields">
        <?php foreach ($choices as $name => $options): ?>
            <label class="field">
                <span><?= e(param_label($name)) ?></span>
                <select name="c[<?= e($name) ?>]">
                    <?php foreach (array_keys($options) as $label): ?>
                        <option value="<?= e($label) ?>" <?= $request['choices'][$name] === (string) $label ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endforeach; ?>
        <?php foreach ($otherParams as $name => $value): ?>
            <label class="field">
                <span><?= e(param_label($name)) ?></span>
                <input type="<?= param_input_type($name) ?>" name="p[<?= e($name) ?>]" value="<?= e($value) ?>">
            </label>
        <?php endforeach; ?>
    </div>

    <?php
    $hasFilterPicks = count($request['all_connections']) > 1
        || $companies
        || ($request['uses_status_os'] && $facetOptions['status_os'])
        || ($request['uses_categorias'] && $facetOptions['categorias'])
        || ($request['uses_produto_facets'] && (
            $produtoFacets['secoes'] || $produtoFacets['grupos']
            || $produtoFacets['subgrupos'] || $produtoFacets['marcas']
        ))
        || ($request['uses_fornecedores'] && $fornecedorFacets);
    ?>
    <?php if ($hasFilterPicks): ?>
        <div class="filters-title"><i class="bi bi-sliders"></i> Seleções</div>
        <div class="filters-picks">
            <?php if (count($request['all_connections']) > 1):
                $bancosChecked = count($request['connections']) !== count($request['all_connections']);
                ?>
                <div class="dropdown" data-dropdown data-filter-pick>
                    <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle>
                        <i class="bi bi-database"></i> Bancos
                        <span class="badge badge-soft" data-filter-count></span>
                    </button>
                    <div class="dropdown-menu columns-menu filter-menu">
                        <div class="columns-menu-head">
                            <input type="search" placeholder="Buscar banco..." data-filter-search>
                            <div class="columns-menu-actions">
                                <button type="button" class="link" data-chips-all="b[]">Todos</button>
                                <button type="button" class="link" data-chips-none="b[]">Limpar</button>
                            </div>
                            <p class="hint columns-hint">Nenhum marcado = todos os bancos</p>
                        </div>
                        <div class="columns-list" data-filter-list>
                            <?php foreach ($request['all_connections'] as $cid): ?>
                                <label class="columns-item" data-filter-name="<?= e(mb_strtolower($connectionNames[$cid] ?? ('#' . $cid))) ?>">
                                    <input type="checkbox" name="b[]" value="<?= $cid ?>" <?= $bancosChecked && in_array($cid, $request['connections'], true) ? 'checked' : '' ?>>
                                    <span><?= e($connectionNames[$cid] ?? ('#' . $cid)) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($companies): ?>
                <div class="dropdown" data-dropdown data-filter-pick>
                    <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle>
                        <i class="bi bi-buildings"></i> Empresas
                        <span class="badge badge-soft" data-filter-count></span>
                    </button>
                    <div class="dropdown-menu columns-menu filter-menu">
                        <div class="columns-menu-head">
                            <input type="search" placeholder="Buscar empresa..." data-filter-search>
                            <div class="columns-menu-actions">
                                <button type="button" class="link" data-chips-all="e[]">Todas</button>
                                <button type="button" class="link" data-chips-none="e[]">Limpar</button>
                            </div>
                            <p class="hint columns-hint">Nenhuma marcada = todas as empresas</p>
                        </div>
                        <div class="columns-list" data-filter-list>
                            <?php foreach ($companies as $cid => $cname): ?>
                                <label class="columns-item" data-filter-name="<?= e(mb_strtolower($cname)) ?>">
                                    <input type="checkbox" name="e[]" value="<?= (int) $cid ?>" <?= in_array((int) $cid, $request['companies'] ?? [], true) ? 'checked' : '' ?>>
                                    <span><?= e($cname) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($request['uses_status_os'] && $facetOptions['status_os']): ?>
                <div class="dropdown" data-dropdown data-filter-pick>
                    <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle>
                        <i class="bi bi-flag"></i> Status OS
                        <span class="badge badge-soft" data-filter-count></span>
                    </button>
                    <div class="dropdown-menu columns-menu filter-menu">
                        <div class="columns-menu-head">
                            <input type="search" placeholder="Buscar status..." data-filter-search>
                            <div class="columns-menu-actions">
                                <button type="button" class="link" data-chips-all="so[]">Todos</button>
                                <button type="button" class="link" data-chips-none="so[]">Limpar</button>
                            </div>
                            <p class="hint columns-hint">Nenhum marcado = todos os status</p>
                        </div>
                        <div class="columns-list" data-filter-list>
                            <?php foreach ($facetOptions['status_os'] as $status): ?>
                                <label class="columns-item" data-filter-name="<?= e(mb_strtolower($status)) ?>">
                                    <input type="checkbox" name="so[]" value="<?= e($status) ?>" <?= in_array($status, $request['status_os'], true) ? 'checked' : '' ?>>
                                    <span><?= e($status) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($request['uses_categorias'] && $facetOptions['categorias']): ?>
                <div class="dropdown" data-dropdown data-filter-pick>
                    <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle>
                        <i class="bi bi-tags"></i> Categorias
                        <span class="badge badge-soft" data-filter-count></span>
                    </button>
                    <div class="dropdown-menu columns-menu filter-menu">
                        <div class="columns-menu-head">
                            <input type="search" placeholder="Buscar categoria..." data-filter-search>
                            <div class="columns-menu-actions">
                                <button type="button" class="link" data-chips-all="cat[]">Todas</button>
                                <button type="button" class="link" data-chips-none="cat[]">Limpar</button>
                            </div>
                            <p class="hint columns-hint">Nenhuma marcada = todas as categorias</p>
                        </div>
                        <div class="columns-list" data-filter-list>
                            <?php foreach ($facetOptions['categorias'] as $catId => $catName): ?>
                                <label class="columns-item" data-filter-name="<?= e(mb_strtolower($catName)) ?>">
                                    <input type="checkbox" name="cat[]" value="<?= (int) $catId ?>" <?= in_array((int) $catId, $request['categorias'], true) ? 'checked' : '' ?>>
                                    <span><?= e($catName) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($request['uses_fornecedores'] && $fornecedorFacets): ?>
                <div class="dropdown" data-dropdown data-filter-pick>
                    <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle>
                        <i class="bi bi-truck"></i> Fornecedor
                        <span class="badge badge-soft" data-filter-count></span>
                    </button>
                    <div class="dropdown-menu columns-menu filter-menu">
                        <div class="columns-menu-head">
                            <input type="search" placeholder="Buscar fornecedor..." data-filter-search>
                            <div class="columns-menu-actions">
                                <button type="button" class="link" data-chips-all="forn[]">Todos</button>
                                <button type="button" class="link" data-chips-none="forn[]">Limpar</button>
                            </div>
                            <p class="hint columns-hint">Nenhum marcado = todos os fornecedores</p>
                        </div>
                        <div class="columns-list" data-filter-list>
                            <?php foreach ($fornecedorFacets as $fornId => $fornName): ?>
                                <label class="columns-item" data-filter-name="<?= e(mb_strtolower($fornId . ' ' . $fornName)) ?>">
                                    <input type="checkbox" name="forn[]" value="<?= (int) $fornId ?>" <?= in_array((int) $fornId, $request['fornecedores'] ?? [], true) ? 'checked' : '' ?>>
                                    <span><?= e($fornName) ?> <small class="muted">#<?= (int) $fornId ?></small></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <?php
            $produtoPickers = [
                ['secoes', 'sec[]', 'Seção', 'bi-grid-3x3-gap', $produtoFacets['secoes'] ?? [], $request['secoes'] ?? []],
                ['grupos', 'grp[]', 'Grupo', 'bi-collection', $produtoFacets['grupos'] ?? [], $request['grupos'] ?? []],
                ['subgrupos', 'sub[]', 'Subgrupo', 'bi-diagram-3', $produtoFacets['subgrupos'] ?? [], $request['subgrupos'] ?? []],
                ['marcas', 'mar[]', 'Marca fabricante', 'bi-award', $produtoFacets['marcas'] ?? [], $request['marcas'] ?? []],
            ];
            foreach ($produtoPickers as [$key, $inputName, $label, $icon, $options, $selected]):
                if (!$request['uses_produto_facets'] || !$options) {
                    continue;
                }
                ?>
                <div class="dropdown" data-dropdown data-filter-pick>
                    <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle>
                        <i class="bi <?= e($icon) ?>"></i> <?= e($label) ?>
                        <span class="badge badge-soft" data-filter-count></span>
                    </button>
                    <div class="dropdown-menu columns-menu filter-menu">
                        <div class="columns-menu-head">
                            <input type="search" placeholder="Buscar <?= e(mb_strtolower($label)) ?>..." data-filter-search>
                            <div class="columns-menu-actions">
                                <button type="button" class="link" data-chips-all="<?= e($inputName) ?>">Todas</button>
                                <button type="button" class="link" data-chips-none="<?= e($inputName) ?>">Limpar</button>
                            </div>
                            <p class="hint columns-hint">Nenhuma marcada = todas</p>
                        </div>
                        <div class="columns-list" data-filter-list>
                            <?php foreach ($options as $opt): ?>
                                <label class="columns-item" data-filter-name="<?= e(mb_strtolower($opt)) ?>">
                                    <input type="checkbox" name="<?= e($inputName) ?>" value="<?= e($opt) ?>" <?= in_array($opt, $selected, true) ? 'checked' : '' ?>>
                                    <span><?= e($opt) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="filters-actions">
        <button type="submit" class="btn btn-primary"><i class="bi bi-play-fill"></i> Gerar relatório</button>
    </div>
</form>

<?php if ($error): ?>
    <div class="alert alert-error"><i class="bi bi-exclamation-triangle-fill"></i><span>Erro ao executar o relatório: <?= e($error) ?></span></div>
<?php else: ?>
    <?php foreach ($failed as $s): ?>
        <div class="alert alert-error"><i class="bi bi-exclamation-triangle-fill"></i><span><strong><?= e($s['name']) ?>:</strong> <?= e($s['error']) ?></span></div>
    <?php endforeach; ?>
    <?php if ($result['truncated']): ?>
        <div class="alert alert-warning"><i class="bi bi-info-circle-fill"></i><span>Algum banco retornou mais de <?= number_format(REPORT_VIEW_LIMIT, 0, ',', '.') ?> registros; a tela mostra só os primeiros. A exportação traz todos.</span></div>
    <?php endif; ?>

    <section class="source-list">
        <?php foreach ($result['sources'] as $s): ?>
            <div class="source-pill <?= $s['error'] ? 'is-error' : ($s['skipped'] ? 'is-skipped' : '') ?>" title="<?= e($s['error'] ?? $s['skipped'] ?? '') ?>">
                <i class="bi bi-database-fill"></i>
                <strong><?= e($s['name']) ?></strong>
                <span><?= $s['error'] ? 'erro' : ($s['skipped'] ? 'sem empresas' : number_format($s['rows'], 0, ',', '.') . ' reg. · ' . number_format($s['time_ms'], 0, ',', '.') . ' ms') ?></span>
            </div>
        <?php endforeach; ?>
    </section>

    <section class="grid grid-stats" data-kpis></section>
    <section class="card totalizacao" data-totalizacao hidden></section>

    <div class="view-toolbar">
        <div class="segmented" data-view-mode>
            <button type="button" class="active" data-mode="all"><i class="bi bi-collection"></i> Consolidado</button>
            <button type="button" data-mode="Banco"><i class="bi bi-database"></i> Por banco</button>
            <?php if ($result['has_company']): ?>
                <button type="button" data-mode="Empresa unificada"><i class="bi bi-buildings"></i> Por empresa</button>
            <?php endif; ?>
        </div>
        <div class="spacer"></div>
        <div class="dropdown" data-dropdown>
            <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle><i class="bi bi-layout-three-columns"></i> Colunas <span class="badge badge-soft" data-cols-count></span></button>
            <div class="dropdown-menu columns-menu" data-columns-menu>
                <div class="columns-menu-head">
                    <input type="search" placeholder="Buscar coluna..." data-columns-search>
                    <div class="columns-menu-actions">
                        <button type="button" class="link" data-columns-all>Todas</button>
                        <button type="button" class="link" data-columns-none>Nenhuma</button>
                        <button type="button" class="link" data-columns-reset>Padrão</button>
                    </div>
                    <div class="columns-views">
                        <select data-column-views aria-label="Visões salvas">
                            <option value="">Visões salvas…</option>
                        </select>
                        <button type="button" class="btn btn-soft btn-sm" data-save-column-view title="Salva quais colunas aparecem neste relatório"><i class="bi bi-bookmark-plus"></i> Salvar visão</button>
                        <button type="button" class="icon-btn btn-danger-text" data-delete-column-view title="Excluir visão selecionada"><i class="bi bi-trash3"></i></button>
                    </div>
                    <p class="hint columns-hint">A marcação é salva automaticamente. O Excel e o PDF usam exatamente estas colunas.</p>
                </div>
                <div class="columns-list" data-columns-list></div>
            </div>
        </div>
        <button type="button" class="btn btn-soft btn-sm" data-open-report-consultor
                title="<?= $consultorReady ? 'Consultor IA deste relatório' : 'Configure o Consultor IA' ?>"
                <?= $consultorReady ? '' : 'disabled' ?>>
            <i class="bi bi-robot"></i> IA
        </button>
        <button type="button" class="btn btn-success btn-sm" data-export-xlsx title="Exporta o grid com as colunas marcadas, filtro e ordenação da tela"><i class="bi bi-file-earmark-excel"></i> Excel</button>
        <button type="button" class="btn btn-danger btn-sm" data-export-pdf title="Exporta o grid com as colunas marcadas"><i class="bi bi-file-earmark-pdf"></i> PDF</button>
        <a href="export.php?<?= e($exportQuery) ?>" class="btn btn-ghost btn-sm" title="Todos os registros, sem limite da tela"><i class="bi bi-filetype-csv"></i> CSV</a>
    </div>

    <section class="card chart-card" data-chart-card hidden>
        <div class="card-header">
            <h3><i class="bi bi-graph-up-arrow"></i> Análise</h3>
            <div class="chart-presets" data-chart-presets>
                <button type="button" class="chip" data-chart-preset="Empresa unificada|NomeEmpresa|Empresa">Por empresa</button>
                <button type="button" class="chip" data-chart-preset="Vendedor|CodigoVendedor">Por vendedor</button>
                <button type="button" class="chip" data-chart-preset="Secao">Por seção</button>
                <button type="button" class="chip" data-chart-preset="GrupoProduto|Grupo">Por grupo</button>
                <button type="button" class="chip" data-chart-preset="SubGrupo">Por subgrupo</button>
                <button type="button" class="chip" data-chart-preset="MarcaFabricante|Marca">Por marca fabricante</button>
                <button type="button" class="chip" data-chart-preset="FaixaEficiencia">Por faixa</button>
                <button type="button" class="chip" data-chart-preset="StatusOS">Por Status OS</button>
                <button type="button" class="chip" data-chart-preset="Categoria">Por categoria</button>
                <button type="button" class="chip" data-chart-preset="Servico">Por serviço</button>
                <button type="button" class="chip" data-chart-preset="Produto">Por produto</button>
                <button type="button" class="chip" data-chart-preset="DataReferencia">Por período</button>
            </div>
            <div class="chart-controls">
                <label class="field-inline"><span>Agrupar por</span><select data-chart-label></select></label>
                <label class="field-inline" data-date-grain-wrap hidden><span>Período</span>
                    <select data-date-grain>
                        <option value="day">Dia</option>
                        <option value="month" selected>Mês</option>
                        <option value="year">Ano</option>
                    </select>
                </label>
                <label class="field-inline"><span>Valor</span><select data-chart-value></select></label>
                <label class="field-inline"><span>Cálculo</span>
                    <select data-chart-agg>
                        <option value="sum">Soma</option>
                        <option value="count">Quantidade</option>
                        <option value="avg">Média</option>
                    </select>
                </label>
                <label class="field-inline"><span>Tipo</span>
                    <select data-chart-type>
                        <option value="bar">Barras</option>
                        <option value="hbar">Barras horizontais</option>
                        <option value="line">Linha</option>
                        <option value="doughnut">Rosca</option>
                        <option value="pie">Pizza</option>
                    </select>
                </label>
            </div>
        </div>
        <div class="chart-layout">
            <div class="chart-wrap"><canvas data-chart-canvas></canvas></div>
            <div class="table-wrap summary-wrap" data-chart-summary></div>
        </div>
    </section>

    <section class="card abcde-panel" data-abcde hidden></section>
    <section class="card abcde-panel" data-abc-clientes hidden></section>
    <section class="resumo-diario-panels" data-resumo-diario hidden></section>
    <section class="resumo-diario-panels" data-contas-pagar hidden></section>
    <section class="resumo-diario-panels" data-contas-receber hidden></section>
    <section class="resumo-diario-panels" data-fluxo-contas hidden></section>
    <section class="dre-panel" data-dre hidden></section>
    <section class="resumo-fin-panel" data-resumo-financeiro hidden></section>
    <section class="card rxd-panel" data-receitas-despesas hidden></section>
    <section class="caixa-panel" data-caixa-fechamento hidden></section>
    <section class="orc-conv-panel" data-orcamentos-conversao hidden></section>

    <section class="card">
        <div class="table-toolbar">
            <div class="search-box">
                <i class="bi bi-search"></i>
                <input type="search" placeholder="Filtrar resultados..." data-table-search>
            </div>
            <span class="muted" data-table-count></span>
            <div class="spacer"></div>
            <label class="field-inline"><span>Linhas</span>
                <select data-page-size>
                    <option>25</option><option selected>50</option><option>100</option><option>250</option><option>500</option><option value="all">Todas</option>
                </select>
            </label>
        </div>
        <div data-grids></div>
    </section>

    <?php
    $filterSummary = [];
    if ($request['period'] !== null) {
        $fmt = static fn (?string $d) => $d ? date('d/m/Y', strtotime($d)) : '—';
        $filterSummary[] = $request['period'] . ': ' . $fmt($request['params']['data_inicio'] ?? null) . ' a ' . $fmt($request['params']['data_fim'] ?? null);
    }
    foreach ($request['choices'] as $name => $label) {
        if ($name !== 'periodo') {
            $filterSummary[] = param_label($name) . ': ' . $label;
        }
    }
    foreach ($otherParams as $name => $value) {
        if ($value !== '') {
            $filterSummary[] = param_label($name) . ': ' . $value;
        }
    }
    $filterSummary[] = 'Bancos: ' . implode(', ', array_map(static fn ($cid) => $connectionNames[$cid] ?? $cid, $request['connections']));
    if ($request['companies']) {
        $filterSummary[] = 'Empresas: ' . implode(', ', array_map(static fn ($cid) => $companies[$cid] ?? $cid, $request['companies']));
    }
    if ($request['status_os']) {
        $filterSummary[] = 'Status OS: ' . implode(', ', $request['status_os']);
    }
    if ($request['categorias']) {
        $names = [];
        foreach ($request['categorias'] as $catId) {
            $names[] = $facetOptions['categorias'][$catId] ?? ('#' . $catId);
        }
        $filterSummary[] = 'Categorias: ' . implode(', ', $names);
    }
    if ($request['secoes'] ?? []) {
        $filterSummary[] = 'Seção: ' . implode(', ', $request['secoes']);
    }
    if ($request['grupos'] ?? []) {
        $filterSummary[] = 'Grupo: ' . implode(', ', $request['grupos']);
    }
    if ($request['subgrupos'] ?? []) {
        $filterSummary[] = 'Subgrupo: ' . implode(', ', $request['subgrupos']);
    }
    if ($request['marcas'] ?? []) {
        $filterSummary[] = 'Marca fabricante: ' . implode(', ', $request['marcas']);
    }
    if ($request['fornecedores'] ?? []) {
        $names = [];
        foreach ($request['fornecedores'] as $fornId) {
            $names[] = ($fornecedorFacets[$fornId] ?? ('#' . $fornId));
        }
        $filterSummary[] = 'Fornecedor: ' . implode(', ', $names);
    }
    ?>
    <script type="application/json" id="report-data"><?= json_encode(
        [
            'id' => $id,
            'tab' => $activeTabSlug,
            'title' => $report['title'] . ($activeTab ? ' · ' . $activeTab['title'] : ''),
            'category' => $report['category'] ?? '',
            'filters' => $filterSummary,
            'user' => current_user()['name'],
            'generated_at' => date('d/m/Y H:i'),
            'columns' => $result['columns'],
            'rows' => $result['rows'],
            'query' => [
                'c' => $request['choices'],
                'p' => $request['params'],
                'b' => $request['connections'],
                'e' => $request['companies'],
                'so' => $request['status_os'] ?? [],
                'cat' => $request['categorias'] ?? [],
                'sec' => $request['secoes'] ?? [],
                'grp' => $request['grupos'] ?? [],
                'sub' => $request['subgrupos'] ?? [],
                'mar' => $request['marcas'] ?? [],
                'forn' => $request['fornecedores'] ?? [],
            ],
        ],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP
    ) ?></script>
<?php endif; ?>

<div class="modal" id="abcde-modal" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog modal-xl">
        <div class="modal-header">
            <div>
                <h2 data-abcde-modal-title>Itens da curva</h2>
                <p class="muted" data-abcde-modal-sub></p>
            </div>
            <button type="button" class="icon-btn" data-modal-close aria-label="Fechar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <div class="table-wrap abcde-modal-table-wrap">
                <table class="data-table abcde-modal-table">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Descrição</th>
                            <th>Cód. barras</th>
                            <th>Seção</th>
                            <th>Grupo</th>
                            <th>Subgrupo</th>
                            <th>Marca</th>
                            <th class="num">Qtd</th>
                            <th class="num">Valor vendido</th>
                            <th class="num">Custo</th>
                            <th class="num">Margem %</th>
                        </tr>
                    </thead>
                    <tbody data-abcde-modal-body></tbody>
                </table>
            </div>
        </div>
        <div class="modal-footer">
            <span class="muted" data-abcde-modal-count></span>
            <div class="spacer"></div>
            <button type="button" class="btn btn-ghost" data-modal-close>Fechar</button>
            <button type="button" class="btn btn-success" data-abcde-export-xlsx>
                <i class="bi bi-file-earmark-excel"></i> Exportar Excel
            </button>
        </div>
    </div>
</div>

<div class="modal" id="abc-clientes-modal" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog modal-xl">
        <div class="modal-header">
            <div>
                <h2 data-abc-cli-modal-title>Clientes da curva</h2>
                <p class="muted" data-abc-cli-modal-sub></p>
            </div>
            <button type="button" class="icon-btn" data-modal-close aria-label="Fechar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <div class="table-wrap abcde-modal-table-wrap">
                <table class="data-table abcde-modal-table">
                    <thead>
                        <tr>
                            <th>Pos.</th>
                            <th>Código</th>
                            <th>Cliente</th>
                            <th>CNPJ</th>
                            <th>Cidade</th>
                            <th class="num">Vendas</th>
                            <th class="num">Qtde</th>
                            <th class="num">Total venda</th>
                            <th class="num">Custo</th>
                            <th class="num">Lucro</th>
                            <th class="num">Margem %</th>
                        </tr>
                    </thead>
                    <tbody data-abc-cli-modal-body></tbody>
                </table>
            </div>
        </div>
        <div class="modal-footer">
            <span class="muted" data-abc-cli-modal-count></span>
            <div class="spacer"></div>
            <button type="button" class="btn btn-ghost" data-modal-close>Fechar</button>
            <button type="button" class="btn btn-danger" data-abc-cli-export-pdf>
                <i class="bi bi-file-earmark-pdf"></i> PDF
            </button>
            <button type="button" class="btn btn-success" data-abc-cli-export-xlsx>
                <i class="bi bi-file-earmark-excel"></i> Excel
            </button>
        </div>
    </div>
</div>

<div class="modal" id="rxd-modal" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <div class="modal-dialog modal-xl">
        <div class="modal-header">
            <div>
                <h2 data-rxd-modal-title>Detalhe</h2>
                <p class="muted" data-rxd-modal-sub></p>
            </div>
            <button type="button" class="icon-btn" data-modal-close aria-label="Fechar"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <div class="table-wrap abcde-modal-table-wrap">
                <table class="data-table abcde-modal-table">
                    <thead data-rxd-modal-head></thead>
                    <tbody data-rxd-modal-body></tbody>
                </table>
            </div>
        </div>
        <div class="modal-footer">
            <span class="muted" data-rxd-modal-count></span>
            <div class="spacer"></div>
            <button type="button" class="btn btn-ghost" data-modal-close>Fechar</button>
            <button type="button" class="btn btn-danger" data-rxd-export-pdf>
                <i class="bi bi-file-earmark-pdf"></i> PDF
            </button>
            <button type="button" class="btn btn-success" data-rxd-export-xlsx>
                <i class="bi bi-file-earmark-excel"></i> Excel
            </button>
        </div>
    </div>
</div>

<?php
$consultorFilters = $filterSummary ?? [];
if (!$consultorFilters && !empty($request['params']['data_inicio'])) {
    $consultorFilters[] = ($request['params']['data_inicio'] ?? '') . ' a ' . ($request['params']['data_fim'] ?? '');
}
?>
<script type="application/json" id="report-consultor-context"><?= json_encode([
    'ready' => $consultorReady,
    'id' => $id,
    'tab' => $activeTabSlug,
    'title' => $report['title'] . ($activeTab ? ' · ' . $activeTab['title'] : ''),
    'category' => $report['category'] ?? '',
    'filters' => $consultorFilters,
    'query' => [
        'c' => $request['choices'] ?? [],
        'p' => $request['params'] ?? [],
        'b' => $request['connections'] ?? [],
        'e' => $request['companies'] ?? [],
    ],
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<div class="modal" id="report-consultor-modal" data-modal-sticky aria-hidden="true">
    <div class="modal-backdrop"></div>
    <div class="modal-dialog modal-xl consultor-report-dialog">
        <div class="modal-header">
            <div>
                <h2><i class="bi bi-robot"></i> Consultor IA</h2>
                <p class="muted" data-report-consultor-sub>Perguntas sobre este relatório</p>
            </div>
        </div>
        <div class="modal-body consultor-report-body">
            <div class="consultor-messages" data-report-consultor-messages>
                <div class="consultor-empty" data-report-consultor-empty>
                    <i class="bi bi-lightbulb"></i>
                    <p>Pergunte sobre os números, tendências e melhorias deste relatório com os filtros atuais.</p>
                </div>
            </div>
            <form class="consultor-composer" data-report-consultor-form>
                <textarea rows="2" placeholder="Ex.: O que esses números indicam? Onde posso melhorar?" data-report-consultor-input></textarea>
                <button type="submit" class="btn btn-primary" data-report-consultor-send>
                    <i class="bi bi-send-fill"></i> Enviar
                </button>
            </form>
        </div>
        <div class="modal-footer">
            <span class="muted" data-report-consultor-status></span>
            <div class="spacer"></div>
            <button type="button" class="btn btn-primary" data-modal-close>Fechar</button>
        </div>
    </div>
</div>

<?php
$extraScripts = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js',
    'https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js',
];
if ($result) {
    $extraScripts[] = 'https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js';
    $extraScripts[] = 'https://cdn.jsdelivr.net/npm/jspdf-autotable@3.8.2/dist/jspdf.plugin.autotable.min.js';
    $inlineScript = 'Insight.initReportView();';
} else {
    $inlineScript = 'Insight.initReportConsultor();';
}
require __DIR__ . '/app/partials/footer.php';
