<?php
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/mix_fiscal.php';
$user = require_login();

$config = mix_fiscal_config();
$connections = db()->query('SELECT id, name, database_name FROM connections ORDER BY name COLLATE NOCASE')->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && is_admin()) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        mix_fiscal_save_config([
            'enabled' => isset($_POST['enabled']),
            'methods' => $_POST['methods'] ?? 'database',
            'connection_id' => (int) ($_POST['connection_id'] ?? 0),
            'empresa_codigo' => (int) ($_POST['empresa_codigo'] ?? 0),
            'sistema' => $_POST['sistema'] ?? 'mycommerce',
            'api_base_url' => $_POST['api_base_url'] ?? MIX_FISCAL_API_DEFAULT,
            'api_key' => $_POST['api_key'] ?? '',
            'clear_api_key' => !empty($_POST['clear_api_key']),
            'cnpj_empresa' => $_POST['cnpj_empresa'] ?? '',
            'uf_entrada' => $_POST['uf_entrada'] ?? '',
            'uf_saida' => $_POST['uf_saida'] ?? '',
        ], (int) $user['id']);
        flash('success', 'Configuração Mix Fiscal salva.');
        redirect('mix_fiscal.php');
    }
}

$config = mix_fiscal_config();
$dbStatus = mix_fiscal_db_status((int) ($config['connection_id'] ?? 0) ?: null);
$pendencias = mix_fiscal_db_pendencias((int) ($config['connection_id'] ?? 0) ?: null);
$tmpPendentes = array_sum($pendencias['pendentes'] ?? []);
$empresasRes = mix_fiscal_empresas((int) ($config['connection_id'] ?? 0) ?: null);
$empresas = $empresasRes['empresas'] ?? [];

$enabled = (int) $config['enabled'] === 1;
$methods = (string) $config['methods'];
$hasApi = mix_fiscal_has_method($config, 'api');
$hasDb = mix_fiscal_has_method($config, 'database');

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

$pageTitle = 'Mix Fiscal';
$pageSubtitle = 'Confronto sistema × Mix Fiscal · MyCommerce';
$active = 'mix_fiscal';
require __DIR__ . '/app/partials/header.php';
?>

<div class="view-top">
    <a href="ajustes_fiscais.php" class="back-link"><i class="bi bi-arrow-left"></i> Ajustes Fiscais</a>
    <div class="view-tags">
        <?php if ($enabled): ?>
            <span class="badge badge-success-soft"><i class="bi bi-check-circle"></i> Ativa</span>
        <?php else: ?>
            <span class="badge badge-soft">Desativada</span>
        <?php endif; ?>
        <?php if ($empresaAtual): ?>
            <span class="badge badge-soft"><?= e($empresaAtual['regime_label'] ?? '') ?></span>
        <?php endif; ?>
    </div>
</div>

<section class="hero card af-hero af-hero-mix">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-boxes"></i> Mix Fiscal</span>
        <h2>Confronto de tributação</h2>
        <p>
            Compare a tributação do <strong>sistema (produtos)</strong> com o <strong>Mix Fiscal</strong>
            (<code>mxf_vw_*</code> / API). O ajuste no cadastro (passo 2) respeitará o
            <strong>regime tributário da empresa</strong> (CRT / Simples).
        </p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-subtract"></i></div>
    </div>
</section>

<section class="mix-steps">
    <a class="mix-step" href="ajustes_fiscais.php">
        <span class="mix-step-num">1</span>
        <div>
            <strong>Confrontar</strong>
            <span class="muted">Visão geral · Sistema × Mix</span>
        </div>
    </a>
    <div class="mix-step-sep"></div>
    <div class="mix-step is-active">
        <span class="mix-step-num">2</span>
        <div>
            <strong>Configurar</strong>
            <span class="muted">API, conexão e empresa</span>
        </div>
    </div>
</section>

<section class="grid grid-stats">
    <div class="card stat <?= $enabled ? 'stat-teal' : 'stat-amber' ?>">
        <div class="stat-icon"><i class="bi bi-power"></i></div>
        <div>
            <span class="stat-label">Integração</span>
            <strong class="stat-value"><?= $enabled ? 'Ativa' : 'Off' ?></strong>
            <span class="stat-hint"><?= e($methods === 'both' ? 'API + Banco' : ($methods === 'api' ? 'API' : 'Banco')) ?></span>
        </div>
    </div>
    <div class="card stat stat-cyan">
        <div class="stat-icon"><i class="bi bi-building"></i></div>
        <div>
            <span class="stat-label">Empresa / regime</span>
            <strong class="stat-value" style="font-size:15px"><?= e($empresaAtual['NomeFantasia'] ?? $empresaAtual['RazaoSocial'] ?? '—') ?></strong>
            <span class="stat-hint"><?= e($empresaAtual['regime_label'] ?? 'Selecione a empresa') ?></span>
        </div>
    </div>
    <div class="card stat stat-indigo">
        <div class="stat-icon"><i class="bi bi-eye"></i></div>
        <div>
            <?php
            $vwRows = 0;
            foreach ($dbStatus['objects'] ?? [] as $o) {
                if (($o['tipo'] ?? '') === 'view' && !empty($o['exists'])) {
                    $vwRows = max($vwRows, (int) $o['rows']);
                }
            }
            ?>
            <span class="stat-label">Produtos no Mix (views)</span>
            <strong class="stat-value"><?= number_format($vwRows, 0, ',', '.') ?></strong>
            <span class="stat-hint"><?= number_format((int) ($dbStatus['produtos'] ?? 0), 0, ',', '.') ?> no ERP</span>
        </div>
    </div>
    <div class="card stat <?= $tmpPendentes > 0 ? 'stat-pink' : 'stat-amber' ?>">
        <div class="stat-icon"><i class="bi bi-inbox"></i></div>
        <div>
            <span class="stat-label">Ajustes Mix (tmp)</span>
            <strong class="stat-value"><?= number_format($tmpPendentes, 0, ',', '.') ?></strong>
            <span class="stat-hint">pendentes em mxf_tmp_*</span>
        </div>
    </div>
</section>

<?php if (is_admin()): ?>
<section class="card mix-config-card">
    <div class="card-header">
        <h3><i class="bi bi-sliders"></i> Configuração</h3>
        <a href="https://integracao.mixfiscal.com.br/swagger/" target="_blank" rel="noopener" class="link">
            Swagger API <i class="bi bi-box-arrow-up-right"></i>
        </a>
    </div>
    <form method="post" class="mix-config-form" id="mix-config-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">

        <div class="mix-config-grid">
            <label class="field mix-switch-field">
                <span>Ativar integração</span>
                <label class="switch">
                    <input type="checkbox" name="enabled" value="1" <?= $enabled ? 'checked' : '' ?>>
                    <span class="switch-slider"></span>
                </label>
            </label>

            <label class="field">
                <span>Sistema</span>
                <select name="sistema">
                    <option value="mycommerce" selected>MyCommerce</option>
                </select>
            </label>

            <label class="field">
                <span>Método</span>
                <select name="methods" id="mix-methods">
                    <option value="database" <?= $methods === 'database' ? 'selected' : '' ?>>Banco de dados (views/tmp)</option>
                    <option value="api" <?= $methods === 'api' ? 'selected' : '' ?>>API Mix Fiscal</option>
                    <option value="both" <?= $methods === 'both' ? 'selected' : '' ?>>API + Banco de dados</option>
                </select>
            </label>

            <label class="field">
                <span>Conexão MyCommerce</span>
                <select name="connection_id" id="mix-connection" required>
                    <option value="">Selecione…</option>
                    <?php foreach ($connections as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= (int) ($config['connection_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?> (<?= e($c['database_name']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field mix-span-2">
                <span>Empresa (regime tributário)</span>
                <select name="empresa_codigo" id="mix-empresa">
                    <?php foreach ($empresas as $e): ?>
                        <option value="<?= (int) $e['Codigo'] ?>"
                            <?= (int) ($config['empresa_codigo'] ?? ($empresaAtual['Codigo'] ?? 0)) === (int) $e['Codigo'] ? 'selected' : '' ?>>
                            <?= e(($e['NomeFantasia'] ?: $e['RazaoSocial']) . ' · CRT ' . $e['CRT'] . ' · ' . $e['regime_label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <div class="mix-config-section" data-mix-api-fields>
            <h4><i class="bi bi-cloud"></i> API Mix Fiscal</h4>
            <p class="muted">Header <code>X-API-Key</code> · base <code>https://integracao.mixfiscal.com.br/v1</code></p>
            <div class="mix-config-grid">
                <label class="field">
                    <span>URL base</span>
                    <input type="url" name="api_base_url" value="<?= e($config['api_base_url'] ?: MIX_FISCAL_API_DEFAULT) ?>">
                </label>
                <label class="field">
                    <span>API Key <?= $config['api_key_enc'] !== '' ? '<em class="muted">(salva)</em>' : '' ?></span>
                    <input type="password" name="api_key" autocomplete="new-password" placeholder="<?= $config['api_key_enc'] !== '' ? '••••••••' : 'Token Mix Fiscal' ?>">
                </label>
                <label class="field">
                    <span>CNPJ empresa (API)</span>
                    <input type="text" name="cnpj_empresa" value="<?= e($config['cnpj_empresa'] ?: preg_replace('/\D+/', '', (string) ($empresaAtual['CNPJ'] ?? ''))) ?>">
                </label>
                <label class="field">
                    <span>UF entrada</span>
                    <input type="text" name="uf_entrada" maxlength="2" value="<?= e($config['uf_entrada']) ?>" placeholder="SP">
                </label>
                <label class="field">
                    <span>UF saída</span>
                    <input type="text" name="uf_saida" maxlength="2" value="<?= e($config['uf_saida']) ?>" placeholder="SP">
                </label>
                <label class="field field-inline mix-clear-key">
                    <input type="checkbox" name="clear_api_key" value="1">
                    <span>Remover API Key</span>
                </label>
            </div>
            <div class="mix-actions">
                <button type="button" class="btn btn-soft btn-sm" data-mix-test-api><i class="bi bi-plug"></i> Testar API</button>
                <span class="muted" data-mix-test-result></span>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Salvar</button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="card">
    <div class="card-header">
        <h3><i class="bi bi-subtract"></i> Confronto</h3>
        <a href="ajustes_fiscais.php" class="btn btn-primary btn-sm">
            <i class="bi bi-arrow-right-circle"></i> Abrir visão geral
        </a>
    </div>
    <div class="empty-inline">
        <i class="bi bi-ui-checks"></i>
        <p>
            O confronto sistema × Mix (incluindo <strong>CBS</strong> e <strong>IBS</strong>)
            fica na <a href="ajustes_fiscais.php"><strong>Visão geral</strong></a> dos Ajustes Fiscais.
        </p>
    </div>
</section>

<section class="grid grid-2">
    <div class="card">
        <div class="card-header">
            <h3><i class="bi bi-table"></i> Objetos Mix no banco</h3>
        </div>
        <?php if (empty($dbStatus['ok'])): ?>
            <div class="empty-inline"><p><?= e($dbStatus['error'] ?? 'Sem conexão') ?></p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="mix-table">
                    <thead><tr><th>Objeto</th><th>Tipo</th><th class="num">Regs.</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php foreach ($dbStatus['objects'] as $o): ?>
                            <tr>
                                <td><strong><?= e($o['label']) ?></strong><div class="muted mono"><?= e($o['name']) ?></div></td>
                                <td><?= ($o['tipo'] ?? '') === 'tmp' ? 'Temp' : 'Visão' ?></td>
                                <td class="num"><?= !empty($o['exists']) ? number_format((int) $o['rows'], 0, ',', '.') : '—' ?></td>
                                <td>
                                    <?php if (!empty($o['exists'])): ?>
                                        <span class="status-pill is-ok"><span class="dot"></span> OK</span>
                                    <?php else: ?>
                                        <span class="status-pill is-err"><span class="dot"></span> Ausente</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header"><h3><i class="bi bi-search"></i> Consulta rápida API</h3></div>
        <?php if (!$enabled || !$hasApi): ?>
            <div class="empty-inline">
                <i class="bi bi-cloud-slash"></i>
                <p>Ative o método API e salve a API Key.</p>
            </div>
        <?php else: ?>
            <form class="mix-consulta-form" data-mix-consulta>
                <div class="mix-config-grid">
                    <label class="field">
                        <span>Tipo</span>
                        <select name="tipo">
                            <option value="pis">PIS / COFINS</option>
                            <option value="icms">ICMS (v2)</option>
                            <option value="cbs_ibs">CBS / IBS</option>
                        </select>
                    </label>
                    <label class="field">
                        <span>EAN</span>
                        <input type="text" name="ean" placeholder="Código de barras">
                    </label>
                    <label class="field mix-span-2">
                        <span>Descrição</span>
                        <input type="text" name="descricao" placeholder="Se sem EAN">
                    </label>
                </div>
                <div class="mix-actions">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i> Consultar</button>
                    <span class="muted" data-mix-consulta-meta></span>
                </div>
                <pre class="mix-json" data-mix-consulta-result hidden></pre>
            </form>
        <?php endif; ?>
    </div>
</section>

<script>
(() => {
    const methods = document.getElementById('mix-methods');
    const apiFields = document.querySelector('[data-mix-api-fields]');
    const syncMethodUi = () => {
        if (!methods || !apiFields) return;
        apiFields.hidden = methods.value === 'database';
    };
    methods?.addEventListener('change', syncMethodUi);
    syncMethodUi();

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const api = async (action, body = {}) => {
        const res = await fetch(`api.php?action=${encodeURIComponent(action)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body),
        });
        return res.json();
    };
    document.querySelector('[data-mix-test-api]')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        const out = document.querySelector('[data-mix-test-result]');
        const form = document.getElementById('mix-config-form');
        btn.disabled = true;
        if (out) out.textContent = 'Testando…';
        const data = await api('mix_fiscal_test_api', {
            api_base_url: form?.api_base_url?.value,
            api_key: form?.api_key?.value,
        });
        btn.disabled = false;
        if (out) {
            out.textContent = data.ok ? `OK · ${data.time_ms ?? 0} ms` : (data.error || 'Falha');
            out.style.color = data.ok ? 'var(--green)' : 'var(--red)';
        }
    });

    document.querySelector('[data-mix-consulta]')?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const form = ev.currentTarget;
        const meta = form.querySelector('[data-mix-consulta-meta]');
        const pre = form.querySelector('[data-mix-consulta-result]');
        meta.textContent = 'Consultando…';
        const data = await api('mix_fiscal_consulta', {
            tipo: form.tipo.value,
            ean: form.ean.value,
            descricao: form.descricao.value,
        });
        meta.textContent = data.ok ? `HTTP ${data.status} · ${data.time_ms} ms` : (data.error || 'Erro');
        if (pre) {
            pre.hidden = false;
            pre.textContent = JSON.stringify(data.data ?? data, null, 2);
        }
    });
})();
</script>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
