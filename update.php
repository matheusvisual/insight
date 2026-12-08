<?php
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/updater.php';
require_admin();

$result = null;
$check = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'check') {
        $check = insight_update_check();
        if (!$check['ok']) {
            flash('error', $check['error'] ?? 'Falha ao verificar atualizações.');
        } else {
            flash('success', !empty($check['update_available'])
                ? ('Nova versão disponível: v' . ($check['version'] ?? ''))
                : ('Já está na versão mais recente (v' . ($check['current'] ?? '') . ').'));
        }
    }
    if ($action === 'apply') {
        $force = !empty($_POST['force']);
        $result = insight_update_apply(null, $force);
        if (!empty($result['ok'])) {
            if (!empty($result['noop'])) {
                flash('success', 'Já está na versão mais recente.');
            } else {
                flash('success', 'Atualizado para v' . ($result['version'] ?? '') . '. Usuários e conexões preservados.');
            }
        } else {
            flash('error', $result['error'] ?? 'Falha na atualização.');
        }
        $check = insight_update_check();
    }
}

if ($check === null) {
    $check = insight_update_check();
}

$pageTitle = 'Atualizar';
$pageSubtitle = 'GitHub · checar versão e atualizar';
$active = 'update';
require __DIR__ . '/app/partials/header.php';
$current = insight_app_version();
$remote = (string) ($check['version'] ?? '—');
$available = !empty($check['ok']) && !empty($check['update_available']);
?>

<section class="hero card af-hero">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-github"></i> matheusvisual/insight</span>
        <h2>Atualizar Insight</h2>
        <p>
            Acesso padrão ao GitHub público — sem token nem configuração.
            Só <strong>checar a versão</strong> e <strong>atualizar</strong>.
            Usuários, conexões e relatórios em <code>data/</code> são preservados.
        </p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-cloud-download"></i></div>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h3><i class="bi bi-arrow-repeat"></i> Versão</h3>
        <span class="badge <?= $available ? 'badge-soft' : 'badge-success-soft' ?>">
            local v<?= e($current) ?>
        </span>
    </div>

    <?php if (!class_exists('ZipArchive')): ?>
        <div class="empty-inline" style="padding-bottom:8px">
            <p>
                <strong>Aviso:</strong> a extensão <code>zip</code> do PHP não está carregada.
                O atualizador tenta <code>tar</code>/PowerShell. Para habilitar no XAMPP:
                em <code>C:\xampp\php\php.ini</code> deixe <code>extension=zip</code> (sem <code>;</code>)
                e reinicie o Apache.
            </p>
        </div>
    <?php endif; ?>

    <?php if (!empty($check['ok'])): ?>
        <div class="list">
            <div class="list-item">
                <div class="list-icon"><i class="bi bi-hdd"></i></div>
                <div>
                    <strong>Instalada</strong>
                    <span class="muted">v<?= e($check['current'] ?? $current) ?></span>
                </div>
            </div>
            <div class="list-item">
                <div class="list-icon"><i class="bi bi-github"></i></div>
                <div>
                    <strong>GitHub</strong>
                    <span class="muted">v<?= e($remote) ?><?= ($check['source'] ?? '') === 'release' ? ' (release)' : '' ?></span>
                </div>
            </div>
        </div>
        <?php if ($available): ?>
            <p class="muted" style="padding:0 16px 8px">Há atualização disponível: <strong>v<?= e($remote) ?></strong>.</p>
        <?php else: ?>
            <p class="muted" style="padding:0 16px 8px">Você já está na última versão publicada.</p>
        <?php endif; ?>
    <?php else: ?>
        <div class="empty-inline">
            <p><?= e($check['error'] ?? 'Não foi possível consultar o GitHub.') ?></p>
        </div>
    <?php endif; ?>

    <form method="post" class="mix-actions" style="padding:0 16px 16px;display:flex;gap:8px;flex-wrap:wrap;align-items:center">
        <?= csrf_field() ?>
        <button type="submit" name="action" value="check" class="btn btn-ghost btn-sm">
            <i class="bi bi-search"></i> Checar versão
        </button>
        <button type="submit" name="action" value="apply" class="btn btn-primary btn-sm"
                onclick="return confirm('Atualizar o código agora? Usuários e conexões serão preservados.');">
            <i class="bi bi-cloud-download"></i> Atualizar agora
        </button>
        <label class="field-inline" style="margin-left:auto">
            <input type="checkbox" name="force" value="1">
            <span>Forçar reinstalação da mesma release</span>
        </label>
    </form>

    <?php if ($result && !empty($result['log'])): ?>
        <pre class="mix-json" style="margin:0 16px 16px"><?= e(implode("\n", $result['log'])) ?></pre>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-header"><h3><i class="bi bi-shield-check"></i> Preservado na atualização</h3></div>
    <ul class="list af-roadmap">
        <li class="list-item">
            <div class="list-icon"><i class="bi bi-people"></i></div>
            <div>
                <strong>Usuários</strong>
                <span class="muted"><code>data/app.sqlite</code> — incluindo acesso inicial <code>teste@teste.com</code>.</span>
            </div>
        </li>
        <li class="list-item">
            <div class="list-icon"><i class="bi bi-database"></i></div>
            <div>
                <strong>Conexões e relatórios</strong>
                <span class="muted">Senhas criptografadas com <code>data/app.key</code>.</span>
            </div>
        </li>
    </ul>
</section>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
