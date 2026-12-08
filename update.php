<?php
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/updater.php';
$user = require_admin();

$cfg = insight_update_config();
$result = null;
$check = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save') {
        $cfg = insight_update_save_config([
            'owner' => $_POST['owner'] ?? '',
            'repo' => $_POST['repo'] ?? '',
            'branch' => $_POST['branch'] ?? '',
            'token' => $_POST['token'] ?? '',
            'clear_token' => !empty($_POST['clear_token']),
        ]);
        flash('success', 'Configuração do atualizador salva (local em data/update.json).');
        redirect('update.php');
    }
    if ($action === 'check') {
        $check = insight_update_check($cfg);
        if (!$check['ok']) {
            flash('error', $check['error'] ?? 'Falha ao verificar atualizações.');
        }
    }
    if ($action === 'apply') {
        $force = !empty($_POST['force']);
        $result = insight_update_apply($cfg, $force);
        if (!empty($result['ok'])) {
            if (!empty($result['noop'])) {
                flash('success', 'Já está na versão mais recente.');
            } else {
                flash('success', 'Atualizado para v' . ($result['version'] ?? '') . '. Usuários e conexões preservados.');
            }
        } else {
            flash('error', $result['error'] ?? 'Falha na atualização.');
        }
    }
}

if ($check === null) {
    $check = insight_update_check($cfg);
}

$pageTitle = 'Atualizar';
$pageSubtitle = 'Baixar versão do GitHub sem alterar usuários e conexões';
$active = 'update';
require __DIR__ . '/app/partials/header.php';
$current = insight_app_version();
?>

<section class="hero card af-hero">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-cloud-download"></i> Versionamento</span>
        <h2>Atualizador Insight</h2>
        <p>
            Versão instalada: <strong>v<?= e($current) ?></strong>.
            A atualização substitui apenas o código; <strong>não altera</strong>
            usuários, conexões MySQL, relatórios nem a chave em <code>data/</code>.
        </p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-arrow-repeat"></i></div>
    </div>
</section>

<section class="grid grid-2">
    <div class="card">
        <div class="card-header">
            <h3><i class="bi bi-info-circle"></i> Status</h3>
            <span class="badge badge-soft">v<?= e($current) ?></span>
        </div>
        <?php if (!empty($check['ok'])): ?>
            <div class="list">
                <div class="list-item">
                    <div class="list-icon"><i class="bi bi-hdd"></i></div>
                    <div>
                        <strong>Local</strong>
                        <span class="muted">v<?= e($check['current'] ?? $current) ?></span>
                    </div>
                </div>
                <div class="list-item">
                    <div class="list-icon"><i class="bi bi-github"></i></div>
                    <div>
                        <strong>GitHub (<?= e($check['source'] ?? '') ?>)</strong>
                        <span class="muted"><?= e($check['version'] ?? '—') ?></span>
                    </div>
                </div>
            </div>
            <?php if (!empty($check['update_available'])): ?>
                <p class="muted" style="padding:0 16px 8px">Há atualização disponível.</p>
            <?php elseif (($check['source'] ?? '') === 'release'): ?>
                <p class="muted" style="padding:0 16px 8px">Você já está na última release.</p>
            <?php endif; ?>
            <?php if (!empty($check['html_url'])): ?>
                <p style="padding:0 16px 16px">
                    <a href="<?= e($check['html_url']) ?>" target="_blank" rel="noopener">Ver no GitHub</a>
                </p>
            <?php endif; ?>
        <?php else: ?>
            <div class="empty-inline">
                <p><?= e($check['error'] ?? 'Não foi possível consultar o repositório.') ?></p>
                <p class="muted">Para repositório privado, informe um token com permissão <code>repo</code> em data/update.json.</p>
            </div>
        <?php endif; ?>

        <form method="post" class="mix-actions" style="padding:0 16px 16px;display:flex;gap:8px;flex-wrap:wrap">
            <?= csrf_field() ?>
            <button type="submit" name="action" value="check" class="btn btn-ghost btn-sm">
                <i class="bi bi-search"></i> Verificar
            </button>
            <button type="submit" name="action" value="apply" class="btn btn-primary btn-sm"
                    onclick="return confirm('Atualizar o código agora? Usuários e conexões serão preservados.');">
                <i class="bi bi-cloud-download"></i> Atualizar agora
            </button>
            <label class="field-inline" style="margin-left:auto">
                <input type="checkbox" name="force" value="1">
                <span>Forçar (mesmo na mesma release)</span>
            </label>
        </form>

        <?php if ($result && !empty($result['log'])): ?>
            <pre class="mix-json" style="margin:0 16px 16px"><?= e(implode("\n", $result['log'])) ?></pre>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h3><i class="bi bi-gear"></i> Repositório</h3>
        </div>
        <form method="post" class="mix-config-grid" style="padding:16px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <label class="field">
                <span>Owner GitHub</span>
                <input type="text" name="owner" value="<?= e($cfg['owner']) ?>" required>
            </label>
            <label class="field">
                <span>Repositório</span>
                <input type="text" name="repo" value="<?= e($cfg['repo']) ?>" required>
            </label>
            <label class="field">
                <span>Branch</span>
                <input type="text" name="branch" value="<?= e($cfg['branch']) ?>" required>
            </label>
            <label class="field">
                <span>Token (repos privados)</span>
                <input type="password" name="token" autocomplete="new-password"
                       placeholder="<?= $cfg['token'] !== '' ? '••••••••' : 'Opcional · scope repo' ?>">
            </label>
            <label class="field-inline mix-span-2">
                <input type="checkbox" name="clear_token" value="1">
                <span>Remover token salvo</span>
            </label>
            <div class="mix-actions mix-span-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save"></i> Salvar</button>
            </div>
            <p class="muted mix-span-2">
                Configuração fica só em <code>data/update.json</code> (não vai para o Git).
                Backup automático em <code>data/backups/pre_update_*</code> antes de cada update.
            </p>
        </form>
    </div>
</section>

<section class="card">
    <div class="card-header"><h3><i class="bi bi-shield-check"></i> O que é preservado</h3></div>
    <ul class="list af-roadmap">
        <li class="list-item">
            <div class="list-icon"><i class="bi bi-people"></i></div>
            <div>
                <strong>Usuários</strong>
                <span class="muted">Incluindo o acesso inicial padrão <code>teste@teste.com</code> / senha <code>123</code> (só na primeira instalação vazia).</span>
            </div>
        </li>
        <li class="list-item">
            <div class="list-icon"><i class="bi bi-database"></i></div>
            <div>
                <strong>Conexões MySQL</strong>
                <span class="muted">Host, usuário, senhas criptografadas e bancos dos clientes.</span>
            </div>
        </li>
        <li class="list-item">
            <div class="list-icon"><i class="bi bi-file-earmark-bar-graph"></i></div>
            <div>
                <strong>Relatórios, empresas e Mix Fiscal</strong>
                <span class="muted">Tudo que está em <code>data/app.sqlite</code> e a chave <code>data/app.key</code>.</span>
            </div>
        </li>
    </ul>
</section>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
