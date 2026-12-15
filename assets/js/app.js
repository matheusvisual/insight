(() => {
    'use strict';

    const $ = (sel, ctx = document) => ctx.querySelector(sel);
    const $$ = (sel, ctx = document) => Array.from(ctx.querySelectorAll(sel));
    const csrf = () => $('meta[name="csrf-token"]')?.content || '';
    const escapeHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /* ---------- Utilitários ---------- */

    async function api(action, body = {}) {
        const res = await fetch(`api.php?action=${encodeURIComponent(action)}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
            body: JSON.stringify(body),
        });
        let data;
        try { data = await res.json(); } catch { data = { ok: false, error: `Erro inesperado (${res.status}).` }; }
        if (res.status === 401) setTimeout(() => location.assign('login.php'), 1200);
        return data;
    }

    function toast(message, type = 'success') {
        const stack = $('#toasts');
        if (!stack) return;
        const el = document.createElement('div');
        el.className = `toast ${type}`;
        el.innerHTML = `<i class="bi ${type === 'success' ? 'bi-check-circle-fill' : 'bi-x-circle-fill'}"></i><span>${escapeHtml(message)}</span>`;
        stack.appendChild(el);
        setTimeout(() => { el.classList.add('hide'); el.addEventListener('animationend', () => el.remove()); }, 4000);
    }

    function setLoading(btn, loading, label = 'Aguarde…') {
        if (!btn) return;
        if (loading) {
            btn.dataset.html = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = `<i class="bi bi-arrow-repeat spin"></i> ${label}`;
        } else {
            btn.disabled = false;
            if (btn.dataset.html) btn.innerHTML = btn.dataset.html;
        }
    }

    const spinStyle = document.createElement('style');
    spinStyle.textContent = '.spin{display:inline-block;animation:spin .8s linear infinite}@keyframes spin{to{transform:rotate(360deg)}}';
    document.head.appendChild(spinStyle);

    /* ---------- Modal ---------- */

    function openModal(modal) {
        modal.classList.add('open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        setTimeout(() => $('input:not([type=hidden]), select', modal)?.focus(), 150);
    }

    function closeModal(modal) {
        modal.classList.remove('open');
        modal.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
    }

    document.addEventListener('click', (e) => {
        const closer = e.target.closest('[data-modal-close]');
        if (closer) closeModal(closer.closest('.modal'));
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            $$('.modal.open').forEach((m) => {
                if (m.hasAttribute('data-modal-sticky')) return; // só fecha pelo botão Fechar
                closeModal(m);
            });
            document.body.classList.remove('sidebar-open');
        }
    });

    /* ---------- Comportamentos globais ---------- */

    $$('[data-theme-toggle]').forEach((btn) => btn.addEventListener('click', () => {
        const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;
        localStorage.setItem('theme', next);
        document.dispatchEvent(new CustomEvent('themechange'));
    }));

    $$('[data-sidebar-toggle]').forEach((btn) => btn.addEventListener('click', () => document.body.classList.toggle('sidebar-open')));
    $$('[data-sidebar-close]').forEach((el) => el.addEventListener('click', () => document.body.classList.remove('sidebar-open')));

    /* ---------- PWA / Instalar app ---------- */
    let deferredInstallPrompt = null;
    const syncInstallButtons = () => {
        $$('[data-pwa-install]').forEach((btn) => {
            // Botão principal da página instalar fica sempre visível
            if (btn.hasAttribute('data-pwa-main')) return;
            btn.hidden = !deferredInstallPrompt;
        });
    };
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredInstallPrompt = e;
        syncInstallButtons();
    });
    window.addEventListener('appinstalled', () => {
        deferredInstallPrompt = null;
        syncInstallButtons();
        toast('Insight instalado neste computador.');
    });
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-pwa-install]');
        if (!btn) return;
        // Página instalar.php tem handler próprio no botão principal
        if (btn.hasAttribute('data-pwa-main')) return;
        if (!deferredInstallPrompt) {
            location.href = 'instalar.php';
            return;
        }
        deferredInstallPrompt.prompt();
        await deferredInstallPrompt.userChoice;
        deferredInstallPrompt = null;
        syncInstallButtons();
    });
    if ('serviceWorker' in navigator) {
        const swUrl = new URL('sw.js', window.location.href);
        navigator.serviceWorker.register(swUrl.href).catch(() => {});
    }

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-dismiss-alert]');
        if (btn) btn.closest('.alert')?.remove();
    });
    $$('.alert[data-autohide]').forEach((el) => setTimeout(() => {
        el.style.transition = 'opacity .4s, transform .4s';
        el.style.opacity = '0';
        el.style.transform = 'translateY(-6px)';
        setTimeout(() => el.remove(), 400);
    }, 5000));

    document.addEventListener('click', (e) => {
        const toggle = e.target.closest('[data-dropdown-toggle]');
        if (toggle) {
            const dd = toggle.closest('[data-dropdown]');
            const open = !dd.classList.contains('open');
            $$('[data-dropdown].open').forEach((d) => d.classList.remove('open'));
            dd.classList.toggle('open', open);
            return;
        }
        $$('[data-dropdown].open').forEach((d) => { if (!d.contains(e.target)) d.classList.remove('open'); });
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') $$('[data-dropdown].open').forEach((d) => d.classList.remove('open'));
    });

    const updateFilterPickCount = (pick) => {
        const badge = $('[data-filter-count]', pick);
        const list = $('[data-filter-list]', pick);
        if (!badge || !list) return;
        const inputs = $$('input[type="checkbox"]', list);
        const checked = inputs.filter((i) => i.checked).length;
        badge.textContent = checked ? `${checked}/${inputs.length}` : 'todas';
    };
    const refreshFilterPicks = () => $$('[data-filter-pick]').forEach(updateFilterPickCount);
    refreshFilterPicks();

    $$('[data-filter-pick]').forEach((pick) => {
        const list = $('[data-filter-list]', pick);
        const search = $('[data-filter-search]', pick);
        if (list) {
            list.addEventListener('change', () => updateFilterPickCount(pick));
        }
        if (search && list) {
            search.addEventListener('input', () => {
                const term = search.value.trim().toLowerCase();
                $$('.columns-item', list).forEach((el) => {
                    el.hidden = !!(term && !(el.dataset.filterName || '').includes(term));
                });
            });
        }
    });

    document.addEventListener('click', (e) => {
        const all = e.target.closest('[data-chips-all]');
        const none = e.target.closest('[data-chips-none]');
        const name = all?.dataset.chipsAll || none?.dataset.chipsNone;
        if (!name) return;
        e.preventDefault();
        $$(`input[name="${name}"]`).forEach((input) => { input.checked = !!all; });
        const pick = e.target.closest('[data-filter-pick]');
        if (pick) updateFilterPickCount(pick);
        else refreshFilterPicks();
    });

    document.addEventListener('submit', (e) => {
        const msg = e.target.dataset?.confirm;
        if (msg && !confirm(msg)) e.preventDefault();
    });

    $$('[data-toggle-password]').forEach((btn) => btn.addEventListener('click', () => {
        const input = $(btn.dataset.togglePassword);
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.innerHTML = `<i class="bi ${show ? 'bi-eye-slash' : 'bi-eye'}"></i>`;
    }));

    function applyListFilter(selector) {
        const search = $(`[data-filter="${selector}"]`);
        const chips = $(`[data-chip-filter="${selector}"]`);
        const term = (search?.value || '').trim().toLowerCase();
        const chip = chips ? ($('.chip.active', chips)?.dataset.chip || '') : '';
        $$(selector).forEach((el) => {
            const matchTerm = !term || (el.dataset.search || el.textContent.toLowerCase()).includes(term);
            const matchChip = !chip || el.dataset.chipValue === chip;
            el.hidden = !(matchTerm && matchChip);
        });
        $$('[data-report-section]').forEach((section) => {
            const visible = $$(selector, section).some((el) => !el.hidden);
            section.hidden = !visible;
        });
    }

    $$('[data-filter]').forEach((input) => input.addEventListener('input', () => applyListFilter(input.dataset.filter)));
    $$('[data-chip-filter]').forEach((group) => group.addEventListener('click', (e) => {
        const chip = e.target.closest('.chip');
        if (!chip) return;
        $$('.chip', group).forEach((c) => c.classList.toggle('active', c === chip));
        applyListFilter(group.dataset.chipFilter);
    }));

    function countUp() {
        $$('[data-count]').forEach((el) => {
            const target = parseInt(el.dataset.count, 10) || 0;
            const start = performance.now();
            const duration = 900;
            const tick = (now) => {
                const p = Math.min(1, (now - start) / duration);
                el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('pt-BR');
                if (p < 1) requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        });
    }

    function setStatus(id, state, text) {
        $$(`[data-status-for="${id}"]`).forEach((pill) => {
            pill.className = `status-pill ${state}`;
            pill.innerHTML = `<span class="dot"></span> ${escapeHtml(text)}`;
        });
    }

    async function testSavedConnection(id, notify = false) {
        setStatus(id, 'loading', 'Testando…');
        const res = await api('test_connection', { id });
        if (res.ok) {
            setStatus(id, 'online', `Online · ${res.time_ms} ms`);
            if (notify) toast(`Conexão OK — MySQL ${res.version}`);
        } else {
            setStatus(id, 'offline', 'Offline');
            if (notify) toast(res.error || 'Falha na conexão.', 'error');
        }
        return res;
    }

    /* ---------- Tabelas ---------- */

    function renderTable(container, columns, rows) {
        if (!columns.length) {
            container.innerHTML = '<div class="empty-inline"><p>A consulta não retornou colunas.</p></div>';
            return;
        }
        const head = columns.map((c) => `<th><button type="button">${escapeHtml(c)} <i class="bi bi-arrow-down-up"></i></button></th>`).join('');
        const body = rows.length
            ? rows.map((r) => `<tr>${r.map((v) => v === null
                ? '<td><span class="null">NULL</span></td>'
                : `<td${isNumeric(v) ? ' class="num"' : ''}>${escapeHtml(v)}</td>`).join('')}</tr>`).join('')
            : `<tr><td colspan="${columns.length}" class="empty-row">Nenhum registro encontrado.</td></tr>`;
        container.innerHTML = `<table class="data-table" data-sortable><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table>`;
        makeSortable($('table', container));
    }

    const isNumeric = (v) => v !== null && v !== '' && !isNaN(v) && isFinite(v);

    function makeSortable(table) {
        if (!table) return;
        const ths = $$('th', table);
        ths.forEach((th, idx) => {
            th.addEventListener('click', () => {
                const dir = th.dataset.dir === 'asc' ? 'desc' : 'asc';
                ths.forEach((t) => { t.classList.remove('sorted'); delete t.dataset.dir; $('i', t)?.setAttribute('class', 'bi bi-arrow-down-up'); });
                th.dataset.dir = dir;
                th.classList.add('sorted');
                $('i', th)?.setAttribute('class', `bi ${dir === 'asc' ? 'bi-sort-up' : 'bi-sort-down'}`);

                const tbody = table.tBodies[0];
                const rows = Array.from(tbody.rows).filter((r) => !r.querySelector('.empty-row'));
                const collator = new Intl.Collator('pt-BR', { numeric: true, sensitivity: 'base' });
                rows.sort((a, b) => {
                    const x = a.cells[idx]?.textContent.trim() ?? '';
                    const y = b.cells[idx]?.textContent.trim() ?? '';
                    const cmp = isNumeric(x) && isNumeric(y) ? Number(x) - Number(y) : collator.compare(x, y);
                    return dir === 'asc' ? cmp : -cmp;
                });
                rows.forEach((r) => tbody.appendChild(r));
            });
        });
    }

    /* ---------- Páginas ---------- */

    function initConnections() {
        const modal = $('#connection-modal');
        const form = $('#connection-form');
        const result = $('[data-test-result]', form);
        const hint = $('[data-password-hint]', form);

        const syncSistemaUi = () => {
            const sistema = form.elements.sistema?.value || '';
            const wrap = $('[data-conn-package-wrap]', form);
            const chk = form.elements.install_package;
            if (wrap) wrap.hidden = sistema !== 'mycommerce';
            if (chk && sistema !== 'mycommerce') chk.checked = false;
            if (chk && sistema === 'mycommerce' && !dataWasEdit) chk.checked = true;
        };
        let dataWasEdit = false;

        const fill = (data) => {
            form.reset();
            dataWasEdit = !!data?.id;
            form.elements.id.value = data?.id || '';
            form.elements.name.value = data?.name || '';
            form.elements.host.value = data?.host || '';
            form.elements.port.value = data?.port || 3306;
            form.elements.username.value = data?.username || '';
            form.elements.database_name.value = data?.database_name || '';
            form.elements.charset.value = data?.charset || 'utf8mb4';
            if (form.elements.sistema) form.elements.sistema.value = data?.sistema || (!data ? 'mycommerce' : '');
            form.elements.password.value = '';
            hint.hidden = !data?.has_password;
            $('[data-modal-title]', modal).textContent = data ? 'Editar conexão' : 'Nova conexão';
            result.hidden = true;
            $('#db-list').innerHTML = '';
            if (form.elements.install_package) {
                const isMc = (form.elements.sistema?.value || '') === 'mycommerce';
                form.elements.install_package.checked = isMc && !data?.id;
            }
            syncSistemaUi();
        };
        form.elements.sistema?.addEventListener('change', () => {
            if (form.elements.sistema.value === 'mycommerce' && form.elements.install_package) {
                form.elements.install_package.checked = true;
            }
            syncSistemaUi();
        });

        $$('[data-open-connection]').forEach((btn) => btn.addEventListener('click', () => {
            const raw = btn.dataset.openConnection;
            fill(raw ? JSON.parse(raw) : null);
            openModal(modal);
        }));

        $('[data-test-form]', form).addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            const fd = Object.fromEntries(new FormData(form));
            if (!fd.host || !fd.username) {
                result.hidden = false;
                result.className = 'test-result fail';
                result.innerHTML = '<i class="bi bi-exclamation-triangle-fill"></i><span>Informe ao menos servidor e usuário.</span>';
                return;
            }
            setLoading(btn, true, 'Testando…');
            const res = await api('test_connection', { ...fd, id: Number(fd.id) || 0 });
            setLoading(btn, false);
            result.hidden = false;
            if (res.ok) {
                result.className = 'test-result ok';
                result.innerHTML = `<i class="bi bi-check-circle-fill"></i><span><strong>Conexão estabelecida!</strong> MySQL ${escapeHtml(res.version)} · ${res.time_ms} ms · ${res.databases.length} banco(s) disponível(is).</span>`;
                $('#db-list').innerHTML = res.databases.map((d) => `<option value="${escapeHtml(d)}">`).join('');
            } else {
                result.className = 'test-result fail';
                result.innerHTML = `<i class="bi bi-x-circle-fill"></i><span><strong>Falha:</strong> ${escapeHtml(res.error)}</span>`;
            }
        });

        $$('[data-test-connection]').forEach((btn) => btn.addEventListener('click', async () => {
            setLoading(btn, true, 'Testando…');
            await testSavedConnection(Number(btn.dataset.testConnection), true);
            setLoading(btn, false);
        }));

        const reassignModal = $('#reassign-modal');
        const reassignForm = $('#reassign-form');
        if (reassignModal && reassignForm) {
            const modeSelect = $('#reassign-mode', reassignForm);
            const fromWrap = $('[data-reassign-from-wrap]', reassignForm);
            const deleteWrap = $('[data-reassign-delete-wrap]', reassignForm);
            const hintEl = $('[data-reassign-hint]', reassignForm);
            const syncMode = () => {
                const exclusive = modeSelect.value === 'exclusive';
                if (fromWrap) fromWrap.hidden = exclusive;
                if (deleteWrap) deleteWrap.hidden = exclusive;
                if (hintEl) {
                    hintEl.textContent = exclusive
                        ? 'Todos os relatórios passam a usar somente a conexão de destino (ideal para um único cliente).'
                        : 'Troca a origem pela destino só nos relatórios que já usam a origem.';
                }
                const fromSelect = reassignForm.elements.from_id;
                if (fromSelect) fromSelect.required = !exclusive;
            };
            modeSelect?.addEventListener('change', syncMode);
            syncMode();

            const openReassign = (fromId) => {
                if (fromId) {
                    reassignForm.elements.mode.value = 'replace';
                    reassignForm.elements.from_id.value = String(fromId);
                    const to = reassignForm.elements.to_id;
                    if (to && String(to.value) === String(fromId)) {
                        const alt = [...to.options].find((o) => o.value !== String(fromId));
                        if (alt) to.value = alt.value;
                    }
                }
                syncMode();
                openModal(reassignModal);
            };

            $$('[data-open-reassign]').forEach((btn) => btn.addEventListener('click', () => {
                openReassign(btn.dataset.openReassign || '');
            }));

            reassignForm.addEventListener('submit', (e) => {
                const mode = reassignForm.elements.mode.value;
                const fromId = Number(reassignForm.elements.from_id?.value || 0);
                const toId = Number(reassignForm.elements.to_id.value || 0);
                if (mode === 'replace' && fromId === toId) {
                    e.preventDefault();
                    alert('Escolha uma conexão de destino diferente da origem.');
                    return;
                }
                if (mode === 'exclusive') {
                    const ok = confirm('Todos os relatórios passarão a usar somente a conexão de destino. Continuar?');
                    if (!ok) e.preventDefault();
                }
            });
        }
    }

    function initDashboard() {
        countUp();
        $$('[data-autotest]').forEach((el) => testSavedConnection(Number(el.dataset.autotest)));
    }

    function detectParams(sql) {
        const bare = sql
            .replace(/\/\*[\s\S]*?\*\//g, ' ')
            .replace(/(--\s|#)[^\n]*/g, ' ')
            .replace(/'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"|`[^`]*`/g, "''");
        const found = new Set();
        for (const m of bare.matchAll(/(?<![:\w]):([a-zA-Z_]\w*)/g)) found.add(m[1]);
        return [...found];
    }

    function initReportEditor() {
        const form = $('#report-form');
        const textarea = form.elements.sql_query;
        const paramBox = $('[data-param-preview]');
        const paramFields = $('[data-param-fields]');
        const previewCard = $('[data-preview-result]');
        const values = {};

        textarea.addEventListener('keydown', (e) => {
            if (e.key === 'Tab' && !e.shiftKey) {
                e.preventDefault();
                const { selectionStart: s, selectionEnd: end } = textarea;
                textarea.setRangeText('    ', s, end, 'end');
            }
            if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                e.preventDefault();
                $('[data-preview]').click();
            }
        });

        /* ----- Filtro de período ----- */
        const fieldsInput = form.elements.date_fields;
        const periodRows = $('[data-period-rows]');
        const periodEmpty = $('[data-period-empty]');
        const suggestBox = $('[data-period-suggestions]');
        let dateFields = [];
        try { dateFields = JSON.parse(fieldsInput.value || '[]'); } catch { dateFields = []; }

        const syncFields = () => {
            const clean = dateFields.filter((f) => f.label.trim() && f.expr.trim());
            fieldsInput.value = clean.length ? JSON.stringify(clean) : '';
            periodEmpty.hidden = dateFields.length > 0;
        };
        const renderPeriodRows = () => {
            periodRows.innerHTML = dateFields.map((f, i) => `
                <div class="period-row" data-index="${i}">
                    <span class="period-order">${i === 0 ? '<span class="badge">padrão</span>' : i + 1}</span>
                    <input type="text" data-key="label" value="${escapeHtml(f.label)}" placeholder="Rótulo (ex.: Data de criação)" form="__none">
                    <input type="text" data-key="expr" class="mono" value="${escapeHtml(f.expr)}" placeholder="Campo SQL (ex.: vendas.Data)" form="__none">
                    <div class="period-row-actions">
                        <button type="button" class="icon-btn" data-move="-1" title="Subir" ${i === 0 ? 'disabled' : ''}><i class="bi bi-arrow-up"></i></button>
                        <button type="button" class="icon-btn btn-danger-text" data-remove title="Remover"><i class="bi bi-x-lg"></i></button>
                    </div>
                </div>`).join('');
            syncFields();
            renderParams();
        };
        periodRows.addEventListener('input', (e) => {
            const row = e.target.closest('[data-index]');
            if (!row || !e.target.dataset.key) return;
            dateFields[Number(row.dataset.index)][e.target.dataset.key] = e.target.value;
            syncFields();
        });
        periodRows.addEventListener('click', (e) => {
            const row = e.target.closest('[data-index]');
            if (!row) return;
            const i = Number(row.dataset.index);
            if (e.target.closest('[data-remove]')) dateFields.splice(i, 1);
            const move = e.target.closest('[data-move]');
            if (move && i > 0) [dateFields[i - 1], dateFields[i]] = [dateFields[i], dateFields[i - 1]];
            renderPeriodRows();
        });
        $('[data-period-add]').addEventListener('click', () => {
            dateFields.push({ label: '', expr: '' });
            renderPeriodRows();
            $$('.period-row input[data-key="label"]', periodRows).pop()?.focus();
        });

        const insertAtCursor = (text) => {
            const { selectionStart: s, selectionEnd: end } = textarea;
            textarea.focus();
            textarea.setRangeText(text, s, end, 'end');
            textarea.dispatchEvent(new Event('input'));
        };
        $$('[data-insert-macro]').forEach((btn) => btn.addEventListener('click', () => insertAtCursor(btn.dataset.insertMacro)));

        $('[data-period-suggest]').addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            const connectionId = Number($('input[name="connections[]"]:checked', form)?.value || 0);
            if (!textarea.value.trim()) return toast('Escreva o SQL primeiro para eu ler as tabelas usadas.', 'error');
            setLoading(btn, true, 'Lendo tabelas…');
            const res = await api('date_columns', { connection_id: connectionId, sql: textarea.value });
            setLoading(btn, false);
            if (!res.ok) return toast(res.error || 'Falha ao buscar campos.', 'error');
            if (!res.fields.length) return toast('Nenhuma coluna de data encontrada nas tabelas do SQL.', 'error');
            suggestBox.hidden = false;
            suggestBox.innerHTML = `<p class="muted small">Clique para adicionar (${res.fields.length} campo(s) de data encontrados):</p>
                <div class="check-chips">${res.fields.map((f, i) => `
                    <button type="button" class="chip" data-suggest="${i}" ${dateFields.some((d) => d.expr === f.expr) ? 'disabled' : ''}>
                        <i class="bi bi-calendar3"></i> ${escapeHtml(f.label)} <small class="mono">${escapeHtml(f.expr)}</small>
                    </button>`).join('')}</div>`;
            suggestBox.onclick = (ev) => {
                const chip = ev.target.closest('[data-suggest]');
                if (!chip || chip.disabled) return;
                const f = res.fields[Number(chip.dataset.suggest)];
                dateFields.push({ label: f.label, expr: f.expr });
                chip.disabled = true;
                renderPeriodRows();
                if (!/\{\{\s*periodo\s*\}\}/.test(textarea.value)) toast('Agora inclua {{periodo}} no WHERE do SQL (botão “Inserir {{periodo}}”).');
            };
        });

        const renderParams = () => {
            $$('input', paramFields).forEach((i) => { values[i.name] = i.value; });
            const params = detectParams(textarea.value);
            if (/\{\{\s*periodo\s*\}\}/.test(textarea.value) && dateFields.length) {
                ['data_inicio', 'data_fim'].forEach((p) => { if (!params.includes(p)) params.push(p); });
            }
            paramBox.hidden = params.length === 0;
            paramFields.innerHTML = params.map((p) => {
                const type = /(^|_)(data|date|dt|dia)(_|$)/i.test(p) ? 'date' : 'text';
                const label = p.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
                return `<label class="field"><span>${escapeHtml(label)}</span><input type="${type}" name="${escapeHtml(p)}" value="${escapeHtml(values[p] || '')}" form="__none"></label>`;
            }).join('');
        };
        let timer;
        textarea.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(renderParams, 300); });
        renderPeriodRows();

        $('[data-preview]').addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            const params = {};
            $$('input', paramFields).forEach((i) => { params[i.name] = i.value; });
            setLoading(btn, true, 'Executando…');
            const res = await api('preview', {
                connections: $$('input[name="connections[]"]:checked', form).map((i) => Number(i.value)),
                sql: textarea.value,
                params,
                date_fields: dateFields.filter((f) => f.label.trim() && f.expr.trim()),
            });
            setLoading(btn, false);
            if (!res.ok) {
                toast(res.error || 'Erro ao executar.', 'error');
                return;
            }
            previewCard.hidden = false;
            $('[data-preview-info]').textContent = `· ${res.rows.length} linha(s) · até ${50} por banco · ${res.time_ms} ms`;
            $('[data-preview-sources]').innerHTML = res.sources.map((s) => `
                <div class="source-pill ${s.error ? 'is-error' : ''}" title="${escapeHtml(s.error || '')}">
                    <i class="bi bi-database-fill"></i><strong>${escapeHtml(s.name)}</strong>
                    <span>${s.error ? escapeHtml(s.error) : `${s.rows} reg. · ${Math.round(s.time_ms)} ms`}</span>
                </div>`).join('');
            renderTable($('[data-preview-table]'), res.columns, res.rows);
            previewCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    const DATE_RE = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?$/;
    const fmtNumber = (n, decimals = 2) => Number(n).toLocaleString('pt-BR', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });

    function formatCell(v, colName = '') {
        if (v === null || v === undefined) return '<span class="null">—</span>';
        const s = String(v);
        const d = s.match(DATE_RE);
        if (d) return `${d[3]}/${d[2]}/${d[1]}${d[4] && `${d[4]}:${d[5]}` !== '00:00' ? ` ${d[4]}:${d[5]}` : ''}`;
        if (/cfop|aliq/i.test(colName)) return escapeHtml(s);
        if (isNumeric(s) && s.includes('.')) return fmtNumber(s);
        return escapeHtml(s);
    }

    class DataGrid {
        constructor(el, columns, rows, pageSize, visible = null, group = null) {
            this.el = el;
            this.group = group;
            this.visible = visible || (() => columns.map((_, i) => i));
            this.columns = columns;
            this.rows = rows;
            this.view = rows;
            this.pageSize = pageSize;
            this.page = 0;
            this.sortIdx = null;
            this.sortDir = 'asc';
            this.numericCols = new Set(columns.map((_, i) => i).filter((i) => rows.length && rows.every((r) => r[i] === null || isNumeric(r[i]))));
            el.addEventListener('click', (e) => {
                const th = e.target.closest('th[data-idx]');
                if (th) return this.sortBy(Number(th.dataset.idx));
                const pg = e.target.closest('[data-page]');
                if (pg && !pg.disabled) { this.page = Number(pg.dataset.page); this.render(); }
            });
            this.render();
        }

        setFilter(term) {
            this.view = term ? this.rows.filter((r) => r.some((v) => v !== null && String(v).toLowerCase().includes(term))) : this.rows;
            this.applySort();
            this.page = 0;
            this.render();
            return this.view.length;
        }

        setPageSize(n) { this.pageSize = n; this.page = 0; this.render(); }

        sortBy(idx) {
            this.sortDir = this.sortIdx === idx && this.sortDir === 'asc' ? 'desc' : 'asc';
            this.sortIdx = idx;
            this.applySort();
            this.render();
        }

        applySort() {
            if (this.sortIdx === null) return;
            const i = this.sortIdx;
            const num = this.numericCols.has(i);
            const collator = new Intl.Collator('pt-BR', { numeric: true, sensitivity: 'base' });
            const dir = this.sortDir === 'asc' ? 1 : -1;
            this.view = [...this.view].sort((a, b) => {
                if (a[i] === null) return 1;
                if (b[i] === null) return -1;
                return dir * (num ? Number(a[i]) - Number(b[i]) : collator.compare(String(a[i]), String(b[i])));
            });
        }

        render() {
            const total = this.view.length;
            const pages = Math.max(1, Math.ceil(total / this.pageSize));
            this.page = Math.min(this.page, pages - 1);
            const slice = this.view.slice(this.page * this.pageSize, (this.page + 1) * this.pageSize);

            const vis = this.visible();
            if (!vis.length) {
                this.el.innerHTML = '<div class="empty-inline"><i class="bi bi-layout-three-columns"></i><p>Nenhuma coluna selecionada. Use o botão <strong>Colunas</strong>.</p></div>';
                return;
            }
            const head = vis.map((i) => {
                const icon = this.sortIdx === i ? (this.sortDir === 'asc' ? 'bi-sort-up' : 'bi-sort-down') : 'bi-arrow-down-up';
                return `<th data-idx="${i}" class="${this.sortIdx === i ? 'sorted' : ''}"><button type="button">${escapeHtml(this.columns[i])} <i class="bi ${icon}"></i></button></th>`;
            }).join('');
            const body = slice.length
                ? slice.map((r) => `<tr>${vis.map((i) => `<td${this.numericCols.has(i) && !/cfop|aliq/i.test(this.columns[i]) ? ' class="num"' : ''}>${formatCell(r[i], this.columns[i])}</td>`).join('')}</tr>`).join('')
                : `<tr><td colspan="${vis.length}" class="empty-row">Nenhum registro encontrado.</td></tr>`;

            const from = total ? this.page * this.pageSize + 1 : 0;
            const to = Math.min(total, (this.page + 1) * this.pageSize);
            const pager = pages > 1 ? `
                <div class="pager">
                    <span class="muted">${from.toLocaleString('pt-BR')}–${to.toLocaleString('pt-BR')} de ${total.toLocaleString('pt-BR')}</span>
                    <div class="pager-buttons">
                        <button type="button" class="icon-btn" data-page="0" ${this.page === 0 ? 'disabled' : ''}><i class="bi bi-chevron-double-left"></i></button>
                        <button type="button" class="icon-btn" data-page="${this.page - 1}" ${this.page === 0 ? 'disabled' : ''}><i class="bi bi-chevron-left"></i></button>
                        <span class="pager-current">${this.page + 1} / ${pages}</span>
                        <button type="button" class="icon-btn" data-page="${this.page + 1}" ${this.page >= pages - 1 ? 'disabled' : ''}><i class="bi bi-chevron-right"></i></button>
                        <button type="button" class="icon-btn" data-page="${pages - 1}" ${this.page >= pages - 1 ? 'disabled' : ''}><i class="bi bi-chevron-double-right"></i></button>
                    </div>
                </div>` : '';

            this.el.innerHTML = `<div class="table-wrap"><table class="data-table"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table></div>${pager}`;
        }
    }

    function groupKey(row, labelIdx, grain) {
        let key = row[labelIdx] ?? '(vazio)';
        const d = String(key).match(DATE_RE);
        if (d && grain) key = grain === 'year' ? d[1] : grain === 'month' ? `${d[1]}-${d[2]}` : `${d[1]}-${d[2]}-${d[3]}`;
        return String(key);
    }

    function aggregate(rows, labelIdx, valueIdx, agg, grain, extras = []) {
        const groups = new Map();
        rows.forEach((r) => {
            const key = groupKey(r, labelIdx, grain);
            const g = groups.get(key) || { label: key, sum: 0, count: 0, extras: Object.fromEntries(extras.map((m) => [m.key, 0])) };
            g.sum += Number(r[valueIdx]) || 0;
            g.count += 1;
            extras.forEach((m) => { g.extras[m.key] += m.sum(r); });
            groups.set(key, g);
        });
        const list = [...groups.values()].map((g) => ({ ...g, value: agg === 'count' ? g.count : agg === 'avg' ? g.sum / g.count : g.sum }));
        return list;
    }

    function prettyLabel(label) {
        const d = label.match(/^(\d{4})-(\d{2})(?:-(\d{2}))?$/);
        if (!d) return label;
        const months = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
        return d[3] ? `${d[3]}/${d[2]}/${d[1]}` : `${months[Number(d[2]) - 1]}/${d[1]}`;
    }

    function initReportView() {
        const dataEl = $('#report-data');
        if (!dataEl) return;
        const data = JSON.parse(dataEl.textContent);
        const { columns, rows } = data;

        // Participação % sobre o total de vendas (após merge multi-banco)
        if (columns.includes('ExibeResumoVendedor') && !columns.includes('ParticipacaoPct')) {
            const iVenda = columns.indexOf('TotalVendas');
            const totalVendas = iVenda >= 0
                ? rows.reduce((acc, r) => acc + (Number(r[iVenda]) || 0), 0)
                : 0;
            columns.push('ParticipacaoPct');
            rows.forEach((r) => {
                const venda = iVenda >= 0 ? (Number(r[iVenda]) || 0) : 0;
                r.push(totalVendas ? Math.round((venda / totalVendas) * 10000) / 100 : 0);
            });
        }

        const colIdx = (name) => columns.indexOf(name);
        const colIdxAny = (...names) => {
            for (const name of names) {
                if (!name) continue;
                const i = columns.indexOf(String(name).trim());
                if (i >= 0) return i;
            }
            return -1;
        };
        const resolveColSpec = (spec) => colIdxAny(...String(spec || '').split('|').map((s) => s.trim()).filter(Boolean));

        const numericCols = columns.map((_, i) => i).filter((i) => rows.length && rows.some((r) => r[i] !== null) && rows.every((r) => r[i] === null || isNumeric(r[i])));
        const isCodeCol = (name) => /^(codigo|cod|id|os|sequencia|empresa|numero|n\w*serial|cfop)/i.test(name) || /(codigo|sequencia|^cod|cfop)/i.test(name);
        const valueCols = numericCols.filter((i) => !isCodeCol(columns[i]));
        const isEficienciaEstoque = colIdx('ExibeEficienciaEstoque') >= 0 || colIdx('ExibeEficienciaDetalhe') >= 0;

        const labelSel = $('[data-chart-label]');
        const valueSel = $('[data-chart-value]');
        const aggSel = $('[data-chart-agg]');
        const typeSel = $('[data-chart-type]');
        const grainSel = $('[data-date-grain]');
        const grainWrap = $('[data-date-grain-wrap]');
        const chartCard = $('[data-chart-card]');
        const summaryEl = $('[data-chart-summary]');
        const kpis = $('[data-kpis]');
        const totalizacaoEl = $('[data-totalizacao]');
        const abcdeEl = $('[data-abcde]');
        const abcClientesEl = $('[data-abc-clientes]');
        const resumoDiarioEl = $('[data-resumo-diario]');
        const contasPagarEl = $('[data-contas-pagar]');
        const contasReceberEl = $('[data-contas-receber]');
        const fluxoContasEl = $('[data-fluxo-contas]');
        const dreEl = $('[data-dre]');
        const resumoFinEl = $('[data-resumo-financeiro]');
        const rxdEl = $('[data-receitas-despesas]');
        const caixaEl = $('[data-caixa-fechamento]');
        const orcConvEl = $('[data-orcamentos-conversao]');
        const gridsEl = $('[data-grids]');
        const search = $('[data-table-search]');
        const countEl = $('[data-table-count]');
        const pageSizeSel = $('[data-page-size]');
        const isVendasAnalitico = colIdx('TipoLinha') >= 0 && colIdx('ValorTotal') >= 0 && colIdx('CustoTotal') >= 0;
        const isVendasProdutos = colIdx('CodigoProduto') >= 0 && colIdx('MargemLiquidaProduto') >= 0
            && (colIdx('ValorTotal') >= 0 || colIdx('ValorProdutos') >= 0);
        const isResumoDiario = colIdx('ExibeParcelamento') >= 0 && colIdx('Avista') >= 0 && colIdx('APrazo') >= 0;
        const isResumoVendedor = colIdx('ExibeResumoVendedor') >= 0 && colIdx('TotalVendas') >= 0;
        const isContasPagar = colIdx('ExibeContasPagar') >= 0 && colIdx('Valor') >= 0 && colIdx('Status') >= 0;
        const isContasReceber = colIdx('ExibeContasReceber') >= 0 && colIdx('Valor') >= 0 && colIdx('Status') >= 0;
        const isFluxoContas = colIdx('ExibeFluxoContas') >= 0 && colIdx('TipoLinha') >= 0 && colIdx('Receber') >= 0 && colIdx('Pagar') >= 0;
        const isDre = colIdx('ExibeDRE') >= 0 && colIdx('Descricao') >= 0 && colIdx('Valor') >= 0 && colIdx('Natureza') >= 0;
        const isResumoFinanceiro = colIdx('ExibeResumoFinanceiro') >= 0 && colIdx('Apuracao') >= 0 && colIdx('ContasReceber') >= 0;
        const isNotasFiscais = colIdx('ExibeNotasFiscais') >= 0 && colIdx('TipoRegistro') >= 0 && colIdx('TotalNF') >= 0;
        const isCompras = colIdx('ExibeCompras') >= 0 && colIdx('CodigoEntrada') >= 0 && colIdx('CodigoProduto') >= 0;
        const isDevolucoes = colIdx('ExibeDevolucoes') >= 0 && colIdx('CodigoVenda') >= 0 && colIdx('TipoMovimento') >= 0;
        const isServicosExecucao = colIdx('ExibeServicosExecucao') >= 0 && colIdx('CodigoVenda') >= 0 && colIdx('CodigoServico') >= 0;
        const isCaixaFechamento = colIdx('ExibeCaixaFechamento') >= 0 && colIdx('Abertura') >= 0 && colIdx('TipoLinha') >= 0;
        const isCaixaMovimentos = colIdx('ExibeCaixaMovimentos') >= 0 && colIdx('SeqMov') >= 0 && colIdx('TipoMovimento') >= 0;
        const isCaixaFormas = colIdx('ExibeCaixaFormas') >= 0 && colIdx('Forma') >= 0 && colIdx('ValorForma') >= 0;
        const isOrcConversao = colIdx('ExibeOrcamentosConversao') >= 0 && colIdx('QtdeVendido') >= 0 && colIdx('TaxaConversaoQtde') >= 0;
        const isOrcAnalitico = colIdx('ExibeOrcamentosAnalitico') >= 0 && colIdx('StatusLabel') >= 0 && colIdx('TotalPedido') >= 0;
        const isAbcClientes = colIdx('ExibeCurvaAbcClientes') >= 0 && colIdx('Curva') >= 0 && colIdx('CodigoCliente') >= 0;
        const isAbcClientesResumo = colIdx('ExibeCurvaAbcResumo') >= 0 && colIdx('Curva') >= 0;
        const isReceitasDespesas = colIdx('ExibeReceitasDespesas') >= 0 && colIdx('ValorVendas') >= 0 && colIdx('TotalDespesas') >= 0;
        const isReceitasDetalhe = colIdx('ExibeReceitasDetalhe') >= 0 && colIdx('ValorVendas') >= 0;
        const isDespesasDetalhe = colIdx('ExibeDespesasDetalhe') >= 0 && colIdx('ValorPago') >= 0;
        let abcCliCurveFilter = '';
        let abcCliModalItems = [];
        let abcCliState = null;
        let resumoFinChart = null;
        const rxdCache = { receitas: null, despesas: null };
        let rxdModalState = { tipo: '', periodo: '', anoMes: '', columns: [], rows: [], valueKey: '' };
        const resumoFinMetrics = [
            { key: 'ContasReceber', label: 'C. A Receber', color: '#ef4444' },
            { key: 'ContasRecebidas', label: 'C. Recebidas', color: '#22c55e' },
            { key: 'ContasAPagar', label: 'C. A Pagar', color: '#f97316' },
            { key: 'ContasPagas', label: 'C. Pagas', color: '#a855f7' },
            { key: 'Compras', label: 'Compras', color: '#06b6d4' },
            { key: 'Produtos', label: 'Produtos', color: '#3b82f6' },
            { key: 'Servicos', label: 'Serviços', color: '#eab308' },
            { key: 'Vendas', label: 'Vendas', color: '#ec4899' },
            { key: 'PedidosCompra', label: 'Ped. de Compra', color: '#64748b' },
            { key: 'NFFaturadas', label: 'NF Faturadas', color: '#14b8a6' },
            { key: 'TotalNotas', label: 'Total Notas', color: '#0ea5e9' },
        ];
        const resumoFinKey = `resumo-fin-metrics:${data.id || location.pathname}`;
        let resumoFinVisible = (() => {
            try {
                const saved = JSON.parse(localStorage.getItem(resumoFinKey) || 'null');
                if (Array.isArray(saved) && saved.length) return new Set(saved);
            } catch { /* ignore */ }
            return new Set(resumoFinMetrics.map((m) => m.key));
        })();

        /* ----- KPIs ----- */
        const distinct = (name) => { const i = colIdx(name); return i < 0 ? null : new Set(rows.map((r) => r[i])).size; };
        const sumCol = (...names) => {
            for (const name of names) {
                const i = colIdx(name);
                if (i >= 0 && numericCols.includes(i)) {
                    return { name: columns[i], total: rows.reduce((acc, r) => acc + (Number(r[i]) || 0), 0) };
                }
            }
            return null;
        };
        const pctOrDash = (n, base) => (!base ? '—' : `${fmtNumber((n / base) * 100, 3)} %`);

        const calcOrcamentosConversao = () => {
            const empty = {
                qtdeAberto: 0, qtdePedido: 0, qtdeVendido: 0, qtdeCancelado: 0, qtdeTotal: 0,
                valorAberto: 0, valorPedido: 0, valorVendido: 0, valorCancelado: 0, valorTotal: 0,
                taxaQtde: 0, taxaValor: 0, byVendedor: [], byEmpresa: [],
            };
            if (isOrcConversao) {
                const iEmp = colIdx('Empresa unificada') >= 0 ? colIdx('Empresa unificada') : colIdx('Empresa');
                const iCod = colIdx('CodigoVendedor');
                const iVend = colIdx('Vendedor');
                const keys = {
                    qtdeAberto: colIdx('QtdeAberto'),
                    qtdePedido: colIdx('QtdePedido'),
                    qtdeVendido: colIdx('QtdeVendido'),
                    qtdeCancelado: colIdx('QtdeCancelado'),
                    qtdeTotal: colIdx('QtdeTotal'),
                    valorAberto: colIdx('ValorAberto'),
                    valorPedido: colIdx('ValorPedido'),
                    valorVendido: colIdx('ValorVendido'),
                    valorCancelado: colIdx('ValorCancelado'),
                    valorTotal: colIdx('ValorTotal'),
                };
                const tot = { ...empty };
                const byVend = new Map();
                const byEmp = new Map();
                const bump = (map, key, label, row) => {
                    const prev = map.get(key) || {
                        key, label,
                        qtdeAberto: 0, qtdePedido: 0, qtdeVendido: 0, qtdeCancelado: 0, qtdeTotal: 0,
                        valorAberto: 0, valorPedido: 0, valorVendido: 0, valorCancelado: 0, valorTotal: 0,
                    };
                    Object.keys(keys).forEach((k) => {
                        prev[k] += Number(row[keys[k]]) || 0;
                    });
                    map.set(key, prev);
                };
                rows.forEach((r) => {
                    Object.keys(keys).forEach((k) => {
                        tot[k] += Number(r[keys[k]]) || 0;
                    });
                    const vendLabel = String(r[iVend] ?? '').trim() || `(cód. ${r[iCod] ?? '—'})`;
                    const empLabel = String(r[iEmp] ?? '').trim() || '—';
                    bump(byVend, `${r[iCod]}|${vendLabel}`, vendLabel, r);
                    bump(byEmp, empLabel, empLabel, r);
                });
                const withTaxa = (list) => list.map((item) => ({
                    ...item,
                    taxaQtde: item.qtdeTotal ? (item.qtdeVendido / item.qtdeTotal) * 100 : 0,
                    taxaValor: item.valorTotal ? (item.valorVendido / item.valorTotal) * 100 : 0,
                })).sort((a, b) => b.taxaQtde - a.taxaQtde || b.qtdeVendido - a.qtdeVendido);
                tot.taxaQtde = tot.qtdeTotal ? (tot.qtdeVendido / tot.qtdeTotal) * 100 : 0;
                tot.taxaValor = tot.valorTotal ? (tot.valorVendido / tot.valorTotal) * 100 : 0;
                tot.byVendedor = withTaxa([...byVend.values()]);
                tot.byEmpresa = withTaxa([...byEmp.values()]);
                return tot;
            }
            if (isOrcAnalitico) {
                const iStatus = colIdx('StatusLabel');
                const iValor = colIdx('TotalPedido');
                const iEmp = colIdx('Empresa unificada') >= 0 ? colIdx('Empresa unificada') : colIdx('Empresa');
                const iCod = colIdx('CodigoVendedor');
                const iVend = colIdx('Vendedor');
                const tot = { ...empty };
                const byVend = new Map();
                const byEmp = new Map();
                const ensure = (map, key, label) => {
                    if (!map.has(key)) {
                        map.set(key, {
                            key, label,
                            qtdeAberto: 0, qtdePedido: 0, qtdeVendido: 0, qtdeCancelado: 0, qtdeTotal: 0,
                            valorAberto: 0, valorPedido: 0, valorVendido: 0, valorCancelado: 0, valorTotal: 0,
                        });
                    }
                    return map.get(key);
                };
                const addStatus = (bucket, status, valor) => {
                    bucket.qtdeTotal += 1;
                    bucket.valorTotal += valor;
                    if (status === 'Aberto') { bucket.qtdeAberto += 1; bucket.valorAberto += valor; }
                    else if (status === 'Pedido') { bucket.qtdePedido += 1; bucket.valorPedido += valor; }
                    else if (status === 'Vendido') { bucket.qtdeVendido += 1; bucket.valorVendido += valor; }
                    else if (status === 'Cancelado') { bucket.qtdeCancelado += 1; bucket.valorCancelado += valor; }
                };
                rows.forEach((r) => {
                    const status = String(r[iStatus] ?? '');
                    const valor = Number(r[iValor]) || 0;
                    const vendLabel = String(r[iVend] ?? '').trim() || `(cód. ${r[iCod] ?? '—'})`;
                    const empLabel = String(r[iEmp] ?? '').trim() || '—';
                    addStatus(tot, status, valor);
                    addStatus(ensure(byVend, `${r[iCod]}|${vendLabel}`, vendLabel), status, valor);
                    addStatus(ensure(byEmp, empLabel, empLabel), status, valor);
                });
                const withTaxa = (list) => list.map((item) => ({
                    ...item,
                    taxaQtde: item.qtdeTotal ? (item.qtdeVendido / item.qtdeTotal) * 100 : 0,
                    taxaValor: item.valorTotal ? (item.valorVendido / item.valorTotal) * 100 : 0,
                })).sort((a, b) => b.taxaQtde - a.taxaQtde || b.qtdeVendido - a.qtdeVendido);
                tot.taxaQtde = tot.qtdeTotal ? (tot.qtdeVendido / tot.qtdeTotal) * 100 : 0;
                tot.taxaValor = tot.valorTotal ? (tot.valorVendido / tot.valorTotal) * 100 : 0;
                tot.byVendedor = withTaxa([...byVend.values()]);
                tot.byEmpresa = withTaxa([...byEmp.values()]);
                return tot;
            }
            return empty;
        };

        const calcVendasTotalizacao = () => {
            const iTipo = colIdx('TipoLinha');
            const iDoc = colIdx('TipoDoc');
            const iValor = colIdx('ValorTotal');
            const iCusto = colIdx('CustoTotal');
            const iCom = colIdx('ValorComissao');
            const iAcre = colIdx('Acrescimo');
            const iDesc = colIdx('Desconto');
            const iQtd = colIdx('Quantidade');
            const iFrete = colIdx('ValorFrete');
            const iCod = colIdx('Codigo');
            const iBanco = colIdx('Banco');

            let vendaProd = 0; let vendaServ = 0; let devolucao = 0;
            let custoProd = 0; let custoServ = 0;
            let comissao = 0; let acrescDesc = 0; let totalItens = 0;
            const freteKeys = new Set();
            let frete = 0;

            rows.forEach((r) => {
                const tipo = String(r[iTipo] ?? '').toUpperCase();
                const doc = String(r[iDoc] ?? '').toUpperCase();
                const valor = Number(r[iValor]) || 0;
                const custo = Number(r[iCusto]) || 0;
                const isDv = doc === 'DV';

                if (isDv) {
                    devolucao += valor;
                } else if (tipo === 'S') {
                    vendaServ += valor;
                    custoServ += custo;
                } else {
                    vendaProd += valor;
                    custoProd += custo;
                }

                if (iCom >= 0) comissao += Number(r[iCom]) || 0;
                if (iAcre >= 0) acrescDesc += Number(r[iAcre]) || 0;
                if (iDesc >= 0) acrescDesc -= Number(r[iDesc]) || 0;
                if (iQtd >= 0) totalItens += Number(r[iQtd]) || 0;

                if (iFrete >= 0 && iCod >= 0) {
                    const key = `${r[iBanco] ?? ''}|${r[iCod]}`;
                    if (!freteKeys.has(key)) {
                        freteKeys.add(key);
                        frete += Number(r[iFrete]) || 0;
                    }
                }
            });

            const vendas = vendaProd + vendaServ;
            const total = vendas - devolucao + frete;
            const custoTotal = custoProd + custoServ;
            const baseLucro = Math.max(vendas - devolucao, 0);
            const lucroBruto = baseLucro - custoTotal;
            const lucroLiquido = lucroBruto - comissao;
            const markupProd = custoProd > 0 ? ((vendaProd - custoProd) / custoProd) * 100 : null;
            const markupServ = custoServ > 0 ? ((vendaServ - custoServ) / custoServ) * 100 : null;

            return {
                vendaProd, vendaServ, devolucao, vendas, frete, total,
                custoProd, custoServ, custoTotal, comissao, acrescDesc, totalItens,
                lucroBruto, lucroLiquido, baseLucro, markupProd, markupServ,
            };
        };

        let abcdeState = null;
        let abcdeModalItems = [];

        const cell = (...names) => {
            for (const name of names) {
                const i = colIdx(name);
                if (i >= 0) return i;
            }
            return -1;
        };
        const pick = (r, ...names) => {
            const i = cell(...names);
            return i >= 0 ? r[i] : null;
        };

        const calcAbcde = () => {
            const iValor = cell('ValorProdutos', 'ValorTotal');
            const iCusto = cell('CustoProdutos', 'TotalCusto', 'CustoTotal', 'ValorTotalCusto');
            const iCod = cell('CodigoProduto');
            const iQtd = cell('Quantidade');
            if (iValor < 0 || iCod < 0) return null;

            const byProduct = new Map();
            rows.forEach((r) => {
                const code = r[iCod];
                if (code === null || code === undefined || code === '') return;
                const valor = Math.max(0, Number(r[iValor]) || 0);
                const custo = Math.max(0, Number(iCusto >= 0 ? r[iCusto] : 0) || 0);
                const qtd = Number(iQtd >= 0 ? r[iQtd] : 0) || 0;
                const prev = byProduct.get(String(code));
                if (prev) {
                    prev.valor += valor;
                    prev.custo += custo;
                    prev.quantidade += qtd;
                    return;
                }
                const margemCol = Number(pick(r, 'MargemLiquidaProduto'));
                byProduct.set(String(code), {
                    codigo: code,
                    descricao: pick(r, 'Produto', 'Descricao') ?? '',
                    codigoBarras: pick(r, 'CodigoBarras') ?? '',
                    secao: pick(r, 'Secao') ?? '',
                    grupo: pick(r, 'GrupoProduto', 'Grupo') ?? '',
                    subgrupo: pick(r, 'SubGrupo') ?? '',
                    marca: pick(r, 'MarcaFabricante', 'Fabricante') ?? '',
                    quantidade: qtd,
                    valor,
                    custo,
                    margem: Number.isFinite(margemCol) ? margemCol : null,
                });
            });

            const items = [...byProduct.values()].sort((a, b) => b.valor - a.valor);
            const totalValor = items.reduce((acc, it) => acc + it.valor, 0);
            const totalCusto = items.reduce((acc, it) => acc + it.custo, 0);
            const totalItens = items.length;
            if (!totalItens || totalValor <= 0) return null;

            const buckets = {
                A: { itens: 0, valor: 0, custo: 0, items: [] },
                B: { itens: 0, valor: 0, custo: 0, items: [] },
                C: { itens: 0, valor: 0, custo: 0, items: [] },
                D: { itens: 0, valor: 0, custo: 0, items: [] },
                E: { itens: 0, valor: 0, custo: 0, items: [] },
            };
            let cum = 0;
            items.forEach((it) => {
                const before = cum;
                cum += it.valor / totalValor;
                let curva = 'E';
                if (before < 0.60) curva = 'A';
                else if (before < 0.80) curva = 'B';
                else if (before < 0.90) curva = 'C';
                else if (before < 0.97) curva = 'D';
                const margem = it.margem != null
                    ? it.margem
                    : (it.valor > 0 ? ((it.valor - it.custo) / it.valor) * 100 : 0);
                const row = { ...it, curva, margem };
                buckets[curva].itens += 1;
                buckets[curva].valor += it.valor;
                buckets[curva].custo += it.custo;
                buckets[curva].items.push(row);
            });

            const curves = ['A', 'B', 'C', 'D', 'E'].map((c) => {
                const b = buckets[c];
                return {
                    curva: c,
                    itens: b.itens,
                    pctItens: totalItens ? (b.itens / totalItens) * 100 : 0,
                    valor: b.valor,
                    pctVenda: totalValor ? (b.valor / totalValor) * 100 : 0,
                    custo: b.custo,
                    pctCusto: totalCusto ? (b.custo / totalCusto) * 100 : 0,
                    items: b.items,
                };
            });

            const topN = 30;
            const topValor = items.slice(0, topN).reduce((acc, it) => acc + it.valor, 0);
            const topPct = totalValor ? (topValor / totalValor) * 100 : 0;
            const ticketMedio = totalItens ? totalValor / totalItens : 0;

            return { curves, totalItens, totalValor, totalCusto, topN, topPct, ticketMedio };
        };

        const openAbcdeCurve = (curva) => {
            const curve = abcdeState?.curves?.find((c) => c.curva === curva);
            if (!curve) return;
            abcdeModalItems = curve.items;
            const modal = $('#abcde-modal');
            if (!modal) return;
            $('[data-abcde-modal-title]', modal).textContent = `Curva ${curva} · itens`;
            $('[data-abcde-modal-sub]', modal).textContent =
                `${curve.itens.toLocaleString('pt-BR')} produto(s) · venda ${fmtNumber(curve.valor)} · custo ${fmtNumber(curve.custo)} · ${fmtNumber(curve.pctVenda, 2)}% da venda`;
            $('[data-abcde-modal-count]', modal).textContent = `${abcdeModalItems.length.toLocaleString('pt-BR')} registro(s)`;
            $('[data-abcde-modal-body]', modal).innerHTML = abcdeModalItems.map((it) => `
                <tr>
                    <td>${escapeHtml(it.codigo ?? '')}</td>
                    <td title="${escapeHtml(it.descricao ?? '')}">${escapeHtml(it.descricao ?? '')}</td>
                    <td>${escapeHtml(it.codigoBarras ?? '')}</td>
                    <td>${escapeHtml(it.secao ?? '')}</td>
                    <td>${escapeHtml(it.grupo ?? '')}</td>
                    <td>${escapeHtml(it.subgrupo ?? '')}</td>
                    <td>${escapeHtml(it.marca ?? '')}</td>
                    <td class="num">${fmtNumber(it.quantidade)}</td>
                    <td class="num">${fmtNumber(it.valor)}</td>
                    <td class="num">${fmtNumber(it.custo)}</td>
                    <td class="num">${fmtNumber(it.margem, 2)}</td>
                </tr>`).join('') || `<tr><td colspan="11" class="empty-row">Nenhum item nesta curva.</td></tr>`;
            openModal(modal);
        };

        const exportAbcdeModal = () => {
            if (typeof XLSX === 'undefined') return toast('Biblioteca do Excel não carregou. Verifique a internet.', 'error');
            if (!abcdeModalItems.length) return toast('Não há itens para exportar.', 'error');
            const headers = ['Código', 'Descrição', 'Cód. barras', 'Seção', 'Grupo', 'Subgrupo', 'Marca', 'Quantidade', 'Valor vendido', 'Custo', 'Margem %'];
            const aoa = [
                headers,
                ...abcdeModalItems.map((it) => [
                    it.codigo, it.descricao, it.codigoBarras, it.secao, it.grupo, it.subgrupo, it.marca,
                    Number(it.quantidade) || 0, Number(it.valor) || 0, Number(it.custo) || 0, Number(it.margem) || 0,
                ]),
            ];
            const ws = XLSX.utils.aoa_to_sheet(aoa);
            Object.keys(ws).forEach((ref) => {
                const cell = ws[ref];
                if (ref[0] === '!' || !cell || cell.t !== 'n') return;
                cell.z = Number.isInteger(cell.v) ? '#,##0' : '#,##0.00';
            });
            const wb = XLSX.utils.book_new();
            const curve = abcdeModalItems[0]?.curva || 'X';
            XLSX.utils.book_append_sheet(wb, ws, `Curva ${curve}`.slice(0, 31));
            const name = `${String(data.title).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase()}-curva-${String(curve).toLowerCase()}.xlsx`;
            XLSX.writeFile(wb, name, { compression: true });
            toast('Excel da curva gerado.');
        };

        const renderAbcde = () => {
            if (!abcdeEl || !isVendasProdutos) {
                if (abcdeEl) abcdeEl.hidden = true;
                abcdeState = null;
                return;
            }
            const dataAbc = calcAbcde();
            abcdeState = dataAbc;
            if (!dataAbc) {
                abcdeEl.hidden = true;
                return;
            }
            abcdeEl.hidden = false;
            const rowsHtml = dataAbc.curves.map((c) => `
                <tr data-abcde-curve="${c.curva}" title="Clique para ver os itens da curva ${c.curva}">
                    <td><span class="abcde-class">CURVA ${c.curva}</span></td>
                    <td class="num">${c.itens.toLocaleString('pt-BR')}</td>
                    <td class="num">${fmtNumber(c.pctItens, 2)}%</td>
                    <td class="num">${fmtNumber(c.valor)}</td>
                    <td class="num">${fmtNumber(c.pctVenda, 2)}%</td>
                    <td class="num">${fmtNumber(c.custo)}</td>
                    <td class="num">${fmtNumber(c.pctCusto, 2)}%</td>
                </tr>`).join('');
            abcdeEl.innerHTML = `
                <div class="abcde-head">
                    <h3><i class="bi bi-pie-chart-fill"></i> Curva ABCDE</h3>
                    <p class="hint">Clique em uma curva para listar os itens · A 60% · B 80% · C 90% · D 97% · E restante</p>
                </div>
                <div class="abcde-table-wrap">
                    <table class="abcde-table">
                        <thead>
                            <tr>
                                <th>Classificação</th>
                                <th class="num">Qtd itens</th>
                                <th class="num">% itens</th>
                                <th class="num">Vlr venda</th>
                                <th class="num">% venda</th>
                                <th class="num">Custo</th>
                                <th class="num">% custo</th>
                            </tr>
                        </thead>
                        <tbody>${rowsHtml}</tbody>
                        <tfoot>
                            <tr>
                                <td>Total</td>
                                <td class="num">${dataAbc.totalItens.toLocaleString('pt-BR')}</td>
                                <td class="num">100,00%</td>
                                <td class="num">${fmtNumber(dataAbc.totalValor)}</td>
                                <td class="num">100,00%</td>
                                <td class="num">${fmtNumber(dataAbc.totalCusto)}</td>
                                <td class="num">100,00%</td>
                            </tr>
                            <tr class="abcde-top30">
                                <td>TOP · ${dataAbc.topN}</td>
                                <td class="num" colspan="5"></td>
                                <td class="num"><span class="abcde-pill">${fmtNumber(dataAbc.topPct, 2)}%</span></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="abcde-foot">
                    <div class="abcde-metric is-accent">
                        <span>Produtos</span>
                        <strong>${dataAbc.totalItens.toLocaleString('pt-BR')}</strong>
                    </div>
                    <div class="abcde-metric">
                        <span>Venda total</span>
                        <strong>${fmtNumber(dataAbc.totalValor)}</strong>
                    </div>
                    <div class="abcde-metric">
                        <span>Custo total</span>
                        <strong>${fmtNumber(dataAbc.totalCusto)}</strong>
                    </div>
                    <div class="abcde-metric">
                        <span>Venda média / produto</span>
                        <strong>${fmtNumber(dataAbc.ticketMedio)}</strong>
                    </div>
                    <div class="abcde-metric">
                        <span>Top ${dataAbc.topN} · % venda</span>
                        <strong>${fmtNumber(dataAbc.topPct, 2)}%</strong>
                    </div>
                </div>`;

            abcdeEl.onclick = (e) => {
                const row = e.target.closest('[data-abcde-curve]');
                if (!row || !abcdeEl.contains(row)) return;
                openAbcdeCurve(row.dataset.abcdeCurve);
            };
        };

        const abcdeExportBtn = $('[data-abcde-export-xlsx]');
        if (abcdeExportBtn) abcdeExportBtn.addEventListener('click', exportAbcdeModal);

        const calcAbcClientes = () => {
            if (!isAbcClientes) return null;
            const iCurva = colIdx('Curva');
            const iVenda = colIdx('TotalVenda');
            const iQtd = colIdx('QtdeVendida');
            const iCusto = colIdx('TotalCusto');
            const iLucro = colIdx('Lucro');
            const buckets = { A: { itens: 0, venda: 0, qtd: 0, custo: 0, lucro: 0, items: [] }, B: { itens: 0, venda: 0, qtd: 0, custo: 0, lucro: 0, items: [] }, C: { itens: 0, venda: 0, qtd: 0, custo: 0, lucro: 0, items: [] } };
            rows.forEach((r) => {
                const curva = String(r[iCurva] ?? '').toUpperCase();
                if (!buckets[curva]) return;
                const item = {
                    curva,
                    posicao: pick(r, 'Posicao'),
                    codigo: pick(r, 'CodigoCliente'),
                    cliente: pick(r, 'RazaoCliente') ?? '',
                    fantasia: pick(r, 'NomeFantasia') ?? '',
                    cnpj: pick(r, 'CNPJ') ?? '',
                    cidade: pick(r, 'Cidade') ?? '',
                    uf: pick(r, 'UF') ?? '',
                    qtdeVendas: Number(pick(r, 'QtdeVendas')) || 0,
                    quantidade: Number(iQtd >= 0 ? r[iQtd] : 0) || 0,
                    valor: Number(iVenda >= 0 ? r[iVenda] : 0) || 0,
                    custo: Number(iCusto >= 0 ? r[iCusto] : 0) || 0,
                    lucro: Number(iLucro >= 0 ? r[iLucro] : 0) || 0,
                    margem: Number(pick(r, 'MargemPct')) || 0,
                    ticket: Number(pick(r, 'TicketMedio')) || 0,
                    total: Number(pick(r, 'Total')) || 0,
                };
                buckets[curva].itens += 1;
                buckets[curva].venda += item.valor;
                buckets[curva].qtd += item.quantidade;
                buckets[curva].custo += item.custo;
                buckets[curva].lucro += item.lucro;
                buckets[curva].items.push(item);
            });
            const totalItens = rows.length;
            const totalVenda = Object.values(buckets).reduce((a, b) => a + b.venda, 0);
            const totalCusto = Object.values(buckets).reduce((a, b) => a + b.custo, 0);
            const totalLucro = Object.values(buckets).reduce((a, b) => a + b.lucro, 0);
            const curves = ['A', 'B', 'C'].map((c) => {
                const b = buckets[c];
                return {
                    curva: c,
                    itens: b.itens,
                    pctItens: totalItens ? (b.itens / totalItens) * 100 : 0,
                    valor: b.venda,
                    pctVenda: totalVenda ? (b.venda / totalVenda) * 100 : 0,
                    qtd: b.qtd,
                    custo: b.custo,
                    lucro: b.lucro,
                    pctLucro: totalLucro ? (b.lucro / totalLucro) * 100 : 0,
                    items: b.items,
                };
            });
            return { curves, totalItens, totalVenda, totalCusto, totalLucro };
        };

        const openAbcClientesCurve = (curva) => {
            const curve = abcCliState?.curves?.find((c) => c.curva === curva);
            if (!curve) return;
            abcCliModalItems = curve.items;
            const modal = $('#abc-clientes-modal');
            if (!modal) return;
            $('[data-abc-cli-modal-title]', modal).textContent = `Curva ${curva} · clientes`;
            $('[data-abc-cli-modal-sub]', modal).textContent =
                `${curve.itens.toLocaleString('pt-BR')} cliente(s) · venda ${fmtNumber(curve.valor)} · lucro ${fmtNumber(curve.lucro)} · ${fmtNumber(curve.pctVenda, 2)}% da venda`;
            $('[data-abc-cli-modal-count]', modal).textContent = `${abcCliModalItems.length.toLocaleString('pt-BR')} registro(s)`;
            $('[data-abc-cli-modal-body]', modal).innerHTML = abcCliModalItems.map((it) => `
                <tr>
                    <td class="num">${escapeHtml(it.posicao ?? '')}</td>
                    <td>${escapeHtml(it.codigo ?? '')}</td>
                    <td title="${escapeHtml(it.cliente ?? '')}">${escapeHtml(it.cliente ?? '')}${it.fantasia ? `<div class="muted">${escapeHtml(it.fantasia)}</div>` : ''}</td>
                    <td class="mono">${escapeHtml(it.cnpj ?? '')}</td>
                    <td>${escapeHtml([it.cidade, it.uf].filter(Boolean).join(' / '))}</td>
                    <td class="num">${fmtNumber(it.qtdeVendas, 0)}</td>
                    <td class="num">${fmtNumber(it.quantidade)}</td>
                    <td class="num">${fmtNumber(it.valor)}</td>
                    <td class="num">${fmtNumber(it.custo)}</td>
                    <td class="num">${fmtNumber(it.lucro)}</td>
                    <td class="num">${fmtNumber(it.margem, 2)}</td>
                </tr>`).join('') || `<tr><td colspan="11" class="empty-row">Nenhum cliente nesta curva.</td></tr>`;
            openModal(modal);
            setAbcCliCurveFilter(curva);
        };

        const exportAbcCliXlsx = () => {
            if (typeof XLSX === 'undefined') return toast('Biblioteca do Excel não carregou. Verifique a internet.', 'error');
            if (!abcCliModalItems.length) return toast('Não há clientes para exportar.', 'error');
            const headers = ['Posição', 'Código', 'Cliente', 'Fantasia', 'CNPJ', 'Cidade', 'UF', 'Vendas', 'Qtde', 'Total venda', 'Custo', 'Lucro', 'Margem %'];
            const aoa = [
                headers,
                ...abcCliModalItems.map((it) => [
                    it.posicao, it.codigo, it.cliente, it.fantasia, it.cnpj, it.cidade, it.uf,
                    Number(it.qtdeVendas) || 0, Number(it.quantidade) || 0, Number(it.valor) || 0,
                    Number(it.custo) || 0, Number(it.lucro) || 0, Number(it.margem) || 0,
                ]),
            ];
            const ws = XLSX.utils.aoa_to_sheet(aoa);
            Object.keys(ws).forEach((ref) => {
                const cell = ws[ref];
                if (ref[0] === '!' || !cell || cell.t !== 'n') return;
                cell.z = Number.isInteger(cell.v) ? '#,##0' : '#,##0.00';
            });
            const wb = XLSX.utils.book_new();
            const curve = abcCliModalItems[0]?.curva || 'X';
            XLSX.utils.book_append_sheet(wb, ws, `Curva ${curve}`.slice(0, 31));
            const name = `${String(data.title).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase()}-curva-${String(curve).toLowerCase()}.xlsx`;
            XLSX.writeFile(wb, name, { compression: true });
            toast('Excel da curva gerado.');
        };

        const exportAbcCliPdf = () => {
            if (!window.jspdf?.jsPDF) return toast('Biblioteca de PDF não carregou. Verifique a internet.', 'error');
            if (!abcCliModalItems.length) return toast('Não há clientes para exportar.', 'error');
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF({ orientation: 'landscape', unit: 'pt', format: 'a4' });
            const curve = abcCliModalItems[0]?.curva || 'X';
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(14);
            doc.text(`${data.title} · Curva ${curve}`, 28, 32);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(9);
            doc.text(`${abcCliModalItems.length} cliente(s) · gerado em ${data.generated_at || ''}`, 28, 46);
            doc.autoTable({
                head: [['Pos.', 'Código', 'Cliente', 'CNPJ', 'Cidade', 'Vendas', 'Qtde', 'Total venda', 'Custo', 'Lucro', 'Margem %']],
                body: abcCliModalItems.map((it) => [
                    it.posicao, it.codigo, it.cliente, it.cnpj,
                    [it.cidade, it.uf].filter(Boolean).join('/'),
                    fmtNumber(it.qtdeVendas, 0), fmtNumber(it.quantidade), fmtNumber(it.valor),
                    fmtNumber(it.custo), fmtNumber(it.lucro), fmtNumber(it.margem, 2),
                ]),
                startY: 58,
                styles: { fontSize: 7.5, cellPadding: 2.5 },
                headStyles: { fillColor: [79, 70, 229], textColor: 255 },
                alternateRowStyles: { fillColor: [248, 249, 255] },
            });
            doc.save(`${String(data.title).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').toLowerCase()}-curva-${String(curve).toLowerCase()}.pdf`);
            toast('PDF da curva gerado.');
        };

        const syncAbcCliFilterChips = () => {
            $$('[data-abc-cli-filter]').forEach((btn) => {
                const val = btn.dataset.abcCliFilter || '';
                btn.classList.toggle('active', val === abcCliCurveFilter);
            });
        };

        let abcCliUiReady = false;
        const setAbcCliCurveFilter = (curva, refresh = true) => {
            abcCliCurveFilter = curva || '';
            syncAbcCliFilterChips();
            if (refresh && abcCliUiReady) {
                renderGrids();
                draw();
            }
        };

        const renderAbcClientes = () => {
            if (!abcClientesEl) return;
            if (!isAbcClientes) {
                abcClientesEl.hidden = true;
                abcCliState = null;
                return;
            }
            const dataAbc = calcAbcClientes();
            abcCliState = dataAbc;
            if (!dataAbc) {
                abcClientesEl.hidden = true;
                return;
            }
            abcClientesEl.hidden = false;
            const rowsHtml = dataAbc.curves.map((c) => `
                <tr data-abc-cli-curve="${c.curva}" title="Clique para ver os clientes da curva ${c.curva}">
                    <td><span class="abcde-class">CURVA ${c.curva}</span></td>
                    <td class="num">${c.itens.toLocaleString('pt-BR')}</td>
                    <td class="num">${fmtNumber(c.pctItens, 2)}%</td>
                    <td class="num">${fmtNumber(c.valor)}</td>
                    <td class="num">${fmtNumber(c.pctVenda, 2)}%</td>
                    <td class="num">${fmtNumber(c.qtd)}</td>
                    <td class="num">${fmtNumber(c.custo)}</td>
                    <td class="num">${fmtNumber(c.lucro)}</td>
                </tr>`).join('');
            abcClientesEl.innerHTML = `
                <div class="abcde-head">
                    <h3><i class="bi bi-pie-chart-fill"></i> Curva ABC · Clientes</h3>
                    <p class="hint">A = 20% · B = 30% · C = 50% dos clientes · clique na curva para listar · use o filtro no grid</p>
                </div>
                <div class="abc-cli-filters" data-abc-cli-filters>
                    <button type="button" class="chip active" data-abc-cli-filter="">Todas</button>
                    <button type="button" class="chip" data-abc-cli-filter="A">Curva A</button>
                    <button type="button" class="chip" data-abc-cli-filter="B">Curva B</button>
                    <button type="button" class="chip" data-abc-cli-filter="C">Curva C</button>
                </div>
                <div class="abcde-table-wrap">
                    <table class="abcde-table">
                        <thead>
                            <tr>
                                <th>Classificação</th>
                                <th class="num">Clientes</th>
                                <th class="num">% clientes</th>
                                <th class="num">Vlr venda</th>
                                <th class="num">% venda</th>
                                <th class="num">Qtde</th>
                                <th class="num">Custo</th>
                                <th class="num">Lucro</th>
                            </tr>
                        </thead>
                        <tbody>${rowsHtml}</tbody>
                    </table>
                </div>
                <div class="abcde-foot">
                    <div class="abcde-metric"><span>Clientes</span><strong>${dataAbc.totalItens.toLocaleString('pt-BR')}</strong></div>
                    <div class="abcde-metric is-accent"><span>Total venda</span><strong>${fmtNumber(dataAbc.totalVenda)}</strong></div>
                    <div class="abcde-metric"><span>Custo</span><strong>${fmtNumber(dataAbc.totalCusto)}</strong></div>
                    <div class="abcde-metric"><span>Lucro</span><strong>${fmtNumber(dataAbc.totalLucro)}</strong></div>
                </div>`;
            abcClientesEl.onclick = (e) => {
                const row = e.target.closest('[data-abc-cli-curve]');
                if (row && abcClientesEl.contains(row)) {
                    openAbcClientesCurve(row.dataset.abcCliCurve);
                    return;
                }
                const chip = e.target.closest('[data-abc-cli-filter]');
                if (chip && abcClientesEl.contains(chip)) {
                    setAbcCliCurveFilter(chip.dataset.abcCliFilter || '');
                }
            };
            syncAbcCliFilterChips();
        };

        $('[data-abc-cli-export-xlsx]')?.addEventListener('click', exportAbcCliXlsx);
        $('[data-abc-cli-export-pdf]')?.addEventListener('click', exportAbcCliPdf);

        const calcResumoVendedor = () => {
            const sum = (...names) => {
                for (const name of names) {
                    const i = colIdx(name);
                    if (i >= 0) return rows.reduce((acc, r) => acc + (Number(r[i]) || 0), 0);
                }
                return 0;
            };
            const totalVendas = sum('TotalVendas');
            const avista = sum('Avista');
            const prazo = sum('APrazo');
            const produtos = sum('ValorTotalProdutos');
            const servicos = sum('TotalServicos');
            const pedidos = sum('TotalPedidos');
            const custoProd = sum('CustoProdutos');
            const custoServ = sum('CustoServicos');
            const custoTotal = sum('CustoTotal') || (custoProd + custoServ);
            const comissao = sum('TotalComissao');
            const devolucao = sum('TotalDevolucao');
            const frete = sum('ValorFrete');
            const qtde = sum('QtdeItens');
            const baseLucro = Math.max(totalVendas - devolucao, 0);
            const lucroBruto = sum('LucroBruto') || (baseLucro - custoTotal);
            const lucroLiquido = sum('LucroLiquido') || (lucroBruto - comissao);
            return {
                totalVendas, avista, prazo, produtos, servicos, pedidos,
                custoProd, custoServ, custoTotal, comissao, devolucao, frete, qtde,
                baseLucro, lucroBruto, lucroLiquido,
                vendedores: distinct('CodigoVendedor') ?? rows.length,
            };
        };

        const renderTotalizacao = () => {
            if (!totalizacaoEl) return;
            if (!isVendasAnalitico && !isResumoVendedor) {
                totalizacaoEl.hidden = true;
                return;
            }
            const fmtDash = (n) => (Math.abs(n) < 0.00001 ? '<span class="tot-dash">—</span>' : escapeHtml(fmtNumber(n)));
            const markupLabel = (m) => (m == null ? '' : `<span class="tot-meta">% ${escapeHtml(fmtNumber(m, 2))}</span>`);

            if (isResumoVendedor) {
                const t = calcResumoVendedor();
                totalizacaoEl.hidden = false;
                totalizacaoEl.innerHTML = `
                    <div class="totalizacao-head"><i class="bi bi-calculator"></i><h3>Totalização</h3></div>
                    <div class="totalizacao-body">
                        <div class="totalizacao-col">
                            <div class="tot-row is-main"><span class="tot-label">Total Vendas</span><span class="tot-value">${escapeHtml(fmtNumber(t.totalVendas))}</span></div>
                            <div class="tot-row is-sub"><span class="tot-label">À Vista</span><span class="tot-value">${fmtDash(t.avista)}${markupLabel(t.totalVendas ? (t.avista / t.totalVendas) * 100 : null)}</span></div>
                            <div class="tot-row is-sub"><span class="tot-label">À Prazo</span><span class="tot-value">${fmtDash(t.prazo)}${markupLabel(t.totalVendas ? (t.prazo / t.totalVendas) * 100 : null)}</span></div>
                            <div class="tot-row"><span class="tot-label">Devoluções</span><span class="tot-value">${fmtDash(t.devolucao)}</span></div>
                            <div class="tot-row"><span class="tot-label">Frete</span><span class="tot-value">${fmtDash(t.frete)}</span></div>
                            <div class="tot-row"><span class="tot-label">Qtde itens</span><span class="tot-value">${escapeHtml(fmtNumber(t.qtde))}</span></div>
                        </div>
                        <div class="totalizacao-col">
                            <div class="tot-row is-main"><span class="tot-label">Total Pedidos</span><span class="tot-value">${escapeHtml(fmtNumber(t.pedidos))}</span></div>
                            <div class="tot-row is-sub"><span class="tot-label">Produtos</span><span class="tot-value">${fmtDash(t.produtos)}${markupLabel(t.pedidos ? (t.produtos / t.pedidos) * 100 : null)}</span></div>
                            <div class="tot-row is-sub"><span class="tot-label">Serviços</span><span class="tot-value">${fmtDash(t.servicos)}${markupLabel(t.pedidos ? (t.servicos / t.pedidos) * 100 : null)}</span></div>
                            <div class="tot-row is-main"><span class="tot-label">Total de Custo</span><span class="tot-value">${escapeHtml(fmtNumber(t.custoTotal))}</span></div>
                            <div class="tot-row is-sub"><span class="tot-label">Custo produtos</span><span class="tot-value">${fmtDash(t.custoProd)}</span></div>
                            <div class="tot-row is-sub"><span class="tot-label">Custo serviços</span><span class="tot-value">${fmtDash(t.custoServ)}</span></div>
                            <div class="tot-row"><span class="tot-label">Comissão</span><span class="tot-value">${fmtDash(t.comissao)}</span></div>
                        </div>
                    </div>
                    <div class="totalizacao-foot">
                        <div class="tot-metric"><span>Vendedores</span><strong>${Number(t.vendedores).toLocaleString('pt-BR')}</strong></div>
                        <div class="tot-metric">
                            <span>Lucro Bruto</span>
                            <span class="tot-pct">${escapeHtml(pctOrDash(t.lucroBruto, t.baseLucro))}</span>
                            <strong>${escapeHtml(fmtNumber(t.lucroBruto))}</strong>
                        </div>
                        <div class="tot-metric is-net">
                            <span>Lucro Líquido</span>
                            <span class="tot-pct">${escapeHtml(pctOrDash(t.lucroLiquido, t.baseLucro))}</span>
                            <strong>${escapeHtml(fmtNumber(t.lucroLiquido))}</strong>
                        </div>
                    </div>`;
                return;
            }

            const t = calcVendasTotalizacao();
            totalizacaoEl.hidden = false;
            totalizacaoEl.innerHTML = `
                <div class="totalizacao-head"><i class="bi bi-calculator"></i><h3>Totalização</h3></div>
                <div class="totalizacao-body">
                    <div class="totalizacao-col">
                        <div class="tot-row is-main"><span class="tot-label">Total de Custo</span><span class="tot-value">${escapeHtml(fmtNumber(t.custoTotal))}</span></div>
                        <div class="tot-row is-sub"><span class="tot-label">Produtos</span><span class="tot-value">${fmtDash(t.custoProd)}${markupLabel(t.markupProd)}</span></div>
                        <div class="tot-row is-sub"><span class="tot-label">Serviços</span><span class="tot-value">${fmtDash(t.custoServ)}${markupLabel(t.markupServ)}</span></div>
                        <div class="tot-row"><span class="tot-label">Total Comissão</span><span class="tot-value">${fmtDash(t.comissao)}</span></div>
                        <div class="tot-row"><span class="tot-label">Acrésc/Desc</span><span class="tot-value">${fmtDash(t.acrescDesc)}</span></div>
                        <div class="tot-row"><span class="tot-label">Total Itens</span><span class="tot-value">${escapeHtml(fmtNumber(t.totalItens))}</span></div>
                    </div>
                    <div class="totalizacao-col">
                        <div class="tot-row is-main"><span class="tot-label">Vendas</span><span class="tot-value">${escapeHtml(fmtNumber(t.vendas))}</span></div>
                        <div class="tot-row"><span class="tot-label">Devoluções</span><span class="tot-value">${fmtDash(t.devolucao)}</span></div>
                        <div class="tot-row is-total"><span class="tot-label">Total</span><span class="tot-value">${escapeHtml(fmtNumber(t.total))}</span></div>
                        <div class="tot-row is-sub"><span class="tot-label">Produtos</span><span class="tot-value">${fmtDash(t.vendaProd)}</span></div>
                        <div class="tot-row is-sub"><span class="tot-label">Serviços</span><span class="tot-value">${fmtDash(t.vendaServ)}</span></div>
                        <div class="tot-row is-sub"><span class="tot-label">Frete</span><span class="tot-value">${fmtDash(t.frete)}</span></div>
                    </div>
                </div>
                <div class="totalizacao-foot">
                    <div class="tot-metric"><span>Registros</span><strong>${rows.length.toLocaleString('pt-BR')}</strong></div>
                    <div class="tot-metric">
                        <span>Lucro Bruto</span>
                        <span class="tot-pct">${escapeHtml(pctOrDash(t.lucroBruto, t.baseLucro))}</span>
                        <strong>${escapeHtml(fmtNumber(t.lucroBruto))}</strong>
                    </div>
                    <div class="tot-metric is-net">
                        <span>Lucro Líquido</span>
                        <span class="tot-pct">${escapeHtml(pctOrDash(t.lucroLiquido, t.baseLucro))}</span>
                        <strong>${escapeHtml(fmtNumber(t.lucroLiquido))}</strong>
                    </div>
                </div>`;
        };

        const renderKpis = () => {
            const vi = Number(valueSel.value);
            const cards = [];
            const pctShare = (part, whole) => (whole > 0 ? `${fmtNumber((part / whole) * 100, 1)}% da venda` : '— da venda');
            const pushCard = (cls, icon, label, value, hint = '') => {
                cards.push([cls, icon, label, value, hint]);
            };

            pushCard('stat-indigo', 'bi-list-ol', 'Registros', rows.length.toLocaleString('pt-BR'));

            if (isEficienciaEstoque) {
                const sumCol = (name) => {
                    const i = colIdx(name);
                    return i >= 0 ? rows.reduce((acc, r) => acc + (Number(r[i]) || 0), 0) : 0;
                };
                const avgEff = (() => {
                    const i = colIdx('EficienciaPct');
                    if (i < 0 || !rows.length) return null;
                    return rows.reduce((acc, r) => acc + (Number(r[i]) || 0), 0) / rows.length;
                })();
                pushCard('stat-cyan', 'bi-box-seam', 'SKUs estoque', sumCol('EstoqueCadastrado').toLocaleString('pt-BR') || sumCol('SkusEstoqueCalc').toLocaleString('pt-BR'));
                pushCard('stat-pink', 'bi-cart-check', 'SKUs vendidos', sumCol('SkusVendidosCalc').toLocaleString('pt-BR'));
                if (avgEff != null) pushCard('stat-amber', 'bi-speedometer2', 'Eficiência média', `${fmtNumber(avgEff, 2)}%`);
                pushCard('stat-indigo', 'bi-currency-dollar', 'Custo estoque', fmtNumber(sumCol('CustoEstoque')));
            } else if (isResumoDiario) {
                const totalFinal = rows.reduce((acc, r) => acc + (Number(r[colIdx('ValorFinalPagamentos')]) || 0), 0);
                const totalAvista = rows.reduce((acc, r) => acc + (Number(r[colIdx('Avista')]) || 0), 0);
                const totalPrazo = rows.reduce((acc, r) => acc + (Number(r[colIdx('APrazo')]) || 0), 0);
                const dias = distinct('DataReferencia') ?? distinct('DataVenda') ?? 0;
                pushCard('stat-cyan', 'bi-calendar3', 'Dias', dias);
                pushCard('stat-pink', 'bi-cash-stack', 'Valor líquido', fmtNumber(totalFinal));
                pushCard('stat-amber', 'bi-wallet2', 'À vista', fmtNumber(totalAvista), pctShare(totalAvista, totalFinal));
                pushCard('stat-indigo', 'bi-credit-card', 'À prazo', fmtNumber(totalPrazo), pctShare(totalPrazo, totalFinal));
            } else if (isResumoVendedor) {
                const t = calcResumoVendedor();
                pushCard('stat-cyan', 'bi-people', 'Vendedores', Number(t.vendedores).toLocaleString('pt-BR'));
                pushCard('stat-pink', 'bi-cash-stack', 'Total vendas', fmtNumber(t.totalVendas));
                pushCard('stat-amber', 'bi-wallet2', 'À vista', fmtNumber(t.avista), pctShare(t.avista, t.totalVendas));
                pushCard('stat-indigo', 'bi-credit-card', 'À prazo', fmtNumber(t.prazo), pctShare(t.prazo, t.totalVendas));
                pushCard(
                    'stat-cyan',
                    'bi-graph-up-arrow',
                    'Lucro líquido',
                    fmtNumber(t.lucroLiquido),
                    t.baseLucro ? `${fmtNumber((t.lucroLiquido / t.baseLucro) * 100, 1)}% da venda` : '—',
                );
            } else if (isDre) {
                const iDesc = colIdx('Descricao');
                const iValor = colIdx('Valor');
                const byDesc = new Map();
                rows.forEach((r) => {
                    const desc = String(r[iDesc] ?? '');
                    byDesc.set(desc, (byDesc.get(desc) || 0) + (Number(r[iValor]) || 0));
                });
                const totalVendas = byDesc.get('(=) Total de Vendas') || 0;
                const lucroBruto = byDesc.get('(=) Lucro Bruto') || 0;
                const despesas = byDesc.get('(-) Total de Despesas') || 0;
                const liquido = byDesc.get('(=) Resultado Líquido') || 0;
                const pct = (n, base) => (base ? `${fmtNumber((n / base) * 100, 1)}%` : '—');
                pushCard('stat-pink', 'bi-cart-check', 'Total de vendas', fmtNumber(totalVendas));
                pushCard('stat-cyan', 'bi-graph-up-arrow', 'Lucro bruto', fmtNumber(lucroBruto), pct(lucroBruto, totalVendas));
                pushCard('stat-amber', 'bi-wallet2', 'Total de despesas', fmtNumber(despesas), pct(despesas, totalVendas));
                pushCard('stat-indigo', 'bi-trophy', 'Resultado líquido', fmtNumber(liquido), pct(liquido, totalVendas));
            } else if (isResumoFinanceiro) {
                const sumM = (key) => {
                    const i = colIdx(key);
                    return i < 0 ? 0 : rows.reduce((acc, r) => acc + (Number(r[i]) || 0), 0);
                };
                pushCard('stat-pink', 'bi-cart-check', 'Vendas', `R$ ${fmtNumber(sumM('Vendas'))}`);
                pushCard('stat-cyan', 'bi-box-seam', 'Produtos', `R$ ${fmtNumber(sumM('Produtos'))}`);
                pushCard('stat-amber', 'bi-arrow-down-circle', 'C. Recebidas', `R$ ${fmtNumber(sumM('ContasRecebidas'))}`);
                pushCard('stat-indigo', 'bi-arrow-up-circle', 'C. Pagas', `R$ ${fmtNumber(sumM('ContasPagas'))}`);
                pushCard('stat-teal', 'bi-receipt', 'NF faturadas', `R$ ${fmtNumber(sumM('NFFaturadas'))}`);
            } else if (isReceitasDespesas) {
                const sumM = (key) => {
                    const i = colIdx(key);
                    return i < 0 ? 0 : rows.reduce((acc, r) => acc + (Number(r[i]) || 0), 0);
                };
                const vendas = sumM('ValorVendas');
                const desp = sumM('TotalDespesas');
                const saldo = vendas - desp;
                pushCard('stat-cyan', 'bi-graph-up-arrow', 'Receitas', `R$ ${fmtNumber(vendas)}`);
                pushCard('stat-amber', 'bi-graph-down-arrow', 'Despesas', `R$ ${fmtNumber(desp)}`);
                pushCard(saldo >= 0 ? 'stat-teal' : 'stat-pink', 'bi-wallet2', 'Saldo', `R$ ${fmtNumber(saldo)}`,
                    vendas ? `${fmtNumber((saldo / vendas) * 100, 1)}% das receitas` : '—');
                pushCard('stat-indigo', 'bi-calendar3', 'Meses', rows.length.toLocaleString('pt-BR'));
            } else if (isReceitasDetalhe) {
                const iVal = colIdx('ValorVendas');
                const total = iVal < 0 ? 0 : rows.reduce((acc, r) => acc + (Number(r[iVal]) || 0), 0);
                pushCard('stat-cyan', 'bi-graph-up-arrow', 'Receitas', `R$ ${fmtNumber(total)}`);
                pushCard('stat-indigo', 'bi-receipt', 'Vendas', rows.length.toLocaleString('pt-BR'));
            } else if (isDespesasDetalhe) {
                const iVal = colIdx('ValorPago');
                const total = iVal < 0 ? 0 : rows.reduce((acc, r) => acc + (Number(r[iVal]) || 0), 0);
                pushCard('stat-amber', 'bi-graph-down-arrow', 'Despesas', `R$ ${fmtNumber(total)}`);
                pushCard('stat-indigo', 'bi-receipt', 'Títulos', rows.length.toLocaleString('pt-BR'));
            } else if (isNotasFiscais) {
                const iTipo = colIdx('TipoRegistro');
                const iSeq = colIdx('Sequencia');
                const iTotal = colIdx('TotalNF');
                const iProd = colIdx('ValorTotalProduto');
                const iIcms = colIdx('ValorIcms');
                const docs = new Set();
                const byTipo = new Map();
                let totalProd = 0;
                let totalIcms = 0;
                rows.forEach((r) => {
                    const tipo = String(r[iTipo] ?? '');
                    docs.add(`${tipo}|${r[iSeq]}`);
                    byTipo.set(tipo, (byTipo.get(tipo) || 0) + 1);
                    totalProd += Number(r[iProd]) || 0;
                    totalIcms += Number(r[iIcms]) || 0;
                });
                // TotalNF se repete no GROUP BY — usa mapa de doc único
                const totalNfByDoc = new Map();
                rows.forEach((r) => {
                    const key = `${r[iTipo]}|${r[iSeq]}`;
                    if (!totalNfByDoc.has(key)) totalNfByDoc.set(key, Number(r[iTotal]) || 0);
                });
                const totalNf = [...totalNfByDoc.values()].reduce((a, b) => a + b, 0);
                pushCard('stat-pink', 'bi-file-earmark-text', 'Documentos', docs.size, [...byTipo.entries()].map(([t, q]) => `${t}: ${q}`).join(' · ') || '—');
                pushCard('stat-cyan', 'bi-cash-stack', 'Total NF', fmtNumber(totalNf));
                pushCard('stat-amber', 'bi-box', 'Total produtos', fmtNumber(totalProd));
                pushCard('stat-indigo', 'bi-percent', 'ICMS', fmtNumber(totalIcms));
            } else if (isCompras) {
                const iEntrada = colIdx('CodigoEntrada');
                const iNota = colIdx('ValorTotalNota');
                const iForn = colIdx('RazaoFornecedor');
                const iTipo = colIdx('TipoNota');
                const iQtd = colIdx('QuantidadeTotal');
                const entradas = new Map();
                const forns = new Set();
                let qtd = 0;
                let semNota = 0;
                rows.forEach((r) => {
                    const cod = r[iEntrada];
                    if (!entradas.has(cod)) entradas.set(cod, Number(r[iNota]) || 0);
                    if (r[iForn]) forns.add(String(r[iForn]));
                    qtd += Number(r[iQtd]) || 0;
                    if (String(r[iTipo] ?? '') === 'Sem nota') semNota += 1;
                });
                const totalNotas = [...entradas.values()].reduce((a, b) => a + b, 0);
                pushCard('stat-pink', 'bi-box-seam', 'Entradas', entradas.size, `${forns.size} fornecedor(es)`);
                pushCard('stat-cyan', 'bi-cash-stack', 'Total notas', `R$ ${fmtNumber(totalNotas)}`);
                pushCard('stat-amber', 'bi-stack', 'Qtde itens', fmtNumber(qtd, 0));
                pushCard('stat-indigo', 'bi-file-earmark-x', 'Linhas sem nota', semNota);
            } else if (isDevolucoes) {
                const iVenda = colIdx('CodigoVenda');
                const iTipo = colIdx('TipoMovimento');
                const iValor = colIdx('ValorTotal');
                const iQtd = colIdx('Quantidade');
                const vendas = new Set();
                const byTipo = new Map();
                let total = 0;
                let qtd = 0;
                rows.forEach((r) => {
                    vendas.add(r[iVenda]);
                    const t = String(r[iTipo] ?? '');
                    byTipo.set(t, (byTipo.get(t) || 0) + 1);
                    total += Number(r[iValor]) || 0;
                    qtd += Number(r[iQtd]) || 0;
                });
                pushCard('stat-pink', 'bi-arrow-return-left', 'Devoluções', vendas.size, `${rows.length} item(ns)`);
                pushCard('stat-cyan', 'bi-cash-stack', 'Valor total', `R$ ${fmtNumber(total)}`);
                pushCard('stat-amber', 'bi-stack', 'Quantidade', fmtNumber(qtd, 3));
                pushCard('stat-indigo', 'bi-tags', 'Por tipo', [...byTipo.entries()].map(([t, n]) => `${t}: ${n}`).join(' · ') || '—');
            } else if (isServicosExecucao) {
                const iVenda = colIdx('CodigoVenda');
                const iValor = colIdx('ValorTotalServico');
                const iCusto = colIdx('CustoTotal');
                const iFunc = colIdx('NomeFuncionario');
                const os = new Set();
                const funcs = new Set();
                let total = 0;
                let custo = 0;
                rows.forEach((r) => {
                    os.add(r[iVenda]);
                    if (r[iFunc]) funcs.add(String(r[iFunc]));
                    total += Number(r[iValor]) || 0;
                    custo += Number(r[iCusto]) || 0;
                });
                pushCard('stat-pink', 'bi-wrench-adjustable', 'OS / vendas', os.size, `${rows.length} serviço(s)`);
                pushCard('stat-cyan', 'bi-cash-stack', 'Valor serviços', `R$ ${fmtNumber(total)}`);
                pushCard('stat-amber', 'bi-piggy-bank', 'Custo', `R$ ${fmtNumber(custo)}`);
                pushCard('stat-indigo', 'bi-people', 'Funcionários', funcs.size);
            } else if (isCaixaFechamento) {
                const iTipo = colIdx('TipoLinha');
                const iAber = colIdx('Abertura');
                const iIni = colIdx('SaldoInicial');
                const iFim = colIdx('SaldoFinal');
                const iDiff = colIdx('Diferenca');
                const iVenA = colIdx('VenAvista');
                const iVenP = colIdx('VenAPrazo');
                const iDataF = colIdx('DataFechamento');
                const aberturas = new Map();
                let diffAbs = 0;
                rows.forEach((r) => {
                    const tipo = String(r[iTipo] ?? '');
                    const ab = r[iAber];
                    if (tipo === 'ABERTURA' && !aberturas.has(ab)) {
                        const fechado = r[iDataF] != null && String(r[iDataF]).trim() !== '';
                        aberturas.set(ab, {
                            ini: Number(r[iIni]) || 0,
                            fim: Number(r[iFim]) || 0,
                            venA: Number(r[iVenA]) || 0,
                            venP: Number(r[iVenP]) || 0,
                            fechado,
                        });
                    }
                    if (tipo === 'CONFERENCIA') diffAbs += Math.abs(Number(r[iDiff]) || 0);
                });
                let saldoIni = 0; let saldoFim = 0; let venA = 0; let venP = 0; let fechadas = 0;
                aberturas.forEach((a) => {
                    if (a.fechado) {
                        saldoIni += a.ini;
                        saldoFim += a.fim;
                        fechadas += 1;
                    }
                    venA += a.venA;
                    venP += a.venP;
                });
                pushCard('stat-cyan', 'bi-safe2', 'Aberturas', aberturas.size.toLocaleString('pt-BR'),
                    `${fechadas} fechada(s)`);
                pushCard('stat-pink', 'bi-cash-stack', 'Saldo final', `R$ ${fmtNumber(saldoFim)}`,
                    fechadas ? `abertura R$ ${fmtNumber(saldoIni)}` : 'sem fechamento no período');
                pushCard('stat-amber', 'bi-cart-check', 'Vendas à vista', `R$ ${fmtNumber(venA)}`);
                pushCard('stat-indigo', 'bi-credit-card', 'Vendas a prazo', `R$ ${fmtNumber(venP)}`);
                pushCard(
                    Math.abs(diffAbs) < 0.005 ? 'stat-teal' : 'stat-amber',
                    'bi-ui-checks',
                    'Dif. conferência',
                    `R$ ${fmtNumber(diffAbs)}`,
                    Math.abs(diffAbs) < 0.005 ? 'conferido' : 'divergência',
                );
            } else if (isCaixaMovimentos) {
                const iTipo = colIdx('TipoMovimento');
                const iValor = colIdx('ValorPago');
                const iAber = colIdx('Abertura');
                const iConta = colIdx('ContaRP');
                const aberturas = new Set();
                let credito = 0; let debito = 0;
                const byConta = new Map();
                rows.forEach((r) => {
                    aberturas.add(r[iAber]);
                    const v = Number(r[iValor]) || 0;
                    if (String(r[iTipo] ?? '') === 'Débito') debito += v; else credito += v;
                    const cr = String(r[iConta] ?? '') || '—';
                    byConta.set(cr, (byConta.get(cr) || 0) + 1);
                });
                pushCard('stat-cyan', 'bi-safe2', 'Aberturas', aberturas.size.toLocaleString('pt-BR'));
                pushCard('stat-pink', 'bi-arrow-down-circle', 'Créditos', `R$ ${fmtNumber(credito)}`);
                pushCard('stat-amber', 'bi-arrow-up-circle', 'Débitos', `R$ ${fmtNumber(debito)}`);
                pushCard('stat-indigo', 'bi-list-ol', 'Movimentos', rows.length.toLocaleString('pt-BR'),
                    [...byConta.entries()].sort((a, b) => b[1] - a[1]).slice(0, 4).map(([k, q]) => `${k}:${q}`).join(' · ') || '—');
            } else if (isCaixaFormas) {
                const iForma = colIdx('Forma');
                const iValor = colIdx('ValorForma');
                const iAber = colIdx('Abertura');
                const byForma = new Map();
                const aberturas = new Set();
                let total = 0;
                rows.forEach((r) => {
                    aberturas.add(r[iAber]);
                    const forma = String(r[iForma] ?? '') || '—';
                    const v = Number(r[iValor]) || 0;
                    total += v;
                    byForma.set(forma, (byForma.get(forma) || 0) + v);
                });
                const top = [...byForma.entries()].sort((a, b) => Math.abs(b[1]) - Math.abs(a[1]));
                pushCard('stat-cyan', 'bi-safe2', 'Aberturas', aberturas.size.toLocaleString('pt-BR'));
                pushCard('stat-pink', 'bi-cash-stack', 'Total formas', `R$ ${fmtNumber(total)}`);
                pushCard('stat-amber', 'bi-credit-card', 'Formas', byForma.size.toLocaleString('pt-BR'));
                if (top[0]) pushCard('stat-indigo', 'bi-trophy', top[0][0], `R$ ${fmtNumber(top[0][1])}`);
            } else if (isOrcConversao || isOrcAnalitico) {
                const tot = calcOrcamentosConversao();
                pushCard('stat-cyan', 'bi-files', 'Orçamentos', tot.qtdeTotal.toLocaleString('pt-BR'));
                pushCard('stat-pink', 'bi-cart-check', 'Vendidos', tot.qtdeVendido.toLocaleString('pt-BR'),
                    `R$ ${fmtNumber(tot.valorVendido)}`);
                pushCard('stat-amber', 'bi-hourglass-split', 'Abertos', tot.qtdeAberto.toLocaleString('pt-BR'),
                    `R$ ${fmtNumber(tot.valorAberto)}`);
                pushCard('stat-indigo', 'bi-percent', 'Conversão qtde', `${fmtNumber(tot.taxaQtde, 2)} %`);
                pushCard('stat-teal', 'bi-graph-up-arrow', 'Conversão valor', `${fmtNumber(tot.taxaValor, 2)} %`);
            } else if (isFluxoContas) {
                const iTipo = colIdx('TipoLinha');
                const iSaldo = colIdx('SaldoConta');
                const iCred = colIdx('Credito');
                const iDeb = colIdx('Debito');
                let saldoContas = 0; let credito = 0; let debito = 0; let qtdContas = 0;
                rows.forEach((r) => {
                    if (String(r[iTipo]) === 'CONTA') {
                        saldoContas += Number(r[iSaldo]) || 0;
                        qtdContas += 1;
                    } else {
                        credito += Number(r[iCred]) || 0;
                        debito += Number(r[iDeb]) || 0;
                    }
                });
                const projetado = saldoContas + credito - debito;
                pushCard('stat-cyan', 'bi-bank', 'Saldo contas', fmtNumber(saldoContas), `${qtdContas} conta(s)`);
                pushCard('stat-pink', 'bi-arrow-down-circle', 'Créditos (receber)', fmtNumber(credito));
                pushCard('stat-amber', 'bi-arrow-up-circle', 'Débitos (pagar)', fmtNumber(debito));
                pushCard('stat-indigo', 'bi-graph-up', 'Saldo projetado', fmtNumber(projetado));
            } else if (isContasPagar || isContasReceber) {
                const iStatus = colIdx('Status');
                const iValor = colIdx('Valor');
                const iPend = colIdx('ValorPendente');
                const iPago = colIdx('ValorPago');
                const iInad = colIdx('Inadimplente');
                const iAtraso = colIdx('DiasAtraso');
                let total = 0; let pend = 0; let pago = 0; let qtdPend = 0;
                let inadValor = 0; let inadQtd = 0;
                rows.forEach((r) => {
                    total += Number(r[iValor]) || 0;
                    pend += iPend >= 0 ? Number(r[iPend]) || 0 : 0;
                    pago += iPago >= 0 ? Number(r[iPago]) || 0 : 0;
                    const st = String(r[iStatus] ?? '');
                    if (!/^(paga|recebida)$/i.test(st)) qtdPend += 1;
                    const isInad = iInad >= 0
                        ? Number(r[iInad]) === 1
                        : (!/^(paga|recebida)$/i.test(st) && (Number(r[iAtraso]) || 0) > 0);
                    if (isInad) {
                        inadQtd += 1;
                        inadValor += iPend >= 0 ? Number(r[iPend]) || 0 : Number(r[iValor]) || 0;
                    }
                });
                pushCard('stat-cyan', 'bi-journal-text', 'Títulos', rows.length.toLocaleString('pt-BR'));
                pushCard('stat-pink', 'bi-cash-stack', 'Valor total', fmtNumber(total));
                pushCard(
                    'stat-amber',
                    'bi-hourglass-split',
                    isContasReceber ? 'A receber' : 'A pagar',
                    fmtNumber(pend),
                    `${qtdPend.toLocaleString('pt-BR')} título(s)`,
                );
                pushCard(
                    'stat-indigo',
                    'bi-check2-circle',
                    isContasReceber ? 'Recebido' : 'Pago',
                    fmtNumber(pago),
                    total ? `${fmtNumber((pago / total) * 100, 1)}% do total` : '—',
                );
                if (isContasReceber) {
                    pushCard(
                        'stat-pink',
                        'bi-exclamation-triangle',
                        'Inadimplência',
                        fmtNumber(inadValor),
                        `${inadQtd.toLocaleString('pt-BR')} título(s) · ${total ? fmtNumber((inadValor / total) * 100, 1) : '0'}%`,
                    );
                }
                const planos = distinct('PlanoContasDescricao');
                if (planos !== null) pushCard('stat-cyan', 'bi-diagram-3', 'Planos de contas', planos);
            } else if (isVendasAnalitico) {
                const t = calcVendasTotalizacao();
                const lucro = t.lucroBruto;
                const pctLucro = t.baseLucro > 0 ? (lucro / t.baseLucro) * 100 : 0;
                pushCard('stat-cyan', 'bi-cart-check', 'Valor total', fmtNumber(t.vendas));
                pushCard('stat-amber', 'bi-coin', 'Custo total', fmtNumber(t.custoTotal));
                pushCard(
                    'stat-pink',
                    'bi-graph-up-arrow',
                    'Rentabilidade',
                    fmtNumber(lucro),
                    `${fmtNumber(pctLucro, 1)}% · custo ${fmtNumber(t.custoTotal)} × venda ${fmtNumber(t.baseLucro)}`,
                );
                pushCard('stat-indigo', 'bi-tools', 'Valor serviços', fmtNumber(t.vendaServ), pctShare(t.vendaServ, t.vendas));
                pushCard('stat-cyan', 'bi-box-seam', 'Valor produtos', fmtNumber(t.vendaProd), pctShare(t.vendaProd, t.vendas));
            } else {
                const osCount = distinct('OS');
                const vendaOS = sumCol('ValorTotalOS');
                const custoOS = sumCol('CustoTotalOS');
                const serv = sumCol('ValorServicos');
                const prod = sumCol('ValorProdutos');
                const custoServ = sumCol('CustoServicos');
                const custoProd = sumCol('CustoProdutos');
                const hasOsFinance = !!(vendaOS || serv || prod);

                if (osCount !== null) {
                    pushCard('stat-indigo', 'bi-wrench-adjustable', 'OS', osCount.toLocaleString('pt-BR'));
                }

                if (hasOsFinance) {
                    const venda = vendaOS
                        ? vendaOS.total
                        : (serv?.total || 0) + (prod?.total || 0);
                    const custo = custoOS
                        ? custoOS.total
                        : (custoServ?.total || 0) + (custoProd?.total || 0);
                    const lucro = venda - custo;
                    const pctLucro = venda > 0 ? (lucro / venda) * 100 : 0;
                    const vServ = serv?.total || 0;
                    const vProd = prod?.total || 0;
                    const devolucao = sumCol('ValorTotalDev');
                    const produtosCount = distinct('CodigoProduto');

                    if (produtosCount !== null) {
                        pushCard('stat-indigo', 'bi-box-seam', 'Produtos', produtosCount.toLocaleString('pt-BR'));
                    }
                    pushCard('stat-cyan', 'bi-cash-stack', 'Valor total', fmtNumber(venda));
                    pushCard('stat-amber', 'bi-coin', 'Custo total', fmtNumber(custo));
                    pushCard(
                        'stat-pink',
                        'bi-graph-up-arrow',
                        'Rentabilidade',
                        fmtNumber(lucro),
                        `${fmtNumber(pctLucro, 1)}% · custo ${fmtNumber(custo)} × venda ${fmtNumber(venda)}`,
                    );
                    if (serv) pushCard('stat-indigo', 'bi-tools', 'Valor serviços', fmtNumber(vServ), pctShare(vServ, venda));
                    if (prod) pushCard('stat-cyan', 'bi-box-seam', 'Valor produtos', fmtNumber(vProd), pctShare(vProd, venda));
                    if (devolucao && Math.abs(devolucao.total) > 0.00001) {
                        pushCard('stat-amber', 'bi-arrow-return-left', 'Devoluções', fmtNumber(devolucao.total));
                    }
                } else {
                    const companies = distinct('Empresa unificada');
                    if (companies !== null) pushCard('stat-amber', 'bi-buildings-fill', 'Empresas', companies);
                    pushCard('stat-cyan', 'bi-database-fill', 'Bancos', distinct('Banco') ?? 1);
                    if (valueCols.length) {
                        const total = rows.reduce((acc, r) => acc + (Number(r[vi]) || 0), 0);
                        pushCard('stat-pink', 'bi-cash-stack', `Soma · ${columns[vi]}`, fmtNumber(total));
                    }
                }
            }

            kpis.className = cards.length > 4 ? 'grid grid-stats grid-stats-wrap' : 'grid grid-stats';
            kpis.innerHTML = cards.map(([cls, icon, label, value, hint]) => `
                <div class="card stat ${cls}">
                    <div class="stat-icon"><i class="bi ${icon}"></i></div>
                    <div>
                        <span class="stat-label">${escapeHtml(label)}</span>
                        <strong class="stat-value">${escapeHtml(String(value))}</strong>
                        ${hint ? `<span class="stat-hint">${escapeHtml(hint)}</span>` : ''}
                    </div>
                </div>`).join('');
            renderTotalizacao();
            renderAbcde();
            renderAbcClientes();
            renderResumoDiario();
            renderContasPagar();
            renderContasReceber();
            renderFluxoContas();
            renderDre();
            renderResumoFinanceiro();
            renderReceitasDespesas();
            renderCaixaFechamento();
            renderOrcamentosConversao();
        };

        const renderResumoDiario = () => {
            if (!resumoDiarioEl || !isResumoDiario) {
                if (resumoDiarioEl) resumoDiarioEl.hidden = true;
                return;
            }
            const iFinal = colIdx('ValorFinalPagamentos');
            const iAvista = colIdx('Avista');
            const iPrazo = colIdx('APrazo');
            const iDesc = colIdx('ValorDesconto');
            const iDescProm = colIdx('ValorDescontoPromocao');
            const iBruta = colIdx('TotalVendaBruta');
            const iParcCod = colIdx('CodigoParcelamento');
            const iParcDesc = colIdx('FormaParcelamentoDesc');
            const iMod = colIdx('ModalidadeCB');
            const iModCod = colIdx('CodigoModalidadeCB');
            const iData = colIdx('DataReferencia') >= 0 ? colIdx('DataReferencia') : colIdx('DataVenda');
            const iQtde = colIdx('QtdeItens');
            const iCr = colIdx('Cr');

            let totalFinal = 0; let totalAvista = 0; let totalPrazo = 0;
            let totalDesc = 0; let totalDescProm = 0; let totalBruta = 0; let totalItens = 0; let totalCr = 0;
            const byParc = new Map();
            const byMod = new Map();
            const byDay = new Map();

            rows.forEach((r) => {
                const final = Number(r[iFinal]) || 0;
                const avista = Number(r[iAvista]) || 0;
                const prazo = Number(r[iPrazo]) || 0;
                const desc = iDesc >= 0 ? Number(r[iDesc]) || 0 : 0;
                const descProm = iDescProm >= 0 ? Number(r[iDescProm]) || 0 : 0;
                const bruta = iBruta >= 0 ? Number(r[iBruta]) || 0 : final + desc + descProm;
                totalFinal += final;
                totalAvista += avista;
                totalPrazo += prazo;
                totalDesc += desc;
                totalDescProm += descProm;
                totalBruta += bruta;
                if (iQtde >= 0) totalItens += Number(r[iQtde]) || 0;
                if (iCr >= 0) totalCr += Number(r[iCr]) || 0;

                const parcKey = `${r[iParcCod] ?? ''}|${r[iParcDesc] ?? '(sem parcelamento)'}`;
                const parc = byParc.get(parcKey) || { cod: r[iParcCod] ?? '', desc: r[iParcDesc] ?? '(sem parcelamento)', valor: 0 };
                parc.valor += final;
                byParc.set(parcKey, parc);

                const modCod = iModCod >= 0 ? String(r[iModCod] ?? '').trim() : '';
                const modName = String(r[iMod] ?? '').trim() || '(sem modalidade)';
                const modKey = `${modCod}|${modName}`;
                const mod = byMod.get(modKey) || { cod: modCod, desc: modName, valor: 0 };
                mod.valor += final;
                byMod.set(modKey, mod);

                if (iData >= 0) {
                    const day = String(r[iData] ?? '');
                    const d = byDay.get(day) || { data: day, vendas: 0, avista: 0, prazo: 0, desconto: 0, itens: 0, qtd: 0 };
                    d.vendas += final;
                    d.avista += avista;
                    d.prazo += prazo;
                    d.desconto += desc + descProm;
                    d.itens += iQtde >= 0 ? Number(r[iQtde]) || 0 : 0;
                    d.qtd += 1;
                    byDay.set(day, d);
                }
            });

            const pct = (part, whole) => (whole ? (part / whole) * 100 : 0);
            const sortValor = (a, b) => Math.abs(b.valor) - Math.abs(a.valor);
            const parcList = [...byParc.values()].sort(sortValor);
            const modList = [...byMod.values()].sort(sortValor);
            const dayList = [...byDay.values()].sort((a, b) => String(a.data).localeCompare(String(b.data)));
            const totalDescAll = totalDesc + totalDescProm;
            const liquido = totalFinal;

            const tableRows = (list, base) => list.map((item) => `
                <tr>
                    <td>${escapeHtml([item.cod, item.desc].filter(Boolean).join(' - '))}</td>
                    <td class="num">${fmtNumber(item.valor)}</td>
                    <td class="num">${fmtNumber(pct(item.valor, base), 2)}%</td>
                </tr>`).join('');

            resumoDiarioEl.hidden = false;
            resumoDiarioEl.innerHTML = `
                <div class="rd-card rd-span-2">
                    <h3><i class="bi bi-calendar3"></i> Resumo por dia</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead>
                                <tr>
                                    <th>Data</th>
                                    <th class="num">Vendas</th>
                                    <th class="num">À vista</th>
                                    <th class="num">À prazo</th>
                                    <th class="num">Descontos</th>
                                    <th class="num">Itens</th>
                                    <th class="num">Qtd. vendas</th>
                                </tr>
                            </thead>
                            <tbody>${dayList.map((d) => `
                                <tr>
                                    <td>${escapeHtml(prettyLabel(d.data))}</td>
                                    <td class="num">${fmtNumber(d.vendas)}</td>
                                    <td class="num">${fmtNumber(d.avista)}</td>
                                    <td class="num">${fmtNumber(d.prazo)}</td>
                                    <td class="num">${fmtNumber(d.desconto)}</td>
                                    <td class="num">${fmtNumber(d.itens)}</td>
                                    <td class="num">${d.qtd.toLocaleString('pt-BR')}</td>
                                </tr>`).join('')}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td>Total</td>
                                    <td class="num">${fmtNumber(totalFinal)}</td>
                                    <td class="num">${fmtNumber(totalAvista)}</td>
                                    <td class="num">${fmtNumber(totalPrazo)}</td>
                                    <td class="num">${fmtNumber(totalDescAll)}</td>
                                    <td class="num">${fmtNumber(totalItens)}</td>
                                    <td class="num">${rows.length.toLocaleString('pt-BR')}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="rd-card">
                    <h3>Formas de parcelamento</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead><tr><th>Cód. · Descrição</th><th class="num">Valor</th><th class="num">% Rep.</th></tr></thead>
                            <tbody>${tableRows(parcList, totalFinal)}</tbody>
                            <tfoot><tr><td>Total</td><td class="num">${fmtNumber(totalFinal)}</td><td class="num">100,00%</td></tr></tfoot>
                        </table>
                    </div>
                </div>
                <div class="rd-card">
                    <h3>Modalidade de vendas</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead><tr><th>Descrição</th><th class="num">Total</th><th class="num">% Rep.</th></tr></thead>
                            <tbody>${modList.map((item) => `
                                <tr>
                                    <td>${escapeHtml([item.cod, item.desc].filter(Boolean).join(' - '))}</td>
                                    <td class="num">${fmtNumber(item.valor)}</td>
                                    <td class="num">${fmtNumber(pct(item.valor, totalFinal), 2)}%</td>
                                </tr>`).join('')}
                            </tbody>
                            <tfoot><tr><td>Total</td><td class="num">${fmtNumber(totalFinal)}</td><td class="num">100,00%</td></tr></tfoot>
                        </table>
                    </div>
                </div>
                <div class="rd-card rd-span-2">
                    <h3>Resumo</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead><tr><th>Descrição</th><th class="num">Valor</th><th class="num">% Rep.</th></tr></thead>
                            <tbody>
                                <tr><td>Total À Vista</td><td class="num">${fmtNumber(totalAvista)}</td><td class="num">${fmtNumber(pct(totalAvista, liquido), 2)}%</td></tr>
                                <tr><td>Total À Prazo</td><td class="num">${fmtNumber(totalPrazo)}</td><td class="num">${fmtNumber(pct(totalPrazo, liquido), 2)}%</td></tr>
                                <tr><td>Total Venda</td><td class="num">${fmtNumber(totalBruta)}</td><td class="num"></td></tr>
                                <tr><td>Desconto Vendas</td><td class="num">${fmtNumber(totalDesc)}</td><td class="num">${fmtNumber(pct(totalDesc, totalDescAll || 1), 2)}%</td></tr>
                                <tr><td>Desconto Prom.</td><td class="num">${fmtNumber(totalDescProm)}</td><td class="num">${fmtNumber(pct(totalDescProm, totalDescAll || 1), 2)}%</td></tr>
                                <tr><td>Total Desconto</td><td class="num">${fmtNumber(totalDescAll)}</td><td class="num">${fmtNumber(pct(totalDescAll, totalBruta || 1), 2)}%</td></tr>
                                <tr><td>Valor Líquido</td><td class="num">${fmtNumber(liquido)}</td><td class="num"></td></tr>
                                <tr><td>CR pendente</td><td class="num">${fmtNumber(totalCr)}</td><td class="num"></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>`;
        };

        const cpExpanded = new Set();
        const renderContasPagar = () => {
            if (!contasPagarEl || !isContasPagar) {
                if (contasPagarEl) contasPagarEl.hidden = true;
                return;
            }
            const iStatus = colIdx('Status');
            const iValor = colIdx('Valor');
            const iPago = colIdx('ValorPago');
            const iPend = colIdx('ValorPendente');
            const iPlano = colIdx('PlanoContasDescricao');
            const iHist = colIdx('DescHistorico');
            const iConta = colIdx('RazaoSocial') >= 0 ? colIdx('RazaoSocial') : colIdx('Descricao');

            let totalValor = 0; let totalPago = 0; let totalPend = 0;
            let qtdPaga = 0; let qtdPend = 0;
            const tree = new Map();

            const bump = (node, valor, pend, pago) => {
                node.valor += valor;
                node.pendente += pend;
                node.pago += pago;
                node.qtd += 1;
            };

            rows.forEach((r) => {
                const valor = Number(r[iValor]) || 0;
                const pago = iPago >= 0 ? Number(r[iPago]) || 0 : 0;
                const pend = iPend >= 0 ? Number(r[iPend]) || 0 : 0;
                const status = String(r[iStatus] ?? '');
                totalValor += valor;
                totalPago += pago;
                totalPend += pend;
                if (/^paga$/i.test(status)) qtdPaga += 1;
                else qtdPend += 1;

                const plano = String(r[iPlano] ?? '').trim() || '(sem plano de contas)';
                const hist = String(r[iHist] ?? '').trim() || '(sem histórico)';
                const conta = String(r[iConta] ?? '').trim() || '(sem conta)';

                if (!tree.has(plano)) {
                    tree.set(plano, { key: `p:${plano}`, desc: plano, valor: 0, pendente: 0, pago: 0, qtd: 0, children: new Map() });
                }
                const pNode = tree.get(plano);
                bump(pNode, valor, pend, pago);

                if (!pNode.children.has(hist)) {
                    pNode.children.set(hist, {
                        key: `p:${plano}|h:${hist}`,
                        desc: hist,
                        valor: 0, pendente: 0, pago: 0, qtd: 0,
                        children: new Map(),
                    });
                }
                const hNode = pNode.children.get(hist);
                bump(hNode, valor, pend, pago);

                if (!hNode.children.has(conta)) {
                    hNode.children.set(conta, {
                        key: `p:${plano}|h:${hist}|c:${conta}`,
                        desc: conta,
                        valor: 0, pendente: 0, pago: 0, qtd: 0,
                        children: null,
                    });
                }
                bump(hNode.children.get(conta), valor, pend, pago);
            });

            const pct = (part, whole) => (whole ? (part / whole) * 100 : 0);
            const sortValor = (a, b) => Math.abs(b.valor) - Math.abs(a.valor);
            const planos = [...tree.values()].sort(sortValor);

            const rowHtml = (node, level) => {
                const hasKids = node.children && node.children.size > 0;
                const open = hasKids && cpExpanded.has(node.key);
                const toggle = hasKids
                    ? `<button type="button" class="tree-toggle" data-tree-key="${escapeHtml(node.key)}" aria-expanded="${open ? 'true' : 'false'}" title="${open ? 'Recolher' : 'Expandir'}">${open ? '−' : '+'}</button>`
                    : `<span class="tree-leaf" aria-hidden="true"></span>`;
                const kids = open
                    ? [...node.children.values()].sort(sortValor).map((child) => rowHtml(child, level + 1)).join('')
                    : '';
                return `
                    <tr class="tree-row tree-level-${level}${hasKids ? ' is-branch' : ' is-leaf'}${open ? ' is-open' : ''}">
                        <td class="tree-label">
                            <span class="tree-indent" style="--tree-level:${level}"></span>
                            ${toggle}
                            <span class="tree-text">${escapeHtml(node.desc)}</span>
                        </td>
                        <td class="num">${node.qtd.toLocaleString('pt-BR')}</td>
                        <td class="num">${fmtNumber(node.pendente)}</td>
                        <td class="num">${fmtNumber(node.pago)}</td>
                        <td class="num">${fmtNumber(node.valor)}</td>
                        <td class="num">${fmtNumber(pct(node.valor, totalValor), 2)}%</td>
                    </tr>${kids}`;
            };

            contasPagarEl.hidden = false;
            contasPagarEl.classList.add('contas-pagar-panels');
            contasPagarEl.innerHTML = `
                <div class="rd-card">
                    <h3>Resumo</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead><tr><th>Descrição</th><th class="num">Qtd</th><th class="num">Valor</th><th class="num">% Rep.</th></tr></thead>
                            <tbody>
                                <tr><td>Pendentes (a pagar)</td><td class="num">${qtdPend.toLocaleString('pt-BR')}</td><td class="num">${fmtNumber(totalPend)}</td><td class="num">${fmtNumber(pct(totalPend, totalValor), 2)}%</td></tr>
                                <tr><td>Pagas</td><td class="num">${qtdPaga.toLocaleString('pt-BR')}</td><td class="num">${fmtNumber(totalPago)}</td><td class="num">${fmtNumber(pct(totalPago, totalValor), 2)}%</td></tr>
                                <tr><td>Total títulos</td><td class="num">${rows.length.toLocaleString('pt-BR')}</td><td class="num">${fmtNumber(totalValor)}</td><td class="num">100,00%</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="rd-card rd-span-2">
                    <h3>Despesas por plano de contas <span class="tree-hint">+ plano → histórico → conta</span></h3>
                    <div class="rd-table-wrap tree-wrap">
                        <table class="rd-table tree-table">
                            <thead>
                                <tr>
                                    <th>Descrição</th>
                                    <th class="num">Qtd</th>
                                    <th class="num">Valor pendente</th>
                                    <th class="num">Valor pago</th>
                                    <th class="num">Valor</th>
                                    <th class="num">% Rep.</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${planos.map((p) => rowHtml(p, 0)).join('')}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td>Totalizador</td>
                                    <td class="num">${rows.length.toLocaleString('pt-BR')}</td>
                                    <td class="num">${fmtNumber(totalPend)}</td>
                                    <td class="num">${fmtNumber(totalPago)}</td>
                                    <td class="num">${fmtNumber(totalValor)}</td>
                                    <td class="num">100,00%</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>`;

            contasPagarEl.onclick = (e) => {
                const btn = e.target.closest('[data-tree-key]');
                if (!btn || !contasPagarEl.contains(btn)) return;
                const key = btn.getAttribute('data-tree-key');
                if (!key) return;
                if (cpExpanded.has(key)) cpExpanded.delete(key);
                else cpExpanded.add(key);
                renderContasPagar();
            };
        };

        const crExpanded = new Set();
        const renderContasReceber = () => {
            if (!contasReceberEl || !isContasReceber) {
                if (contasReceberEl) contasReceberEl.hidden = true;
                return;
            }
            const iStatus = colIdx('Status');
            const iValor = colIdx('Valor');
            const iPago = colIdx('ValorPago');
            const iPend = colIdx('ValorPendente');
            const iPlano = colIdx('PlanoContasDescricao');
            const iHist = colIdx('DescHistorico');
            const iConta = colIdx('RazaoSocial') >= 0 ? colIdx('RazaoSocial') : colIdx('Descricao');
            const iMod = colIdx('Modalidade');
            const iInad = colIdx('Inadimplente');
            const iAtraso = colIdx('DiasAtraso');
            const iCodCli = colIdx('CodigoCliente');

            let totalValor = 0; let totalPago = 0; let totalPend = 0;
            let qtdRec = 0; let qtdPend = 0;
            let inadValor = 0; let inadQtd = 0;
            const tree = new Map();
            const byMod = new Map();
            const byCliente = new Map();

            const bump = (node, valor, pend, pago) => {
                node.valor += valor;
                node.pendente += pend;
                node.pago += pago;
                node.qtd += 1;
            };

            rows.forEach((r) => {
                const valor = Number(r[iValor]) || 0;
                const pago = iPago >= 0 ? Number(r[iPago]) || 0 : 0;
                const pend = iPend >= 0 ? Number(r[iPend]) || 0 : 0;
                const status = String(r[iStatus] ?? '');
                const atraso = iAtraso >= 0 ? Number(r[iAtraso]) || 0 : 0;
                const isInad = iInad >= 0
                    ? Number(r[iInad]) === 1
                    : (!/^recebida$/i.test(status) && atraso > 0);

                totalValor += valor;
                totalPago += pago;
                totalPend += pend;
                if (/^recebida$/i.test(status)) qtdRec += 1;
                else qtdPend += 1;
                if (isInad) {
                    inadQtd += 1;
                    inadValor += pend || valor;
                }

                const plano = String(r[iPlano] ?? '').trim() || '(sem plano de contas)';
                const hist = String(r[iHist] ?? '').trim() || '(sem histórico)';
                const conta = String(r[iConta] ?? '').trim() || '(sem cliente)';

                if (!tree.has(plano)) {
                    tree.set(plano, { key: `p:${plano}`, desc: plano, valor: 0, pendente: 0, pago: 0, qtd: 0, children: new Map() });
                }
                const pNode = tree.get(plano);
                bump(pNode, valor, pend, pago);

                if (!pNode.children.has(hist)) {
                    pNode.children.set(hist, {
                        key: `p:${plano}|h:${hist}`,
                        desc: hist,
                        valor: 0, pendente: 0, pago: 0, qtd: 0,
                        children: new Map(),
                    });
                }
                const hNode = pNode.children.get(hist);
                bump(hNode, valor, pend, pago);

                if (!hNode.children.has(conta)) {
                    hNode.children.set(conta, {
                        key: `p:${plano}|h:${hist}|c:${conta}`,
                        desc: conta,
                        valor: 0, pendente: 0, pago: 0, qtd: 0,
                        children: null,
                    });
                }
                bump(hNode.children.get(conta), valor, pend, pago);

                const mod = String(r[iMod] ?? '').trim() || '(sem modalidade)';
                const m = byMod.get(mod) || { desc: mod, valor: 0, pendente: 0, pago: 0, qtd: 0 };
                m.valor += valor; m.pendente += pend; m.pago += pago; m.qtd += 1;
                byMod.set(mod, m);

                if (isInad) {
                    const cliKey = `${r[iCodCli] ?? ''}|${conta}`;
                    const cli = byCliente.get(cliKey) || {
                        desc: conta,
                        valor: 0,
                        pendente: 0,
                        qtd: 0,
                        maxAtraso: 0,
                    };
                    cli.valor += valor;
                    cli.pendente += pend;
                    cli.qtd += 1;
                    cli.maxAtraso = Math.max(cli.maxAtraso, atraso);
                    byCliente.set(cliKey, cli);
                }
            });

            const pct = (part, whole) => (whole ? (part / whole) * 100 : 0);
            const sortValor = (a, b) => Math.abs(b.valor) - Math.abs(a.valor);
            const planos = [...tree.values()].sort(sortValor);
            const mods = [...byMod.values()].sort(sortValor);
            const atrasados = [...byCliente.values()]
                .sort((a, b) => (b.maxAtraso - a.maxAtraso) || (Math.abs(b.pendente) - Math.abs(a.pendente)))
                .slice(0, 20);

            const rowHtml = (node, level) => {
                const hasKids = node.children && node.children.size > 0;
                const open = hasKids && crExpanded.has(node.key);
                const toggle = hasKids
                    ? `<button type="button" class="tree-toggle" data-tree-key="${escapeHtml(node.key)}" aria-expanded="${open ? 'true' : 'false'}" title="${open ? 'Recolher' : 'Expandir'}">${open ? '−' : '+'}</button>`
                    : `<span class="tree-leaf" aria-hidden="true"></span>`;
                const kids = open
                    ? [...node.children.values()].sort(sortValor).map((child) => rowHtml(child, level + 1)).join('')
                    : '';
                return `
                    <tr class="tree-row tree-level-${level}${hasKids ? ' is-branch' : ' is-leaf'}${open ? ' is-open' : ''}">
                        <td class="tree-label">
                            <span class="tree-indent" style="--tree-level:${level}"></span>
                            ${toggle}
                            <span class="tree-text">${escapeHtml(node.desc)}</span>
                        </td>
                        <td class="num">${node.qtd.toLocaleString('pt-BR')}</td>
                        <td class="num">${fmtNumber(node.pendente)}</td>
                        <td class="num">${fmtNumber(node.pago)}</td>
                        <td class="num">${fmtNumber(node.valor)}</td>
                        <td class="num">${fmtNumber(pct(node.valor, totalValor), 2)}%</td>
                    </tr>${kids}`;
            };

            contasReceberEl.hidden = false;
            contasReceberEl.classList.add('contas-pagar-panels');
            contasReceberEl.innerHTML = `
                <div class="rd-card">
                    <h3>Resumo / Inadimplência</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead><tr><th>Descrição</th><th class="num">Qtd</th><th class="num">Valor</th><th class="num">% Rep.</th></tr></thead>
                            <tbody>
                                <tr><td>Pendentes (a receber)</td><td class="num">${qtdPend.toLocaleString('pt-BR')}</td><td class="num">${fmtNumber(totalPend)}</td><td class="num">${fmtNumber(pct(totalPend, totalValor), 2)}%</td></tr>
                                <tr><td>Recebidas</td><td class="num">${qtdRec.toLocaleString('pt-BR')}</td><td class="num">${fmtNumber(totalPago)}</td><td class="num">${fmtNumber(pct(totalPago, totalValor), 2)}%</td></tr>
                                <tr><td>Inadimplência (vencido)</td><td class="num">${inadQtd.toLocaleString('pt-BR')}</td><td class="num">${fmtNumber(inadValor)}</td><td class="num">${fmtNumber(pct(inadValor, totalValor), 2)}%</td></tr>
                                <tr><td>Total títulos</td><td class="num">${rows.length.toLocaleString('pt-BR')}</td><td class="num">${fmtNumber(totalValor)}</td><td class="num">100,00%</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="rd-card">
                    <h3>Total por modalidade</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead><tr><th>Modalidade</th><th class="num">Qtd</th><th class="num">Pendente</th><th class="num">Recebido</th><th class="num">Valor</th><th class="num">% Rep.</th></tr></thead>
                            <tbody>${mods.map((item) => `
                                <tr>
                                    <td>${escapeHtml(item.desc)}</td>
                                    <td class="num">${item.qtd.toLocaleString('pt-BR')}</td>
                                    <td class="num">${fmtNumber(item.pendente)}</td>
                                    <td class="num">${fmtNumber(item.pago)}</td>
                                    <td class="num">${fmtNumber(item.valor)}</td>
                                    <td class="num">${fmtNumber(pct(item.valor, totalValor), 2)}%</td>
                                </tr>`).join('')}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td>Total</td>
                                    <td class="num">${rows.length.toLocaleString('pt-BR')}</td>
                                    <td class="num">${fmtNumber(totalPend)}</td>
                                    <td class="num">${fmtNumber(totalPago)}</td>
                                    <td class="num">${fmtNumber(totalValor)}</td>
                                    <td class="num">100,00%</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="rd-card rd-span-2">
                    <h3>Clientes mais atrasados</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead><tr><th>Cliente</th><th class="num">Títulos</th><th class="num">Dias atraso</th><th class="num">Pendente</th><th class="num">Valor</th></tr></thead>
                            <tbody>${atrasados.length ? atrasados.map((item) => `
                                <tr>
                                    <td>${escapeHtml(item.desc)}</td>
                                    <td class="num">${item.qtd.toLocaleString('pt-BR')}</td>
                                    <td class="num">${item.maxAtraso.toLocaleString('pt-BR')}</td>
                                    <td class="num">${fmtNumber(item.pendente)}</td>
                                    <td class="num">${fmtNumber(item.valor)}</td>
                                </tr>`).join('') : '<tr><td colspan="5" class="empty-row">Nenhum título inadimplente no filtro.</td></tr>'}
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="rd-card rd-span-2">
                    <h3>Receitas por plano de contas <span class="tree-hint">+ plano → histórico → cliente</span></h3>
                    <div class="rd-table-wrap tree-wrap">
                        <table class="rd-table tree-table">
                            <thead>
                                <tr>
                                    <th>Descrição</th>
                                    <th class="num">Qtd</th>
                                    <th class="num">Valor pendente</th>
                                    <th class="num">Valor recebido</th>
                                    <th class="num">Valor</th>
                                    <th class="num">% Rep.</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${planos.map((p) => rowHtml(p, 0)).join('')}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td>Totalizador</td>
                                    <td class="num">${rows.length.toLocaleString('pt-BR')}</td>
                                    <td class="num">${fmtNumber(totalPend)}</td>
                                    <td class="num">${fmtNumber(totalPago)}</td>
                                    <td class="num">${fmtNumber(totalValor)}</td>
                                    <td class="num">100,00%</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>`;

            contasReceberEl.onclick = (e) => {
                const btn = e.target.closest('[data-tree-key]');
                if (!btn || !contasReceberEl.contains(btn)) return;
                const key = btn.getAttribute('data-tree-key');
                if (!key) return;
                if (crExpanded.has(key)) crExpanded.delete(key);
                else crExpanded.add(key);
                renderContasReceber();
            };
        };

        const renderResumoFinanceiro = () => {
            if (!resumoFinEl || !isResumoFinanceiro) {
                if (resumoFinEl) resumoFinEl.hidden = true;
                if (resumoFinChart) {
                    resumoFinChart.destroy();
                    resumoFinChart = null;
                }
                return;
            }
            const iApur = colIdx('Apuracao');
            const iAnoMes = colIdx('AnoMes');
            const byMonth = new Map();
            rows.forEach((r) => {
                const key = String(r[iAnoMes] ?? r[iApur] ?? '');
                const prev = byMonth.get(key) || { apuracao: String(r[iApur] ?? key), anoMes: key };
                resumoFinMetrics.forEach((m) => {
                    const i = colIdx(m.key);
                    prev[m.key] = (prev[m.key] || 0) + (i >= 0 ? (Number(r[i]) || 0) : 0);
                });
                byMonth.set(key, prev);
            });
            const months = [...byMonth.values()].sort((a, b) => String(a.anoMes).localeCompare(String(b.anoMes)));
            const active = resumoFinMetrics.filter((m) => resumoFinVisible.has(m.key));
            const totals = {};
            active.forEach((m) => {
                totals[m.key] = months.reduce((acc, row) => acc + (row[m.key] || 0), 0);
            });

            resumoFinEl.hidden = false;
            resumoFinEl.innerHTML = `
                <div class="resumo-fin-head">
                    <div>
                        <h3><i class="bi bi-graph-up"></i> Resumo Financeiro</h3>
                        <p class="muted">Apuração mensal — marque as séries para exibir na tabela e no gráfico</p>
                    </div>
                </div>
                <div class="resumo-fin-filters" data-rf-filters>
                    ${resumoFinMetrics.map((m) => `
                        <label class="rf-chip" style="--rf-color:${m.color}">
                            <input type="checkbox" data-rf-metric="${escapeHtml(m.key)}" ${resumoFinVisible.has(m.key) ? 'checked' : ''}>
                            <span>${escapeHtml(m.label)}</span>
                        </label>`).join('')}
                </div>
                <div class="resumo-fin-table-wrap">
                    <table class="resumo-fin-table">
                        <thead>
                            <tr>
                                <th>Apuração</th>
                                ${active.map((m) => `<th class="num rf-col" style="--rf-color:${m.color}">${escapeHtml(m.label)}</th>`).join('')}
                            </tr>
                        </thead>
                        <tbody>
                            ${months.map((row) => `
                                <tr>
                                    <td>${escapeHtml(row.apuracao)}</td>
                                    ${active.map((m) => `<td class="num rf-col" style="--rf-color:${m.color}">R$ ${fmtNumber(row[m.key] || 0)}</td>`).join('')}
                                </tr>`).join('')}
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Total</th>
                                ${active.map((m) => `<th class="num rf-col" style="--rf-color:${m.color}">R$ ${fmtNumber(totals[m.key] || 0)}</th>`).join('')}
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="resumo-fin-chart-wrap"><canvas data-rf-chart></canvas></div>`;

            $$('[data-rf-metric]', resumoFinEl).forEach((input) => {
                input.addEventListener('change', () => {
                    const key = input.getAttribute('data-rf-metric');
                    if (input.checked) resumoFinVisible.add(key);
                    else resumoFinVisible.delete(key);
                    localStorage.setItem(resumoFinKey, JSON.stringify([...resumoFinVisible]));
                    renderResumoFinanceiro();
                });
            });

            const canvas = $('[data-rf-chart]', resumoFinEl);
            if (resumoFinChart) {
                resumoFinChart.destroy();
                resumoFinChart = null;
            }
            if (canvas && typeof Chart !== 'undefined' && active.length) {
                resumoFinChart = new Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: months.map((m) => m.apuracao),
                        datasets: active.map((m) => ({
                            label: m.label,
                            data: months.map((row) => row[m.key] || 0),
                            borderColor: m.color,
                            backgroundColor: m.color + '33',
                            tension: 0.25,
                            pointRadius: 3,
                            borderWidth: 2,
                        })),
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { position: 'bottom' },
                            tooltip: {
                                callbacks: {
                                    label: (ctx) => `${ctx.dataset.label}: R$ ${fmtNumber(ctx.parsed.y)}`,
                                },
                            },
                        },
                        scales: {
                            y: {
                                ticks: {
                                    callback: (v) => `R$ ${fmtNumber(v, 0)}`,
                                },
                            },
                        },
                    },
                });
            }
        };

        const fetchRxdTab = async (tipo) => {
            const key = tipo === 'receitas' ? 'receitas' : 'despesas';
            if (rxdCache[key]) return rxdCache[key];
            const res = await api('report_run', {
                id: data.id,
                tab: key,
                query: data.query || {},
                limit: 20000,
            });
            if (!res.ok) throw new Error(res.error || 'Falha ao carregar detalhe.');
            rxdCache[key] = { columns: res.columns || [], rows: res.rows || [] };
            return rxdCache[key];
        };

        const openRxdModal = async (tipo, anoMes, periodoLabel) => {
            const modal = $('#rxd-modal');
            if (!modal) return;
            const isRec = tipo === 'receitas';
            $('[data-rxd-modal-title]', modal).textContent = isRec ? 'Receitas do período' : 'Despesas do período';
            $('[data-rxd-modal-sub]', modal).textContent = `${periodoLabel || anoMes || 'Período'} · carregando…`;
            $('[data-rxd-modal-head]', modal).innerHTML = '';
            $('[data-rxd-modal-body]', modal).innerHTML = '<tr><td class="empty-row">Carregando…</td></tr>';
            $('[data-rxd-modal-count]', modal).textContent = '';
            openModal(modal);
            try {
                const pack = await fetchRxdTab(tipo);
                const iAno = pack.columns.indexOf('AnoMes');
                const filtered = anoMes && iAno >= 0
                    ? pack.rows.filter((r) => String(r[iAno] ?? '') === String(anoMes))
                    : pack.rows;
                const preferRec = ['CodigoVenda', 'NPedido', 'DataFinalizacao', 'RazaoCliente', 'Vendedor', 'CanalVenda', 'Tipo', 'ValorVendas', 'TotalPedido'];
                const preferDesp = ['Sequencia', 'DataQuitacao', 'RazaoSocial', 'NDocumento', 'PlanoContas', 'DescHistorico', 'Modalidade', 'Valor', 'ValorPago'];
                const prefer = isRec ? preferRec : preferDesp;
                const cols = prefer.map((n) => pack.columns.indexOf(n)).filter((i) => i >= 0);
                const useCols = cols.length ? cols : pack.columns.map((_, i) => i).filter((i) => !/^Exibe|Banco|Empresa unificada$/i.test(pack.columns[i]));
                const valueKey = isRec ? 'ValorVendas' : 'ValorPago';
                const iVal = pack.columns.indexOf(valueKey);
                const total = iVal < 0 ? 0 : filtered.reduce((acc, r) => acc + (Number(r[iVal]) || 0), 0);
                rxdModalState = {
                    tipo,
                    periodo: periodoLabel || anoMes,
                    anoMes,
                    columns: useCols.map((i) => pack.columns[i]),
                    rows: filtered.map((r) => useCols.map((i) => r[i])),
                    valueKey,
                    rawColumns: pack.columns,
                    rawRows: filtered,
                };
                $('[data-rxd-modal-sub]', modal).textContent =
                    `${periodoLabel || anoMes || 'Período'} · ${filtered.length.toLocaleString('pt-BR')} registro(s) · total R$ ${fmtNumber(total)}`;
                $('[data-rxd-modal-count]', modal).textContent = `${filtered.length.toLocaleString('pt-BR')} registro(s)`;
                $('[data-rxd-modal-head]', modal).innerHTML = `<tr>${useCols.map((i) =>
                    `<th${/valor|total|pago|frete/i.test(pack.columns[i]) ? ' class="num"' : ''}>${escapeHtml(pack.columns[i])}</th>`
                ).join('')}</tr>`;
                $('[data-rxd-modal-body]', modal).innerHTML = filtered.length
                    ? filtered.map((r) => `<tr>${useCols.map((i) => {
                        const name = pack.columns[i];
                        const v = r[i];
                        const num = /valor|total|pago|frete|juro|desconto/i.test(name);
                        return `<td${num ? ' class="num"' : ''}>${num ? fmtNumber(v) : escapeHtml(v ?? '')}</td>`;
                    }).join('')}</tr>`).join('')
                    : `<tr><td colspan="${useCols.length}" class="empty-row">Nenhum lançamento neste mês.</td></tr>`;
            } catch (err) {
                $('[data-rxd-modal-sub]', modal).textContent = periodoLabel || anoMes || '';
                $('[data-rxd-modal-body]', modal).innerHTML =
                    `<tr><td class="empty-row">${escapeHtml(err.message || 'Erro ao carregar.')}</td></tr>`;
            }
        };

        const exportRxdXlsx = () => {
            if (typeof XLSX === 'undefined') return toast('Biblioteca do Excel não carregou. Verifique a internet.', 'error');
            if (!rxdModalState.rawRows?.length) return toast('Não há dados para exportar.', 'error');
            const cols = rxdModalState.columns;
            const idx = cols.map((c) => rxdModalState.rawColumns.indexOf(c));
            const aoa = [cols, ...rxdModalState.rawRows.map((r) => idx.map((i) => r[i]))];
            const ws = XLSX.utils.aoa_to_sheet(aoa);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, (rxdModalState.tipo || 'Detalhe').slice(0, 31));
            const slug = String(data.title).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').toLowerCase();
            XLSX.writeFile(wb, `${slug}-${rxdModalState.tipo}-${rxdModalState.anoMes || 'periodo'}.xlsx`, { compression: true });
            toast('Excel gerado.');
        };

        const exportRxdPdf = () => {
            if (!window.jspdf?.jsPDF) return toast('Biblioteca de PDF não carregou. Verifique a internet.', 'error');
            if (!rxdModalState.rawRows?.length) return toast('Não há dados para exportar.', 'error');
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF({ orientation: 'landscape', unit: 'pt', format: 'a4' });
            const title = `${data.title} · ${rxdModalState.tipo === 'receitas' ? 'Receitas' : 'Despesas'} · ${rxdModalState.periodo || ''}`;
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(13);
            doc.text(title, 28, 28);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(9);
            doc.text(`${rxdModalState.rawRows.length} registro(s) · ${data.generated_at || ''}`, 28, 42);
            const cols = rxdModalState.columns;
            const idx = cols.map((c) => rxdModalState.rawColumns.indexOf(c));
            doc.autoTable({
                head: [cols],
                body: rxdModalState.rawRows.map((r) => cols.map((name, pos) => {
                    const i = idx[pos];
                    const v = r[i];
                    return /valor|total|pago|frete|juro|desconto/i.test(String(name)) ? fmtNumber(v) : String(v ?? '');
                })),
                startY: 52,
                styles: { fontSize: 7.5, cellPadding: 2.5 },
                headStyles: { fillColor: [15, 23, 42], textColor: 255 },
                alternateRowStyles: { fillColor: [248, 250, 252] },
            });
            const slug = String(data.title).normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').toLowerCase();
            doc.save(`${slug}-${rxdModalState.tipo}-${rxdModalState.anoMes || 'periodo'}.pdf`);
            toast('PDF gerado.');
        };

        const renderReceitasDespesas = () => {
            if (!rxdEl || !isReceitasDespesas) {
                if (rxdEl) rxdEl.hidden = true;
                return;
            }
            const iPeriodo = colIdx('Periodo');
            const iAnoMes = colIdx('AnoMes');
            const iVendas = colIdx('ValorVendas');
            const iDesp = colIdx('TotalDespesas');
            const iQv = colIdx('QtdeVendas');
            const iQd = colIdx('QtdeDespesas');
            const byMonth = new Map();
            rows.forEach((r) => {
                const key = String(r[iAnoMes] ?? r[iPeriodo] ?? '');
                const prev = byMonth.get(key) || {
                    periodo: String(r[iPeriodo] ?? key),
                    anoMes: key,
                    vendas: 0,
                    despesas: 0,
                    qVendas: 0,
                    qDespesas: 0,
                };
                prev.vendas += Number(r[iVendas]) || 0;
                prev.despesas += Number(r[iDesp]) || 0;
                prev.qVendas += Number(r[iQv]) || 0;
                prev.qDespesas += Number(r[iQd]) || 0;
                byMonth.set(key, prev);
            });
            const months = [...byMonth.values()].sort((a, b) => String(a.anoMes).localeCompare(String(b.anoMes)));
            const totV = months.reduce((a, m) => a + m.vendas, 0);
            const totD = months.reduce((a, m) => a + m.despesas, 0);
            const totS = totV - totD;

            rxdEl.hidden = false;
            rxdEl.innerHTML = `
                <div class="rxd-head">
                    <div>
                        <h3><i class="bi bi-arrow-left-right"></i> Receitas × Despesas</h3>
                        <p class="muted">Clique em <strong>Receitas</strong> ou <strong>Despesas</strong> para ver o detalhe do mês</p>
                    </div>
                    <div class="rxd-totals">
                        <span class="rxd-pill is-rec">Receitas R$ ${fmtNumber(totV)}</span>
                        <span class="rxd-pill is-desp">Despesas R$ ${fmtNumber(totD)}</span>
                        <span class="rxd-pill ${totS >= 0 ? 'is-ok' : 'is-neg'}">Saldo R$ ${fmtNumber(totS)}</span>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="data-table rxd-table">
                        <thead>
                            <tr>
                                <th>Período</th>
                                <th class="num">Qtde vendas</th>
                                <th class="num">Receitas</th>
                                <th class="num">Qtde despesas</th>
                                <th class="num">Despesas</th>
                                <th class="num">Saldo</th>
                                <th class="num">Resultado %</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${months.map((m) => {
                                const saldo = m.vendas - m.despesas;
                                const pct = m.vendas ? (saldo / m.vendas) * 100 : null;
                                return `<tr>
                                    <td>${escapeHtml(m.periodo)}</td>
                                    <td class="num">${m.qVendas.toLocaleString('pt-BR')}</td>
                                    <td class="num">
                                        <button type="button" class="rxd-link is-rec" data-rxd-open="receitas" data-ano-mes="${escapeHtml(m.anoMes)}" data-periodo="${escapeHtml(m.periodo)}" title="Ver receitas">
                                            R$ ${fmtNumber(m.vendas)}
                                        </button>
                                    </td>
                                    <td class="num">${m.qDespesas.toLocaleString('pt-BR')}</td>
                                    <td class="num">
                                        <button type="button" class="rxd-link is-desp" data-rxd-open="despesas" data-ano-mes="${escapeHtml(m.anoMes)}" data-periodo="${escapeHtml(m.periodo)}" title="Ver despesas">
                                            R$ ${fmtNumber(m.despesas)}
                                        </button>
                                    </td>
                                    <td class="num ${saldo >= 0 ? 'is-ok' : 'is-neg'}">R$ ${fmtNumber(saldo)}</td>
                                    <td class="num">${pct === null ? '—' : `${fmtNumber(pct, 2)}%`}</td>
                                </tr>`;
                            }).join('')}
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Total</th>
                                <th class="num">${months.reduce((a, m) => a + m.qVendas, 0).toLocaleString('pt-BR')}</th>
                                <th class="num">
                                    <button type="button" class="rxd-link is-rec" data-rxd-open="receitas" data-ano-mes="" data-periodo="Todo o período">R$ ${fmtNumber(totV)}</button>
                                </th>
                                <th class="num">${months.reduce((a, m) => a + m.qDespesas, 0).toLocaleString('pt-BR')}</th>
                                <th class="num">
                                    <button type="button" class="rxd-link is-desp" data-rxd-open="despesas" data-ano-mes="" data-periodo="Todo o período">R$ ${fmtNumber(totD)}</button>
                                </th>
                                <th class="num ${totS >= 0 ? 'is-ok' : 'is-neg'}">R$ ${fmtNumber(totS)}</th>
                                <th class="num">${totV ? `${fmtNumber((totS / totV) * 100, 2)}%` : '—'}</th>
                            </tr>
                        </tfoot>
                    </table>
                </div>`;

            rxdEl.onclick = (e) => {
                const btn = e.target.closest('[data-rxd-open]');
                if (!btn || !rxdEl.contains(btn)) return;
                openRxdModal(btn.dataset.rxdOpen, btn.dataset.anoMes || '', btn.dataset.periodo || '');
            };
        };

        $('[data-rxd-export-xlsx]')?.addEventListener('click', exportRxdXlsx);
        $('[data-rxd-export-pdf]')?.addEventListener('click', exportRxdPdf);

        const renderOrcamentosConversao = () => {
            if (!orcConvEl || !(isOrcConversao || isOrcAnalitico)) {
                if (orcConvEl) orcConvEl.hidden = true;
                return;
            }
            const tot = calcOrcamentosConversao();
            if (!tot.qtdeTotal) {
                orcConvEl.hidden = true;
                return;
            }
            const taxaClass = (v) => {
                if (v >= 70) return 'taxa-ok';
                if (v >= 40) return 'taxa-mid';
                return 'taxa-low';
            };
            const qtdeRows = [
                ['Aberto', tot.qtdeAberto, false],
                ['Pedido', tot.qtdePedido, false],
                ['Vendido', tot.qtdeVendido, false],
                ['Cancelado', tot.qtdeCancelado, false],
                ['Total', tot.qtdeTotal, true],
                ['Taxa Conversão', `${fmtNumber(tot.taxaQtde, 2)} %`, 'taxa'],
            ];
            const valorRows = [
                ['Aberto', tot.valorAberto, false],
                ['Pedido', tot.valorPedido, false],
                ['Vendido', tot.valorVendido, false],
                ['Cancelado', tot.valorCancelado, false],
                ['Total', tot.valorTotal, true],
                ['Taxa Conversão', `${fmtNumber(tot.taxaValor, 2)} %`, 'taxa'],
            ];
            const renderTotTable = (title, rows, money) => `
                <div class="orc-conv-col">
                    <h4>${title}</h4>
                    <table class="orc-conv-table">
                        <tbody>
                            ${rows.map(([label, val, kind]) => `
                                <tr class="${kind === true ? 'is-total' : kind === 'taxa' ? 'is-taxa' : ''}">
                                    <td>${escapeHtml(label)}</td>
                                    <td class="num">${kind === 'taxa' ? escapeHtml(String(val)) : (money ? fmtNumber(val) : Number(val).toLocaleString('pt-BR'))}</td>
                                </tr>`).join('')}
                        </tbody>
                    </table>
                </div>`;
            const renderGroupTable = (title, list) => `
                <div class="orc-conv-block">
                    <h4>${title}</h4>
                    <div class="orc-conv-scroll">
                        <table class="orc-conv-table">
                            <thead>
                                <tr>
                                    <th>${/empresa/i.test(title) ? 'Empresa' : 'Vendedor'}</th>
                                    <th class="num">Qtde</th>
                                    <th class="num">Vendidos</th>
                                    <th class="num">Conv. qtde</th>
                                    <th class="num">Valor vendido</th>
                                    <th class="num">Conv. valor</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${list.map((item) => `
                                    <tr>
                                        <td>${escapeHtml(item.label)}</td>
                                        <td class="num">${item.qtdeTotal.toLocaleString('pt-BR')}</td>
                                        <td class="num">${item.qtdeVendido.toLocaleString('pt-BR')}</td>
                                        <td class="num ${taxaClass(item.taxaQtde)}">${fmtNumber(item.taxaQtde, 2)}%</td>
                                        <td class="num">${fmtNumber(item.valorVendido)}</td>
                                        <td class="num ${taxaClass(item.taxaValor)}">${fmtNumber(item.taxaValor, 2)}%</td>
                                    </tr>`).join('') || '<tr><td colspan="6" class="muted">Sem dados</td></tr>'}
                            </tbody>
                        </table>
                    </div>
                </div>`;

            orcConvEl.hidden = false;
            orcConvEl.innerHTML = `
                <div class="orc-conv-head">
                    <h3><i class="bi bi-percent"></i> Conversão de orçamentos</h3>
                    <p class="muted">Taxa = vendidos ÷ total · pedido com venda gerada conta como vendido</p>
                </div>
                <div class="orc-conv-totals">
                    ${renderTotTable('Quantidade', qtdeRows, false)}
                    ${renderTotTable('Valores (R$)', valorRows, true)}
                </div>
                <div class="orc-conv-grids">
                    ${renderGroupTable('Por vendedor', tot.byVendedor)}
                    ${renderGroupTable('Por empresa', tot.byEmpresa)}
                </div>`;
        };

        const renderCaixaFechamento = () => {
            if (!caixaEl || !isCaixaFechamento) {
                if (caixaEl) caixaEl.hidden = true;
                return;
            }
            const iTipo = colIdx('TipoLinha');
            const iAber = colIdx('Abertura');
            const iCx = colIdx('Caixa');
            const iCodCx = colIdx('CodigoCaixa');
            const iUser = colIdx('Usuario');
            const iEmp = colIdx('Empresa unificada') >= 0 ? colIdx('Empresa unificada') : colIdx('Empresa');
            const iDataA = colIdx('DataAbertura');
            const iHoraA = colIdx('HoraAbertura');
            const iDataF = colIdx('DataFechamento');
            const iHoraF = colIdx('HoraFechamento');
            const iIni = colIdx('SaldoInicial');
            const iFim = colIdx('SaldoFinal');
            const iVenA = colIdx('VenAvista');
            const iVenP = colIdx('VenAPrazo');
            const iRecA = colIdx('RecAvista');
            const iRecP = colIdx('RecAPrazo');
            const iTrans = colIdx('Transferencias');
            const iEst = colIdx('Estornos');
            const iItem = colIdx('ItemConferencia');
            const iOrd = colIdx('OrdemItem');
            const iUserLanc = colIdx('LancadoUsuario');
            const iSysLanc = colIdx('LancadoSistema');
            const iDiff = colIdx('Diferenca');
            const iForma = colIdx('Forma');
            const iValorForma = colIdx('ValorForma');
            const iObs = colIdx('ObservacaoFechamento');

            const fmtDt = (d, h) => {
                const ds = d ? String(d).slice(0, 10).split('-').reverse().join('/') : '—';
                const hs = h ? String(h).slice(0, 8) : '';
                return hs ? `${ds} : ${hs}` : ds;
            };
            const diffClass = (v) => {
                const a = Math.abs(v);
                if (a < 0.005) return 'caixa-diff-ok';
                if (a < 1) return 'caixa-diff-warn';
                return 'caixa-diff-bad';
            };

            const byAber = new Map();
            rows.forEach((r) => {
                const ab = r[iAber];
                if (!byAber.has(ab)) {
                    byAber.set(ab, { abertura: ab, conf: [], formas: [], meta: null });
                }
                const bucket = byAber.get(ab);
                const tipo = String(r[iTipo] ?? '');
                if (tipo === 'ABERTURA' && !bucket.meta) {
                    bucket.meta = {
                        caixa: r[iCx] ?? '',
                        codigoCaixa: r[iCodCx] ?? '',
                        usuario: r[iUser] ?? '',
                        empresa: r[iEmp] ?? '',
                        dataA: r[iDataA],
                        horaA: r[iHoraA],
                        dataF: r[iDataF],
                        horaF: r[iHoraF],
                        saldoIni: Number(r[iIni]) || 0,
                        saldoFim: Number(r[iFim]) || 0,
                        venA: Number(r[iVenA]) || 0,
                        venP: Number(r[iVenP]) || 0,
                        recA: Number(r[iRecA]) || 0,
                        recP: Number(r[iRecP]) || 0,
                        trans: Number(r[iTrans]) || 0,
                        estornos: Number(r[iEst]) || 0,
                        obs: iObs >= 0 ? String(r[iObs] ?? '') : '',
                    };
                } else if (tipo === 'CONFERENCIA') {
                    bucket.conf.push({
                        item: String(r[iItem] ?? ''),
                        ordem: Number(r[iOrd]) || 0,
                        usuario: Number(r[iUserLanc]) || 0,
                        sistema: Number(r[iSysLanc]) || 0,
                        diff: Number(r[iDiff]) || 0,
                    });
                } else if (tipo === 'FORMA') {
                    bucket.formas.push({
                        forma: String(r[iForma] ?? ''),
                        valor: Number(r[iValorForma]) || 0,
                    });
                }
            });

            const cards = [...byAber.values()]
                .filter((b) => b.meta)
                .sort((a, b) => Number(b.abertura) - Number(a.abertura));

            if (!cards.length) {
                caixaEl.hidden = true;
                return;
            }

            caixaEl.hidden = false;
            caixaEl.innerHTML = cards.map((b) => {
                const m = b.meta;
                const conf = b.conf.sort((a, c) => a.ordem - c.ordem);
                const totUser = conf.reduce((acc, x) => acc + x.usuario, 0);
                const totSys = conf.reduce((acc, x) => acc + x.sistema, 0);
                const totDiff = conf.reduce((acc, x) => acc + Math.abs(x.diff), 0);
                const formas = b.formas
                    .filter((f) => Math.abs(f.valor) >= 0.005)
                    .sort((a, c) => Math.abs(c.valor) - Math.abs(a.valor));
                const totFormas = formas.reduce((acc, x) => acc + x.valor, 0);
                return `
                <article class="caixa-card">
                    <div class="caixa-card-head">
                        <div>
                            <h3><i class="bi bi-safe2"></i> ${escapeHtml(String(m.caixa || 'Caixa'))}</h3>
                            <p class="muted">${escapeHtml(String(m.empresa || ''))} · Usuário ${escapeHtml(String(m.usuario || '—'))}</p>
                        </div>
                        <div class="muted">Abertura Nº ${escapeHtml(String(b.abertura))} · Caixa ${escapeHtml(String(m.codigoCaixa || '—'))}</div>
                    </div>
                    <div class="caixa-meta">
                        <div><strong>Data abertura</strong><span>${escapeHtml(fmtDt(m.dataA, m.horaA))}</span></div>
                        <div><strong>Data fechamento</strong><span>${escapeHtml(fmtDt(m.dataF, m.horaF))}</span></div>
                        <div><strong>Saldo abertura</strong><span>R$ ${fmtNumber(m.saldoIni)}</span></div>
                        <div><strong>Saldo final</strong><span>R$ ${fmtNumber(m.saldoFim)}</span></div>
                    </div>
                    <div class="caixa-kpis-mini">
                        <div class="caixa-kpi-mini"><strong>Ven. à vista</strong><span>R$ ${fmtNumber(m.venA)}</span></div>
                        <div class="caixa-kpi-mini"><strong>Ven. a prazo</strong><span>R$ ${fmtNumber(m.venP)}</span></div>
                        <div class="caixa-kpi-mini"><strong>Rec. à vista</strong><span>R$ ${fmtNumber(m.recA)}</span></div>
                        <div class="caixa-kpi-mini"><strong>Rec. a prazo</strong><span>R$ ${fmtNumber(m.recP)}</span></div>
                        <div class="caixa-kpi-mini"><strong>Transferências</strong><span>R$ ${fmtNumber(m.trans)}</span></div>
                        <div class="caixa-kpi-mini"><strong>Estornos</strong><span>R$ ${fmtNumber(m.estornos)}</span></div>
                    </div>
                    <div class="caixa-body">
                        <div class="caixa-conf">
                            <h4 class="caixa-section-title">Conferência (cego × sistema)</h4>
                            <table class="caixa-table">
                                <thead>
                                    <tr>
                                        <th></th>
                                        <th class="num">Lançado pelo usuário</th>
                                        <th class="num">Lançado pelo sistema</th>
                                        <th class="num">Diferença</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${conf.map((c) => `
                                        <tr>
                                            <td>${escapeHtml(c.item)}</td>
                                            <td class="num">${fmtNumber(c.usuario)}</td>
                                            <td class="num">${fmtNumber(c.sistema)}</td>
                                            <td class="num ${diffClass(c.diff)}">${fmtNumber(Math.abs(c.diff))}</td>
                                        </tr>`).join('')}
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td>Totais</td>
                                        <td class="num">${fmtNumber(totUser)}</td>
                                        <td class="num">${fmtNumber(totSys)}</td>
                                        <td class="num ${diffClass(totDiff)}">${fmtNumber(totDiff)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                            ${m.obs ? `<p class="muted" style="margin:10px 0 0">Obs.: ${escapeHtml(m.obs)}</p>` : ''}
                        </div>
                        <div class="caixa-formas">
                            <h4 class="caixa-section-title">Forma de recebimento</h4>
                            <table class="caixa-table">
                                <thead>
                                    <tr><th>Forma</th><th class="num">Valor</th></tr>
                                </thead>
                                <tbody>
                                    ${formas.length ? formas.map((f) => `
                                        <tr>
                                            <td>${escapeHtml(f.forma)}</td>
                                            <td class="num">${fmtNumber(f.valor)}</td>
                                        </tr>`).join('') : '<tr><td colspan="2" class="muted">Sem formas nesta abertura</td></tr>'}
                                </tbody>
                                <tfoot>
                                    <tr><td>Total</td><td class="num">${fmtNumber(totFormas)}</td></tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </article>`;
            }).join('');
        };

        const renderDre = () => {
            if (!dreEl || !isDre) {
                if (dreEl) dreEl.hidden = true;
                return;
            }
            const iOrdem = colIdx('Ordem');
            const iDesc = colIdx('Descricao');
            const iNat = colIdx('Natureza');
            const iValor = colIdx('Valor');
            const hideZero = !!$('[data-dre-hide-zero]')?.checked;

            const byKey = new Map();
            rows.forEach((r) => {
                const desc = String(r[iDesc] ?? '');
                const nat = String(r[iNat] ?? '');
                const ordem = Number(r[iOrdem]) || 0;
                const key = `${nat}|${desc}`;
                const prev = byKey.get(key) || { ordem, desc, natureza: nat, valor: 0 };
                prev.valor += Number(r[iValor]) || 0;
                prev.ordem = Math.min(prev.ordem, ordem);
                byKey.set(key, prev);
            });

            let lines = [...byKey.values()].sort((a, b) => a.ordem - b.ordem || a.desc.localeCompare(b.desc, 'pt-BR'));
            if (hideZero) lines = lines.filter((l) => Math.abs(l.valor) >= 0.005);

            const totalVendas = lines.find((l) => l.desc.startsWith('(=) Total de Vendas'))?.valor || 0;
            const totalDesp = lines.find((l) => l.desc.startsWith('(-) Total de Despesas'))?.valor || 0;
            const av = (line) => {
                if (line.natureza === 'despesa_detalhe' && totalDesp) return (line.valor / totalDesp) * 100;
                if (totalVendas) return (line.valor / totalVendas) * 100;
                return 0;
            };

            dreEl.hidden = false;
            dreEl.innerHTML = `
                <div class="dre-head">
                    <div>
                        <h3><i class="bi bi-clipboard-data"></i> DRE – Demonstrativo de Resultado</h3>
                        <p class="muted">AV% = análise vertical (% sobre vendas; despesas detalhadas também sobre total de despesas)</p>
                    </div>
                    <label class="field-inline dre-hide-zero">
                        <input type="checkbox" data-dre-hide-zero ${hideZero ? 'checked' : ''}>
                        <span>Ocultar valores zerados</span>
                    </label>
                </div>
                <div class="dre-table-wrap">
                    <table class="dre-table">
                        <thead>
                            <tr>
                                <th>Descrição</th>
                                <th class="num">R$</th>
                                <th class="num">AV %</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${lines.map((l) => `
                                <tr class="dre-row dre-${escapeHtml(l.natureza)}${Math.abs(l.valor) < 0.005 ? ' is-zero' : ''}">
                                    <td>${escapeHtml(l.desc)}</td>
                                    <td class="num">${fmtNumber(l.valor)}</td>
                                    <td class="num">${fmtNumber(av(l), 1)}%</td>
                                </tr>`).join('')}
                        </tbody>
                    </table>
                </div>`;

            $('[data-dre-hide-zero]', dreEl)?.addEventListener('change', () => renderDre());
        };

        const renderFluxoContas = () => {
            if (!fluxoContasEl || !isFluxoContas) {
                if (fluxoContasEl) fluxoContasEl.hidden = true;
                return;
            }
            const iTipo = colIdx('TipoLinha');
            const iData = colIdx('DataRef');
            const iCod = colIdx('CodigoConta');
            const iNome = colIdx('NomeConta');
            const iAg = colIdx('Agencia');
            const iNum = colIdx('NumeroConta');
            const iSaldo = colIdx('SaldoConta');
            const iBanco = colIdx('Banco');
            const iRec = colIdx('Receber');
            const iChqR = colIdx('ChqReceb');
            const iCred = colIdx('Credito');
            const iPag = colIdx('Pagar');
            const iChqE = colIdx('ChqEmit');
            const iDeb = colIdx('Debito');
            const iCart = colIdx('CartaoEmit');

            const contas = [];
            const byDay = new Map();
            let saldoContas = 0;

            rows.forEach((r) => {
                if (String(r[iTipo]) === 'CONTA') {
                    const saldo = Number(r[iSaldo]) || 0;
                    saldoContas += saldo;
                    contas.push({
                        banco: r[iBanco] ?? '',
                        codigo: r[iCod],
                        nome: r[iNome] ?? '',
                        agencia: r[iAg] ?? '',
                        numero: r[iNum] ?? '',
                        saldo,
                    });
                    return;
                }
                const day = String(r[iData] ?? '').slice(0, 10);
                if (!day) return;
                const d = byDay.get(day) || {
                    data: day, receber: 0, chqReceb: 0, credito: 0, pagar: 0, chqEmit: 0, debito: 0, cartao: 0,
                };
                d.receber += Number(r[iRec]) || 0;
                d.chqReceb += Number(r[iChqR]) || 0;
                d.credito += Number(r[iCred]) || 0;
                d.pagar += Number(r[iPag]) || 0;
                d.chqEmit += Number(r[iChqE]) || 0;
                d.debito += Number(r[iDeb]) || 0;
                d.cartao += Number(r[iCart]) || 0;
                byDay.set(day, d);
            });

            contas.sort((a, b) => String(a.codigo).localeCompare(String(b.codigo), 'pt-BR', { numeric: true }));
            const dias = [...byDay.values()].sort((a, b) => a.data.localeCompare(b.data));
            let running = saldoContas;
            let totRec = 0; let totChqR = 0; let totCred = 0;
            let totPag = 0; let totChqE = 0; let totDeb = 0; let totCart = 0;
            const dash = (n) => (Math.abs(n) < 0.00001 ? '—' : fmtNumber(n));

            const dayRows = dias.map((d) => {
                running += d.credito - d.debito;
                totRec += d.receber; totChqR += d.chqReceb; totCred += d.credito;
                totPag += d.pagar; totChqE += d.chqEmit; totDeb += d.debito; totCart += d.cartao;
                return `
                    <tr>
                        <td>${escapeHtml(prettyLabel(d.data))}</td>
                        <td class="num">${dash(d.receber)}</td>
                        <td class="num">${dash(d.chqReceb)}</td>
                        <td class="num">${dash(d.credito)}</td>
                        <td class="num">${dash(d.pagar)}</td>
                        <td class="num">${dash(d.chqEmit)}</td>
                        <td class="num">${dash(d.debito)}</td>
                        <td class="num">${dash(d.cartao)}</td>
                        <td class="num"><strong>${fmtNumber(running)}</strong></td>
                    </tr>`;
            }).join('');

            fluxoContasEl.hidden = false;
            fluxoContasEl.classList.add('fluxo-contas-panels');
            fluxoContasEl.innerHTML = `
                <div class="rd-card rd-span-2">
                    <h3>Saldo das contas</h3>
                    <div class="rd-table-wrap">
                        <table class="rd-table">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Nome da conta</th>
                                    <th>Agência</th>
                                    <th>Nº conta</th>
                                    <th>Banco origem</th>
                                    <th class="num">Saldo</th>
                                </tr>
                            </thead>
                            <tbody>${contas.map((c) => `
                                <tr>
                                    <td>${escapeHtml(String(c.codigo ?? ''))}</td>
                                    <td>${escapeHtml(c.nome)}</td>
                                    <td>${escapeHtml(c.agencia)}</td>
                                    <td>${escapeHtml(c.numero)}</td>
                                    <td>${escapeHtml(String(c.banco))}</td>
                                    <td class="num">${fmtNumber(c.saldo)}</td>
                                </tr>`).join('')}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="5">** Saldo das contas</td>
                                    <td class="num">${fmtNumber(saldoContas)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="rd-card rd-span-2">
                    <h3>Lançamentos <span class="tree-hint">saldo projetado = saldo contas + créditos − débitos</span></h3>
                    <div class="rd-table-wrap tree-wrap">
                        <table class="rd-table">
                            <thead>
                                <tr>
                                    <th>Vencimento</th>
                                    <th class="num">Receber</th>
                                    <th class="num">Chq receb.</th>
                                    <th class="num">Crédito</th>
                                    <th class="num">Pagar</th>
                                    <th class="num">Chq emit.</th>
                                    <th class="num">Débito</th>
                                    <th class="num">Cartão emit.</th>
                                    <th class="num">Saldo</th>
                                </tr>
                            </thead>
                            <tbody>${dayRows || '<tr><td colspan="9" class="empty-row">Sem lançamentos no período.</td></tr>'}</tbody>
                            <tfoot>
                                <tr>
                                    <td>Totalizador</td>
                                    <td class="num">${fmtNumber(totRec)}</td>
                                    <td class="num">${fmtNumber(totChqR)}</td>
                                    <td class="num">${fmtNumber(totCred)}</td>
                                    <td class="num">${fmtNumber(totPag)}</td>
                                    <td class="num">${fmtNumber(totChqE)}</td>
                                    <td class="num">${fmtNumber(totDeb)}</td>
                                    <td class="num">${fmtNumber(totCart)}</td>
                                    <td class="num">${fmtNumber(running)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>`;
        };

        /* ----- Colunas visíveis (layout salvo por relatório) ----- */
        const colsKey = `insight.visibleCols.${data.id}.${data.tab || 'main'}`;
        const viewsKey = `insight.columnViews.${data.id}.${data.tab || 'main'}`;
        const defaultVisibleForTab = () => {
            if (data.tab === 'servicos') {
                const prefer = [
                    'Banco', 'Empresa unificada', 'OS', 'Servico', 'Funcionario', 'Quantidade',
                    'ValorServicos', 'CustoServicos', 'ValorComissao', 'StatusOS', 'DataReferencia',
                    'Categoria', 'Cliente', 'Vendedor',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (data.tab === 'produtos') {
                const prefer = [
                    'Banco', 'Empresa unificada', 'OS', 'Codigo', 'Produto', 'CodigoProduto',
                    'Secao', 'GrupoProduto', 'SubGrupo', 'MarcaFabricante', 'Quantidade',
                    'ValorProdutos', 'ValorTotal', 'CustoProdutos', 'CustoTotal',
                    'StatusOS', 'DataReferencia', 'Categoria', 'Cliente', 'RazaoCliente', 'Vendedor',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('MargemLiquidaProduto') >= 0 && colIdx('CodigoProduto') >= 0) {
                const prefer = [
                    'Banco', 'CodigoProduto', 'Produto', 'Referencia', 'Secao', 'GrupoProduto', 'SubGrupo',
                    'MarcaFabricante', 'Quantidade', 'ValorTotal', 'TotalCusto', 'TotalComissao',
                    'MargemLiquidaProduto', 'QtdeDevolvida', 'ValorTotalDev', 'Estoque',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeParcelamento') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'DataVenda', 'CodigoVenda', 'TipoDoc', 'RazaoCliente',
                    'ValorFinalPagamentos', 'Avista', 'APrazo', 'ValorDesconto', 'ValorDescontoPromocao',
                    'FormaParcelamentoDesc', 'ModalidadeCB', 'QtdeItens', 'Cr', 'Vendedor',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeResumoVendedor') >= 0) {
                const prefer = [
                    'Banco', 'CodigoVendedor', 'Vendedor', 'QtdeItens', 'ValorTotalProdutos', 'TotalServicos',
                    'TotalPedidos', 'TotalVendas', 'Avista', 'APrazo', 'ParticipacaoPct',
                    'CustoProdutos', 'CustoServicos', 'LucroBruto', 'LucroLiquido',
                    'MargemBrutaPct', 'MargemLiquidaPct', 'TotalDevolucao', 'TotalComissao',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeContasPagar') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'Status', 'Vencimento', 'RazaoSocial', 'NDocumento',
                    'NumeroNF', 'Valor', 'ValorPendente', 'ValorPago', 'PlanoContasDescricao',
                    'DescHistorico', 'NomeBanco', 'Modalidade', 'DataQuitacao', 'Cidade', 'UF',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeContasReceber') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'Status', 'Vencimento', 'DiasAtraso', 'RazaoSocial',
                    'NDocumento', 'NumeroNF', 'Valor', 'ValorPendente', 'ValorPago', 'Modalidade',
                    'PlanoContasDescricao', 'DescHistorico', 'NomeBanco', 'Vendedor', 'Cidade', 'UF',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeFluxoContas') >= 0) {
                const prefer = [
                    'Banco', 'TipoLinha', 'DataRef', 'CodigoConta', 'NomeConta', 'Agencia', 'NumeroConta',
                    'SaldoConta', 'Receber', 'ChqReceb', 'Credito', 'Pagar', 'ChqEmit', 'Debito', 'CartaoEmit',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeDRE') >= 0) {
                const prefer = ['Banco', 'Ordem', 'Descricao', 'Natureza', 'Valor'];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeResumoFinanceiro') >= 0) {
                const prefer = [
                    'Banco', 'Apuracao', 'ContasReceber', 'ContasRecebidas', 'ContasAPagar', 'ContasPagas',
                    'Compras', 'Produtos', 'Servicos', 'Vendas', 'PedidosCompra', 'NFFaturadas', 'TotalNotas',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeNotasFiscais') >= 0) {
                const prefer = [
                    'Banco', 'TipoRegistro', 'Data', 'NF', 'Serie', 'CFOP_PROD', 'RazaoSocial', 'UF',
                    'TotalNF', 'ValorTotalProduto', 'BaseCalculoIcms', 'AliquotaIcms', 'ValorIcms',
                    'Isento', 'ValorIpi', 'ValorIcms_ST', 'ValorFrete', 'ValorDesconto', 'ModalidadeCB',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeCompras') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'DataEntrada', 'NumeroNota', 'Modelo', 'TipoNota', 'RazaoFornecedor',
                    'CodigoProduto', 'DescricaoProduto', 'Secao', 'GrupoProduto', 'SubGrupo', 'MarcaFabricante',
                    'QuantidadeTotal', 'ValorUnitario', 'CustoGerencial', 'ValorTotalNota', 'CFOP_PROD',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeDevolucoes') >= 0) {
                const prefer = [
                    'Banco', 'Data', 'CodigoVenda', 'TipoMovimento', 'MotivoDevolucao', 'RazaoCliente',
                    'CodigoProduto', 'DescricaoProduto', 'Quantidade', 'ValorUnitario', 'ValorTotal',
                    'Vendedor', 'DescricaoCarga', 'Secao', 'GrupoProduto',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeServicosExecucao') >= 0) {
                const prefer = [
                    'Banco', 'Data', 'CodigoVenda', 'StatusOS', 'RazaoCliente', 'CodigoServico', 'DescricaoServico',
                    'NomeFuncionario', 'Quantidade', 'ValorUnitario', 'ValorTotalServico', 'CustoTotal',
                    'ValorComissao', 'NomeCategoria', 'PrazoEntrega', 'Vendedor',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeCaixaFechamento') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'TipoLinha', 'Abertura', 'CodigoCaixa', 'Caixa', 'Usuario',
                    'DataAbertura', 'HoraAbertura', 'DataFechamento', 'HoraFechamento',
                    'SaldoInicial', 'SaldoFinal', 'VenAvista', 'VenAPrazo', 'RecAvista', 'RecAPrazo',
                    'ItemConferencia', 'LancadoUsuario', 'LancadoSistema', 'Diferenca', 'Forma', 'ValorForma',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeCaixaMovimentos') >= 0) {
                const prefer = [
                    'Banco', 'Abertura', 'Caixa', 'DataMov', 'HoraMov', 'TipoMovimento', 'ContaRP',
                    'CodigoCliente', 'RazaoSocial', 'NDocumento', 'NVenda', 'Plano_Descricao',
                    'Modalidade', 'ValorDocumento', 'ValorPago', 'ValorJuros',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeCaixaFormas') >= 0) {
                const prefer = [
                    'Banco', 'Abertura', 'Caixa', 'DataMov', 'HoraMov', 'TipoMovimento', 'ContaRP',
                    'RazaoSocial', 'NVenda', 'Forma', 'TipoForma', 'ValorForma', 'ValorPago',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeOrcamentosConversao') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'CodigoVendedor', 'Vendedor',
                    'QtdeAberto', 'QtdePedido', 'QtdeVendido', 'QtdeCancelado', 'QtdeTotal', 'TaxaConversaoQtde',
                    'ValorAberto', 'ValorPedido', 'ValorVendido', 'ValorCancelado', 'ValorTotal', 'TaxaConversaoValor',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeOrcamentosAnalitico') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'Codigo', 'Data', 'Hora', 'CodigoVendedor', 'Vendedor',
                    'CodigoCliente', 'RazaoCliente', 'StatusLabel', 'TotalPedido', 'Tabela', 'StatusOR', 'ExclusaoMotivo',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeEficienciaEstoque') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'Empresa', 'NomeEmpresa', 'CodigoVendedor', 'Vendedor',
                    'Secao', 'GrupoProduto', 'SubGrupo', 'MarcaFabricante',
                    'EstoqueCadastrado', 'SkusEstoqueCalc', 'SkusVendidosCalc', 'EficienciaPct', 'FaixaEficiencia',
                    'QtdeEstoque', 'QtdePositiva', 'QtdeNegativa', 'CustoEstoque', 'ValorVendaEstoque',
                    'QtdeVendidaPeriodo', 'ValorVendidoPeriodo',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeEficienciaDetalhe') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'Empresa', 'CodigoProduto', 'Produto', 'Referencia',
                    'Secao', 'GrupoProduto', 'SubGrupo', 'MarcaFabricante',
                    'QtdeEstoque', 'QtdePositiva', 'QtdeNegativa', 'CustoEstoque', 'ValorVendaEstoque',
                    'EntraNoCalculo', 'VendidoNoPeriodo', 'SituacaoMix', 'QtdeVendidaPeriodo', 'ValorVendidoPeriodo',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeCurvaAbcClientes') >= 0) {
                const prefer = [
                    'Banco', 'Curva', 'Posicao', 'CodigoCliente', 'RazaoCliente', 'NomeFantasia', 'CNPJ',
                    'Cidade', 'UF', 'QtdeVendas', 'QtdeVendida', 'TotalVenda', 'TotalCusto', 'Lucro',
                    'MargemPct', 'TicketMedio', 'Total',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeCurvaAbcResumo') >= 0) {
                const prefer = [
                    'Banco', 'Curva', 'QtdeClientes', 'PctClientes', 'QtdeVendida', 'TotalVenda', 'PctVenda',
                    'TotalCusto', 'Lucro', 'MargemMediaPct', 'TicketMedio',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeVendasPorClienteResumo') >= 0) {
                const prefer = [
                    'Banco', 'CodigoCliente', 'RazaoCliente', 'NomeFantasia', 'CPFCNPJ', 'Cidade', 'UF',
                    'QtdeVendas', 'TotalPedido', 'ValorFinalPagamentos', 'TotalProdutos', 'TotalCusto',
                    'Lucro', 'MargemPct', 'TicketMedio', 'TotalComissao', 'ValorFrete', 'CR',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeVendasPorClienteAnalitico') >= 0) {
                const prefer = [
                    'Banco', 'CodigoVenda', 'NPedido', 'Data', 'DataFinalizacao', 'CodigoCliente', 'RazaoCliente',
                    'NomeFantasia', 'Cidade', 'UF', 'Vendedor', 'DescricaoCanalVenda', 'Tipo',
                    'TotalPedido', 'ValorFinalPagamentos', 'TotalProdutos', 'TotalCusto', 'TotalComissao',
                    'ValorFrete', 'CR', 'NF', 'FormaParcelamento',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeVendasPorCanalResumo') >= 0) {
                const prefer = [
                    'Banco', 'CodigoCanalVenda', 'DescricaoCanalVenda', 'QtdeVendas', 'QtdeItens', 'Quantidade',
                    'ValorTotal', 'TotalCusto', 'Lucro', 'MargemPct', 'TicketMedio', 'ValorComissao',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeVendasPorCanalAnalitico') >= 0) {
                const prefer = [
                    'Banco', 'DescricaoCanalVenda', 'CodigoVenda', 'DataFinalizacao', 'RazaoCliente', 'Vendedor',
                    'TipoLinha', 'CodigoProduto', 'Descricao', 'Secao', 'GrupoProduto',
                    'Quantidade', 'ValorUnitario', 'ValorTotal', 'ValorComissao', 'ValorFinalPagamentos',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeVendasPorMarketplaceResumo') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'IdMarketplace', 'NomeMarketplace', 'CNPJMarketplace',
                    'QtdeVendas', 'QtdeItens', 'Quantidade',
                    'ValorTotal', 'TotalCusto', 'Lucro', 'MargemPct', 'TicketMedio', 'ValorComissao',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeVendasPorMarketplaceAnalitico') >= 0) {
                const prefer = [
                    'Banco', 'Empresa unificada', 'NomeMarketplace', 'CodigoVenda', 'DataFinalizacao', 'RazaoCliente', 'Vendedor',
                    'TipoLinha', 'CodigoProduto', 'Descricao', 'Secao', 'GrupoProduto',
                    'Quantidade', 'ValorUnitario', 'ValorTotal', 'ValorComissao', 'ValorFinalPagamentos',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeReceitasDespesas') >= 0) {
                const prefer = [
                    'Banco', 'Periodo', 'QtdeVendas', 'ValorVendas', 'QtdeDespesas', 'TotalDespesas', 'Saldo', 'ResultadoPct',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeReceitasDetalhe') >= 0) {
                const prefer = [
                    'Banco', 'Periodo', 'CodigoVenda', 'NPedido', 'DataFinalizacao', 'RazaoCliente', 'Vendedor',
                    'CanalVenda', 'Tipo', 'ValorVendas', 'TotalPedido', 'ValorFrete',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            if (colIdx('ExibeDespesasDetalhe') >= 0) {
                const prefer = [
                    'Banco', 'Periodo', 'Sequencia', 'DataQuitacao', 'RazaoSocial', 'NDocumento', 'PlanoContas',
                    'DescHistorico', 'Modalidade', 'Valor', 'ValorPago', 'NomeBanco',
                ];
                const picked = prefer.map(colIdx).filter((i) => i >= 0);
                return picked.length ? picked : columns.map((_, i) => i);
            }
            return columns.map((_, i) => i);
        };
        let visibleCols = defaultVisibleForTab();
        try {
            const saved = JSON.parse(localStorage.getItem(colsKey) || 'null');
            if (Array.isArray(saved) && saved.length) {
                const byName = new Map(columns.map((c, i) => [c, i]));
                // formato novo: nomes das colunas; antigo: nomes ocultas
                if (saved.every((x) => typeof x === 'string') && saved.some((x) => byName.has(x))) {
                    // Na aba serviços, se a visão salva esconde Servico/Funcionario, volta ao padrão útil
                    const hasServiceCols = data.tab !== 'servicos'
                        || (saved.includes('Servico') && saved.includes('Funcionario'));
                    if (hasServiceCols) {
                        visibleCols = saved.map((name) => byName.get(name)).filter((i) => i !== undefined);
                        if (!visibleCols.length) visibleCols = defaultVisibleForTab();
                    }
                } else {
                    const hidden = new Set(saved);
                    visibleCols = columns.map((_, i) => i).filter((i) => !hidden.has(columns[i]));
                }
            }
        } catch { /* preferências inválidas */ }

        const colsList = $('[data-columns-list]');
        const colsCount = $('[data-cols-count]');
        const viewsSelect = $('[data-column-views]');
        const loadViews = () => {
            try { return JSON.parse(localStorage.getItem(viewsKey) || '{}'); } catch { return {}; }
        };
        const renderViews = (selected = '') => {
            const views = loadViews();
            viewsSelect.innerHTML = '<option value="">Visões salvas…</option>'
                + Object.keys(views).sort((a, b) => a.localeCompare(b, 'pt-BR'))
                    .map((name) => `<option value="${escapeHtml(name)}" ${name === selected ? 'selected' : ''}>${escapeHtml(name)}</option>`).join('');
        };
        const saveCols = (silent = true) => {
            localStorage.setItem(colsKey, JSON.stringify(visibleCols.map((i) => columns[i])));
            colsCount.textContent = `${visibleCols.length}/${columns.length}`;
            grids.forEach((g) => g.render());
            if (!silent) toast('Layout de colunas salvo neste relatório.');
        };
        const applyVisible = (names) => {
            const byName = new Map(columns.map((c, i) => [c, i]));
            visibleCols = names.map((n) => byName.get(n)).filter((i) => i !== undefined);
            if (!visibleCols.length) visibleCols = columns.map((_, i) => i);
            renderColsList();
            saveCols(true);
        };
        const renderColsList = () => {
            colsList.innerHTML = columns.map((c, i) => `
                <label class="columns-item" data-col-name="${escapeHtml(c.toLowerCase())}">
                    <input type="checkbox" value="${i}" ${visibleCols.includes(i) ? 'checked' : ''}>
                    <span>${escapeHtml(c)}</span>
                </label>`).join('');
        };
        renderColsList();
        renderViews();
        colsCount.textContent = `${visibleCols.length}/${columns.length}`;
        colsList.addEventListener('change', () => {
            visibleCols = $$('input:checked', colsList).map((i) => Number(i.value));
            saveCols(true);
        });
        $('[data-columns-search]').addEventListener('input', (e) => {
            const term = e.target.value.trim().toLowerCase();
            $$('.columns-item', colsList).forEach((el) => { el.hidden = term && !el.dataset.colName.includes(term); });
        });
        $('[data-columns-all]').addEventListener('click', () => { visibleCols = columns.map((_, i) => i); renderColsList(); saveCols(true); });
        $('[data-columns-none]').addEventListener('click', () => { visibleCols = []; renderColsList(); saveCols(true); });
        $('[data-columns-reset]').addEventListener('click', () => {
            visibleCols = defaultVisibleForTab();
            localStorage.removeItem(colsKey);
            renderColsList();
            saveCols(true);
            toast('Layout restaurado para todas as colunas.');
        });
        $('[data-save-column-view]').addEventListener('click', () => {
            const name = prompt('Nome da visão de colunas:', viewsSelect.value || 'Minha visão');
            if (!name || !name.trim()) return;
            const views = loadViews();
            views[name.trim()] = visibleCols.map((i) => columns[i]);
            localStorage.setItem(viewsKey, JSON.stringify(views));
            localStorage.setItem(colsKey, JSON.stringify(views[name.trim()]));
            renderViews(name.trim());
            toast(`Visão “${name.trim()}” salva. O Excel usará este layout.`);
        });
        viewsSelect.addEventListener('change', () => {
            const views = loadViews();
            if (!viewsSelect.value || !views[viewsSelect.value]) return;
            applyVisible(views[viewsSelect.value]);
            toast(`Visão “${viewsSelect.value}” aplicada.`);
        });
        $('[data-delete-column-view]').addEventListener('click', () => {
            if (!viewsSelect.value) return toast('Selecione uma visão para excluir.', 'error');
            const views = loadViews();
            delete views[viewsSelect.value];
            localStorage.setItem(viewsKey, JSON.stringify(views));
            renderViews();
            toast('Visão excluída.');
        });

        /* ----- Grades (consolidado / agrupado) ----- */
        let grids = [];
        let mode = 'all';
        const viewModeEl = $('[data-view-mode]');
        if (viewModeEl) {
            const extraModes = [
                ['Vendedor', 'bi-person-badge', 'Por vendedor'],
                ['Secao', 'bi-grid', 'Por seção'],
                ['GrupoProduto', 'bi-collection', 'Por grupo'],
                ['SubGrupo', 'bi-diagram-3', 'Por subgrupo'],
                ['MarcaFabricante', 'bi-tag', 'Por marca'],
                ['FaixaEficiencia', 'bi-speedometer2', 'Por faixa'],
            ];
            const existing = new Set($$('button[data-mode]', viewModeEl).map((b) => b.dataset.mode));
            extraModes.forEach(([col, icon, label]) => {
                if (existing.has(col) || colIdx(col) < 0) return;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.dataset.mode = col;
                btn.innerHTML = `<i class="bi ${icon}"></i> ${label}`;
                viewModeEl.appendChild(btn);
                existing.add(col);
            });
            // Alias Grupo/Marca se o nome canônico não veio no SQL
            if (!existing.has('GrupoProduto') && colIdx('Grupo') >= 0) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.dataset.mode = 'Grupo';
                btn.innerHTML = '<i class="bi bi-collection"></i> Por grupo';
                viewModeEl.appendChild(btn);
            }
            if (!existing.has('MarcaFabricante') && colIdx('Marca') >= 0) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.dataset.mode = 'Marca';
                btn.innerHTML = '<i class="bi bi-tag"></i> Por marca';
                viewModeEl.appendChild(btn);
            }
        }
        if (isCompras && colIdx('Empresa unificada') >= 0) {
            mode = 'Empresa unificada';
            $$('[data-view-mode] button').forEach((btn) => {
                btn.classList.toggle('active', btn.dataset.mode === 'Empresa unificada');
            });
        }
        const pageSize = () => (pageSizeSel.value === 'all' ? Math.max(getActiveRows().length, 1) : (Number(pageSizeSel.value) || 50));

        const getActiveRows = () => {
            if (!isAbcClientes || !abcCliCurveFilter) return rows;
            const iCurva = colIdx('Curva');
            if (iCurva < 0) return rows;
            return rows.filter((r) => String(r[iCurva] ?? '').toUpperCase() === abcCliCurveFilter);
        };

        const renderGrids = () => {
            gridsEl.innerHTML = '';
            grids = [];
            const activeRows = getActiveRows();
            const groupIdx = mode === 'all' ? -1 : colIdx(mode);
            const groups = new Map();
            if (groupIdx < 0) {
                groups.set(null, activeRows);
            } else {
                activeRows.forEach((r) => {
                    const k = r[groupIdx] ?? '(vazio)';
                    if (!groups.has(k)) groups.set(k, []);
                    groups.get(k).push(r);
                });
            }
            const vi = Number(valueSel.value);
            [...groups.entries()].sort((a, b) => String(a[0]).localeCompare(String(b[0]), 'pt-BR')).forEach(([key, groupRows]) => {
                const section = document.createElement('section');
                section.className = 'grid-section';
                if (key !== null) {
                    const total = valueCols.length ? groupRows.reduce((acc, r) => acc + (Number(r[vi]) || 0), 0) : null;
                    section.innerHTML = `
                        <header class="grid-section-head">
                            <h4><i class="bi ${mode === 'Banco' ? 'bi-database-fill' : 'bi-buildings-fill'}"></i> ${escapeHtml(key)}</h4>
                            <span class="badge badge-soft">${groupRows.length.toLocaleString('pt-BR')} reg.</span>
                            ${total !== null ? `<span class="badge">${escapeHtml(columns[vi])}: ${fmtNumber(total)}</span>` : ''}
                        </header>`;
                }
                const holder = document.createElement('div');
                section.appendChild(holder);
                gridsEl.appendChild(section);
                grids.push(new DataGrid(holder, columns, groupRows, pageSize(), () => visibleCols, key));
            });
            applySearch();
        };

        const applySearch = () => {
            const term = search.value.trim().toLowerCase();
            const visible = grids.reduce((acc, g) => acc + g.setFilter(term), 0);
            const totalActive = getActiveRows().length;
            const filtro = abcCliCurveFilter ? ` · curva ${abcCliCurveFilter}` : '';
            countEl.textContent = `${visible.toLocaleString('pt-BR')} de ${totalActive.toLocaleString('pt-BR')} registro(s)${filtro}`;
        };

        let searchTimer;
        search.addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(applySearch, 200); });
        pageSizeSel.addEventListener('change', () => grids.forEach((g) => g.setPageSize(pageSize())));
        $$('[data-view-mode] button').forEach((btn) => btn.addEventListener('click', () => {
            $$('[data-view-mode] button').forEach((b) => b.classList.toggle('active', b === btn));
            mode = btn.dataset.mode;
            renderGrids();
            if (mode !== 'all' && colIdx(mode) >= 0) {
                labelSel.value = String(colIdx(mode));
                draw();
            }
        }));

        /* ----- Gráfico ----- */
        labelSel.innerHTML = columns.map((c, i) => `<option value="${i}">${escapeHtml(c)}</option>`).join('');
        valueSel.innerHTML = valueCols.map((i) => `<option value="${i}">${escapeHtml(columns[i])}</option>`).join('');
        const preferredLabel = (
            isAbcClientes || isAbcClientesResumo
                ? ['Curva', 'RazaoCliente', 'CodigoCliente', 'Banco']
                : isEficienciaEstoque
                ? ['Vendedor', 'Secao', 'GrupoProduto', 'SubGrupo', 'MarcaFabricante', 'FaixaEficiencia', 'NomeEmpresa', 'Empresa unificada', 'Banco']
                : data.tab === 'servicos' || data.tab === 'produtos'
                ? ['Empresa unificada', 'Banco', 'Categoria', 'StatusOS']
                : isResumoDiario
                    ? ['DataReferencia', 'DataVenda', 'ModalidadeCB', 'FormaParcelamentoDesc', 'Empresa unificada']
                    : isResumoVendedor
                        ? ['Vendedor', 'CodigoVendedor', 'Banco', 'Empresa unificada']
                        : isDre
                            ? ['Descricao', 'Natureza', 'Banco']
                            : isResumoFinanceiro
                                ? ['Apuracao', 'AnoMes', 'Banco']
                                : isReceitasDespesas
                                    ? ['Periodo', 'AnoMes', 'Banco']
                                    : colIdx('ExibeVendasPorCanalResumo') >= 0
                                        ? ['DescricaoCanalVenda', 'CodigoCanalVenda', 'Banco']
                                        : colIdx('ExibeVendasPorCanalAnalitico') >= 0
                                            ? ['DescricaoCanalVenda', 'Vendedor', 'RazaoCliente', 'Secao', 'GrupoProduto', 'Banco']
                                    : colIdx('ExibeVendasPorMarketplaceResumo') >= 0
                                        ? ['NomeMarketplace', 'Empresa unificada', 'IdMarketplace', 'Banco']
                                        : colIdx('ExibeVendasPorMarketplaceAnalitico') >= 0
                                            ? ['NomeMarketplace', 'Empresa unificada', 'Vendedor', 'RazaoCliente', 'Secao', 'GrupoProduto', 'Banco']
                                    : isReceitasDetalhe
                                        ? ['RazaoCliente', 'Vendedor', 'CanalVenda', 'Periodo', 'Banco']
                                        : isDespesasDetalhe
                                            ? ['RazaoSocial', 'PlanoContas', 'DescHistorico', 'Periodo', 'Banco']
                                : isNotasFiscais
                                    ? ['TipoRegistro', 'CFOP_PROD', 'UF', 'RazaoSocial', 'Data']
                                    : isCompras
                                        ? ['Empresa unificada', 'RazaoFornecedor', 'Secao', 'GrupoProduto', 'SubGrupo', 'MarcaFabricante', 'Modelo']
                                        : isDevolucoes
                                            ? ['TipoMovimento', 'RazaoCliente', 'Vendedor', 'DescricaoProduto', 'Secao']
                                            : isServicosExecucao
                                                ? ['StatusOS', 'NomeFuncionario', 'DescricaoServico', 'RazaoCliente', 'NomeCategoria']
                                                : isCaixaFechamento
                                                    ? ['Caixa', 'ItemConferencia', 'Forma', 'TipoLinha', 'Banco']
                                                    : isCaixaMovimentos
                                                        ? ['TipoMovimento', 'ContaRP', 'Caixa', 'Plano_Descricao', 'Modalidade']
                                                        : isCaixaFormas
                                                            ? ['Forma', 'TipoForma', 'Caixa', 'TipoMovimento', 'ContaRP']
                                                            : isOrcConversao
                                                                ? ['Vendedor', 'Empresa unificada', 'Banco']
                                                                : isOrcAnalitico
                                                                    ? ['StatusLabel', 'Vendedor', 'Empresa unificada', 'Tabela']
                                                                    : isFluxoContas
                                                                        ? ['DataRef', 'NomeConta', 'TipoLinha', 'Banco']
                                                                        : isContasPagar || isContasReceber
                                                                            ? (isContasReceber
                                                                                ? ['Modalidade', 'PlanoContasDescricao', 'DescHistorico', 'Status', 'RazaoSocial']
                                                                                : ['PlanoContasDescricao', 'DescHistorico', 'Status', 'RazaoSocial'])
                                                                            : data.category === 'Vendas'
                                                                                ? ['Secao', 'GrupoProduto', 'Empresa unificada', 'Banco']
                                                                                : ['StatusOS', 'Categoria', 'Empresa unificada', 'Banco']
        ).map(colIdx).find((i) => i >= 0);
        labelSel.value = String(preferredLabel ?? 0);
        const preferredValue = valueCols.find((i) => /^totalvendas$/i.test(columns[i]))
            ?? (isAbcClientes || isAbcClientesResumo ? valueCols.find((i) => /^totalvenda$/i.test(columns[i])) : null)
            ?? (isAbcClientes ? valueCols.find((i) => /^lucro$/i.test(columns[i])) : null)
            ?? (isEficienciaEstoque ? valueCols.find((i) => /^eficienciapct$/i.test(columns[i])) : null)
            ?? (isEficienciaEstoque ? valueCols.find((i) => /^custoestoque$/i.test(columns[i])) : null)
            ?? (isEficienciaEstoque ? valueCols.find((i) => /^estoquecadastrado$/i.test(columns[i])) : null)
            ?? (isDre ? valueCols.find((i) => /^valor$/i.test(columns[i])) : null)
            ?? (isResumoFinanceiro ? valueCols.find((i) => /^vendas$/i.test(columns[i])) : null)
            ?? (isReceitasDespesas ? valueCols.find((i) => /^valorvendas$/i.test(columns[i])) : null)
            ?? (colIdx('ExibeVendasPorCanalResumo') >= 0 || colIdx('ExibeVendasPorCanalAnalitico') >= 0
                || colIdx('ExibeVendasPorMarketplaceResumo') >= 0 || colIdx('ExibeVendasPorMarketplaceAnalitico') >= 0
                ? valueCols.find((i) => /^valortotal$/i.test(columns[i])) : null)
            ?? (isReceitasDetalhe ? valueCols.find((i) => /^valorvendas$/i.test(columns[i])) : null)
            ?? (isDespesasDetalhe ? valueCols.find((i) => /^valorpago$/i.test(columns[i])) : null)
            ?? (isNotasFiscais ? valueCols.find((i) => /^valortotalproduto$/i.test(columns[i])) : null)
            ?? (isNotasFiscais ? valueCols.find((i) => /^totalnf$/i.test(columns[i])) : null)
            ?? (isCompras ? valueCols.find((i) => /^valortotalnota$/i.test(columns[i])) : null)
            ?? (isCompras ? valueCols.find((i) => /^quantidadetotal$/i.test(columns[i])) : null)
            ?? (isDevolucoes ? valueCols.find((i) => /^valortotal$/i.test(columns[i])) : null)
            ?? (isServicosExecucao ? valueCols.find((i) => /^valortotalservico$/i.test(columns[i])) : null)
            ?? (isCaixaFechamento ? valueCols.find((i) => /^valorforma$/i.test(columns[i])) : null)
            ?? (isCaixaFechamento ? valueCols.find((i) => /^saldofinal$/i.test(columns[i])) : null)
            ?? (isCaixaMovimentos ? valueCols.find((i) => /^valorpago$/i.test(columns[i])) : null)
            ?? (isCaixaFormas ? valueCols.find((i) => /^valorforma$/i.test(columns[i])) : null)
            ?? (isOrcConversao ? valueCols.find((i) => /^taxaconversaoqtde$/i.test(columns[i])) : null)
            ?? (isOrcConversao ? valueCols.find((i) => /^qtdevendido$/i.test(columns[i])) : null)
            ?? (isOrcAnalitico ? valueCols.find((i) => /^totalpedido$/i.test(columns[i])) : null)
            ?? (isFluxoContas ? valueCols.find((i) => /^credito$/i.test(columns[i])) : null)
            ?? (isContasPagar || isContasReceber ? valueCols.find((i) => /^valorpendente$/i.test(columns[i])) : null)
            ?? (isContasPagar || isContasReceber ? valueCols.find((i) => /^valor$/i.test(columns[i])) : null)
            ?? valueCols.find((i) => /^valortotalos$/i.test(columns[i]))
            ?? valueCols.find((i) => /^valorservicos$/i.test(columns[i]))
            ?? valueCols.find((i) => /^valorprodutos$/i.test(columns[i]))
            ?? valueCols.find((i) => /valor|total/i.test(columns[i]))
            ?? valueCols[0];
        if (preferredValue !== undefined) valueSel.value = String(preferredValue);
        if (isResumoFinanceiro || isReceitasDespesas) typeSel.value = 'line';
        else if (isEficienciaEstoque || data.tab === 'servicos' || data.tab === 'produtos' || data.category === 'Vendas' || isContasPagar || isContasReceber || isFluxoContas || isDre || isNotasFiscais || isCompras || isDevolucoes || isServicosExecucao || isCaixaFechamento || isCaixaMovimentos || isCaixaFormas || isOrcConversao || isOrcAnalitico || isReceitasDetalhe || isDespesasDetalhe) typeSel.value = 'hbar';
        if (!valueCols.length) {
            aggSel.value = 'count';
            valueSel.closest('label').hidden = true;
        }

        const palette = ['#6366f1', '#8b5cf6', '#d946ef', '#ec4899', '#f43f5e', '#f59e0b', '#10b981', '#06b6d4', '#3b82f6', '#a855f7', '#14b8a6', '#84cc16'];
        let chart;

        const analysisExtras = () => {
            const extras = [];
            const iTotalOS = colIdx('ValorTotalOS');
            const iServ = colIdx('ValorServicos');
            const iProd = colIdx('ValorProdutos');
            const iCustoOS = colIdx('CustoTotalOS');
            const iCustoServ = colIdx('CustoServicos');
            const iCustoProd = colIdx('CustoProdutos');
            const iValor = colIdx('ValorTotal');
            const iCusto = colIdx('CustoTotal');
            const iTipo = colIdx('TipoLinha');
            const sumIdx = (idx) => (r) => (idx >= 0 ? Number(r[idx]) || 0 : 0);

            const iComissao = colIdx('ValorComissao');
            if (iTotalOS >= 0 || iServ >= 0 || iProd >= 0) {
                extras.push({
                    key: 'geral',
                    label: 'Total geral',
                    sum: iTotalOS >= 0
                        ? sumIdx(iTotalOS)
                        : (r) => (Number(r[iServ]) || 0) + (Number(r[iProd]) || 0),
                });
                if (iServ >= 0) extras.push({ key: 'servicos', label: 'Serviços', sum: sumIdx(iServ) });
                if (iProd >= 0) extras.push({ key: 'produtos', label: 'Produtos', sum: sumIdx(iProd) });
                if (iCustoOS >= 0) {
                    extras.push({ key: 'custo', label: 'Custo', sum: sumIdx(iCustoOS) });
                } else if (iCustoServ >= 0 || iCustoProd >= 0) {
                    extras.push({
                        key: 'custo',
                        label: 'Custo',
                        sum: (r) => (Number(r[iCustoServ]) || 0) + (Number(r[iCustoProd]) || 0),
                    });
                }
                if (iCustoServ >= 0 && iCustoOS < 0) extras.push({ key: 'custoServ', label: 'Custo serv.', sum: sumIdx(iCustoServ) });
                if (iCustoProd >= 0 && iCustoOS < 0) extras.push({ key: 'custoProd', label: 'Custo prod.', sum: sumIdx(iCustoProd) });
                if (iComissao >= 0 && data.tab === 'servicos') {
                    extras.push({ key: 'comissao', label: 'Comissão', sum: sumIdx(iComissao) });
                }
                return extras;
            }

            if (isVendasAnalitico && iValor >= 0) {
                extras.push({ key: 'geral', label: 'Total geral', sum: sumIdx(iValor) });
                extras.push({
                    key: 'servicos',
                    label: 'Serviços',
                    sum: (r) => (String(r[iTipo] ?? '').toUpperCase() === 'S' ? Number(r[iValor]) || 0 : 0),
                });
                extras.push({
                    key: 'produtos',
                    label: 'Produtos',
                    sum: (r) => (String(r[iTipo] ?? '').toUpperCase() !== 'S' ? Number(r[iValor]) || 0 : 0),
                });
                if (iCusto >= 0) extras.push({ key: 'custo', label: 'Custo', sum: sumIdx(iCusto) });
            }
            return extras;
        };

        const draw = () => {
            if (typeof Chart === 'undefined' || !rows.length) return;
            const li = Number(labelSel.value);
            const vi = Number(valueSel.value);
            const agg = aggSel.value;
            const isDate = rows.some((r) => r[li] !== null && DATE_RE.test(String(r[li])));
            grainWrap.hidden = !isDate;
            const extras = analysisExtras();
            const grain = isDate ? grainSel.value : null;

            let list = aggregate(rows, li, vi, agg, grain, extras);
            list = isDate ? list.sort((a, b) => a.label.localeCompare(b.label)) : list.sort((a, b) => b.value - a.value);
            const shown = list.slice(0, isDate ? 120 : 30);

            // Serviços: gráfico por empresa, grid lateral por funcionário
            // Produtos: gráfico e grid lateral por empresa (dados detalhados ficam no grid abaixo)
            const sideLabelIdx = data.tab === 'servicos' && colIdx('Funcionario') >= 0
                ? colIdx('Funcionario')
                : li;
            const sideList = sideLabelIdx === li
                ? list
                : aggregate(rows, sideLabelIdx, vi, agg, null, extras)
                    .sort((a, b) => b.value - a.value);

            let type = typeSel.value;
            const horizontal = type === 'hbar';
            if (horizontal) type = 'bar';
            const circular = ['pie', 'doughnut'].includes(type);
            const dark = document.documentElement.dataset.theme === 'dark';
            const textColor = dark ? '#b4b9d6' : '#475569';
            const gridColor = dark ? 'rgba(255,255,255,.06)' : 'rgba(15,23,42,.06)';
            const canvas = $('[data-chart-canvas]');
            const ctx = canvas.getContext('2d');

            let fill = palette[0];
            if (!circular) {
                const g = horizontal ? ctx.createLinearGradient(0, 0, canvas.width, 0) : ctx.createLinearGradient(0, 0, 0, 360);
                g.addColorStop(0, type === 'line' ? 'rgba(99,102,241,.35)' : '#8b5cf6');
                g.addColorStop(1, type === 'line' ? 'rgba(99,102,241,0)' : '#6366f1');
                fill = g;
            }
            const font = { family: 'Plus Jakarta Sans' };
            const aggLabel = { sum: 'Soma', count: 'Quantidade', avg: 'Média' }[agg];
            const fmt = (v) => agg === 'count' ? Math.round(v).toLocaleString('pt-BR') : fmtNumber(v);

            chart?.destroy();
            chart = new Chart(ctx, {
                type,
                data: {
                    labels: shown.map((g) => prettyLabel(g.label)),
                    datasets: [{
                        label: agg === 'count' ? 'Quantidade' : `${aggLabel} de ${columns[vi]}`,
                        data: shown.map((g) => g.value),
                        backgroundColor: circular ? shown.map((_, i) => palette[i % palette.length]) : fill,
                        borderColor: circular ? (dark ? '#131629' : '#fff') : '#6366f1',
                        borderWidth: circular ? 2 : (type === 'line' ? 3 : 0),
                        borderRadius: type === 'bar' ? 8 : 0,
                        fill: type === 'line',
                        tension: .35,
                        pointRadius: type === 'line' ? 3 : 0,
                        pointBackgroundColor: '#fff',
                    }],
                },
                options: {
                    indexAxis: horizontal ? 'y' : 'x',
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: 600, easing: 'easeOutQuart' },
                    plugins: {
                        legend: { display: circular, position: 'bottom', labels: { color: textColor, usePointStyle: true, font } },
                        tooltip: { backgroundColor: '#0f1023', padding: 12, cornerRadius: 10, titleFont: { ...font, weight: '700' }, bodyFont: font, callbacks: { label: (c) => ` ${fmt(c.raw)}` } },
                    },
                    scales: circular ? {} : {
                        x: { ticks: { color: textColor, font, ...(horizontal ? { callback: (v) => fmt(v) } : {}) }, grid: { display: horizontal, color: gridColor } },
                        y: { ticks: { color: textColor, font, ...(horizontal ? {} : { callback: (v) => fmt(v) }) }, grid: { display: !horizontal, color: gridColor }, beginAtZero: true },
                    },
                },
            });

            const sideGrand = sideList.reduce((acc, g) => acc + g.count, 0);
            const sideGrandValue = agg === 'sum' ? sideList.reduce((acc, g) => acc + g.value, 0) : null;
            const selectedName = columns[vi];
            const showSelected = agg !== 'count' && !extras.some((m) => m.label === selectedName || (m.key === 'geral' && /^(valortotalos|valortotal)$/i.test(selectedName)));
            const extraTotals = Object.fromEntries(extras.map((m) => [m.key, sideList.reduce((acc, g) => acc + (g.extras?.[m.key] || 0), 0)]));
            const headExtras = extras.map((m) => `<th class="num">${escapeHtml(m.label)}</th>`).join('');
            const rowExtras = (g) => extras.map((m) => `<td class="num">${fmtNumber(g.extras?.[m.key] || 0)}</td>`).join('');
            const footExtras = extras.map((m) => `<td class="num">${fmtNumber(extraTotals[m.key] || 0)}</td>`).join('');
            const sideTitle = columns[sideLabelIdx] || columns[li];

            summaryEl.classList.toggle('summary-wide', extras.length >= 3);
            summaryEl.innerHTML = `
                <table class="data-table summary-table">
                    <thead><tr>
                        <th>${escapeHtml(sideTitle)}</th>
                        <th class="num">Qtd.</th>
                        ${showSelected ? `<th class="num">${escapeHtml(aggLabel)}</th>` : ''}
                        ${headExtras}
                        ${sideGrandValue && showSelected ? '<th class="num">%</th>' : ''}
                    </tr></thead>
                    <tbody>${sideList.map((g) => `
                        <tr>
                            <td>${escapeHtml(prettyLabel(g.label))}</td>
                            <td class="num">${g.count.toLocaleString('pt-BR')}</td>
                            ${showSelected ? `<td class="num">${fmt(g.value)}</td>` : ''}
                            ${rowExtras(g)}
                            ${sideGrandValue && showSelected ? `<td class="num">${fmtNumber(g.value / sideGrandValue * 100, 1)}%</td>` : ''}
                        </tr>`).join('')}
                    </tbody>
                    <tfoot><tr>
                        <td>Total</td>
                        <td class="num">${sideGrand.toLocaleString('pt-BR')}</td>
                        ${showSelected ? `<td class="num">${sideGrandValue !== null ? fmt(sideGrandValue) : ''}</td>` : ''}
                        ${footExtras}
                        ${sideGrandValue && showSelected ? '<td class="num">100%</td>' : ''}
                    </tr></tfoot>
                </table>`;
        };

        [labelSel, aggSel, typeSel, grainSel].forEach((s) => s.addEventListener('change', draw));
        valueSel.addEventListener('change', () => { draw(); renderKpis(); if (mode !== 'all') renderGrids(); });
        document.addEventListener('themechange', draw);

        $$('[data-chart-preset]').forEach((btn) => {
            const idx = resolveColSpec(btn.dataset.chartPreset);
            btn.hidden = idx < 0;
            if (idx === preferredLabel) btn.classList.add('active');
            btn.addEventListener('click', () => {
                if (idx < 0) return;
                labelSel.value = String(idx);
                const primary = String(btn.dataset.chartPreset || '').split('|')[0].trim();
                if (primary === 'DataReferencia') grainSel.value = 'month';
                if (['StatusOS', 'Categoria', 'Funcionario', 'Servico', 'Produto', 'Secao', 'GrupoProduto', 'Grupo', 'SubGrupo', 'MarcaFabricante', 'Marca', 'Empresa unificada', 'NomeEmpresa', 'RazaoFornecedor', 'Vendedor', 'FaixaEficiencia'].includes(primary)) {
                    typeSel.value = 'hbar';
                }
                $$('[data-chart-preset]').forEach((b) => b.classList.toggle('active', b === btn));
                draw();
                chartCard.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        });

        /* ----- Exportação do grid (respeita filtro, ordenação, colunas e modo de visão) ----- */
        const fileBase = () => `${data.title}`.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-|-$/g, '').toLowerCase()
            + '-' + new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '');
        const exportGroups = () => grids.map((g) => ({ name: g.group, rows: g.view }));

        const plainCell = (v) => {
            if (v === null || v === undefined) return '';
            const s = String(v);
            const d = s.match(DATE_RE);
            if (d) return `${d[3]}/${d[2]}/${d[1]}${d[4] && `${d[4]}:${d[5]}` !== '00:00' ? ` ${d[4]}:${d[5]}` : ''}`;
            if (isNumeric(s) && s.includes('.')) return fmtNumber(s);
            return s.length > 160 ? `${s.slice(0, 157)}...` : s;
        };

        const excelCell = (v) => {
            if (v === null || v === undefined) return null;
            const s = String(v);
            const d = s.match(DATE_RE);
            if (d) return new Date(Number(d[1]), Number(d[2]) - 1, Number(d[3]), Number(d[4] || 0), Number(d[5] || 0));
            if (isNumeric(s) && !/^0\d/.test(s) && s.length < 16) return Number(s);
            return s;
        };

        $('[data-export-xlsx]').addEventListener('click', () => {
            if (typeof XLSX === 'undefined') return toast('Biblioteca do Excel não carregou. Verifique a internet.', 'error');
            if (!visibleCols.length) return toast('Selecione ao menos uma coluna.', 'error');
            const vis = visibleCols;
            const wb = XLSX.utils.book_new();
            const sheetFor = (list) => {
                const aoa = [vis.map((i) => columns[i]), ...list.map((r) => vis.map((i) => excelCell(r[i])))];
                const ws = XLSX.utils.aoa_to_sheet(aoa, { cellDates: true, dateNF: 'dd/mm/yyyy' });
                Object.keys(ws).forEach((ref) => {
                    const cell = ws[ref];
                    if (ref[0] === '!' || !cell) return;
                    if (cell.t === 'n' && !Number.isInteger(cell.v)) cell.z = '#,##0.00';
                    if (cell.t === 'd') cell.z = cell.v.getHours() || cell.v.getMinutes() ? 'dd/mm/yyyy hh:mm' : 'dd/mm/yyyy';
                });
                ws['!cols'] = vis.map((i) => ({ wch: Math.min(45, Math.max(10, columns[i].length + 2, ...list.slice(0, 200).map((r) => String(plainCell(r[i])).length + 1))) }));
                ws['!autofilter'] = { ref: ws['!ref'] };
                return ws;
            };
            const groups = exportGroups();
            const used = new Set();
            const sheetName = (name) => {
                let base = String(name).replace(/[\[\]:*?/\\]/g, ' ').slice(0, 28).trim() || 'Dados';
                let n = base; let k = 2;
                while (used.has(n.toLowerCase())) n = `${base} ${k++}`;
                used.add(n.toLowerCase());
                return n;
            };
            if (groups.length > 1) XLSX.utils.book_append_sheet(wb, sheetFor(groups.flatMap((g) => g.rows)), sheetName('Consolidado'));
            groups.forEach((g) => XLSX.utils.book_append_sheet(wb, sheetFor(g.rows), sheetName(g.name ?? 'Dados')));
            const info = XLSX.utils.aoa_to_sheet([[data.title], [], ...data.filters.map((f) => [f]), [], [`Gerado em ${data.generated_at} por ${data.user}`]]);
            info['!cols'] = [{ wch: 90 }];
            XLSX.utils.book_append_sheet(wb, info, sheetName('Filtros'));
            XLSX.writeFile(wb, `${fileBase()}.xlsx`, { compression: true });
            toast('Excel gerado.');
        });

        $('[data-export-pdf]').addEventListener('click', async (e) => {
            if (!window.jspdf?.jsPDF) return toast('Biblioteca de PDF não carregou. Verifique a internet.', 'error');
            if (!visibleCols.length) return toast('Selecione ao menos uma coluna.', 'error');
            const btn = e.currentTarget;
            setLoading(btn, true, 'Gerando…');
            await new Promise((r) => setTimeout(r, 30));

            const vis = visibleCols;
            const { jsPDF } = window.jspdf;
            const fewCols = vis.length <= 6;
            const format = vis.length > 16 ? 'a3' : 'a4';
            const orientation = fewCols ? 'portrait' : 'landscape';
            const doc = new jsPDF({ orientation, unit: 'pt', format });
            const pageW = doc.internal.pageSize.getWidth();
            const pageH = doc.internal.pageSize.getHeight();
            const fontSize = vis.length > 40 ? 5 : vis.length > 28 ? 6 : vis.length > 18 ? 7 : vis.length > 10 ? 8 : fewCols ? 9.5 : 8.5;
            const totalsCols = vis.filter((i) => valueCols.includes(i));
            const margin = 36;
            const headerH = 64;
            const brand = [15, 23, 42];
            const accent = [220, 38, 38];
            const soft = [248, 250, 252];
            const moneyRe = /(valor|total|pago|custo|lucro|frete|comissao|saldo|receb|pagament|entrada|pedido|ipi|icms|desconto|juro|margem|ticket|cr$|qtde|qtd|peso|volume|pct|%|eficiencia)/i;
            const isMoneyCol = (i) => numericCols.includes(i) && moneyRe.test(columns[i]);
            const cellPdf = (r, i) => {
                const v = r[i];
                if (v === null || v === undefined || v === '') return '';
                if (isMoneyCol(i)) return fmtNumber(v);
                return plainCell(v);
            };

            const drawHeader = () => {
                doc.setFillColor(...brand);
                doc.rect(0, 0, pageW, headerH, 'F');
                doc.setFillColor(...accent);
                doc.rect(0, headerH - 3, pageW, 3, 'F');
                doc.setTextColor(255, 255, 255);
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(14);
                doc.text(String(data.title || 'Relatório'), margin, 26);
                doc.setFont('helvetica', 'normal');
                doc.setFontSize(8);
                const filterLine = (data.filters || []).join('  ·  ');
                const clipped = doc.splitTextToSize(filterLine, pageW - margin * 2 - 110);
                doc.text(clipped[0] || '', margin, 44);
                doc.setFontSize(8);
                doc.text('Reltorios', pageW - margin, 24, { align: 'right' });
                doc.text(String(data.generated_at || ''), pageW - margin, 38, { align: 'right' });
            };
            const drawFooter = () => {
                doc.setDrawColor(226, 232, 240);
                doc.setLineWidth(0.6);
                doc.line(margin, pageH - 28, pageW - margin, pageH - 28);
                doc.setFontSize(7.5);
                doc.setTextColor(100, 116, 139);
                doc.text(`Gerado por ${data.user || ''} · ${data.generated_at || ''}`, margin, pageH - 14);
                doc.text(`Página ${doc.internal.getCurrentPageInfo().pageNumber} de {total}`, pageW - margin, pageH - 14, { align: 'right' });
            };

            let startY = headerH + 16;
            const filterLines = doc.splitTextToSize((data.filters || []).join('   ·   '), pageW - margin * 2);
            if (filterLines.length) {
                doc.setFillColor(...soft);
                const boxH = Math.min(72, 14 + filterLines.length * 11);
                doc.roundedRect(margin, startY, pageW - margin * 2, boxH, 4, 4, 'F');
                doc.setFont('helvetica', 'bold');
                doc.setFontSize(8);
                doc.setTextColor(...brand);
                doc.text('Filtros aplicados', margin + 10, startY + 12);
                doc.setFont('helvetica', 'normal');
                doc.setFontSize(7.5);
                doc.setTextColor(71, 85, 105);
                doc.text(filterLines.slice(0, 4), margin + 10, startY + 24);
                startY += boxH + 12;
            }

            if (totalsCols.length && rows.length) {
                const kpiW = Math.min(150, (pageW - margin * 2 - 8 * Math.min(totalsCols.length, 4)) / Math.min(totalsCols.length, 4));
                const kpis = totalsCols.slice(0, 4);
                kpis.forEach((i, idx) => {
                    const x = margin + idx * (kpiW + 8);
                    const sum = rows.reduce((acc, r) => acc + (Number(r[i]) || 0), 0);
                    doc.setFillColor(255, 255, 255);
                    doc.setDrawColor(226, 232, 240);
                    doc.roundedRect(x, startY, kpiW, 38, 4, 4, 'FD');
                    doc.setFontSize(7);
                    doc.setTextColor(100, 116, 139);
                    doc.text(String(columns[i]).slice(0, 22), x + 8, startY + 14);
                    doc.setFont('helvetica', 'bold');
                    doc.setFontSize(10);
                    doc.setTextColor(...brand);
                    doc.text(fmtNumber(sum), x + 8, startY + 30);
                    doc.setFont('helvetica', 'normal');
                });
                startY += 50;
            }

            exportGroups().forEach((g, gi) => {
                if (g.name !== null) {
                    if (gi > 0 && startY > pageH - 140) { doc.addPage(); startY = headerH + 16; }
                    doc.setFont('helvetica', 'bold');
                    doc.setFontSize(10);
                    doc.setTextColor(...accent);
                    doc.text(`${g.name}  ·  ${g.rows.length.toLocaleString('pt-BR')} registro(s)`, margin, startY + 4);
                    startY += 14;
                }
                const foot = totalsCols.length ? [vis.map((i, pos) => totalsCols.includes(i)
                    ? fmtNumber(g.rows.reduce((acc, r) => acc + (Number(r[i]) || 0), 0))
                    : (pos === 0 ? `Total (${g.rows.length.toLocaleString('pt-BR')})` : ''))] : undefined;

                doc.autoTable({
                    head: [vis.map((i) => columns[i])],
                    body: g.rows.map((r) => vis.map((i) => cellPdf(r, i))),
                    foot,
                    startY,
                    margin: { left: margin, right: margin, top: headerH + 8, bottom: 36 },
                    theme: 'grid',
                    styles: {
                        font: 'helvetica', fontSize, cellPadding: fewCols ? 4 : 2.8,
                        overflow: 'linebreak', lineColor: [226, 232, 240], lineWidth: 0.4,
                        textColor: [15, 23, 42], valign: 'middle',
                    },
                    headStyles: {
                        fillColor: brand, textColor: 255, fontStyle: 'bold',
                        halign: 'left', cellPadding: fewCols ? 5 : 3.2,
                    },
                    footStyles: { fillColor: soft, textColor: brand, fontStyle: 'bold' },
                    alternateRowStyles: { fillColor: [252, 252, 253] },
                    columnStyles: Object.fromEntries(vis.map((i, pos) => [pos, numericCols.includes(i) ? { halign: 'right' } : {}])),
                    showFoot: 'lastPage',
                    didDrawPage: () => { drawHeader(); drawFooter(); },
                });
                startY = doc.lastAutoTable.finalY + 20;
            });

            doc.putTotalPages('{total}');
            doc.save(`${fileBase()}.pdf`);
            setLoading(btn, false);
            toast('PDF gerado.');
        });

        /* ----- Atalhos de período ----- */
        const startInput = $('[data-period-start]');
        const endInput = $('[data-period-end]');
        if (startInput && endInput) {
            const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
            const ranges = () => {
                const t = new Date(); t.setHours(0, 0, 0, 0);
                const y = t.getFullYear(); const m = t.getMonth();
                const add = (d, n) => { const c = new Date(d); c.setDate(c.getDate() + n); return c; };
                const monday = add(t, -((t.getDay() + 6) % 7));
                return {
                    today: [t, t],
                    yesterday: [add(t, -1), add(t, -1)],
                    week: [monday, t],
                    month: [new Date(y, m, 1), t],
                    last_month: [new Date(y, m - 1, 1), new Date(y, m, 0)],
                    last30: [add(t, -29), t],
                    quarter: [new Date(y, Math.floor(m / 3) * 3, 1), t],
                    year: [new Date(y, 0, 1), t],
                };
            };
            const r = ranges();
            $$('[data-preset]').forEach((chip) => {
                const [s, en] = r[chip.dataset.preset];
                chip.classList.toggle('active', startInput.value === iso(s) && endInput.value === iso(en));
                chip.addEventListener('click', () => {
                    startInput.value = iso(s);
                    endInput.value = iso(en);
                    $('#filters-form').requestSubmit();
                });
            });
        }

        abcCliUiReady = true;
        renderKpis();
        renderGrids();
        if (rows.length) {
            chartCard.hidden = false;
            draw();
        }
    }

    function initCompanies() {
        $$('[data-autosubmit]').forEach((el) => {
            const evt = el.tagName === 'SELECT' ? 'change' : 'change';
            el.addEventListener(evt, () => el.form.requestSubmit());
        });
        $$('[data-sync-companies]').forEach((btn) => btn.addEventListener('click', async () => {
            setLoading(btn, true, 'Sincronizando…');
            const res = await api('sync_companies');
            setLoading(btn, false);
            if (!res.ok) return toast(res.error || 'Falha ao sincronizar.', 'error');
            res.errors.forEach((err) => toast(err, 'error'));
            toast(`${res.total} empresa(s) lida(s) dos bancos.`);
            setTimeout(() => location.reload(), 900);
        }));
    }

    function initUsers() {
        const modal = $('#user-modal');
        const form = $('form', modal);
        $$('[data-open-user]').forEach((btn) => btn.addEventListener('click', () => {
            const data = btn.dataset.openUser ? JSON.parse(btn.dataset.openUser) : null;
            form.reset();
            form.elements.id.value = data?.id || '';
            form.elements.name.value = data?.name || '';
            form.elements.email.value = data?.email || '';
            form.elements.role.value = data?.role || 'user';
            form.elements.password.required = !data;
            $('[data-password-hint]', form).hidden = !data;
            $('[data-modal-title]', modal).textContent = data ? 'Editar usuário' : 'Novo usuário';
            openModal(modal);
        }));
    }

    function initConsultor() {
        const app = $('[data-consultor-app]');
        if (!app) return;
        const boot = JSON.parse($('#consultor-boot')?.textContent || '{}');
        const messagesEl = $('[data-consultor-messages]', app);
        const emptyEl = $('[data-consultor-empty]', app);
        const form = $('[data-consultor-form]', app);
        const input = $('[data-consultor-input]', app);
        const statusEl = $('[data-consultor-status]', app);
        let history = [];
        let threadId = 0;
        const charts = [];

        const fmtCell = (v) => {
            if (v === null || v === undefined) return '';
            if (typeof v === 'number') return Number.isInteger(v) ? v.toLocaleString('pt-BR') : Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            return String(v);
        };

        const mountArtifacts = (host, artifacts) => {
            if (!artifacts?.length) return;
            const wrap = document.createElement('div');
            wrap.className = 'consultor-artifacts';
            artifacts.forEach((art, idx) => {
                if (art.type === 'chart' && art.data) {
                    const box = document.createElement('div');
                    box.className = 'consultor-artifact';
                    const id = `consultor-chart-${Date.now()}-${idx}`;
                    box.innerHTML = `<header><span>${escapeHtml(art.data.title || 'Gráfico')}</span></header>
                        <div class="chart-wrap"><canvas id="${id}"></canvas></div>`;
                    wrap.appendChild(box);
                    const canvas = $('canvas', box);
                    if (canvas && typeof Chart !== 'undefined') {
                        const cfg = art.data;
                        charts.push(new Chart(canvas, {
                            type: cfg.type || 'bar',
                            data: {
                                labels: cfg.labels || [],
                                datasets: (cfg.datasets || []).map((d, i) => ({
                                    label: d.label || `Série ${i + 1}`,
                                    data: d.data || [],
                                    backgroundColor: d.backgroundColor || ['#0f172a', '#dc2626', '#059669', '#d97706', '#2563eb', '#7c3aed'][i % 6],
                                    borderColor: d.borderColor || '#0f172a',
                                    borderWidth: 1,
                                    tension: 0.25,
                                })),
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                plugins: { legend: { position: 'bottom' } },
                            },
                        }));
                    }
                    return;
                }
                if (art.type === 'table' && art.data) {
                    const cols = art.data.columns || [];
                    const rows = art.data.rows || [];
                    const box = document.createElement('div');
                    box.className = 'consultor-artifact';
                    box.dataset.tableArt = '1';
                    box._tableData = { columns: cols, rows };
                    box.innerHTML = `<header>
                            <span>${escapeHtml(art.data.title || 'Planilha')}</span>
                            <button type="button" class="btn btn-ghost btn-sm" data-export-art-xlsx><i class="bi bi-file-earmark-excel"></i> Excel</button>
                        </header>
                        <div class="table-wrap" style="max-height:260px;overflow:auto">
                            <table>
                                <thead><tr>${cols.map((c) => `<th>${escapeHtml(c)}</th>`).join('')}</tr></thead>
                                <tbody>${rows.slice(0, 80).map((r) => `<tr>${(Array.isArray(r) ? r : cols.map((c) => r?.[c])).map((v) => {
                                    const num = v !== null && v !== '' && !isNaN(v) && isFinite(v);
                                    return `<td${num ? ' class="num"' : ''}>${escapeHtml(fmtCell(v))}</td>`;
                                }).join('')}</tr>`).join('')}</tbody>
                            </table>
                        </div>`;
                    wrap.appendChild(box);
                }
            });
            host.appendChild(wrap);
        };

        const appendBubble = (role, content, artifacts = [], isError = false) => {
            emptyEl?.remove();
            const el = document.createElement('div');
            el.className = `consultor-bubble is-${role}${isError ? ' is-error' : ''}`;
            const label = role === 'user' ? 'Você' : (isError ? 'Erro' : 'Consultor');
            el.innerHTML = `<span class="meta">${escapeHtml(label)}</span>${escapeHtml(content)}`;
            if (role === 'assistant') mountArtifacts(el, artifacts);
            messagesEl.appendChild(el);
            messagesEl.scrollTop = messagesEl.scrollHeight;
            return el;
        };

        messagesEl.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-export-art-xlsx]');
            if (!btn) return;
            const wrap = btn.closest('[data-table-art]');
            if (typeof XLSX === 'undefined') return toast('Biblioteca Excel não carregou.', 'error');
            try {
                const data = wrap?._tableData || { columns: [], rows: [] };
                const aoa = [data.columns || [], ...(data.rows || [])];
                const ws = XLSX.utils.aoa_to_sheet(aoa);
                const wb = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(wb, ws, 'Consultor');
                XLSX.writeFile(wb, 'consultor-insight.xlsx', { compression: true });
                toast('Excel gerado.');
            } catch {
                toast('Não foi possível exportar a tabela.', 'error');
            }
        });

        const configForm = $('[data-consultor-config-form]');
        configForm?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const fd = new FormData(configForm);
            const btn = configForm.querySelector('[type=submit]');
            setLoading(btn, true, 'Salvando…');
            const res = await api('consultor_config_save', {
                api_key: fd.get('api_key') || '',
                model: fd.get('model') || '',
                enabled: fd.get('enabled') === '1',
            });
            setLoading(btn, false);
            if (!res.ok) return toast(res.error || 'Falha ao salvar.', 'error');
            toast('Configuração salva.');
            setTimeout(() => location.reload(), 600);
        });

        $('[data-consultor-clear-key]')?.addEventListener('click', async () => {
            if (!confirm('Remover a chave API salva?')) return;
            const res = await api('consultor_config_save', { clear_api_key: true, enabled: false });
            if (!res.ok) return toast(res.error || 'Falha.', 'error');
            toast('Chave removida.');
            setTimeout(() => location.reload(), 500);
        });

        $('[data-consultor-test]')?.addEventListener('click', async (e) => {
            const btn = e.currentTarget;
            const fd = configForm ? new FormData(configForm) : null;
            setLoading(btn, true, 'Testando…');
            const res = await api('consultor_test', {
                api_key: fd?.get('api_key') || '',
                model: fd?.get('model') || boot.model,
                enabled: fd?.get('enabled') === '1',
            });
            setLoading(btn, false);
            if (!res.ok) return toast(res.error || 'Teste falhou.', 'error');
            toast(`API OK · ${res.reply || res.model || ''}`.trim());
        });

        $('[data-consultor-new]')?.addEventListener('click', () => {
            history = [];
            threadId = 0;
            charts.forEach((c) => c.destroy());
            charts.length = 0;
            messagesEl.innerHTML = `<div class="consultor-empty" data-consultor-empty>
                <i class="bi bi-lightbulb"></i>
                <p>Nova conversa. Pergunte sobre vendas, margem, clientes, despesas…</p>
            </div>`;
            if (statusEl) statusEl.textContent = 'Nova conversa iniciada.';
        });

        form?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const message = (input?.value || '').trim();
            if (!message) return;
            if (app.dataset.ready !== '1') return toast('Configure a chave API (admin).', 'error');

            appendBubble('user', message);
            history.push({ role: 'user', content: message });
            input.value = '';
            const typing = document.createElement('div');
            typing.className = 'consultor-typing';
            typing.innerHTML = '<i class="bi bi-arrow-repeat spin"></i> Consultando dados e analisando…';
            messagesEl.appendChild(typing);
            messagesEl.scrollTop = messagesEl.scrollHeight;

            const sendBtn = $('[data-consultor-send]', app);
            setLoading(sendBtn, true, '…');
            const res = await api('consultor_chat', {
                message,
                history: history.slice(0, -1),
                thread_id: threadId || undefined,
            });
            typing.remove();
            setLoading(sendBtn, false);

            if (!res.ok) {
                appendBubble('assistant', res.error || 'Falha na consulta.', [], true);
                history.pop();
                return;
            }
            threadId = res.thread_id || threadId;
            const reply = res.reply || '(sem resposta)';
            history.push({ role: 'assistant', content: reply });
            appendBubble('assistant', reply, res.artifacts || []);
            if (statusEl && res.usage) {
                statusEl.textContent = `Tokens · in ${res.usage.input_tokens || 0} · out ${res.usage.output_tokens || 0}`
                    + (res.tool_trace?.length ? ` · ${res.tool_trace.length} consulta(s) aos relatórios` : '');
            }
        });

        input?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                form.requestSubmit();
            }
        });
    }

    function initReportConsultor() {
        const modal = $('#report-consultor-modal');
        if (!modal) return;

        const ctxEl = $('#report-consultor-context');
        const reportEl = $('#report-data');
        let ctx = {};
        try { ctx = JSON.parse(ctxEl?.textContent || '{}'); } catch { ctx = {}; }
        try {
            const rd = JSON.parse(reportEl?.textContent || 'null');
            if (rd) {
                ctx = {
                    ...ctx,
                    id: rd.id ?? ctx.id,
                    tab: rd.tab ?? ctx.tab,
                    title: rd.title ?? ctx.title,
                    category: rd.category ?? ctx.category,
                    filters: rd.filters ?? ctx.filters,
                    query: rd.query ?? ctx.query,
                };
            }
        } catch { /* ignore */ }

        const ready = !!ctx.ready;
        const messagesEl = $('[data-report-consultor-messages]', modal);
        const emptyEl = $('[data-report-consultor-empty]', modal);
        const form = $('[data-report-consultor-form]', modal);
        const input = $('[data-report-consultor-input]', modal);
        const statusEl = $('[data-report-consultor-status]', modal);
        const subEl = $('[data-report-consultor-sub]', modal);
        let history = [];
        let threadId = 0;
        const charts = [];

        if (subEl) {
            subEl.textContent = ctx.title
                ? `${ctx.title}${ctx.filters?.length ? ' · ' + ctx.filters[0] : ''}`
                : 'Perguntas sobre este relatório';
        }

        const fmtCell = (v) => {
            if (v === null || v === undefined) return '';
            if (typeof v === 'number') {
                return Number.isInteger(v)
                    ? v.toLocaleString('pt-BR')
                    : Number(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            return String(v);
        };

        const mountArtifacts = (host, artifacts) => {
            if (!artifacts?.length) return;
            const wrap = document.createElement('div');
            wrap.className = 'consultor-artifacts';
            artifacts.forEach((art, idx) => {
                if (art.type === 'chart' && art.data) {
                    const box = document.createElement('div');
                    box.className = 'consultor-artifact';
                    const id = `rpt-consultor-chart-${Date.now()}-${idx}`;
                    box.innerHTML = `<header><span>${escapeHtml(art.data.title || 'Gráfico')}</span></header>
                        <div class="chart-wrap"><canvas id="${id}"></canvas></div>`;
                    wrap.appendChild(box);
                    const canvas = $('canvas', box);
                    if (canvas && typeof Chart !== 'undefined') {
                        const cfg = art.data;
                        charts.push(new Chart(canvas, {
                            type: cfg.type || 'bar',
                            data: {
                                labels: cfg.labels || [],
                                datasets: (cfg.datasets || []).map((d, i) => ({
                                    label: d.label || `Série ${i + 1}`,
                                    data: d.data || [],
                                    backgroundColor: d.backgroundColor || ['#0f172a', '#dc2626', '#059669', '#d97706', '#2563eb'][i % 5],
                                    borderColor: '#0f172a',
                                    borderWidth: 1,
                                    tension: 0.25,
                                })),
                            },
                            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
                        }));
                    }
                    return;
                }
                if (art.type === 'table' && art.data) {
                    const cols = art.data.columns || [];
                    const rows = art.data.rows || [];
                    const box = document.createElement('div');
                    box.className = 'consultor-artifact';
                    box.dataset.tableArt = '1';
                    box._tableData = { columns: cols, rows };
                    box.innerHTML = `<header>
                        <span>${escapeHtml(art.data.title || 'Planilha')}</span>
                        <button type="button" class="btn btn-ghost btn-sm" data-export-art-xlsx><i class="bi bi-file-earmark-excel"></i> Excel</button>
                    </header>
                    <div class="table-wrap" style="max-height:220px;overflow:auto">
                        <table>
                            <thead><tr>${cols.map((c) => `<th>${escapeHtml(c)}</th>`).join('')}</tr></thead>
                            <tbody>${rows.slice(0, 60).map((r) => `<tr>${(Array.isArray(r) ? r : cols.map((c) => r?.[c])).map((v) => {
                                const num = v !== null && v !== '' && !isNaN(v) && isFinite(v);
                                return `<td${num ? ' class="num"' : ''}>${escapeHtml(fmtCell(v))}</td>`;
                            }).join('')}</tr>`).join('')}</tbody>
                        </table>
                    </div>`;
                    wrap.appendChild(box);
                }
            });
            host.appendChild(wrap);
        };

        const appendBubble = (role, content, artifacts = [], isError = false) => {
            emptyEl?.remove();
            const el = document.createElement('div');
            el.className = `consultor-bubble is-${role}${isError ? ' is-error' : ''}`;
            el.innerHTML = `<span class="meta">${role === 'user' ? 'Você' : (isError ? 'Erro' : 'Consultor')}</span>${escapeHtml(content)}`;
            if (role === 'assistant') mountArtifacts(el, artifacts);
            messagesEl.appendChild(el);
            messagesEl.scrollTop = messagesEl.scrollHeight;
        };

        messagesEl?.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-export-art-xlsx]');
            if (!btn) return;
            const wrap = btn.closest('[data-table-art]');
            if (typeof XLSX === 'undefined') return toast('Biblioteca Excel não carregou.', 'error');
            try {
                const data = wrap?._tableData || { columns: [], rows: [] };
                const ws = XLSX.utils.aoa_to_sheet([data.columns || [], ...(data.rows || [])]);
                const wb = XLSX.utils.book_new();
                XLSX.utils.book_append_sheet(wb, ws, 'Consultor');
                XLSX.writeFile(wb, 'consultor-relatorio.xlsx', { compression: true });
                toast('Excel gerado.');
            } catch {
                toast('Não foi possível exportar.', 'error');
            }
        });

        const openChat = () => {
            if (!ready) {
                toast('Configure a chave Anthropic em Consultor IA.', 'error');
                return;
            }
            openModal(modal);
            setTimeout(() => input?.focus(), 120);
        };

        $$('[data-open-report-consultor]').forEach((btn) => {
            btn.addEventListener('click', openChat);
        });

        form?.addEventListener('submit', async (e) => {
            e.preventDefault();
            const message = (input?.value || '').trim();
            if (!message) return;
            if (!ready) return toast('Consultor não configurado.', 'error');

            appendBubble('user', message);
            history.push({ role: 'user', content: message });
            input.value = '';
            const typing = document.createElement('div');
            typing.className = 'consultor-typing';
            typing.innerHTML = '<i class="bi bi-arrow-repeat spin"></i> Analisando este relatório…';
            messagesEl.appendChild(typing);
            messagesEl.scrollTop = messagesEl.scrollHeight;

            const sendBtn = $('[data-report-consultor-send]', modal);
            setLoading(sendBtn, true, '…');
            const res = await api('consultor_chat', {
                message,
                history: history.slice(0, -1),
                thread_id: threadId || undefined,
                report_context: {
                    id: ctx.id,
                    title: ctx.title,
                    tab: ctx.tab,
                    category: ctx.category,
                    filters: ctx.filters,
                    query: ctx.query,
                },
            });
            typing.remove();
            setLoading(sendBtn, false);

            if (!res.ok) {
                appendBubble('assistant', res.error || 'Falha na consulta.', [], true);
                history.pop();
                return;
            }
            threadId = res.thread_id || threadId;
            const reply = res.reply || '(sem resposta)';
            history.push({ role: 'assistant', content: reply });
            appendBubble('assistant', reply, res.artifacts || []);
            if (statusEl) {
                statusEl.textContent = (res.tool_trace?.length ? `${res.tool_trace.length} consulta(s) · ` : '')
                    + `tokens ${res.usage?.input_tokens || 0}/${res.usage?.output_tokens || 0}`;
            }
        });

        input?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                form.requestSubmit();
            }
        });
    }

    window.Insight = {
        initConnections,
        initDashboard,
        initReportEditor,
        initReportView: () => { initReportView(); initReportConsultor(); },
        initReportConsultor,
        initUsers,
        initCompanies,
        initConsultor,
        toast,
    };
})();
