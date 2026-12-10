<?php
/**
 * Painel de confronto Sistema × Mix (visão geral).
 * Espera: $connections, $empresas, $config, $empresaAtual
 */
$mixConnId = (int) ($config['connection_id'] ?? 0);
$mixEmpId = (int) ($config['empresa_codigo'] ?? ($empresaAtual['Codigo'] ?? 0));
$isSimplesHint = !empty($empresaAtual['is_simples']);
$isPresumidoHint = !empty($empresaAtual['is_presumido']);
?>
<section class="card mix-confronto-card">
    <div class="card-header">
        <h3><i class="bi bi-subtract"></i> Confronto sistema × Mix Fiscal</h3>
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

    <div class="mix-confronto-filters">
        <label class="field">
            <span>Conexão</span>
            <select id="mix-connection" data-mix-connection>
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
            <select id="mix-empresa" data-mix-empresa>
                <?php foreach ($empresas as $e): ?>
                    <?php
                    $mixEmpNome = $e['NomeFantasia'] ?: $e['RazaoSocial'];
                    $mixEmpCnpj = format_cnpj((string) ($e['CNPJ'] ?? ''));
                    $mixEmpLabel = ($mixEmpCnpj !== '' ? $mixEmpCnpj . ' · ' : '') . $mixEmpNome . ' · CRT ' . $e['CRT'] . ' · ' . $e['regime_label'];
                    ?>
                    <option value="<?= (int) $e['Codigo'] ?>" <?= $mixEmpId === (int) $e['Codigo'] ? 'selected' : '' ?>>
                        <?= e($mixEmpLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>

    <p class="muted mix-hint">
        Colunas <strong>Sistema</strong> e <strong>Mix</strong>: NCM, CEST, PIS, COFINS,
        <?php if ($isSimplesHint): ?>
            <strong>CSOSN</strong>, <strong>IPI</strong>
            (<code>CST_Simples</code>, <code>Cst_*_Simples</code>),
        <?php elseif ($isPresumidoHint): ?>
            <strong>ICMS</strong>, <strong>CF</strong> (<code>CodigoCF</code>),
            PIS/COFINS LP (<code>Cst_*_LP</code> / <code>Aliq_*_LP</code>),
        <?php else: ?>
            <strong>ICMS</strong>, <strong>CF</strong>,
        <?php endif; ?>
        reforma, <strong>CBS</strong>, <strong>IBS</strong> e <strong>IS</strong>.
        Clique nos chips para listar só aquele tipo de divergência.
    </p>
    <div class="mix-resumo-chips" data-mix-resumo hidden></div>
    <div class="mix-results-toolbar" data-mix-results-toolbar hidden>
        <div class="search-box mix-results-search">
            <i class="bi bi-search"></i>
            <input type="search" data-mix-busca placeholder="Pesquisar produto: código, descrição ou referência…" autocomplete="off">
        </div>
        <button type="button" class="btn btn-soft btn-sm" data-mix-busca-go title="Buscar no cadastro de produtos">
            <i class="bi bi-search"></i> Buscar
        </button>
        <button type="button" class="btn btn-soft btn-sm" data-mix-imgs-buscar title="Consulta url_imagem na API Mix (até 50 com EAN)">
            <i class="bi bi-image"></i> Buscar imagens Mix
        </button>
        <button type="button" class="btn btn-primary btn-sm" data-mix-imgs-importar hidden>
            <i class="bi bi-download"></i> Importar imagens
        </button>
        <button type="button" class="icon-btn mix-info-btn" data-mix-info-btn hidden title="Informações do confronto" aria-label="Informações">
            <i class="bi bi-exclamation-circle-fill"></i>
        </button>
        <span class="muted" data-mix-busca-count></span>
        <span class="muted" data-mix-imgs-meta></span>
    </div>
    <div class="mix-info-pop" data-mix-info-pop hidden></div>
    <div class="mix-apply-bar" data-mix-apply-bar hidden>
        <div class="mix-apply-fields">
            <span class="mix-apply-label">Corrigir:</span>
            <label class="field-inline"><input type="checkbox" data-mix-campo="all"> <span>Todos</span></label>
            <label class="field-inline"><input type="checkbox" data-mix-campo="ncm" checked> <span>NCM</span></label>
            <label class="field-inline"><input type="checkbox" data-mix-campo="cest" checked> <span>CEST</span></label>
            <label class="field-inline"><input type="checkbox" data-mix-campo="pis" checked> <span>PIS</span></label>
            <label class="field-inline"><input type="checkbox" data-mix-campo="cofins" checked> <span>COFINS</span></label>
            <label class="field-inline" data-mix-campo-wrap="csosn"><input type="checkbox" data-mix-campo="csosn" checked> <span>CSOSN</span></label>
            <label class="field-inline" data-mix-campo-wrap="icms"><input type="checkbox" data-mix-campo="icms" checked> <span>ICMS</span></label>
            <label class="field-inline"><input type="checkbox" data-mix-campo="natureza"> <span>Natureza</span></label>
            <label class="field-inline" title="Quando o Mix não trouxe CST, grava vazio no sistema (limpa PIS/COFINS)">
                <input type="checkbox" data-mix-aplicar-vazios>
                <span>Aplicar mesmo com Mix vazio</span>
            </label>
        </div>
        <div class="mix-apply-actions">
            <span class="muted" data-mix-sel-count>0 selecionados</span>
            <button type="button" class="btn btn-sm" data-mix-sel-all>Selecionar todos</button>
            <button type="button" class="btn btn-sm" data-mix-sel-none>Limpar</button>
            <button type="button" class="btn btn-primary btn-sm" data-mix-aplicar disabled>
                <i class="bi bi-check2-circle"></i> Aplicar correção
            </button>
        </div>
    </div>
    <div data-mix-confronto-wrap>
        <div class="empty-inline">
            <i class="bi bi-ui-checks"></i>
            <p>Clique em <strong>Confrontar</strong> para comparar a tributação do sistema com o Mix Fiscal.</p>
        </div>
    </div>
</section>

<section class="card" id="mix-passo2">
    <div class="card-header">
        <h3><i class="bi bi-journal-check"></i> Passo 2 — Produtos alterados</h3>
        <div class="mix-actions">
            <button type="button" class="btn btn-sm" data-mix-load-alteracoes>
                <i class="bi bi-arrow-repeat"></i> Atualizar lista
            </button>
        </div>
    </div>
    <p class="muted mix-hint" style="padding: 0 16px 8px">
        Após <strong>Aplicar correção</strong>, o resultado aparece aqui (log em <code>log_alteracao_produtos</code>).
    </p>
    <div data-mix-apply-result hidden></div>
    <div data-mix-alteracoes-wrap>
        <div class="empty-inline">
            <i class="bi bi-check2-square"></i>
            <p>Nenhuma alteração listada ainda. Aplique correções no confronto ou clique em <strong>Atualizar lista</strong>.</p>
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
    const fmt = (n, d = 2) => Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    const cellSysMix = (a, b, { money = false, emptyBothOk = false } = {}) => {
        const blank = (v) => v === null || v === undefined || v === '';
        const sa = money ? (blank(a) ? '—' : fmt(a)) : esc(blank(a) ? '—' : a);
        const sb = money ? (blank(b) ? '—' : fmt(b)) : esc(blank(b) ? '—' : b);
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
        if (!c && !hasAlq) return 'vazio';
        if (!c) return `vazio/${hasAlq ? fmt(alq) : '—'}`;
        return `${c}/${hasAlq ? fmt(alq) : '—'}`;
    };
    const reformaLabel = (cclass, alq) => {
        const c = (cclass || '').toString().trim();
        const hasAlq = alq !== null && alq !== undefined && alq !== '' && Number(alq) !== 0;
        if (!c && !hasAlq) return '';
        return `${c || '—'}${hasAlq ? ' · ' + fmt(alq, 4) + '%' : ''}`;
    };

    const empSelect = document.querySelector('[data-mix-empresa]');
    const connSelect = document.querySelector('[data-mix-connection]');
    const chipsEl = document.querySelector('[data-mix-resumo]');
    const wrap = document.querySelector('[data-mix-confronto-wrap]');
    const applyBar = document.querySelector('[data-mix-apply-bar]');
    const toolbar = document.querySelector('[data-mix-results-toolbar]');
    const infoBtn = document.querySelector('[data-mix-info-btn]');
    const infoPop = document.querySelector('[data-mix-info-pop]');
    const buscaInput = document.querySelector('[data-mix-busca]');
    const buscaCount = document.querySelector('[data-mix-busca-count]');
    const imgsMeta = document.querySelector('[data-mix-imgs-meta]');
    const btnImgsImportar = document.querySelector('[data-mix-imgs-importar]');
    const selCountEl = document.querySelector('[data-mix-sel-count]');
    const btnAplicar = document.querySelector('[data-mix-aplicar]');
    let activeFiltro = '';
    let lastResumo = null;
    let lastRegime = null;
    let lastRows = [];
    let lastDataMeta = { total: 0, empresa: '', campos: '', note: '', filtro: '' };
    let lastConfrontoCtx = { connection_id: 0, empresa_codigo: 0 };
    let lastApplyDesde = null;
    const alteracoesWrap = () => document.querySelector('[data-mix-alteracoes-wrap]');
    const applyResultEl = () => document.querySelector('[data-mix-apply-result]');

    const selectedCampos = () => {
        const all = document.querySelector('[data-mix-campo="all"]');
        if (all?.checked) return ['all'];
        return [...document.querySelectorAll('[data-mix-campo]:not([data-mix-campo="all"])')]
            .filter((el) => el.checked)
            .map((el) => el.getAttribute('data-mix-campo'));
    };

    const selectedCodigos = () =>
        [...document.querySelectorAll('[data-mix-row-check]:checked')]
            .map((el) => Number(el.value))
            .filter((n) => n > 0);

    const refreshSelUi = () => {
        const n = selectedCodigos().length;
        if (selCountEl) selCountEl.textContent = `${n} selecionado${n === 1 ? '' : 's'}`;
        if (btnAplicar) btnAplicar.disabled = n === 0 || selectedCampos().length === 0;
        const master = document.querySelector('[data-mix-check-all]');
        if (master) {
            const boxes = [...document.querySelectorAll('[data-mix-row-check]')];
            master.checked = boxes.length > 0 && boxes.every((b) => b.checked);
            master.indeterminate = boxes.some((b) => b.checked) && !master.checked;
        }
    };

    const syncCampoAll = () => {
        const all = document.querySelector('[data-mix-campo="all"]');
        if (!all) return;
        if (all.checked) {
            document.querySelectorAll('[data-mix-campo]:not([data-mix-campo="all"])').forEach((el) => {
                el.checked = true;
                el.disabled = true;
            });
        } else {
            document.querySelectorAll('[data-mix-campo]:not([data-mix-campo="all"])').forEach((el) => {
                el.disabled = false;
            });
        }
        refreshSelUi();
    };

    const syncRegimeCampos = (regime) => {
        const isSimples = !!regime?.is_simples;
        const wrapCsosn = document.querySelector('[data-mix-campo-wrap="csosn"]');
        const wrapIcms = document.querySelector('[data-mix-campo-wrap="icms"]');
        if (wrapCsosn) wrapCsosn.hidden = !isSimples;
        if (wrapIcms) wrapIcms.hidden = !!isSimples;
        const csosn = document.querySelector('[data-mix-campo="csosn"]');
        const icms = document.querySelector('[data-mix-campo="icms"]');
        if (csosn && !isSimples) csosn.checked = false;
        if (icms && isSimples) icms.checked = false;
    };

    connSelect?.addEventListener('change', async () => {
        const cid = Number(connSelect.value || 0);
        if (!cid || !empSelect) return;
        empSelect.innerHTML = '<option value="">Carregando…</option>';
        const data = await api('mix_fiscal_empresas', { connection_id: cid });
        if (!data.ok || !data.empresas?.length) {
            empSelect.innerHTML = '<option value="">Nenhuma empresa</option>';
            return;
        }
        const fmtCnpj = (c) => {
            const d = String(c || '').replace(/\D+/g, '');
            if (d.length !== 14) return String(c || '');
            return `${d.slice(0,2)}.${d.slice(2,5)}.${d.slice(5,8)}/${d.slice(8,12)}-${d.slice(12)}`;
        };
        empSelect.innerHTML = data.empresas.map((e) => {
            const nome = e.NomeFantasia || e.RazaoSocial || '';
            const cnpj = fmtCnpj(e.CNPJ);
            const label = (cnpj ? cnpj + ' · ' : '') + nome + ' · CRT ' + e.CRT + ' · ' + (e.regime_label || '');
            return `<option value="${esc(e.Codigo)}">${esc(label)}</option>`;
        }).join('');
    });

    const chipBtn = (filtro, label, count, isActive) => {
        const n = Number(count || 0);
        const disabled = filtro !== '' && filtro !== 'all' && n === 0;
        return `<button type="button" class="mix-chip ${isActive ? 'is-active' : ''} ${disabled ? 'is-disabled' : ''}"
            data-mix-filtro="${esc(filtro)}" ${disabled ? 'disabled' : ''} title="Filtrar divergências de ${esc(label)}">
            ${filtro === '' || filtro === 'all' ? `<strong>${n.toLocaleString('pt-BR')}</strong> ${esc(label)}` : `${esc(label)} <strong>${n.toLocaleString('pt-BR')}</strong>`}
        </button>`;
    };

    const renderChips = (r, regime, filtro) => {
        if (!chipsEl) return;
        chipsEl.hidden = false;
        const active = filtro || '';
        chipsEl.innerHTML = [
            chipBtn('all', 'divergentes', r.total_divergentes || 0, active === ''),
            chipBtn('ncm', 'NCM', r.ncm, active === 'ncm'),
            chipBtn('cest', 'CEST', r.cest, active === 'cest'),
            chipBtn('pis', 'PIS', r.pis, active === 'pis'),
            chipBtn('cofins', 'COFINS', r.cofins, active === 'cofins'),
            regime.is_simples
                ? chipBtn('csosn', 'CSOSN', r.csosn, active === 'csosn') + chipBtn('ipi', 'IPI', r.ipi, active === 'ipi')
                : chipBtn('icms', 'ICMS', r.icms, active === 'icms'),
            chipBtn('reforma', 'Reforma', r.reforma, active === 'reforma'),
            chipBtn('cbs', 'CBS', r.cbs, active === 'cbs'),
            chipBtn('ibs', 'IBS', r.ibs, active === 'ibs'),
            chipBtn('is', 'IS', r.is, active === 'is'),
            `<span class="mix-chip mix-chip-regime">${esc(regime.regime_label || '')}</span>`,
        ].join('');
    };

    const syncInfoPop = () => {
        const parts = [];
        if (lastDataMeta.campos) parts.push(`<div><strong>Campos do sistema</strong><p>${esc(lastDataMeta.campos)}</p></div>`);
        if (lastDataMeta.note) parts.push(`<div><strong>CBS / IBS</strong><p>${esc(lastDataMeta.note)}</p></div>`);
        if (infoBtn) infoBtn.hidden = !parts.length;
        if (infoPop) {
            infoPop.hidden = true;
            infoPop.innerHTML = parts.length
                ? `<div class="mix-info-pop-inner">${parts.join('')}<button type="button" class="btn btn-ghost btn-sm" data-mix-info-close>Fechar</button></div>`
                : '';
        }
    };

    const syncImportBar = () => {
        const n = document.querySelectorAll('[data-mix-img-check]:checked').length;
        if (btnImgsImportar) {
            btnImgsImportar.hidden = n === 0;
            btnImgsImportar.innerHTML = `<i class="bi bi-download"></i> Importar imagens (${n})`;
        }
    };

    const thumbHtml = (row) => {
        const cid = Number(lastConfrontoCtx.connection_id || 0);
        const sysId = Number(row.imagem_sistema_id || 0);
        const mixUrl = String(row.imagem_mix_url || '').trim();
        let src = '';
        let title = '';
        if (sysId > 0) {
            src = `produto_imagem.php?id=${sysId}&c=${cid}`;
            title = 'Imagem no MyCommerce';
        } else if (mixUrl) {
            src = mixUrl;
            title = 'Imagem Mix Fiscal';
        }
        if (!src) {
            return `<div class="mix-thumb mix-thumb-empty" title="Sem imagem"><i class="bi bi-image"></i></div>`;
        }
        return `<img class="mix-thumb" src="${esc(src)}" alt="" loading="lazy" title="${esc(title)}" referrerpolicy="no-referrer">`;
    };

    const paintRows = (rows) => {
        const regime = lastRegime || {};
        const isSimples = !!regime.is_simples;
        const groupIcms = isSimples
            ? `<th colspan="2">CSOSN</th><th colspan="2">ICMS alíq.</th><th colspan="2">ICMS base %</th><th colspan="2">IPI</th>`
            : `<th colspan="2">ICMS alíq.</th><th colspan="2">ICMS base %</th><th colspan="2">CF</th>`;
        const subPair = `<th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>`;
        const subIcms = isSimples ? `${subPair}${subPair}${subPair}${subPair}` : `${subPair}${subPair}${subPair}`;
        const body = rows.map((row) => {
            const badges = (row.divergencias || []).map((d) => `<span class="mix-flag">${esc(d)}</span>`).join('');
            const ref = row.referencia ? `<div class="muted">Ref: ${esc(row.referencia)}</div>` : '';
            const mixUrl = String(row.imagem_mix_url || '').trim();
            const canImport = !!mixUrl;
            const checked = canImport && !row.tem_imagem_sistema ? ' checked' : '';
            const importCell = canImport
                ? `<label class="mix-img-flag" title="Importar imagem Mix para imgprodutos">
                        <input type="checkbox" data-mix-img-check value="${esc(row.codigo_produto)}" data-mix-img-url="${esc(mixUrl)}" data-mix-img-ean="${esc(row.codigo_barras || '')}"${checked}>
                        <span>Importar</span>
                   </label>`
                : `<span class="muted">—</span>`;
            const icmsCols = isSimples
                ? cellSysMix(row.csosn_sistema, row.csosn_mix)
                    + cellSysMix(row.icms_alq_sistema, row.icms_alq_mix, { money: true })
                    + cellSysMix(row.icms_base_sistema, row.icms_base_mix, { money: true })
                    + cellSysMix(taxLabel(row.ipi_cst_sistema, row.ipi_alq_sistema), taxLabel(row.ipi_cst_mix, row.ipi_alq_mix), { emptyBothOk: true })
                : cellSysMix(row.icms_alq_sistema, row.icms_alq_mix, { money: true })
                    + cellSysMix(row.icms_base_sistema, row.icms_base_mix, { money: true })
                    + cellSysMix(row.cf_sistema, row.cf_mix, { emptyBothOk: true });
            const cod = esc(row.codigo_produto);
            const hay = [row.codigo_produto, row.descricao, row.referencia, row.codigo_barras].map((v) => String(v ?? '')).join(' ').toLowerCase();
            return `<tr class="${row.tem_divergencia ? 'is-div' : ''}" data-flags="${esc((row.divergencias || []).join(','))}" data-mix-cod="${cod}" data-mix-hay="${esc(hay)}">
                <td class="mix-check">
                    <input type="checkbox" data-mix-row-check value="${cod}" aria-label="Selecionar produto ${cod}">
                </td>
                <td class="mix-img-col">${thumbHtml(row)}</td>
                <td class="mix-prod">
                    <strong>${cod}</strong>
                    <div class="muted">${esc((row.descricao || '').slice(0, 42))}</div>
                    ${ref}
                    <div>${badges}</div>
                </td>
                <td class="mix-img-flag-col">${importCell}</td>
                ${cellSysMix(row.ncm_sistema, row.ncm_mix)}
                ${cellSysMix(row.cest_sistema, row.cest_mix)}
                ${cellSysMix(taxLabel(row.pis_cst_sistema, row.pis_alq_sistema), taxLabel(row.pis_cst_mix, row.pis_alq_mix))}
                ${cellSysMix(taxLabel(row.cofins_cst_sistema, row.cofins_alq_sistema), taxLabel(row.cofins_cst_mix, row.cofins_alq_mix))}
                ${icmsCols}
                ${cellSysMix(row.reforma_cst_sistema, row.reforma_cst_mix, { emptyBothOk: true })}
                ${cellSysMix(reformaLabel(row.cbs_cclass_sistema, row.cbs_alq_sistema), reformaLabel(row.cbs_cclass_mix, row.cbs_alq_mix), { emptyBothOk: true })}
                ${cellSysMix(reformaLabel(row.ibs_cclass_sistema, row.ibs_alq_sistema || row.ibs_alq_uf_sistema), reformaLabel(row.ibs_cclass_mix, row.ibs_alq_mix || row.ibs_alq_uf_mix), { emptyBothOk: true })}
                ${cellSysMix(reformaLabel(row.is_cclass_sistema || row.is_cst_sistema, row.is_alq_sistema), reformaLabel(row.is_cclass_mix || row.is_cst_mix, row.is_alq_mix), { emptyBothOk: true })}
            </tr>`;
        }).join('');
        const filtroLabel = lastDataMeta.filtro ? ` · filtro <strong>${esc(String(lastDataMeta.filtro).toUpperCase())}</strong>` : '';
        wrap.innerHTML = `
            <p class="muted">Exibindo ${rows.length.toLocaleString('pt-BR')} de ${Number(lastDataMeta.total).toLocaleString('pt-BR')} · empresa ${esc(lastDataMeta.empresa)}${filtroLabel}</p>
            <div class="table-wrap mix-confronto-scroll">
                <table class="mix-table mix-confronto-table mix-confronto-dual">
                    <thead>
                        <tr class="mix-head-groups">
                            <th rowspan="2" class="mix-check">
                                <input type="checkbox" data-mix-check-all title="Selecionar todos visíveis">
                            </th>
                            <th rowspan="2">Img</th>
                            <th rowspan="2">Produto</th>
                            <th rowspan="2">Importar img</th>
                            <th colspan="2">NCM</th>
                            <th colspan="2">CEST</th>
                            <th colspan="2">PIS</th>
                            <th colspan="2">COFINS</th>
                            ${groupIcms}
                            <th colspan="2">Reforma CST</th>
                            <th colspan="2">CBS</th>
                            <th colspan="2">IBS</th>
                            <th colspan="2">IS</th>
                        </tr>
                        <tr class="mix-head-sysmix">
                            ${subPair}${subPair}${subPair}${subPair}
                            ${subIcms}
                            ${subPair}${subPair}${subPair}${subPair}
                        </tr>
                    </thead>
                    <tbody>${body || `<tr><td colspan="24" class="empty-row">Nenhum produto na lista filtrada.</td></tr>`}</tbody>
                </table>
            </div>`;
        refreshSelUi();
        syncImportBar();
    };

    const filterLocalRows = (term = '') => {
        const q = term.trim().toLowerCase();
        const rows = q
            ? lastRows.filter((row) => {
                const hay = [row.codigo_produto, row.descricao, row.referencia, row.codigo_barras].join(' ').toLowerCase();
                return hay.includes(q);
            })
            : lastRows;
        if (buscaCount) {
            buscaCount.textContent = q
                ? `${rows.length.toLocaleString('pt-BR')} de ${lastRows.length.toLocaleString('pt-BR')}`
                : `${lastRows.length.toLocaleString('pt-BR')} na tela`;
        }
        paintRows(rows);
    };

    const renderTable = (data) => {
        const r = data.resumo || lastResumo || {};
        const regime = data.regime || lastRegime || {};
        const filtro = data.filtro || '';
        const isSimples = !!regime.is_simples;
        const isPresumido = !!regime.is_presumido || regime.regime === 'presumido';
        const regimeNome = isSimples ? 'Simples' : (isPresumido ? 'Presumido' : 'Real');
        lastResumo = r;
        lastRegime = regime;
        lastRows = data.rows || [];
        activeFiltro = filtro;
        lastConfrontoCtx = {
            connection_id: Number(connSelect?.value || 0),
            empresa_codigo: Number(data.empresa?.Codigo || empSelect?.value || 0),
        };
        lastDataMeta = {
            total: data.total || 0,
            empresa: data.empresa?.NomeFantasia || data.empresa?.RazaoSocial || '',
            campos: r.campos_sistema ? `Sistema (${regimeNome}): ${r.campos_sistema}` : '',
            note: data.ibs_cbs_note || '',
            filtro,
        };
        renderChips(r, regime, filtro);
        syncRegimeCampos(regime);
        if (applyBar) applyBar.hidden = !lastRows.length;
        if (toolbar) toolbar.hidden = false;
        syncInfoPop();

        if (!data.rows?.length) {
            const tipo = filtro ? filtro.toUpperCase() : 'divergência';
            wrap.innerHTML = `<div class="empty-inline"><i class="bi bi-check-circle"></i><p>Nenhuma divergência de <strong>${esc(tipo)}</strong> (total: ${Number(data.total || 0).toLocaleString('pt-BR')}).</p></div>`;
            if (buscaCount) buscaCount.textContent = '0 na tela';
            refreshSelUi();
            return;
        }
        filterLocalRows(buscaInput?.value || '');
        buscaInput?.focus();
    };

    const loadConfronto = async (filtro = '', { keepBusca = true, forceBusca = null } = {}) => {
        const btn = document.querySelector('[data-mix-load-confronto]');
        const cid = connSelect?.value || document.querySelector('#mix-connection')?.value || '';
        const emp = empSelect?.value || document.querySelector('#mix-empresa')?.value || '';
        const only = document.querySelector('[data-mix-only-div]')?.checked ? '1' : '0';
        const f = (filtro === 'all') ? '' : (filtro || '');
        const busca = forceBusca !== null
            ? String(forceBusca)
            : (keepBusca ? String(buscaInput?.value || '').trim() : '');
        if (btn) btn.disabled = true;
        wrap.innerHTML = '<div class="empty-inline"><p>Confrontando…</p></div>';
        if (applyBar) applyBar.hidden = true;
        if (toolbar && !keepBusca) toolbar.hidden = true;
        const data = await api('mix_fiscal_confronto', {
            connection_id: Number(cid || 0),
            empresa_codigo: Number(emp || 0),
            limit: 200,
            somente_divergentes: only,
            filtro: f,
            busca,
        });
        if (btn) btn.disabled = false;
        if (!data.ok) {
            wrap.innerHTML = `<div class="empty-inline"><p>${esc(data.error || 'Erro')}</p></div>`;
            if (chipsEl) chipsEl.hidden = true;
            if (toolbar) toolbar.hidden = false;
            return;
        }
        renderTable(data);
    };

    const runBusca = () => {
        const q = String(buscaInput?.value || '').trim();
        if (!q) {
            filterLocalRows('');
            return;
        }
        // Se já está na lista carregada, só filtra; senão busca no cadastro
        const localHits = lastRows.filter((row) => {
            const hay = [row.codigo_produto, row.descricao, row.referencia, row.codigo_barras].join(' ').toLowerCase();
            return hay.includes(q.toLowerCase());
        });
        if (localHits.length) {
            filterLocalRows(q);
            return;
        }
        loadConfronto(activeFiltro || '', { keepBusca: true, forceBusca: q });
    };

    document.querySelector('[data-mix-load-confronto]')?.addEventListener('click', () => loadConfronto(activeFiltro || '', { keepBusca: false, forceBusca: '' }));

    chipsEl?.addEventListener('click', (ev) => {
        const chip = ev.target.closest('[data-mix-filtro]');
        if (!chip || chip.disabled) return;
        const f = chip.getAttribute('data-mix-filtro') || '';
        loadConfronto(f === activeFiltro ? 'all' : f, { keepBusca: true });
    });

    document.querySelector('[data-mix-busca-go]')?.addEventListener('click', runBusca);
    buscaInput?.addEventListener('keydown', (ev) => {
        if (ev.key === 'Enter') {
            ev.preventDefault();
            runBusca();
        }
    });
    buscaInput?.addEventListener('input', () => {
        const q = String(buscaInput.value || '').trim();
        if (!q) filterLocalRows('');
        else if (lastRows.length) filterLocalRows(q);
    });

    infoBtn?.addEventListener('click', (ev) => {
        ev.stopPropagation();
        if (infoPop) infoPop.hidden = !infoPop.hidden;
    });
    infoPop?.addEventListener('click', (ev) => {
        if (ev.target.closest('[data-mix-info-close]')) infoPop.hidden = true;
    });
    document.addEventListener('click', (ev) => {
        if (!infoPop || infoPop.hidden) return;
        if (ev.target.closest('[data-mix-info-btn], [data-mix-info-pop]')) return;
        infoPop.hidden = true;
    });

    wrap?.addEventListener('change', (ev) => {
        const t = ev.target;
        if (!(t instanceof HTMLInputElement)) return;
        if (t.matches('[data-mix-check-all]')) {
            document.querySelectorAll('[data-mix-row-check]').forEach((b) => { b.checked = t.checked; });
        }
        if (t.matches('[data-mix-check-all], [data-mix-row-check]')) refreshSelUi();
        if (t.matches('[data-mix-img-check]')) syncImportBar();
    });

    document.querySelector('[data-mix-imgs-buscar]')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        if (!lastRows.length) return;
        const q = String(buscaInput?.value || '').trim().toLowerCase();
        const visible = q
            ? lastRows.filter((row) => [row.codigo_produto, row.descricao, row.referencia, row.codigo_barras]
                .join(' ').toLowerCase().includes(q))
            : lastRows;
        const candidatos = visible
            .filter((r) => String(r.codigo_barras || '').replace(/\D+/g, '').length >= 8)
            .slice(0, 50)
            .map((r) => ({ codigo: r.codigo_produto, codigo_barras: r.codigo_barras }));
        if (!candidatos.length) {
            if (imgsMeta) imgsMeta.textContent = 'Nenhum produto com EAN na lista.';
            return;
        }
        btn.disabled = true;
        if (imgsMeta) imgsMeta.textContent = `Consultando imagens Mix (${candidatos.length})…`;
        const data = await api('mix_fiscal_imagens_buscar', { produtos: candidatos });
        btn.disabled = false;
        if (!data.ok) {
            if (imgsMeta) imgsMeta.textContent = data.error || 'Falha ao buscar imagens';
            return;
        }
        const map = data.map || {};
        let hit = 0;
        lastRows = lastRows.map((row) => {
            const key = String(row.codigo_produto);
            const ean = String(row.codigo_barras || '').replace(/\D+/g, '');
            const found = map[key] || (ean ? map['ean:' + ean] : null);
            if (found?.url) {
                hit++;
                return { ...row, imagem_mix_url: found.url };
            }
            return row;
        });
        if (imgsMeta) {
            const m = data.meta || {};
            imgsMeta.textContent = `${hit} com foto Mix · ${m.consultadas || 0} EANs consultados`;
        }
        filterLocalRows(buscaInput?.value || '');
    });

    btnImgsImportar?.addEventListener('click', async () => {
        const checks = [...document.querySelectorAll('[data-mix-img-check]:checked')];
        if (!checks.length) return;
        const itens = checks.map((el) => ({
            codigo: el.value,
            url: el.getAttribute('data-mix-img-url') || '',
            ean: el.getAttribute('data-mix-img-ean') || '',
        })).filter((i) => i.url);
        if (!itens.length) return;
        btnImgsImportar.disabled = true;
        if (imgsMeta) imgsMeta.textContent = `Importando ${itens.length} imagem(ns)…`;
        const data = await api('mix_fiscal_imagens_importar', {
            connection_id: Number(lastConfrontoCtx.connection_id || 0),
            itens,
            substituir: false,
        });
        btnImgsImportar.disabled = false;
        if (imgsMeta) {
            const errs = (data.erros || []).slice(0, 2).join(' · ');
            imgsMeta.textContent = data.ok
                ? `Importadas ${data.importados || 0} · puladas ${data.pulados || 0}${errs ? ' · ' + errs : ''}`
                : (data.erros?.[0] || 'Falha na importação');
        }
        const byCod = {};
        (data.rows || []).forEach((r) => { byCod[String(r.codigo)] = r; });
        lastRows = lastRows.map((row) => {
            const upd = byCod[String(row.codigo_produto)];
            if (upd?.status === 'ok' && upd.imagem_sistema_id) {
                return { ...row, tem_imagem_sistema: 1, imagem_sistema_id: upd.imagem_sistema_id };
            }
            return row;
        });
        filterLocalRows(buscaInput?.value || '');
    });

    document.querySelector('[data-mix-sel-all]')?.addEventListener('click', () => {
        document.querySelectorAll('[data-mix-row-check]').forEach((b) => { b.checked = true; });
        refreshSelUi();
    });
    document.querySelector('[data-mix-sel-none]')?.addEventListener('click', () => {
        document.querySelectorAll('[data-mix-row-check]').forEach((b) => { b.checked = false; });
        refreshSelUi();
    });

    document.querySelectorAll('[data-mix-campo]').forEach((el) => {
        el.addEventListener('change', () => {
            if (el.getAttribute('data-mix-campo') === 'all') syncCampoAll();
            else {
                const all = document.querySelector('[data-mix-campo="all"]');
                if (all) all.checked = false;
                refreshSelUi();
            }
        });
    });

    const renderAlteracoes = (data, { titulo } = {}) => {
        const wrap = alteracoesWrap();
        if (!wrap) return;
        if (!data?.ok) {
            wrap.innerHTML = `<div class="empty-inline"><p>${esc(data?.error || 'Erro ao carregar alterações')}</p></div>`;
            return;
        }
        const rows = data.rows || [];
        if (!rows.length) {
            wrap.innerHTML = `<div class="empty-inline"><i class="bi bi-check2-square"></i><p>Nenhuma alteração encontrada${titulo ? ' — ' + esc(titulo) : ''}.</p></div>`;
            return;
        }
        // agrupa por produto + DataHora
        const groups = new Map();
        rows.forEach((r) => {
            const key = `${r.CodigoProduto}|${r.DataHora}|${r.Usuario}`;
            if (!groups.has(key)) {
                groups.set(key, {
                    codigo: r.CodigoProduto,
                    descricao: r.Descricao || '',
                    usuario: r.Usuario,
                    data: r.DataHora,
                    empresa: r.CodigoEmpresa,
                    campos: [],
                });
            }
            groups.get(key).campos.push(r);
        });
        const cards = [...groups.values()].map((g) => {
            const linhas = g.campos.map((c) =>
                `<tr><td class="mono">${esc(c.Campo)}</td><td class="mono">${esc(c.De)}</td><td class="mono">${esc(c.Para)}</td></tr>`
            ).join('');
            return `<div class="mix-alt-card">
                <div class="mix-alt-head">
                    <strong>${esc(g.codigo)}</strong>
                    <span class="muted">${esc((g.descricao || '').slice(0, 60))}</span>
                    <span class="mix-alt-meta">${esc(g.data)} · ${esc(g.usuario)}${g.empresa ? ' · emp ' + esc(g.empresa) : ''}</span>
                </div>
                <table class="mix-table mix-alt-table">
                    <thead><tr><th>Campo</th><th>De</th><th>Para</th></tr></thead>
                    <tbody>${linhas}</tbody>
                </table>
            </div>`;
        }).join('');
        wrap.innerHTML = `
            <p class="muted" style="padding:0 16px 8px">${titulo ? esc(titulo) + ' · ' : ''}${rows.length} registro(s) de log · ${groups.size} produto(s)</p>
            <div class="mix-alt-list">${cards}</div>`;
        document.getElementById('mix-passo2')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const showApplyResult = (data) => {
        const el = applyResultEl();
        if (!el) return;
        const n = Number(data?.atualizados || 0);
        const alt = Number(data?.alteracoes || 0);
        const avisos = (data?.avisos || []).map((a) => `<li>${esc(a)}</li>`).join('');
        const detalhesOk = (data?.detalhes || []).filter((d) => (d.alteracoes || 0) > 0);
        const lista = detalhesOk.slice(0, 12).map((d) => {
            const campos = (d.logs || []).map((l) => `${esc(l.campo)}: ${esc(l.de)} → ${esc(l.para)}`).join('; ');
            return `<li><strong>${esc(d.codigo)}</strong> ${esc((d.descricao || '').slice(0, 40))} — ${campos || esc((d.campos || []).join(', '))}</li>`;
        }).join('');
        el.hidden = false;
        el.className = 'mix-apply-result ' + (n > 0 ? 'is-ok' : 'is-warn');
        el.innerHTML = `
            <div class="mix-apply-result-title">
                ${n > 0 ? '<i class="bi bi-check-circle-fill"></i> Correção gravada' : '<i class="bi bi-exclamation-triangle-fill"></i> Nada gravado'}
                <span>${n} produto(s) · ${alt} campo(s) no log · ${esc(data?.data_hora || '')}</span>
            </div>
            ${avisos ? `<ul class="mix-apply-result-avisos">${avisos}</ul>` : ''}
            ${lista ? `<ul class="mix-apply-result-list">${lista}</ul>` : ''}
            ${n > 0 ? '<p class="muted" style="margin:8px 0 0">Detalhe completo do log abaixo.</p>' : ''}`;
    };

    const loadAlteracoes = async ({ desde = null, onlyLastApply = false } = {}) => {
        const cid = Number(lastConfrontoCtx.connection_id || connSelect?.value || 0);
        const emp = Number(lastConfrontoCtx.empresa_codigo || empSelect?.value || 0);
        const wrap = alteracoesWrap();
        if (wrap) wrap.innerHTML = '<div class="empty-inline"><p>Carregando alterações…</p></div>';
        const data = await api('mix_fiscal_alteracoes', {
            connection_id: cid,
            empresa_codigo: emp || null,
            limit: 120,
            desde: desde || (onlyLastApply ? lastApplyDesde : null) || null,
        });
        renderAlteracoes(data, {
            titulo: onlyLastApply || desde || lastApplyDesde ? 'Última aplicação' : 'Histórico recente',
        });
    };

    document.querySelector('[data-mix-load-alteracoes]')?.addEventListener('click', () => {
        lastApplyDesde = null;
        loadAlteracoes();
    });

    btnAplicar?.addEventListener('click', async () => {
        const codigos = selectedCodigos();
        const campos = selectedCampos();
        if (!codigos.length || !campos.length) return;
        const cid = Number(lastConfrontoCtx.connection_id || connSelect?.value || 0);
        const emp = Number(lastConfrontoCtx.empresa_codigo || empSelect?.value || 0);
        const regimeLabel = lastRegime?.regime_label || '';
        const labelCampos = campos.includes('all') ? 'todos os campos' : campos.map((c) => c.toUpperCase()).join(', ');
        const aplicarVazios = !!document.querySelector('[data-mix-aplicar-vazios]')?.checked;
        if (!emp) {
            alert('Selecione a empresa e clique em Confrontar antes de aplicar.');
            return;
        }
        // Detecta seleção com Mix PIS/COFINS vazio
        const selSet = new Set(codigos);
        const comMixVazio = lastRows.filter((r) => {
            if (!selSet.has(Number(r.codigo_produto))) return false;
            const pisVazio = !(r.pis_cst_mix || '').toString().trim();
            const cofVazio = !(r.cofins_cst_mix || '').toString().trim();
            const pisDiv = (r.divergencias || []).includes('PIS');
            const cofDiv = (r.divergencias || []).includes('COFINS');
            return (pisDiv && pisVazio) || (cofDiv && cofVazio);
        }).length;
        let extraWarn = '';
        if (comMixVazio && !aplicarVazios) {
            extraWarn = `\n\nAtenção: ${comMixVazio} produto(s) com Mix SEM CST (PIS/COFINS vazio). `
                + 'A diferença existe, mas sem valor Mix para copiar — marque “Aplicar mesmo com Mix vazio” se quiser limpar o sistema.';
        }
        if (!confirm(`Aplicar correção Mix → sistema em ${codigos.length} produto(s)?\nEmpresa: ${emp} (${regimeLabel})\nCampos: ${labelCampos}${aplicarVazios ? '\nInclui limpeza quando Mix estiver vazio.' : ''}${extraWarn}\n\nAtualiza UltimaAlteracao e grava log_alteracao_produtos.`)) {
            return;
        }
        btnAplicar.disabled = true;
        btnAplicar.innerHTML = '<i class="bi bi-hourglass-split"></i> Aplicando…';
        const data = await api('mix_fiscal_aplicar', {
            connection_id: cid,
            empresa_codigo: emp,
            produtos: codigos,
            campos,
            aplicar_vazios: aplicarVazios ? 1 : 0,
        });
        btnAplicar.innerHTML = '<i class="bi bi-check2-circle"></i> Aplicar correção';
        refreshSelUi();
        if (!data.ok && data.error) {
            alert(data.error);
            return;
        }
        showApplyResult(data);
        lastApplyDesde = data.data_hora || null;

        const fakeRows = [];
        (data.detalhes || []).forEach((d) => {
            (d.logs || []).forEach((ln) => {
                fakeRows.push({
                    CodigoProduto: d.codigo,
                    Descricao: d.descricao || '',
                    Campo: ln.campo,
                    De: ln.de,
                    Para: ln.para,
                    Usuario: data.usuario,
                    DataHora: data.data_hora,
                    CodigoEmpresa: data.empresa,
                });
            });
        });
        if (fakeRows.length) {
            renderAlteracoes({ ok: true, rows: fakeRows }, { titulo: 'Aplicação concluída' });
        } else {
            // tenta ler do banco mesmo assim (histórico / confirmar gravação)
            await loadAlteracoes({ desde: lastApplyDesde, onlyLastApply: true });
        }
        document.getElementById('mix-passo2')?.scrollIntoView({ behavior: 'smooth', block: 'start' });

        if ((data.atualizados || 0) > 0) {
            await loadConfronto(activeFiltro || '');
            // reconsulta log no banco após confrontar (confirma persistência)
            await loadAlteracoes({ desde: lastApplyDesde, onlyLastApply: true });
        }
    });
})();
</script>
