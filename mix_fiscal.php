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
    <div class="mix-step is-active">
        <span class="mix-step-num">1</span>
        <div>
            <strong>Confrontar</strong>
            <span class="muted">Sistema × Mix Fiscal</span>
        </div>
    </div>
    <div class="mix-step-sep"></div>
    <div class="mix-step">
        <span class="mix-step-num">2</span>
        <div>
            <strong>Ajustar sistema</strong>
            <span class="muted">Aplicar Mix → produtos (em breve)</span>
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
        <h3><i class="bi bi-subtract"></i> Passo 1 — Confronto sistema × Mix</h3>
        <div class="mix-actions">
            <label class="field-inline">
                <input type="checkbox" data-mix-only-div checked>
                <span>Só divergentes</span>
            </label>
            <button type="button" class="btn btn-primary btn-sm" data-mix-load-confronto>
                <i class="bi bi-arrow-repeat"></i> Confrontar
            </button>
        </div>
    </div>
    <p class="muted mix-hint">
        Visão geral com colunas <strong>Sistema</strong> e <strong>Mix</strong> para
        NCM, CEST, PIS, COFINS, alíquotas,
        <?php if (!empty($empresaAtual['is_simples'])): ?>
            CSOSN,
        <?php else: ?>
            ICMS,
        <?php endif; ?>
        reforma tributária, <strong>CBS</strong> e <strong>IBS</strong>.
        Passo 2 aplicará os valores do Mix no cadastro conforme o regime.
    </p>
    <div class="mix-resumo-chips" data-mix-resumo hidden></div>
    <div data-mix-confronto-wrap>
        <div class="empty-inline">
            <i class="bi bi-ui-checks"></i>
            <p>Clique em <strong>Confrontar</strong> para comparar a tributação do sistema com o Mix Fiscal.</p>
        </div>
    </div>
</section>

<section class="card">
    <div class="card-header">
        <h3><i class="bi bi-magic"></i> Passo 2 — Ajustar sistema com Mix Fiscal</h3>
        <span class="badge badge-soft">Em breve</span>
    </div>
    <div class="empty-inline">
        <i class="bi bi-shield-lock"></i>
        <p>
            Após o confronto, será possível aplicar os dados do Mix (<code>mxf_tmp_*</code> / API)
            em <code>produtos</code>, <strong>obedecendo o regime da empresa</strong>
            (Simples → CSOSN; Normal → CST/alíquotas ICMS).
        </p>
        <button type="button" class="btn btn-ghost btn-sm" disabled>
            <i class="bi bi-check2-all"></i> Aplicar ajustes (aguardando passo 1)
        </button>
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
    const fmt = (n, d = 2) => Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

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

    const cellSysMix = (a, b, { money = false, emptyBothOk = false } = {}) => {
        const blank = (v) => v === null || v === undefined || v === '';
        const sa = money
            ? (blank(a) ? '—' : fmt(a))
            : esc(blank(a) ? '—' : a);
        const sb = money
            ? (blank(b) ? '—' : fmt(b))
            : esc(blank(b) ? '—' : b);
        const bothEmpty = blank(a) && blank(b);
        const same = bothEmpty
            ? !!emptyBothOk
            : (money ? Number(a || 0) === Number(b || 0) : String(a ?? '') === String(b ?? ''));
        const cls = bothEmpty ? 'is-empty' : (same ? 'is-ok' : 'is-diff');
        return `<td class="mix-sys ${cls}">${sa}</td><td class="mix-mix ${cls}">${sb}</td>`;
    };
    const taxLabel = (cst, alq) => {
        const c = (cst || '').toString().trim();
        const hasAlq = alq !== null && alq !== undefined && alq !== '';
        if (!c && !hasAlq) return '';
        return `${c || '—'}/${hasAlq ? fmt(alq) : '—'}`;
    };
    const reformaLabel = (cclass, alq) => {
        const c = (cclass || '').toString().trim();
        const hasAlq = alq !== null && alq !== undefined && alq !== '' && Number(alq) !== 0;
        if (!c && !hasAlq) return '';
        return `${c || '—'}${hasAlq ? ' · ' + fmt(alq, 4) + '%' : ''}`;
    };

    document.querySelector('[data-mix-load-confronto]')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        const wrap = document.querySelector('[data-mix-confronto-wrap]');
        const chips = document.querySelector('[data-mix-resumo]');
        const cid = document.querySelector('#mix-connection')?.value
            || document.querySelector('[name="connection_id"]')?.value;
        const emp = document.querySelector('#mix-empresa')?.value
            || document.querySelector('[name="empresa_codigo"]')?.value;
        const only = document.querySelector('[data-mix-only-div]')?.checked ? '1' : '0';
        btn.disabled = true;
        wrap.innerHTML = '<div class="empty-inline"><p>Confrontando…</p></div>';
        const data = await api('mix_fiscal_confronto', {
            connection_id: Number(cid || 0),
            empresa_codigo: Number(emp || 0),
            limit: 100,
            somente_divergentes: only,
        });
        btn.disabled = false;
        if (!data.ok) {
            wrap.innerHTML = `<div class="empty-inline"><p>${esc(data.error || 'Erro')}</p></div>`;
            chips.hidden = true;
            return;
        }
        const r = data.resumo || {};
        const regime = data.regime || {};
        chips.hidden = false;
        chips.innerHTML = `
            <span class="mix-chip"><strong>${(r.total_divergentes || 0).toLocaleString('pt-BR')}</strong> divergentes</span>
            <span class="mix-chip">NCM ${r.ncm || 0}</span>
            <span class="mix-chip">CEST ${r.cest || 0}</span>
            <span class="mix-chip">PIS ${r.pis || 0}</span>
            <span class="mix-chip">COFINS ${r.cofins || 0}</span>
            ${regime.is_simples ? `<span class="mix-chip">CSOSN ${r.csosn || 0}</span>` : `<span class="mix-chip">ICMS ${r.icms || 0}</span>`}
            <span class="mix-chip">Reforma ${r.reforma || 0}</span>
            <span class="mix-chip">CBS ${r.cbs || 0}</span>
            <span class="mix-chip">IBS ${r.ibs || 0}</span>
            <span class="mix-chip mix-chip-regime">${esc(regime.regime_label || '')}</span>
        `;
        if (!data.rows?.length) {
            wrap.innerHTML = `<div class="empty-inline"><i class="bi bi-check-circle"></i><p>Nenhuma divergência (total filtrado: ${data.total}).</p></div>`;
            return;
        }
        const isSimples = !!regime.is_simples;
        const groupIcms = isSimples
            ? `<th colspan="2">CSOSN</th>`
            : `<th colspan="2">ICMS alíq.</th><th colspan="2">ICMS base %</th>`;
        const subIcms = isSimples
            ? `<th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>`
            : `<th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>
               <th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>`;
        const rows = data.rows.map((row) => {
            const badges = (row.divergencias || []).map((d) => `<span class="mix-flag">${esc(d)}</span>`).join('');
            const icmsCols = isSimples
                ? cellSysMix(row.csosn_sistema, row.csosn_mix)
                : cellSysMix(row.icms_alq_sistema, row.icms_alq_mix, { money: true })
                    + cellSysMix(row.icms_base_sistema, row.icms_base_mix, { money: true });
            return `<tr class="${row.tem_divergencia ? 'is-div' : ''}">
                <td class="mix-prod">
                    <strong>${esc(row.codigo_produto)}</strong>
                    <div class="muted">${esc((row.descricao || '').slice(0, 42))}</div>
                    <div>${badges}</div>
                </td>
                ${cellSysMix(row.ncm_sistema, row.ncm_mix)}
                ${cellSysMix(row.cest_sistema, row.cest_mix)}
                ${cellSysMix(taxLabel(row.pis_cst_sistema, row.pis_alq_sistema), taxLabel(row.pis_cst_mix, row.pis_alq_mix))}
                ${cellSysMix(taxLabel(row.cofins_cst_sistema, row.cofins_alq_sistema), taxLabel(row.cofins_cst_mix, row.cofins_alq_mix))}
                ${icmsCols}
                ${cellSysMix(row.reforma_cst_sistema, row.reforma_cst_mix, { emptyBothOk: true })}
                ${cellSysMix(
                    reformaLabel(row.cbs_cclass_sistema, row.cbs_alq_sistema),
                    reformaLabel(row.cbs_cclass_mix, row.cbs_alq_mix),
                    { emptyBothOk: true }
                )}
                ${cellSysMix(
                    reformaLabel(row.ibs_cclass_sistema, row.ibs_alq_sistema || row.ibs_alq_uf_sistema),
                    reformaLabel(row.ibs_cclass_mix, row.ibs_alq_mix || row.ibs_alq_uf_mix),
                    { emptyBothOk: true }
                )}
            </tr>`;
        }).join('');
        const note = data.ibs_cbs_note
            ? `<p class="muted mix-ibs-note">${esc(data.ibs_cbs_note)}</p>`
            : '';
        wrap.innerHTML = `
            <p class="muted">Exibindo ${data.rows.length} de ${Number(data.total).toLocaleString('pt-BR')} · empresa ${esc(data.empresa?.NomeFantasia || data.empresa?.RazaoSocial || '')}</p>
            ${note}
            <div class="table-wrap mix-confronto-scroll">
                <table class="mix-table mix-confronto-table mix-confronto-dual">
                    <thead>
                        <tr class="mix-head-groups">
                            <th rowspan="2">Produto</th>
                            <th colspan="2">NCM</th>
                            <th colspan="2">CEST</th>
                            <th colspan="2">PIS</th>
                            <th colspan="2">COFINS</th>
                            ${groupIcms}
                            <th colspan="2">Reforma CST</th>
                            <th colspan="2">CBS</th>
                            <th colspan="2">IBS</th>
                        </tr>
                        <tr class="mix-head-sysmix">
                            <th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>
                            <th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>
                            <th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>
                            <th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>
                            ${subIcms}
                            <th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>
                            <th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>
                            <th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>`;
    });
})();
</script>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
