<?php
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/mix_fiscal.php';
require_login();

$config = mix_fiscal_config();
$mixOn = (int) ($config['enabled'] ?? 0) === 1;
$connections = db()->query('SELECT id, name, database_name FROM connections ORDER BY name COLLATE NOCASE')->fetchAll(PDO::FETCH_ASSOC);
$empresasRes = mix_fiscal_empresas((int) ($config['connection_id'] ?? 0) ?: null);
$empresas = $empresasRes['empresas'] ?? [];

$empresaAtual = null;
foreach ($empresas as $e) {
    if ((int) ($config['empresa_codigo'] ?? 0) === (int) $e['Codigo']) {
        $empresaAtual = $e;
        break;
    }
}
if (!$empresaAtual && $empresas) {
    $empresaAtual = $empresas[0];
}

$dbStatus = mix_fiscal_db_status((int) ($config['connection_id'] ?? 0) ?: null);
$vwRows = 0;
foreach ($dbStatus['objects'] ?? [] as $o) {
    if (($o['tipo'] ?? '') === 'view' && !empty($o['exists'])) {
        $vwRows = max($vwRows, (int) $o['rows']);
    }
}

$pageTitle = 'Ajustes Fiscais';
$pageSubtitle = 'Visão geral · Mix Fiscal';
$active = 'ajustes_fiscais';
require __DIR__ . '/app/partials/header.php';
?>

<section class="hero card af-hero">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-shield-check"></i> Mix Fiscal</span>
        <h2>Visão geral</h2>
        <p>
            Confronte a tributação do <strong>sistema</strong> com o <strong>Mix Fiscal</strong>
            (NCM, PIS, COFINS, ICMS/CSOSN, reforma, CBS e IBS).
            <?php if ($empresaAtual): ?>
                Regime: <strong><?= e($empresaAtual['regime_label'] ?? '') ?></strong>.
            <?php endif; ?>
        </p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-subtract"></i></div>
    </div>
</section>

<section class="grid grid-stats">
    <div class="card stat <?= $mixOn ? 'stat-teal' : 'stat-amber' ?>">
        <div class="stat-icon"><i class="bi bi-power"></i></div>
        <div>
            <span class="stat-label">Integração</span>
            <strong class="stat-value"><?= $mixOn ? 'Ativa' : 'Off' ?></strong>
            <span class="stat-hint"><a href="mix_fiscal.php">Configurar</a></span>
        </div>
    </div>
    <div class="card stat stat-cyan">
        <div class="stat-icon"><i class="bi bi-building"></i></div>
        <div>
            <span class="stat-label">Empresa / regime</span>
            <strong class="stat-value" style="font-size:15px"><?= e($empresaAtual['NomeFantasia'] ?? $empresaAtual['RazaoSocial'] ?? '—') ?></strong>
            <span class="stat-hint"><?= e($empresaAtual['regime_label'] ?? 'Selecione abaixo') ?></span>
        </div>
    </div>
    <div class="card stat stat-indigo">
        <div class="stat-icon"><i class="bi bi-eye"></i></div>
        <div>
            <span class="stat-label">Produtos no Mix</span>
            <strong class="stat-value"><?= number_format($vwRows, 0, ',', '.') ?></strong>
            <span class="stat-hint"><?= number_format((int) ($dbStatus['produtos'] ?? 0), 0, ',', '.') ?> no ERP</span>
        </div>
    </div>
    <div class="card stat stat-amber">
        <div class="stat-icon"><i class="bi bi-sliders"></i></div>
        <div>
            <span class="stat-label">Configuração</span>
            <strong class="stat-value" style="font-size:15px">Mix Fiscal</strong>
            <span class="stat-hint"><a href="mix_fiscal.php">API, conexão e empresa</a></span>
        </div>
    </div>
</section>

<?php require __DIR__ . '/app/partials/mix_confronto_panel.php'; ?>

<section class="card">
    <div class="card-header">
        <h3><i class="bi bi-magic"></i> Passo 2 — Ajustar sistema com Mix Fiscal</h3>
        <span class="badge badge-soft">Em breve</span>
    </div>
    <div class="empty-inline">
        <i class="bi bi-shield-lock"></i>
        <p>
            Após o confronto, será possível aplicar os dados do Mix em <code>produtos</code>,
            obedecendo o regime da empresa (Simples → CSOSN; Normal → CST/alíquotas ICMS).
        </p>
    </div>
</section>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
