<?php
require __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/mix_fiscal.php';
require_login();

$config = mix_fiscal_config();
$mixOn = (int) ($config['enabled'] ?? 0) === 1;
$hasApi = mix_fiscal_has_method($config, 'api');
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

$mixConnId = (int) ($config['connection_id'] ?? 0);
$mixEmpId = (int) ($config['empresa_codigo'] ?? ($empresaAtual['Codigo'] ?? 0));
$isSimplesHint = !empty($empresaAtual['is_simples']);

$pageTitle = 'Consulta rápida';
$pageSubtitle = 'Mix Fiscal · tributação do produto';
$active = 'consulta_rapida';
require __DIR__ . '/app/partials/header.php';
?>

<section class="hero card af-hero">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-search"></i> Mix Fiscal API</span>
        <h2>Consulta rápida</h2>
        <p>
            Pesquise por <strong>código de barras</strong> ou <strong>descrição</strong> na API do Mix
            e veja a tributação exata do produto conforme o regime da empresa.
        </p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-upc-scan"></i></div>
    </div>
</section>

<section class="card cr-card">
    <div class="card-header">
        <h3><i class="bi bi-funnel"></i> Pesquisa</h3>
        <?php if (!$mixOn || !$hasApi): ?>
            <a href="mix_fiscal.php" class="btn btn-soft btn-sm"><i class="bi bi-gear"></i> Configurar API</a>
        <?php endif; ?>
    </div>

    <?php if (!$mixOn || !$hasApi): ?>
        <div class="empty-inline">
            <i class="bi bi-cloud-slash"></i>
            <p>Ative a integração Mix Fiscal com método <strong>API</strong> (ou Ambos) e salve a API Key.</p>
        </div>
    <?php else: ?>
        <form class="cr-form" data-cr-form>
            <div class="cr-filters">
                <label class="field">
                    <span>Conexão</span>
                    <select data-cr-connection>
                        <option value="">Selecione…</option>
                        <?php foreach ($connections as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= $mixConnId === (int) $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['name']) ?> (<?= e($c['database_name']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field">
                    <span>Empresa (regime)</span>
                    <select data-cr-empresa>
                        <?php foreach ($empresas as $e): ?>
                            <?php
                            $nome = $e['NomeFantasia'] ?: $e['RazaoSocial'];
                            $cnpj = format_cnpj((string) ($e['CNPJ'] ?? ''));
                            $label = ($cnpj !== '' ? $cnpj . ' · ' : '') . $nome . ' · ' . ($e['regime_label'] ?? '');
                            ?>
                            <option value="<?= (int) $e['Codigo'] ?>"
                                data-regime="<?= e($e['regime'] ?? '') ?>"
                                data-regime-label="<?= e($e['regime_label'] ?? '') ?>"
                                <?= $mixEmpId === (int) $e['Codigo'] ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field cr-busca-field">
                    <span>Código de barras ou descrição</span>
                    <div class="search-box cr-search">
                        <i class="bi bi-search"></i>
                        <input type="search" data-cr-busca placeholder="Ex.: 7891000100103 ou COCA COLA…" autocomplete="off" required>
                    </div>
                </label>
                <div class="cr-actions">
                    <button type="submit" class="btn btn-primary" data-cr-submit>
                        <i class="bi bi-search"></i> Pesquisar
                    </button>
                    <span class="muted" data-cr-meta></span>
                </div>
            </div>
            <p class="muted cr-hint" data-cr-regime>
                Regime atual:
                <strong><?= e($empresaAtual['regime_label'] ?? '—') ?></strong>
                · a consulta ICMS usa o CNPJ da empresa selecionada.
            </p>
        </form>
    <?php endif; ?>
</section>

<section class="card cr-results-card" data-cr-results-card>
    <div class="card-header">
        <h3><i class="bi bi-table"></i> Tributação Mix</h3>
        <span class="muted" data-cr-count></span>
    </div>
    <div data-cr-wrap>
        <div class="empty-inline">
            <i class="bi bi-upc"></i>
            <p>Informe o código de barras ou a descrição e pesquise.</p>
        </div>
    </div>
</section>

<script>
(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const api = async (action, body = {}) => {
        const res = await fetch(`api.php?action=${encodeURIComponent(action)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body),
        });
        return res.json();
    };
    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
    const fmt = (v, digits = 2) => {
        if (v === null || v === undefined || v === '') return '—';
        const n = Number(v);
        if (Number.isNaN(n)) return esc(v);
        return n.toLocaleString('pt-BR', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    };
    const cell = (v) => {
        const s = String(v ?? '').trim();
        return s === '' ? '<td class="is-empty">—</td>' : `<td>${esc(s)}</td>`;
    };
    const cellNum = (v) => {
        if (v === null || v === undefined || v === '') return '<td class="is-empty num">—</td>';
        return `<td class="num">${fmt(v)}</td>`;
    };

    const connSelect = document.querySelector('[data-cr-connection]');
    const empSelect = document.querySelector('[data-cr-empresa]');
    const buscaInput = document.querySelector('[data-cr-busca]');
    const form = document.querySelector('[data-cr-form]');
    const wrap = document.querySelector('[data-cr-wrap]');
    const meta = document.querySelector('[data-cr-meta]');
    const countEl = document.querySelector('[data-cr-count]');
    const regimeEl = document.querySelector('[data-cr-regime]');
    const btn = document.querySelector('[data-cr-submit]');

    const syncRegimeHint = () => {
        const opt = empSelect?.selectedOptions?.[0];
        if (!regimeEl || !opt) return;
        const label = opt.getAttribute('data-regime-label') || '—';
        regimeEl.innerHTML = `Regime atual: <strong>${esc(label)}</strong> · a consulta ICMS usa o CNPJ da empresa selecionada.`;
    };

    const loadEmpresas = async () => {
        const cid = Number(connSelect?.value || 0);
        if (!cid || !empSelect) return;
        empSelect.innerHTML = '<option value="">Carregando…</option>';
        const data = await api('mix_fiscal_empresas', { connection_id: cid });
        if (!data.ok) {
            empSelect.innerHTML = `<option value="">${esc(data.error || 'Erro')}</option>`;
            return;
        }
        empSelect.innerHTML = (data.empresas || []).map((e) => {
            const nome = e.NomeFantasia || e.RazaoSocial || '';
            const cnpj = String(e.CNPJ || '').replace(/\D/g, '');
            const cnpjFmt = cnpj.length === 14
                ? cnpj.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5')
                : cnpj;
            const label = `${cnpjFmt ? cnpjFmt + ' · ' : ''}${nome} · ${e.regime_label || ''}`;
            return `<option value="${esc(e.Codigo)}" data-regime="${esc(e.regime || '')}" data-regime-label="${esc(e.regime_label || '')}">${esc(label)}</option>`;
        }).join('') || '<option value="">Nenhuma empresa</option>';
        syncRegimeHint();
    };

    const renderGrid = (data) => {
        const rows = data.rows || [];
        const regime = data.regime || {};
        const isSimples = !!regime.is_simples;
        if (countEl) {
            countEl.textContent = rows.length
                ? `${rows.length.toLocaleString('pt-BR')} produto(s)`
                : 'Nenhum resultado';
        }
        if (!rows.length) {
            wrap.innerHTML = `<div class="empty-inline"><i class="bi bi-emoji-neutral"></i><p>Nenhum produto encontrado na API Mix.</p></div>`;
            return;
        }

        const icmsHead = isSimples
            ? '<th>CSOSN</th><th>CST ICMS</th><th>Alíq. ICMS</th>'
            : '<th>CST ICMS</th><th>Alíq. ICMS</th><th>Base %</th><th>ST %</th><th>MVA</th>';

        const body = rows.map((r) => {
            const img = r.imagem
                ? `<img src="${esc(r.imagem)}" alt="" class="cr-thumb" loading="lazy">`
                : '';
            const descExtra = r.descricao_externa && r.descricao_externa !== r.descricao
                ? `<div class="muted">${esc(String(r.descricao_externa).slice(0, 60))}</div>`
                : '';
            const icmsCols = isSimples
                ? `${cell(r.csosn)}${cell(r.cst_icms)}${cellNum(r.aliq_icms)}`
                : `${cell(r.cst_icms)}${cellNum(r.aliq_icms)}${cellNum(r.base_icms)}${cellNum(r.aliq_st)}${cellNum(r.mva)}`;
            const cbs = [r.cbs_cclass, r.cbs_alq != null ? fmt(r.cbs_alq, 4) + '%' : ''].filter(Boolean).join(' · ') || '—';
            const ibs = [
                r.ibs_alq != null ? `UF ${fmt(r.ibs_alq, 4)}%` : '',
                r.ibs_alq_mun != null ? `Mun ${fmt(r.ibs_alq_mun, 4)}%` : '',
            ].filter(Boolean).join(' · ') || '—';
            return `<tr>
                <td class="cr-prod">
                    <div class="cr-prod-inner">
                        ${img}
                        <div>
                            <strong>${esc(r.codigo || '—')}</strong>
                            <div class="muted">${esc((r.descricao || '').slice(0, 48))}</div>
                            ${r.ean ? `<div class="muted mono">${esc(r.ean)}</div>` : ''}
                            ${descExtra}
                        </div>
                    </div>
                </td>
                ${cell(r.ncm)}
                ${cell(r.cest)}
                ${cell(r.pis_cst)}
                ${cellNum(r.pis_alq)}
                ${cell(r.cofins_cst)}
                ${cellNum(r.cofins_alq)}
                ${cell(r.natureza)}
                ${icmsCols}
                ${cell(r.reforma_cst)}
                <td>${esc(cbs)}</td>
                <td>${esc(ibs)}</td>
                ${cellNum(r.is_alq)}
            </tr>`;
        }).join('');

        const empNome = data.empresa?.NomeFantasia || data.empresa?.RazaoSocial || '';
        wrap.innerHTML = `
            <p class="muted cr-result-meta">
                Empresa <strong>${esc(empNome)}</strong>
                · regime <strong>${esc(regime.regime_label || '')}</strong>
                ${data.meta?.time_ms != null ? ` · ${esc(data.meta.time_ms)} ms` : ''}
            </p>
            <div class="table-wrap mix-confronto-scroll">
                <table class="mix-table cr-table">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th>NCM</th>
                            <th>CEST</th>
                            <th>PIS CST</th>
                            <th>PIS %</th>
                            <th>COFINS CST</th>
                            <th>COFINS %</th>
                            <th>Natureza</th>
                            ${icmsHead}
                            <th>Reforma CST</th>
                            <th>CBS</th>
                            <th>IBS</th>
                            <th>IS %</th>
                        </tr>
                    </thead>
                    <tbody>${body}</tbody>
                </table>
            </div>`;
    };

    form?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const busca = String(buscaInput?.value || '').trim();
        if (!busca) return;
        if (btn) btn.disabled = true;
        if (meta) meta.textContent = 'Consultando API Mix…';
        wrap.innerHTML = '<div class="empty-inline"><p>Consultando PIS, ICMS e CBS/IBS…</p></div>';
        const data = await api('mix_fiscal_consulta_rapida', {
            connection_id: Number(connSelect?.value || 0),
            empresa_codigo: Number(empSelect?.value || 0),
            busca,
        });
        if (btn) btn.disabled = false;
        if (!data.ok) {
            if (meta) meta.textContent = data.error || 'Erro';
            wrap.innerHTML = `<div class="empty-inline"><i class="bi bi-exclamation-triangle"></i><p>${esc(data.error || 'Erro')}</p></div>`;
            if (countEl) countEl.textContent = '';
            return;
        }
        if (meta) {
            const m = data.meta || {};
            meta.textContent = `OK · ${m.time_ms ?? 0} ms · PIS ${m.pis_ok ? '✓' : '—'} · ICMS ${m.icms_ok ? '✓' : '—'} · CBS ${m.cbs_ok ? '✓' : '—'}`;
        }
        renderGrid(data);
    });

    connSelect?.addEventListener('change', loadEmpresas);
    empSelect?.addEventListener('change', syncRegimeHint);
    syncRegimeHint();
})();
</script>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
