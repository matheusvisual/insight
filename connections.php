<?php
require_once __DIR__ . '/app/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'reassign') {
        $fromId = (int) ($_POST['from_id'] ?? 0);
        $toId = (int) ($_POST['to_id'] ?? 0);
        $mode = (string) ($_POST['mode'] ?? 'replace');
        $deleteAfter = !empty($_POST['delete_after']);
        try {
            $result = reassign_reports_connection($fromId, $toId, $mode);
            $msg = $mode === 'exclusive'
                ? "Todos os {$result['reports']} relatório(s) agora usam somente a conexão de destino."
                : "{$result['reports']} relatório(s) trocados para a nova conexão.";
            if ($deleteAfter && $fromId > 0 && $fromId !== $toId) {
                $check = db()->prepare(
                    'SELECT COUNT(DISTINCT r.id) FROM reports r
                     LEFT JOIN report_connections rc ON rc.report_id = r.id
                     WHERE r.connection_id = ? OR rc.connection_id = ?'
                );
                $check->execute([$fromId, $fromId]);
                $still = (int) $check->fetchColumn();
                if ($still === 0) {
                    db()->prepare('DELETE FROM connections WHERE id = ?')->execute([$fromId]);
                    $msg .= ' Conexão de origem excluída.';
                } else {
                    $msg .= " A conexão de origem ainda é usada por {$still} relatório(s) e não foi excluída.";
                }
            }
            flash('success', $msg);
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('connections.php');
    }

    if ($action === 'delete') {
        $stmt = db()->prepare('SELECT COUNT(DISTINCT r.id) FROM reports r LEFT JOIN report_connections rc ON rc.report_id = r.id
                               WHERE r.connection_id = ? OR rc.connection_id = ?');
        $stmt->execute([$id, $id]);
        $inUse = (int) $stmt->fetchColumn();
        if ($inUse > 0) {
            flash('error', "Esta conexão é usada por {$inUse} relatório(s). Use “Trocar nos relatórios” para apontá-los a outra conexão e depois exclua.");
        } else {
            db()->prepare('DELETE FROM connections WHERE id = ?')->execute([$id]);
            flash('success', 'Conexão excluída.');
        }
        redirect('connections.php');
    }

    if ($action === 'install_package') {
        require_once __DIR__ . '/app/report_packages.php';
        $package = trim((string) ($_POST['package'] ?? 'mycommerce')) ?: 'mycommerce';
        try {
            $result = install_report_package($package, $id);
            if (!empty($result['ok'])) {
                $msg = "Pacote {$result['label']}: {$result['installed']}/{$result['total']} relatório(s) instalados/restaurados.";
                if (!empty($result['error'])) {
                    $msg .= ' ' . $result['error'];
                }
                flash('success', $msg);
            } else {
                flash('error', $result['error'] ?? 'Falha ao instalar o pacote de relatórios.');
            }
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
        }
        redirect('connections.php');
    }

    if ($action === 'save') {
        require_once __DIR__ . '/app/report_packages.php';
        report_packages_ensure_schema();
        $sistema = trim((string) ($_POST['sistema'] ?? ''));
        if (!in_array($sistema, ['', 'mycommerce'], true)) {
            $sistema = '';
        }
        $installPackage = !empty($_POST['install_package']) && $sistema === 'mycommerce';
        $data = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'host' => trim((string) ($_POST['host'] ?? '')),
            'port' => (int) ($_POST['port'] ?? 3306) ?: 3306,
            'database_name' => trim((string) ($_POST['database_name'] ?? '')),
            'username' => trim((string) ($_POST['username'] ?? '')),
            'charset' => preg_replace('/[^a-z0-9_]/i', '', (string) ($_POST['charset'] ?? 'utf8mb4')) ?: 'utf8mb4',
            'sistema' => $sistema,
        ];
        $password = (string) ($_POST['password'] ?? '');

        if ($data['name'] === '' || $data['host'] === '' || $data['username'] === '') {
            flash('error', 'Preencha nome, servidor e usuário da conexão.');
            redirect('connections.php');
        }

        if ($id > 0) {
            $sql = 'UPDATE connections SET name = :name, host = :host, port = :port, database_name = :database_name,
                    username = :username, charset = :charset, sistema = :sistema, updated_at = datetime(\'now\',\'localtime\')';
            if ($password !== '' || !empty($_POST['clear_password'])) {
                $sql .= ', password_enc = :password_enc';
                $data['password_enc'] = encrypt_secret($password);
            }
            $data['id'] = $id;
            db()->prepare($sql . ' WHERE id = :id')->execute($data);
            $msg = 'Conexão atualizada. Os relatórios vinculados continuam intactos.';
            $ok = true;
            if ($installPackage) {
                $result = install_report_package('mycommerce', $id);
                $ok = !empty($result['ok']);
                $msg .= $ok
                    ? " Pacote MyCommerce: {$result['installed']}/{$result['total']} relatório(s)."
                    : (' ' . ($result['error'] ?? 'Falha no pacote de relatórios.'));
            }
            flash($ok ? 'success' : 'error', $msg);
        } else {
            $data['password_enc'] = encrypt_secret($password);
            db()->prepare('INSERT INTO connections (name, host, port, database_name, username, charset, password_enc, sistema)
                           VALUES (:name, :host, :port, :database_name, :username, :charset, :password_enc, :sistema)')->execute($data);
            $newId = (int) db()->lastInsertId();
            $msg = 'Conexão criada com sucesso.';
            if ($installPackage && $newId > 0) {
                $result = install_report_package('mycommerce', $newId);
                if (!empty($result['ok'])) {
                    $msg .= " Pacote MyCommerce instalado: {$result['installed']}/{$result['total']} relatório(s).";
                    flash('success', $msg);
                } else {
                    flash('error', $msg . ' ' . ($result['error'] ?? 'Falha ao instalar relatórios padrão.'));
                }
            } else {
                flash('success', $msg);
            }
        }
        redirect('connections.php');
    }
}

require_once __DIR__ . '/app/report_packages.php';
report_packages_ensure_schema();
$connections = db()->query('SELECT c.*, (SELECT COUNT(*) FROM report_connections rc WHERE rc.connection_id = c.id) AS reports_count
                            FROM connections c ORDER BY c.name COLLATE NOCASE')->fetchAll();

$packageGaps = [];
foreach ($connections as $c) {
    $st = report_package_status('mycommerce', (int) $c['id']);
    if ($st['missing'] > 0) {
        $packageGaps[] = ['id' => (int) $c['id'], 'name' => $c['name'], 'missing' => $st['missing'], 'expected' => $st['expected']];
    }
}

$pageTitle = 'Conexões de banco';
$pageSubtitle = 'Configure os acessos às bases MySQL usadas pelos relatórios';
$active = 'connections';
require __DIR__ . '/app/partials/header.php';
?>

<div class="page-actions">
    <div class="search-box">
        <i class="bi bi-search"></i>
        <input type="search" placeholder="Buscar conexão..." data-filter=".conn-card">
    </div>
    <?php if (count($connections) >= 1): ?>
        <button class="btn btn-soft" type="button" data-open-reassign>
            <i class="bi bi-arrow-left-right"></i> Trocar nos relatórios
        </button>
    <?php endif; ?>
    <button class="btn btn-primary" type="button" data-open-connection>
        <i class="bi bi-plus-lg"></i> Nova conexão
    </button>
</div>

<?php if ($packageGaps): ?>
    <div class="card callout-card" style="margin-bottom: 18px; border-color: rgba(245, 158, 11, .45)">
        <div class="callout-body">
            <strong><i class="bi bi-exclamation-triangle"></i> Relatórios do pacote MyCommerce faltando</strong>
            <p class="muted" style="margin: 6px 0 10px">
                Atualizar o sistema copia os arquivos, mas os relatórios novos só entram na lista depois de
                instalar/restaurar o <strong>Pacote padrão</strong> na conexão.
            </p>
            <div style="display:flex;flex-wrap:wrap;gap:8px">
                <?php foreach ($packageGaps as $gap): ?>
                    <form method="post" data-confirm="Instalar/restaurar o pacote MyCommerce em “<?= e($gap['name']) ?>”?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="install_package">
                        <input type="hidden" name="package" value="mycommerce">
                        <input type="hidden" name="id" value="<?= (int) $gap['id'] ?>">
                        <button class="btn btn-primary btn-sm" type="submit">
                            <i class="bi bi-box-seam"></i>
                            <?= e($gap['name']) ?> · faltam <?= (int) $gap['missing'] ?>/<?= (int) $gap['expected'] ?>
                        </button>
                    </form>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card callout-card" style="margin-bottom: 18px">
    <div class="callout-body">
        <strong><i class="bi bi-info-circle"></i> Trocar de cliente sem perder relatórios</strong>
        <p class="muted" style="margin: 6px 0 0">
            Os relatórios guardam só a SQL e os filtros — não dependem do nome do banco.
            Para outro cliente você pode <strong>editar host/banco/senha</strong> nesta conexão
            (tudo continua vinculado) ou <strong>cadastrar a conexão nova</strong> e usar
            “Trocar nos relatórios” para apontar as consultas para ela.
        </p>
    </div>
</div>

<?php if (!$connections): ?>
    <div class="empty-state card">
        <div class="empty-icon"><i class="bi bi-database-add"></i></div>
        <h3>Nenhuma conexão cadastrada</h3>
        <p class="muted">Cadastre o acesso a uma base MySQL para começar a criar relatórios.</p>
        <button class="btn btn-primary" type="button" data-open-connection><i class="bi bi-plus-lg"></i> Criar primeira conexão</button>
    </div>
<?php else: ?>
    <div class="grid grid-cards">
        <?php foreach ($connections as $c):
            $payload = [
                'id' => (int) $c['id'], 'name' => $c['name'], 'host' => $c['host'], 'port' => (int) $c['port'],
                'database_name' => $c['database_name'], 'username' => $c['username'], 'charset' => $c['charset'],
                'sistema' => $c['sistema'] ?? '',
                'has_password' => $c['password_enc'] !== '',
            ];
            $isMycommerce = ($c['sistema'] ?? '') === 'mycommerce';
            $pkgStatus = report_package_status('mycommerce', (int) $c['id']);
            $showPackageBtn = $isMycommerce || (int) $c['reports_count'] === 0 || $pkgStatus['missing'] > 0;
            ?>
            <article class="card conn-card" data-search="<?= e(mb_strtolower($c['name'] . ' ' . $c['host'] . ' ' . $c['database_name'])) ?>">
                <div class="conn-head">
                    <div class="conn-icon"><i class="bi bi-database-fill"></i></div>
                    <div class="conn-title">
                        <h3><?= e($c['name']) ?></h3>
                        <span class="status-pill" data-status-for="<?= (int) $c['id'] ?>"><span class="dot"></span> Não testada</span>
                        <?php if ($isMycommerce): ?>
                            <span class="badge badge-soft" title="Sistema ERP">MyCommerce</span>
                        <?php endif; ?>
                        <?php if ($pkgStatus['missing'] > 0): ?>
                            <span class="badge" style="background:#fef3c7;color:#92400e" title="Relatórios padrão faltando">
                                Faltam <?= (int) $pkgStatus['missing'] ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
                <dl class="conn-meta">
                    <div><dt><i class="bi bi-hdd-network"></i> Servidor</dt><dd><?= e($c['host']) ?>:<?= (int) $c['port'] ?></dd></div>
                    <div><dt><i class="bi bi-database"></i> Banco</dt><dd><?= e($c['database_name'] ?: '—') ?></dd></div>
                    <div><dt><i class="bi bi-person"></i> Usuário</dt><dd><?= e($c['username']) ?></dd></div>
                    <div><dt><i class="bi bi-file-earmark-bar-graph"></i> Relatórios</dt><dd><?= (int) $c['reports_count'] ?></dd></div>
                </dl>
                <div class="card-actions">
                    <button class="btn btn-soft btn-sm" type="button" data-test-connection="<?= (int) $c['id'] ?>"><i class="bi bi-plug"></i> Testar</button>
                    <button class="btn btn-ghost btn-sm" type="button" data-open-connection='<?= e(json_encode($payload, JSON_UNESCAPED_UNICODE)) ?>'><i class="bi bi-pencil"></i> Editar</button>
                    <?php if ($showPackageBtn): ?>
                        <form method="post" data-confirm="Instalar/restaurar o pacote padrão MyCommerce nesta conexão? Relatórios excluídos serão recriados.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="install_package">
                            <input type="hidden" name="package" value="mycommerce">
                            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <button class="btn <?= $pkgStatus['missing'] > 0 ? 'btn-primary' : 'btn-ghost' ?> btn-sm" type="submit" title="Instalar/restaurar relatórios padrão MyCommerce">
                                <i class="bi bi-box-seam"></i> Pacote padrão
                            </button>
                        </form>
                    <?php endif; ?>
                    <?php if ((int) $c['reports_count'] > 0 && count($connections) > 1): ?>
                        <button class="btn btn-ghost btn-sm" type="button" data-open-reassign="<?= (int) $c['id'] ?>" title="Trocar esta conexão nos relatórios">
                            <i class="bi bi-arrow-left-right"></i>
                        </button>
                    <?php endif; ?>
                    <form method="post" data-confirm="Excluir a conexão “<?= e($c['name']) ?>”?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                        <button class="btn btn-ghost btn-sm btn-danger-text" type="submit"><i class="bi bi-trash3"></i></button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="modal" id="connection-modal" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <form class="modal-dialog" method="post" id="connection-form" autocomplete="off">
        <div class="modal-header">
            <div>
                <h2 data-modal-title>Nova conexão</h2>
                <p class="muted">Dados de acesso ao servidor MySQL / MariaDB</p>
            </div>
            <button type="button" class="icon-btn" data-modal-close><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="">
            <div class="form-grid">
                <label class="field col-span-2">
                    <span>Nome da conexão</span>
                    <input type="text" name="name" placeholder="Ex.: ERP Produção" required>
                </label>
                <label class="field col-span-2 col-md-1">
                    <span>Servidor (host)</span>
                    <input type="text" name="host" placeholder="localhost ou 192.168.0.10" required>
                </label>
                <label class="field">
                    <span>Porta</span>
                    <input type="number" name="port" value="3306" min="1" max="65535">
                </label>
                <label class="field">
                    <span>Usuário</span>
                    <input type="text" name="username" placeholder="usuario_leitura" required autocomplete="off">
                </label>
                <label class="field">
                    <span>Senha</span>
                    <div class="input-icon">
                        <i class="bi bi-key"></i>
                        <input type="password" name="password" id="conn-password" autocomplete="new-password">
                        <button type="button" class="input-action" data-toggle-password="#conn-password"><i class="bi bi-eye"></i></button>
                    </div>
                    <small class="hint" data-password-hint hidden>Deixe em branco para manter a senha atual.</small>
                </label>
                <label class="field">
                    <span>Banco de dados</span>
                    <input type="text" name="database_name" list="db-list" placeholder="nome_do_banco">
                    <datalist id="db-list"></datalist>
                </label>
                <label class="field">
                    <span>Charset</span>
                    <select name="charset">
                        <option value="utf8mb4">utf8mb4</option>
                        <option value="utf8">utf8</option>
                        <option value="latin1">latin1</option>
                    </select>
                </label>
                <label class="field col-span-2">
                    <span>Sistema ERP</span>
                    <select name="sistema" data-conn-sistema>
                        <option value="">Outro / genérico</option>
                        <option value="mycommerce">MyCommerce</option>
                    </select>
                </label>
                <label class="field col-span-2 check-field" data-conn-package-wrap>
                    <input type="checkbox" name="install_package" value="1" checked data-conn-install-package>
                    <span>Instalar pacote de relatórios padrão MyCommerce (Vendas, Caixa, Financeiro, DRE…)</span>
                </label>
            </div>
            <div class="test-result" data-test-result hidden></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-soft" data-test-form><i class="bi bi-plug"></i> Testar conexão</button>
            <div class="spacer"></div>
            <button type="button" class="btn btn-ghost" data-modal-close>Cancelar</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Salvar</button>
        </div>
    </form>
</div>

<?php if (count($connections) >= 1): ?>
<div class="modal" id="reassign-modal" aria-hidden="true">
    <div class="modal-backdrop" data-modal-close></div>
    <form class="modal-dialog modal-sm" method="post" id="reassign-form">
        <div class="modal-header">
            <div>
                <h2>Trocar conexão nos relatórios</h2>
                <p class="muted">As consultas SQL e abas são preservadas; só muda o banco usado.</p>
            </div>
            <button type="button" class="icon-btn" data-modal-close><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="modal-body">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reassign">
            <div class="form-grid">
                <label class="field col-span-2">
                    <span>Modo</span>
                    <select name="mode" id="reassign-mode" required>
                        <option value="replace">Substituir uma conexão pela outra</option>
                        <option value="exclusive">Usar somente a conexão de destino em todos os relatórios</option>
                    </select>
                    <small class="hint" data-reassign-hint>
                        Troca a origem pela destino só nos relatórios que já usam a origem.
                    </small>
                </label>
                <label class="field col-span-2" data-reassign-from-wrap>
                    <span>Conexão de origem (atual)</span>
                    <select name="from_id" id="reassign-from">
                        <?php foreach ($connections as $c): ?>
                            <option value="<?= (int) $c['id'] ?>">
                                <?= e($c['name']) ?> · <?= (int) $c['reports_count'] ?> relatório(s)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field col-span-2">
                    <span>Conexão de destino (novo cliente)</span>
                    <select name="to_id" id="reassign-to" required>
                        <?php foreach ($connections as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?> · <?= e($c['database_name'] ?: $c['host']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field col-span-2 check-field" data-reassign-delete-wrap>
                    <input type="checkbox" name="delete_after" value="1">
                    <span>Excluir a conexão de origem depois da troca (se ficar sem relatórios)</span>
                </label>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-ghost" data-modal-close>Cancelar</button>
            <button type="submit" class="btn btn-primary"><i class="bi bi-arrow-left-right"></i> Aplicar troca</button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php
$inlineScript = 'Insight.initConnections();';
require __DIR__ . '/app/partials/footer.php';
