<?php
require __DIR__ . '/app/bootstrap.php';
require_login();

$connections = db()->query('SELECT id, name, database_name FROM connections ORDER BY name COLLATE NOCASE')->fetchAll(PDO::FETCH_ASSOC);

$pageTitle = 'Consulta produto';
$pageSubtitle = 'Estoque, custo e preços em todas as bases';
$active = 'consulta_produto';
require __DIR__ . '/app/partials/header.php';
?>

<section class="hero card af-hero">
    <div class="hero-text">
        <span class="hero-date"><i class="bi bi-box-seam"></i> Multi-base</span>
        <h2>Consulta produto</h2>
        <p>
            Busca em <strong>todas as conexões</strong> por código, barras, referência ou descrição.
            Compara o <strong>valor de venda</strong> entre as bases e destaca onde está mais barato.
        </p>
    </div>
    <div class="hero-art" aria-hidden="true">
        <div class="af-hero-icon"><i class="bi bi-upc-scan"></i></div>
    </div>
</section>

<section class="card cp-card">
    <div class="card-header">
        <h3><i class="bi bi-search"></i> Pesquisar</h3>
    </div>
    <form class="cp-form" data-cp-form>
        <div class="cp-filters">
            <label class="field cp-busca-field">
                <span>Código, barras, referência ou descrição</span>
                <div class="search-box cr-search">
                    <i class="bi bi-search"></i>
                    <input type="search" data-cp-busca placeholder="Ex.: 7891000100103, 898 ou TORNEIRA…" autocomplete="off" required autofocus>
                </div>
            </label>
            <div class="cp-actions">
                <button type="submit" class="btn btn-primary" data-cp-submit>
                    <i class="bi bi-search"></i> Buscar
                </button>
                <span class="muted" data-cp-meta></span>
            </div>
        </div>

        <?php if (count($connections) > 1): ?>
            <div class="cp-bases">
                <div class="cp-bases-head">
                    <span class="field-label"><i class="bi bi-database"></i> Bases</span>
                    <div class="columns-menu-actions">
                        <button type="button" class="link" data-cp-bases-all>Todas</button>
                        <button type="button" class="link" data-cp-bases-none>Limpar</button>
                    </div>
                </div>
                <div class="check-chips-wrap cp-bases-list">
                    <?php foreach ($connections as $c): ?>
                        <label class="chip-check">
                            <input type="checkbox" name="b[]" value="<?= (int) $c['id'] ?>" checked data-cp-base>
                            <span><?= e($c['name']) ?> <small class="muted"><?= e($c['database_name']) ?></small></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p class="hint">Nenhuma marcada = todas as bases.</p>
            </div>
        <?php else: ?>
            <?php foreach ($connections as $c): ?>
                <input type="hidden" data-cp-base-single value="<?= (int) $c['id'] ?>">
            <?php endforeach; ?>
        <?php endif; ?>
    </form>
</section>

<section class="card" data-cp-results-card>
    <div class="card-header">
        <h3><i class="bi bi-table"></i> Resultados</h3>
        <span class="muted" data-cp-count></span>
    </div>
    <div data-cp-wrap>
        <div class="empty-inline">
            <i class="bi bi-box"></i>
            <p>Digite e busque para listar o produto em todas as bases.</p>
        </div>
    </div>
</section>

<dialog class="cp-modal" data-cp-modal>
    <div class="cp-modal-shell">
        <header class="cp-modal-head">
            <div class="cp-modal-title">
                <h3 data-cp-modal-title>Produto</h3>
                <p class="muted" data-cp-modal-sub></p>
            </div>
            <button type="button" class="icon-btn" data-cp-modal-close title="Fechar"><i class="bi bi-x-lg"></i></button>
        </header>
        <div class="cp-modal-body" data-cp-modal-body>
            <div class="empty-inline"><p>Carregando…</p></div>
        </div>
    </div>
</dialog>

<script>
(() => {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const api = async (action, body = {}) => {
        const res = await fetch(`api.php?action=${encodeURIComponent(action)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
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
    const money = (v) => fmt(v, 2);

    const form = document.querySelector('[data-cp-form]');
    const buscaInput = document.querySelector('[data-cp-busca]');
    const wrap = document.querySelector('[data-cp-wrap]');
    const meta = document.querySelector('[data-cp-meta]');
    const countEl = document.querySelector('[data-cp-count]');
    const btn = document.querySelector('[data-cp-submit]');
    const modal = document.querySelector('[data-cp-modal]');
    const modalBody = document.querySelector('[data-cp-modal-body]');
    const modalTitle = document.querySelector('[data-cp-modal-title]');
    const modalSub = document.querySelector('[data-cp-modal-sub]');

    const selectedBases = () => {
        const single = document.querySelector('[data-cp-base-single]');
        if (single) return [Number(single.value)];
        const checked = [...document.querySelectorAll('[data-cp-base]:checked')].map((el) => Number(el.value));
        return checked.length ? checked : null;
    };

    document.querySelector('[data-cp-bases-all]')?.addEventListener('click', () => {
        document.querySelectorAll('[data-cp-base]').forEach((el) => { el.checked = true; });
    });
    document.querySelector('[data-cp-bases-none]')?.addEventListener('click', () => {
        document.querySelectorAll('[data-cp-base]').forEach((el) => { el.checked = false; });
    });

    const estoqueChips = (estoques) => {
        if (!estoques?.length) return '<span class="muted">—</span>';
        return `<div class="cp-chip-row">${estoques.map((e) => {
            const neg = Number(e.estoque) < 0 ? ' is-neg' : (Number(e.estoque) > 0 ? ' is-pos' : '');
            return `<span class="cp-chip${neg}" title="Empresa ${esc(e.empresa)}">E${esc(e.empresa)}: <strong>${fmt(e.estoque, 3)}</strong></span>`;
        }).join('')}</div>`;
    };

    const precoChips = (precos) => {
        if (!precos?.length) return '<span class="muted">—</span>';
        const top = precos.slice(0, 6);
        const more = precos.length > 6 ? `<span class="cp-chip muted">+${precos.length - 6}</span>` : '';
        return `<div class="cp-chip-row">${top.map((p) => (
            `<span class="cp-chip" title="Empresa ${esc(p.empresa)}">${esc(p.tabela || 'Tab')}: <strong>${money(p.preco)}</strong></span>`
        )).join('')}${more}</div>`;
    };

    const precoBadge = (r) => {
        if (r.mais_barato) {
            return '<span class="cp-badge cp-badge-best"><i class="bi bi-tag-fill"></i> Mais barato</span>';
        }
        if (r.diferenca_pct != null && r.diferenca_pct > 0 && r.banco_mais_barato) {
            return `<span class="cp-badge cp-badge-higher" title="Mais barato em ${esc(r.banco_mais_barato)} (${money(r.preco_mais_barato)})">+${fmt(r.diferenca_pct, 1)}% vs ${esc(r.banco_mais_barato)}</span>`;
        }
        return '';
    };

    const renderComparativo = (items) => {
        if (!items?.length) return '';
        const cards = items.slice(0, 8).map((c) => {
            const bases = (c.bases || []).map((b) => `
                <div class="cp-cmp-base${b.mais_barato ? ' is-best' : ''}">
                    <span>${esc(b.banco)}${b.mais_barato ? ' · mais barato' : ''}</span>
                    <strong>${money(b.preco_venda)}</strong>
                </div>`).join('');
            return `<article class="cp-cmp-card">
                <header>
                    <strong>${esc((c.descricao || '').slice(0, 72))}</strong>
                    <span class="muted mono">${esc(c.codigo_barras || '')}</span>
                </header>
                <p class="cp-cmp-winner">
                    Mais barato em <strong>${esc(c.banco_mais_barato)}</strong>
                    · ${money(c.preco_mais_barato)}
                    ${c.economia > 0 ? ` <span class="muted">(economia até ${money(c.economia)})</span>` : ''}
                </p>
                <div class="cp-cmp-bases">${bases}</div>
            </article>`;
        }).join('');
        return `<div class="cp-cmp">
            <h4><i class="bi bi-graph-down-arrow"></i> Onde o valor de venda está mais barato</h4>
            <div class="cp-cmp-grid">${cards}</div>
        </div>`;
    };

    const renderRows = (data) => {
        const rows = data.rows || [];
        if (countEl) {
            countEl.textContent = rows.length
                ? `${rows.length.toLocaleString('pt-BR')} item(ns)`
                : 'Nenhum resultado';
        }
        if (!rows.length) {
            wrap.innerHTML = `<div class="empty-inline"><i class="bi bi-emoji-neutral"></i><p>Nenhum produto encontrado nas bases selecionadas.</p></div>`;
            return;
        }

        const body = rows.map((r) => {
            const img = r.imagem
                ? `<img src="${esc(r.imagem)}" alt="" class="cp-thumb" loading="lazy">`
                : `<div class="cp-thumb cp-thumb-empty"><i class="bi bi-image"></i></div>`;
            const ativo = r.ativo ? '' : '<span class="badge badge-soft">inativo</span>';
            const rowClass = r.mais_barato ? ' class="cp-row-best"' : '';
            return `<tr${rowClass}>
                <td class="cp-prod">
                    <div class="cp-prod-inner">
                        ${img}
                        <div>
                            <div class="cp-prod-title">
                                <strong>#${esc(r.codigo)}</strong>
                                ${ativo}
                                ${precoBadge(r)}
                            </div>
                            <div>${esc(r.descricao || '—')}</div>
                            <div class="muted mono">${esc(r.codigo_barras || 'sem barras')}${r.referencia ? ' · ref ' + esc(r.referencia) : ''}</div>
                            <div class="muted">${esc(r.banco)}${r.secao ? ' · ' + esc(r.secao) : ''}${r.grupo ? ' / ' + esc(r.grupo) : ''}</div>
                        </div>
                    </div>
                </td>
                <td>${estoqueChips(r.estoques)}<div class="muted cp-mini">total ${fmt(r.estoque_total, 3)}</div></td>
                <td class="num">${money(r.custo_final)}</td>
                <td class="num">
                    <div class="cp-venda${r.mais_barato ? ' is-best' : ''}">${money(r.preco_venda ?? r.venda_t1)}</div>
                    <div class="muted cp-mini">T1 ${money(r.venda_t1)}</div>
                </td>
                <td>${precoChips(r.precos_tabela)}</td>
                <td class="cp-actions-cell">
                    <button type="button" class="btn btn-soft btn-sm" data-cp-ver
                        data-c="${esc(r.connection_id)}" data-p="${esc(r.codigo)}">
                        <i class="bi bi-eye"></i> Ver item
                    </button>
                </td>
            </tr>`;
        }).join('');

        const srcHint = (data.sources || [])
            .map((s) => `${esc(s.name)}: ${s.error ? 'erro' : (s.rows + ' · ' + s.time_ms + ' ms')}`)
            .join(' · ');

        wrap.innerHTML = `
            ${srcHint ? `<p class="muted cr-result-meta">${srcHint}</p>` : ''}
            ${renderComparativo(data.comparativo || [])}
            <div class="table-wrap">
                <table class="data-table cp-table">
                    <thead>
                        <tr>
                            <th>Produto / base</th>
                            <th>Estoque / empresa</th>
                            <th>Custo final</th>
                            <th>Valor de venda</th>
                            <th>Tabelas de preço</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>${body}</tbody>
                </table>
            </div>`;
    };

    const openDetalhe = async (cid, codigo) => {
        if (!modal) return;
        modalTitle.textContent = `Produto #${codigo}`;
        modalSub.textContent = 'Carregando cadastro…';
        modalBody.innerHTML = '<div class="empty-inline"><p>Carregando…</p></div>';
        if (typeof modal.showModal === 'function') modal.showModal();
        else modal.setAttribute('open', '');

        const data = await api('consulta_produto_detalhe', { connection_id: cid, codigo });
        if (!data.ok) {
            modalBody.innerHTML = `<div class="empty-inline"><i class="bi bi-exclamation-triangle"></i><p>${esc(data.error || 'Erro')}</p></div>`;
            return;
        }
        const p = data.produto || {};
        modalTitle.textContent = p.descricao || `Produto #${codigo}`;
        modalSub.textContent = `${p.banco || ''} · #${p.codigo}${p.codigo_barras ? ' · ' + p.codigo_barras : ''}`;

        const img = p.imagem
            ? `<img src="${esc(p.imagem)}" alt="" class="cp-modal-photo">`
            : `<div class="cp-modal-photo cp-thumb-empty"><i class="bi bi-image"></i></div>`;

        const estHtml = (data.estoques || []).length
            ? `<table class="data-table cp-mini-table"><thead><tr><th>Empresa</th><th>Estoque</th><th>Mín.</th><th>Ideal</th></tr></thead><tbody>
                ${(data.estoques || []).map((e) => `<tr>
                    <td>${esc(e.nome_empresa)} <span class="muted">#${esc(e.empresa)}</span></td>
                    <td class="num">${fmt(e.estoque, 3)}</td>
                    <td class="num">${fmt(e.estoque_minimo, 3)}</td>
                    <td class="num">${fmt(e.estoque_ideal, 3)}</td>
                </tr>`).join('')}
               </tbody></table>`
            : '<p class="muted">Sem registros em produtosestoque.</p>';

        const precoHtml = (data.precos || []).length
            ? `<table class="data-table cp-mini-table"><thead><tr><th>Tabela</th><th>Empresa</th><th>Preço</th><th>Promo</th><th>Margem</th></tr></thead><tbody>
                ${(data.precos || []).map((x) => `<tr>
                    <td>${esc(x.tabela)}</td>
                    <td class="num">${esc(x.empresa)}</td>
                    <td class="num">${money(x.preco)}</td>
                    <td class="num">${money(x.preco_promocao)}</td>
                    <td class="num">${fmt(x.margem, 2)}</td>
                </tr>`).join('')}
               </tbody></table>`
            : '<p class="muted">Sem preços em tabelas.</p>';

        const barHtml = (data.barras || []).length
            ? `<div class="cp-chip-row">${(data.barras || []).map((b) => `<span class="cp-chip mono">${esc(b.barcode)}</span>`).join('')}</div>`
            : '<p class="muted">Sem códigos de barras extras.</p>';

        const preferidos = new Set([
            'Codigo', 'Descricao', 'Referencia', 'CodigoBarras', 'UNVenda', 'CustoFinal', 'VendaT1', 'VendaPDV',
            'Secao', 'Grupo', 'SubGrupo', 'Fabricante', 'NCM', 'Ativo', 'Status', 'CodigoFabrica',
            'EstoqueMinimo', 'EstoqueIdeal', 'UltimaCompra', 'Detalhamento', 'TipoProduto',
        ]);
        const camposTop = (data.campos || []).filter((c) => preferidos.has(c.campo));
        const camposRest = (data.campos || []).filter((c) => !preferidos.has(c.campo));

        const dl = (list) => list.length
            ? `<dl class="cp-dl">${list.map((c) => {
                let v = c.valor;
                if (v === null || v === undefined || v === '') v = '—';
                else if (typeof v === 'number') v = fmt(v, Number.isInteger(v) ? 0 : 4);
                else v = String(v);
                return `<div><dt>${esc(c.campo)}</dt><dd>${esc(v)}</dd></div>`;
            }).join('')}</dl>`
            : '';

        modalBody.innerHTML = `
            <div class="cp-modal-grid">
                <aside class="cp-modal-side">
                    ${img}
                    <div class="cp-kv">
                        <div><span>Custo final</span><strong>${money(p.custo_final)}</strong></div>
                        <div><span>Venda T1</span><strong>${money(p.venda_t1)}</strong></div>
                        <div><span>Venda PDV</span><strong>${money(p.venda_pdv)}</strong></div>
                        <div><span>UN</span><strong>${esc(p.un_venda || '—')}</strong></div>
                    </div>
                </aside>
                <div class="cp-modal-main">
                    <section class="cp-block">
                        <h4>Resumo</h4>
                        ${dl(camposTop)}
                    </section>
                    <section class="cp-block">
                        <h4>Estoque por empresa</h4>
                        ${estHtml}
                    </section>
                    <section class="cp-block">
                        <h4>Tabelas de preço</h4>
                        ${precoHtml}
                    </section>
                    <section class="cp-block">
                        <h4>Códigos de barras</h4>
                        ${barHtml}
                    </section>
                    <details class="cp-block">
                        <summary>Cadastro completo (${camposRest.length} campos)</summary>
                        ${dl(camposRest)}
                    </details>
                </div>
            </div>`;
    };

    wrap?.addEventListener('click', (e) => {
        const btnVer = e.target.closest('[data-cp-ver]');
        if (!btnVer) return;
        openDetalhe(Number(btnVer.dataset.c), Number(btnVer.dataset.p));
    });

    document.querySelector('[data-cp-modal-close]')?.addEventListener('click', () => {
        if (typeof modal?.close === 'function') modal.close();
        else modal?.removeAttribute('open');
    });
    modal?.addEventListener('click', (e) => {
        if (e.target === modal) {
            if (typeof modal.close === 'function') modal.close();
            else modal.removeAttribute('open');
        }
    });

    form?.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const busca = String(buscaInput?.value || '').trim();
        if (!busca) return;
        if (btn) btn.disabled = true;
        if (meta) meta.textContent = 'Consultando bases…';
        wrap.innerHTML = '<div class="empty-inline"><p>Buscando em todas as bases…</p></div>';
        const data = await api('consulta_produto_buscar', {
            busca,
            connections: selectedBases(),
            limit: 40,
        });
        if (btn) btn.disabled = false;
        if (!data.ok) {
            if (meta) meta.textContent = data.error || 'Erro';
            wrap.innerHTML = `<div class="empty-inline"><i class="bi bi-exclamation-triangle"></i><p>${esc(data.error || 'Erro')}</p></div>`;
            if (countEl) countEl.textContent = '';
            return;
        }
        if (meta) meta.textContent = `${data.total || 0} encontrado(s) · ${data.time_ms ?? 0} ms`;
        renderRows(data);
    });
})();
</script>

<?php require __DIR__ . '/app/partials/footer.php'; ?>
