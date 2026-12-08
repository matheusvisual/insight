<?php
require __DIR__ . '/app/bootstrap.php';
require_login();

$pageTitle = 'Ajustes Fiscais';
$pageSubtitle = 'Integração fiscal e automações com Mix Fiscal';
$active = 'ajustes_fiscais';
require __DIR__ . '/app/partials/header.php';

require_once __DIR__ . '/app/mix_fiscal.php';
$mixCfg = mix_fiscal_config();
$mixOn = (int) ($mixCfg['enabled'] ?? 0) === 1;

$modules = [
    [
        'key' => 'mix_fiscal',
        'icon' => 'bi-boxes',
        'title' => 'Mix Fiscal',
        'desc' => 'Integração API + banco (MyCommerce): views mxf_vw_*, tabelas mxf_tmp_* e consultas NCM/ICMS/PIS/COFINS.',
        'status' => $mixOn ? 'Ativa' : 'Configurar',
        'statusClass' => $mixOn ? 'badge-success-soft' : 'badge-soft',
        'href' => 'mix_fiscal.php',
        'enabled' => true,
    ],
];
?>

<section class="hero card af-hero">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-shield-check"></i> Módulo fiscal</span>
        <h2>Ajustes Fiscais</h2>
        <p>Centralize a integração com o Mix Fiscal para revisar e aplicar regras tributárias nas bases conectadas.</p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-receipt-cutoff"></i></div>
    </div>
</section>

<section class="grid grid-2 af-modules">
    <?php foreach ($modules as $m): ?>
        <article class="card af-module<?= $m['enabled'] ? '' : ' is-disabled' ?>">
            <div class="af-module-icon"><i class="bi <?= e($m['icon']) ?>"></i></div>
            <div class="af-module-body">
                <div class="af-module-head">
                    <h3><?= e($m['title']) ?></h3>
                    <span class="badge <?= e($m['statusClass']) ?>"><?= e($m['status']) ?></span>
                </div>
                <p class="muted"><?= e($m['desc']) ?></p>
                <?php if ($m['enabled']): ?>
                    <a href="<?= e($m['href']) ?>" class="btn btn-primary btn-sm">
                        <i class="bi bi-arrow-right-circle"></i> Abrir
                    </a>
                <?php else: ?>
                    <span class="btn btn-ghost btn-sm" aria-disabled="true">Em desenvolvimento</span>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</section>

<section class="card">
    <div class="card-header">
        <h3><i class="bi bi-info-circle"></i> Próximos passos</h3>
    </div>
    <ul class="list af-roadmap">
        <li class="list-item">
            <div class="list-icon"><i class="bi bi-1-circle"></i></div>
            <div>
                <strong>Credenciais Mix Fiscal</strong>
                <span class="muted">Configurar token/API e ambiente (homologação/produção).</span>
            </div>
        </li>
        <li class="list-item">
            <div class="list-icon"><i class="bi bi-2-circle"></i></div>
            <div>
                <strong>Mapeamento de produtos</strong>
                <span class="muted">Vincular NCM/CST/CFOP dos cadastros locais às regras do Mix.</span>
            </div>
        </li>
        <li class="list-item">
            <div class="list-icon"><i class="bi bi-3-circle"></i></div>
            <div>
                <strong>Sincronização e auditoria</strong>
                <span class="muted">Filas de ajuste, log de alterações e conferência antes de gravar.</span>
            </div>
        </li>
    </ul>
</section>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
