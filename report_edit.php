<?php
require __DIR__ . '/app/bootstrap.php';
$user = require_admin();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$report = ['id' => 0, 'title' => '', 'description' => '', 'category' => '', 'sql_query' => '', 'date_fields' => ''];
$selectedConnections = [];

if ($id > 0) {
    $stmt = db()->prepare('SELECT * FROM reports WHERE id = ?');
    $stmt->execute([$id]);
    $report = $stmt->fetch();
    if (!$report) {
        flash('error', 'Relatório não encontrado.');
        redirect('reports.php');
    }
    $selectedConnections = report_connection_ids($id);
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $report = [
        'id' => $id,
        'title' => trim((string) ($_POST['title'] ?? '')),
        'description' => trim((string) ($_POST['description'] ?? '')),
        'category' => trim((string) ($_POST['category'] ?? '')),
        'sql_query' => sql_clean((string) ($_POST['sql_query'] ?? '')),
        'date_fields' => encode_date_fields(parse_date_fields((string) ($_POST['date_fields'] ?? ''))),
    ];
    $dateFields = parse_date_fields($report['date_fields']);
    $selectedConnections = array_values(array_filter(
        array_map('intval', (array) ($_POST['connections'] ?? [])),
        static fn (int $cid) => find_connection($cid) !== null
    ));

    if ($report['title'] === '') {
        $errors[] = 'Informe o título do relatório.';
    }
    if (!$selectedConnections) {
        $errors[] = 'Selecione ao menos um banco de dados.';
    }
    if ($sqlError = sql_validate($report['sql_query'])) {
        $errors[] = $sqlError;
    }
    if ($dateFields && !preg_match('/\{\{\s*periodo\s*\}\}/', $report['sql_query'])) {
        $errors[] = 'Você definiu campos de data: inclua {{periodo}} no WHERE do SQL (botão “Inserir {{periodo}}”).';
    } elseif (!$dateFields && sql_uses_period($report['sql_query'])) {
        $errors[] = 'O SQL usa {{periodo}}/{{data_periodo}}: adicione ao menos um campo de data no filtro de período.';
    }
    foreach (array_keys($dateFields) as $label) {
        if (!$sqlError && ($fieldError = sql_validate(sql_apply_period($report['sql_query'], $dateFields, $label)))) {
            $errors[] = "Campo de data “{$label}”: {$fieldError}";
        }
    }

    if (!$errors) {
        $data = [
            'title' => $report['title'],
            'description' => $report['description'],
            'category' => $report['category'],
            'connection_id' => $selectedConnections[0],
            'sql_query' => $report['sql_query'],
            'date_fields' => $report['date_fields'],
        ];
        $pdo = db();
        $pdo->beginTransaction();
        if ($id > 0) {
            $data['id'] = $id;
            $pdo->prepare("UPDATE reports SET title = :title, description = :description, category = :category,
                           connection_id = :connection_id, sql_query = :sql_query, date_fields = :date_fields,
                           updated_at = datetime('now','localtime')
                           WHERE id = :id")->execute($data);
        } else {
            $data['created_by'] = $user['id'];
            $pdo->prepare('INSERT INTO reports (title, description, category, connection_id, sql_query, date_fields, created_by)
                           VALUES (:title, :description, :category, :connection_id, :sql_query, :date_fields, :created_by)')->execute($data);
            $id = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('DELETE FROM report_connections WHERE report_id = ?')->execute([$id]);
        $link = $pdo->prepare('INSERT INTO report_connections (report_id, connection_id) VALUES (?, ?)');
        foreach ($selectedConnections as $cid) {
            $link->execute([$id, $cid]);
        }
        $pdo->commit();

        flash('success', 'Relatório salvo com sucesso.');
        redirect(isset($_POST['save_and_run']) ? 'report_view.php?id=' . $id : 'reports.php');
    }
}

$connections = db()->query('SELECT id, name, host, database_name FROM connections ORDER BY name COLLATE NOCASE')->fetchAll();
$categories = db()->query("SELECT DISTINCT category FROM reports WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

if (!$connections) {
    flash('error', 'Cadastre uma conexão de banco antes de criar relatórios.');
    redirect('connections.php');
}

$pageTitle = $id ? 'Editar relatório' : 'Novo relatório';
$pageSubtitle = 'Defina a consulta SQL, os bancos e os filtros do relatório';
$active = 'reports';
require __DIR__ . '/app/partials/header.php';
?>

<a href="reports.php" class="back-link"><i class="bi bi-arrow-left"></i> Voltar para relatórios</a>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-error"><i class="bi bi-exclamation-triangle-fill"></i><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<form method="post" class="editor-layout" id="report-form">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $id ?>">

    <div class="card editor-main">
        <div class="form-grid">
            <label class="field col-span-2">
                <span>Título</span>
                <input type="text" name="title" value="<?= e($report['title']) ?>" placeholder="Ex.: Vendas por vendedor" required>
            </label>
            <label class="field">
                <span>Categoria</span>
                <input type="text" name="category" value="<?= e($report['category']) ?>" list="category-list" placeholder="Ex.: Financeiro">
                <datalist id="category-list">
                    <?php foreach ($categories as $cat): ?><option value="<?= e($cat) ?>"><?php endforeach; ?>
                </datalist>
            </label>
            <label class="field">
                <span>Descrição</span>
                <input type="text" name="description" value="<?= e($report['description']) ?>" placeholder="O que este relatório mostra?">
            </label>
            <div class="field col-span-2">
                <span class="field-label-row">Bancos de dados <small class="muted">A consulta roda em todos os marcados e os resultados são unificados</small></span>
                <div class="check-chips">
                    <?php foreach ($connections as $c): ?>
                        <label class="check-chip">
                            <input type="checkbox" name="connections[]" value="<?= (int) $c['id'] ?>" <?= in_array((int) $c['id'], $selectedConnections, true) ? 'checked' : '' ?>>
                            <span><i class="bi bi-database"></i> <?= e($c['name']) ?> <small><?= e($c['database_name']) ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <label class="field col-span-2">
                <span class="field-label-row">Consulta SQL <small class="muted">Somente leitura · <code>:nome</code> cria filtros · <code>{{empresas}}</code> e <code>{{campo|A=expr|B=expr}}</code> veja as dicas</small></span>
                <textarea name="sql_query" class="code-editor" rows="16" spellcheck="false" required
                          placeholder="SELECT vendedor, {{data_periodo}} AS Data, SUM(total) AS total&#10;FROM vendas&#10;WHERE {{periodo}}&#10;GROUP BY vendedor&#10;ORDER BY total DESC"><?= e($report['sql_query']) ?></textarea>
            </label>

            <div class="field col-span-2 period-builder">
                <span class="field-label-row">
                    <span><i class="bi bi-calendar-range"></i> Filtro de período</span>
                    <small class="muted">Campos de data que o usuário escolhe ao executar, com data inicial e final</small>
                </span>
                <div class="period-rows" data-period-rows></div>
                <div class="period-empty muted" data-period-empty>Nenhum campo de data. Clique em <strong>Sugerir campos de data</strong> para listar as datas das tabelas do SQL.</div>
                <div class="period-actions">
                    <button type="button" class="btn btn-soft btn-sm" data-period-suggest><i class="bi bi-magic"></i> Sugerir campos de data</button>
                    <button type="button" class="btn btn-ghost btn-sm" data-period-add><i class="bi bi-plus-lg"></i> Adicionar manualmente</button>
                    <div class="spacer"></div>
                    <button type="button" class="btn btn-ghost btn-sm" data-insert-macro="{{periodo}}" title="Insere a condição de período na posição do cursor (use no WHERE)"><i class="bi bi-braces"></i> Inserir {{periodo}}</button>
                    <button type="button" class="btn btn-ghost btn-sm" data-insert-macro="{{data_periodo}}" title="Insere o campo de data escolhido (use no SELECT)"><i class="bi bi-braces"></i> Inserir {{data_periodo}}</button>
                </div>
                <div class="period-suggestions" data-period-suggestions hidden></div>
                <input type="hidden" name="date_fields" value="<?= e($report['date_fields'] ?? '') ?>">
            </div>
        </div>

        <div class="param-preview" data-param-preview hidden>
            <h4><i class="bi bi-funnel"></i> Filtros detectados <small class="muted">(valores usados apenas na pré-visualização)</small></h4>
            <div class="form-grid" data-param-fields></div>
        </div>

        <div class="editor-actions">
            <button type="button" class="btn btn-soft" data-preview><i class="bi bi-eye"></i> Pré-visualizar</button>
            <div class="spacer"></div>
            <button type="submit" class="btn btn-ghost">Salvar</button>
            <button type="submit" name="save_and_run" value="1" class="btn btn-primary"><i class="bi bi-play-fill"></i> Salvar e executar</button>
        </div>
    </div>

    <aside class="card editor-help">
        <h3><i class="bi bi-lightbulb"></i> Dicas</h3>
        <ul>
            <li>Escreva uma única consulta <code>SELECT</code>. Comandos que alteram dados são bloqueados.</li>
            <li>Marque vários bancos para ver tudo na mesma tela; na execução dá para filtrar por banco.</li>
            <li>Retorne uma coluna chamada <code>Empresa</code> (código) para o sistema mostrar a <strong>empresa unificada</strong> pelo CNPJ.</li>
            <li><code>vendas.Empresa IN ({{empresas}})</code> aplica o filtro de empresas direto no banco (mais rápido).</li>
            <li><strong>Período:</strong> cadastre os campos de data em “Filtro de período” e escreva <code>WHERE {{periodo}}</code>. Na execução o usuário escolhe qual data usar e informa data inicial e final.</li>
            <li><code>{{data_periodo}} AS DataReferencia</code> mostra a data escolhida como coluna.</li>
            <li><code>{{situacao|Abertas=IN ('A')|Todas=IS NOT NULL}}</code> cria outras listas de escolha.</li>
            <li>Todo relatório pode ser exportado em Excel e PDF direto da tela.</li>
            <li>Para mais segurança, use no MySQL um usuário apenas com permissão de leitura.</li>
        </ul>
    </aside>
</form>

<section class="card preview-card" data-preview-result hidden>
    <div class="card-header">
        <h3><i class="bi bi-table"></i> Pré-visualização <small class="muted" data-preview-info></small></h3>
    </div>
    <div data-preview-sources class="source-list"></div>
    <div class="table-wrap" data-preview-table></div>
</section>

<?php
$inlineScript = 'Insight.initReportEditor();';
require __DIR__ . '/app/partials/footer.php';
