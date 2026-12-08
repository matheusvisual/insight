<?php
require __DIR__ . '/app/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'rename') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name !== '') {
            db()->prepare('UPDATE companies SET name = ? WHERE id = ?')->execute([$name, (int) ($_POST['id'] ?? 0)]);
            flash('success', 'Nome da empresa atualizado.');
        }
    }

    if ($action === 'move') {
        $connectionId = (int) ($_POST['connection_id'] ?? 0);
        $codigo = (int) ($_POST['codigo'] ?? 0);
        $target = (string) ($_POST['company_id'] ?? '');

        if ($target === 'new') {
            $stmt = db()->prepare('SELECT razao_social, nome_fantasia, cnpj FROM company_sources WHERE connection_id = ? AND empresa_codigo = ?');
            $stmt->execute([$connectionId, $codigo]);
            $src = $stmt->fetch();
            if ($src) {
                db()->prepare('INSERT INTO companies (cnpj, name) VALUES (?, ?)')
                    ->execute(['', $src['nome_fantasia'] ?: $src['razao_social'] ?: 'Empresa ' . $codigo]);
                $target = db()->lastInsertId();
            }
        }
        db()->prepare('UPDATE company_sources SET company_id = ? WHERE connection_id = ? AND empresa_codigo = ?')
            ->execute([(int) $target, $connectionId, $codigo]);
        db()->exec('DELETE FROM companies WHERE id NOT IN (SELECT company_id FROM company_sources)');
        flash('success', 'Vínculo da empresa atualizado.');
    }

    redirect('companies.php');
}

$companies = db()->query('SELECT * FROM companies ORDER BY name COLLATE NOCASE')->fetchAll();
$sources = db()->query('SELECT s.*, c.name AS connection_name, c.database_name FROM company_sources s
                        JOIN connections c ON c.id = s.connection_id
                        ORDER BY c.name COLLATE NOCASE, s.empresa_codigo')->fetchAll();
$byCompany = [];
foreach ($sources as $s) {
    $byCompany[(int) $s['company_id']][] = $s;
}

$pageTitle = 'Empresas';
$pageSubtitle = 'Empresas de todos os bancos unificadas pelo CNPJ';
$active = 'companies';
require __DIR__ . '/app/partials/header.php';
?>

<div class="page-actions">
    <div class="search-box">
        <i class="bi bi-search"></i>
        <input type="search" placeholder="Buscar empresa ou CNPJ..." data-filter=".company-card">
    </div>
    <button class="btn btn-primary" type="button" data-sync-companies><i class="bi bi-arrow-repeat"></i> Sincronizar empresas</button>
</div>

<div class="alert alert-info">
    <i class="bi bi-info-circle-fill"></i>
    <span>Cada banco tem seus próprios códigos de empresa. Aqui eles são agrupados pelo CNPJ para que os relatórios mostrem a mesma empresa de forma única. Use <strong>Mover para</strong> para juntar ou separar manualmente.</span>
</div>

<?php if (!$companies): ?>
    <div class="empty-state card">
        <div class="empty-icon"><i class="bi bi-buildings"></i></div>
        <h3>Nenhuma empresa sincronizada</h3>
        <p class="muted">Clique em sincronizar para ler a tabela de empresas de todos os bancos cadastrados.</p>
        <button class="btn btn-primary" type="button" data-sync-companies><i class="bi bi-arrow-repeat"></i> Sincronizar agora</button>
    </div>
<?php else: ?>
    <div class="grid grid-cards">
        <?php foreach ($companies as $company):
            $items = $byCompany[(int) $company['id']] ?? [];
            $search = mb_strtolower($company['name'] . ' ' . $company['cnpj'] . ' ' . implode(' ', array_map(static fn ($s) => $s['razao_social'] . ' ' . $s['nome_fantasia'] . ' ' . $s['connection_name'], $items)));
            ?>
            <article class="card company-card" data-search="<?= e($search) ?>">
                <div class="conn-head">
                    <div class="conn-icon company-icon"><i class="bi bi-buildings-fill"></i></div>
                    <div class="conn-title">
                        <form method="post" class="inline-edit">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="rename">
                            <input type="hidden" name="id" value="<?= (int) $company['id'] ?>">
                            <input type="text" name="name" value="<?= e($company['name']) ?>" aria-label="Nome da empresa" data-autosubmit>
                        </form>
                        <span class="muted small"><?= $company['cnpj'] ? 'CNPJ ' . e(format_cnpj($company['cnpj'])) : 'Sem CNPJ' ?></span>
                    </div>
                </div>
                <ul class="source-items">
                    <?php foreach ($items as $s): ?>
                        <li>
                            <div class="source-info">
                                <span class="badge badge-soft"><i class="bi bi-database"></i> <?= e($s['connection_name']) ?> · cód. <?= (int) $s['empresa_codigo'] ?></span>
                                <span class="small"><?= e($s['nome_fantasia'] ?: $s['razao_social']) ?></span>
                            </div>
                            <form method="post">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="move">
                                <input type="hidden" name="connection_id" value="<?= (int) $s['connection_id'] ?>">
                                <input type="hidden" name="codigo" value="<?= (int) $s['empresa_codigo'] ?>">
                                <select name="company_id" class="select-sm" data-autosubmit aria-label="Mover para">
                                    <option value="" selected disabled>Mover para…</option>
                                    <?php foreach ($companies as $other): if ((int) $other['id'] === (int) $company['id']) continue; ?>
                                        <option value="<?= (int) $other['id'] ?>"><?= e($other['name']) ?></option>
                                    <?php endforeach; ?>
                                    <option value="new">➕ Nova empresa separada</option>
                                </select>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
$inlineScript = 'Insight.initCompanies();';
require __DIR__ . '/app/partials/footer.php';
