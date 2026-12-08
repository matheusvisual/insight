<?php
/**
 * Painel de confronto Sistema × Mix (visão geral).
 * Espera: $connections, $empresas, $config, $empresaAtual
 */
$mixConnId = (int) ($config['connection_id'] ?? 0);
$mixEmpId = (int) ($config['empresa_codigo'] ?? ($empresaAtual['Codigo'] ?? 0));
$regimeKey = (string) ($empresaAtual['regime'] ?? '');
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
                    <option value="<?= (int) $e['Codigo'] ?>" <?= $mixEmpId === (int) $e['Codigo'] ? 'selected' : '' ?>>
                        <?= e(($e['NomeFantasia'] ?: $e['RazaoSocial']) . ' · CRT ' . $e['CRT'] . ' · ' . $e['regime_label']) ?>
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
    </p>
    <div class="mix-resumo-chips" data-mix-resumo hidden></div>
    <div data-mix-confronto-wrap>
        <div class="empty-inline">
            <i class="bi bi-ui-checks"></i>
            <p>Clique em <strong>Confrontar</strong> para comparar a tributação do sistema com o Mix Fiscal.</p>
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
        if (!c && !hasAlq) return '';
        return `${c || '—'}/${hasAlq ? fmt(alq) : '—'}`;
    };
    const reformaLabel = (cclass, alq) => {
        const c = (cclass || '').toString().trim();
        const hasAlq = alq !== null && alq !== undefined && alq !== '' && Number(alq) !== 0;
        if (!c && !hasAlq) return '';
        return `${c || '—'}${hasAlq ? ' · ' + fmt(alq, 4) + '%' : ''}`;
    };

    const empSelect = document.querySelector('[data-mix-empresa]');
    const connSelect = document.querySelector('[data-mix-connection]');

    connSelect?.addEventListener('change', async () => {
        const cid = Number(connSelect.value || 0);
        if (!cid || !empSelect) return;
        empSelect.innerHTML = '<option value="">Carregando…</option>';
        const data = await api('mix_fiscal_empresas', { connection_id: cid });
        if (!data.ok || !data.empresas?.length) {
            empSelect.innerHTML = '<option value="">Nenhuma empresa</option>';
            return;
        }
        empSelect.innerHTML = data.empresas.map((e) =>
            `<option value="${esc(e.Codigo)}">${esc((e.NomeFantasia || e.RazaoSocial) + ' · CRT ' + e.CRT + ' · ' + (e.regime_label || ''))}</option>`
        ).join('');
    });

    document.querySelector('[data-mix-load-confronto]')?.addEventListener('click', async (ev) => {
        const btn = ev.currentTarget;
        const wrap = document.querySelector('[data-mix-confronto-wrap]');
        const chips = document.querySelector('[data-mix-resumo]');
        const cid = connSelect?.value || document.querySelector('#mix-connection')?.value || '';
        const emp = empSelect?.value || document.querySelector('#mix-empresa')?.value || '';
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
            ${regime.is_simples
                ? `<span class="mix-chip">CSOSN ${r.csosn || 0}</span><span class="mix-chip">IPI ${r.ipi || 0}</span>`
                : `<span class="mix-chip">ICMS ${r.icms || 0}</span>`}
            <span class="mix-chip">Reforma ${r.reforma || 0}</span>
            <span class="mix-chip">CBS ${r.cbs || 0}</span>
            <span class="mix-chip">IBS ${r.ibs || 0}</span>
            <span class="mix-chip">IS ${r.is || 0}</span>
            <span class="mix-chip mix-chip-regime">${esc(regime.regime_label || '')}</span>
        `;
        if (!data.rows?.length) {
            wrap.innerHTML = `<div class="empty-inline"><i class="bi bi-check-circle"></i><p>Nenhuma divergência (total filtrado: ${data.total}).</p></div>`;
            return;
        }
        const isSimples = !!regime.is_simples;
        const isPresumido = !!regime.is_presumido || regime.regime === 'presumido';
        const groupIcms = isSimples
            ? `<th colspan="2">CSOSN</th><th colspan="2">ICMS alíq.</th><th colspan="2">ICMS base %</th><th colspan="2">IPI</th>`
            : `<th colspan="2">ICMS alíq.</th><th colspan="2">ICMS base %</th><th colspan="2">CF</th>`;
        const subPair = `<th class="mix-th-sys">Sistema</th><th class="mix-th-mix">Mix</th>`;
        const subIcms = isSimples
            ? `${subPair}${subPair}${subPair}${subPair}`
            : `${subPair}${subPair}${subPair}`;
        const rows = data.rows.map((row) => {
            const badges = (row.divergencias || []).map((d) => `<span class="mix-flag">${esc(d)}</span>`).join('');
            const icmsCols = isSimples
                ? cellSysMix(row.csosn_sistema, row.csosn_mix)
                    + cellSysMix(row.icms_alq_sistema, row.icms_alq_mix, { money: true })
                    + cellSysMix(row.icms_base_sistema, row.icms_base_mix, { money: true })
                    + cellSysMix(taxLabel(row.ipi_cst_sistema, row.ipi_alq_sistema), taxLabel(row.ipi_cst_mix, row.ipi_alq_mix), { emptyBothOk: true })
                : cellSysMix(row.icms_alq_sistema, row.icms_alq_mix, { money: true })
                    + cellSysMix(row.icms_base_sistema, row.icms_base_mix, { money: true })
                    + cellSysMix(row.cf_sistema, row.cf_mix, { emptyBothOk: true });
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
                ${cellSysMix(
                    reformaLabel(row.is_cclass_sistema || row.is_cst_sistema, row.is_alq_sistema),
                    reformaLabel(row.is_cclass_mix || row.is_cst_mix, row.is_alq_mix),
                    { emptyBothOk: true }
                )}
            </tr>`;
        }).join('');
        const regimeNome = isSimples ? 'Simples' : (isPresumido ? 'Presumido' : 'Real');
        const campos = r.campos_sistema ? `<p class="muted mix-ibs-note">Sistema (${regimeNome}): ${esc(r.campos_sistema)}</p>` : '';
        const note = data.ibs_cbs_note
            ? `<p class="muted mix-ibs-note">${esc(data.ibs_cbs_note)}</p>`
            : '';
        wrap.innerHTML = `
            <p class="muted">Exibindo ${data.rows.length} de ${Number(data.total).toLocaleString('pt-BR')} · empresa ${esc(data.empresa?.NomeFantasia || data.empresa?.RazaoSocial || '')}</p>
            ${campos}${note}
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
                            <th colspan="2">IS</th>
                        </tr>
                        <tr class="mix-head-sysmix">
                            ${subPair}${subPair}${subPair}${subPair}
                            ${subIcms}
                            ${subPair}${subPair}${subPair}${subPair}
                        </tr>
                    </thead>
                    <tbody>${rows}</tbody>
                </table>
            </div>`;
    });
})();
</script>
