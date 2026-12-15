(() => {
    document.querySelectorAll('.assignment-picker').forEach(picker => {
        const query = picker.querySelector('.assignment-query');
        const clear = picker.querySelector('.assignment-clear');
        const selectedBox = picker.querySelector('.assignment-selected');
        const results = picker.querySelector('.assignment-results');
        const state = picker.querySelector('.assignment-state');
        const more = picker.querySelector('.assignment-more');
        const selected = new Map([...selectedBox.querySelectorAll('[data-id]')].map(chip => [String(chip.dataset.id), {
            id:chip.dataset.id, label:chip.dataset.label, full_name:chip.dataset.fullName,
            grades_id:chip.dataset.gradesId, identification:chip.dataset.identification,
            cellphone:chip.dataset.cellphone, detail: `Cédula: ${chip.dataset.identification || ''}${chip.dataset.cellphone ? ' · Celular: '+chip.dataset.cellphone : ''}`
        }]));
        let items = new Map(), page = 0, hasMore = false, loading = false;
        let timer, controller, sequence = 0;
        const status = () => {
            state.textContent = `${selected.size} ${selected.size === 1 ? 'seleccionado' : 'seleccionados'} · ${loading ? 'Buscando…' : `${items.size} ${items.size === 1 ? 'resultado' : 'resultados'}${hasMore ? ' (hay más)' : ''}`}`;
        };
        const renderSelected = () => {
            selectedBox.replaceChildren();
            selected.forEach(item => {
                const chip = document.createElement('span'); chip.className = 'assignment-chip';
                const input = document.createElement('input'); input.type = 'hidden'; input.name = picker.dataset.field; input.value = item.id;
                const label = document.createElement('span'); label.textContent = item.label;
                if (picker.dataset.kind === 'members' && picker.dataset.canEdit === '1') {
                    const edit = document.createElement('button'); edit.type = 'button'; edit.className = 'assignment-edit';
                    edit.textContent = 'Editar'; edit.setAttribute('aria-label', 'Editar contacto ' + item.label);
                    edit.addEventListener('click', () => openEdit(item));
                    chip.append(input, label, edit);
                } else chip.append(input, label);
                const remove = document.createElement('button'); remove.type = 'button'; remove.textContent = '×'; remove.setAttribute('aria-label', 'Retirar ' + item.label);
                remove.addEventListener('click', () => {
                    selected.delete(String(item.id));
                    results.querySelectorAll('input[type="checkbox"]').forEach(box => { if (box.value === String(item.id)) box.checked = false; });
                    renderSelected(); query.focus();
                });
                chip.append(remove); selectedBox.append(chip);
            });
            status();
        };
        const renderResults = () => {
            results.replaceChildren();
            items.forEach(item => {
                const label = document.createElement('label');
                const checkbox = document.createElement('input'); checkbox.type = 'checkbox'; checkbox.value = item.id; checkbox.checked = selected.has(String(item.id));
                const text = document.createElement('span');
                const name = document.createElement('strong'); name.textContent = item.label; text.append(name);
                if (item.detail) { const detail = document.createElement('small'); detail.textContent = item.detail; text.append(detail); }
                checkbox.addEventListener('change', () => {
                    if (checkbox.checked) selected.set(String(item.id), item); else selected.delete(String(item.id));
                    renderSelected();
                });
                label.append(checkbox, text); results.append(label);
            });
            if (!items.size) {
                const empty = document.createElement('p'); empty.className = 'assignment-empty';
                empty.textContent = 'No se encontraron coincidencias. Prueba con otro dato.';
                results.append(empty);
            }
        };
        const load = async (nextPage = 1) => {
            controller?.abort(); controller = new AbortController();
            const requestController = controller;
            const current = ++sequence;
            const timeout = setTimeout(() => requestController.abort(), 15000);
            loading = true; results.setAttribute('aria-busy', 'true'); more.disabled = true;
            if (nextPage === 1) { items.clear(); results.replaceChildren(); page = 0; hasMore = false; more.hidden = true; }
            status();
            const url = new URL(picker.dataset.url, location.origin);
            url.searchParams.set('kind', picker.dataset.kind); url.searchParams.set('q', query.value.trim()); url.searchParams.set('page', nextPage);
            try {
                const response = await fetch(url, {headers:{Accept:'application/json'}, signal:requestController.signal});
                const data = await response.json();
                if (!response.ok) throw new Error(response.status === 403 ? 'No tienes permiso para consultar las asignaciones de esta fase.' : 'No se pudo realizar la búsqueda. Reintenta o recarga la página.');
                if (current !== sequence) return;
                data.items.forEach(item => items.set(String(item.id), item));
                page = nextPage; hasMore = data.more;
                renderResults(); more.textContent = 'Mostrar más'; more.hidden = !hasMore;
            } catch (error) {
                if (current !== sequence) return;
                more.textContent = 'Reintentar búsqueda'; more.hidden = false;
                window.ArtemisAlerts.error(error.name === 'AbortError' ? 'La búsqueda tardó demasiado. Vuelve a intentarlo.' : error.message);
            } finally {
                clearTimeout(timeout);
                if (current === sequence) { loading = false; results.setAttribute('aria-busy','false'); more.disabled = false; status(); }
            }
        };
        const search = () => {
            clearTimeout(timer); ++sequence; controller?.abort();
            clear.hidden = !query.value;
            more.hidden = true;
            loading = true; status();
            timer = setTimeout(() => load(), 250);
        };
        query.addEventListener('input', search);
        query.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); clearTimeout(timer); load(); } });
        clear.addEventListener('click', () => { query.value = ''; search(); query.focus(); });
        more.addEventListener('click', () => load(page + 1));
        const add = picker.querySelector('.assignment-add');
        if (picker.dataset.kind === 'members' && picker.dataset.canEdit === '1') {
            const dialog = document.getElementById('edit-' + picker.querySelector('.assignment-query').id.replace('search-', ''));
            if (dialog) {
                const form = dialog.querySelector('form'), submit = form.querySelector('[type="submit"]');
                const cancel = form.querySelector('.assignment-edit-cancel'), feedback = form.querySelector('.assignment-edit-error');
                let editing = null;
                const fields = ['full_name', 'grades_id', 'identification', 'cellphone'];
                function openEdit(item) {
                    editing = item; feedback.textContent = '';
                    fields.forEach(field => { form.elements[field].value = item[field] ?? ''; });
                    form.action = picker.dataset.editUrl.replace('__MEMBER__', encodeURIComponent(item.id));
                    dialog.showModal(); form.elements.full_name.focus();
                }
                picker.openEdit = openEdit;
                cancel.addEventListener('click', () => dialog.close());
                dialog.addEventListener('close', () => picker.querySelector('.assignment-selected')?.focus?.());
                form.addEventListener('submit', async event => {
                    event.preventDefault(); if (submit.disabled || !editing) return;
                    submit.disabled = cancel.disabled = true; feedback.textContent = '';
                    const timeout = new AbortController(), timer = setTimeout(() => timeout.abort(), 20000);
                    try {
                        const body = new FormData(form); body.append('_method', 'PATCH');
                        const response = await fetch(form.action, {method:'POST', headers:{Accept:'application/json'}, body, signal:timeout.signal});
                        const data = await response.json().catch(() => ({}));
                        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || 'No se pudo actualizar el contacto.');
                        selected.set(String(data.id), data);
                        if (items.has(String(data.id))) items.set(String(data.id), data);
                        renderSelected(); renderResults(); dialog.close();
                    } catch (error) {
                        feedback.textContent = error.name === 'AbortError' ? 'La conexión tardó demasiado. Vuelve a intentarlo.' : error.message;
                    } finally { clearTimeout(timer); submit.disabled = cancel.disabled = false; }
                });
            }
        }
        if (add) {
            const dialog = document.getElementById(add.getAttribute('aria-controls'));
            const form = dialog.querySelector('form');
            const submit = form.querySelector('[type="submit"]');
            const cancel = form.querySelector('.assignment-cancel');
            const feedback = form.querySelector('.assignment-create-error');
            add.hidden = false;
            add.addEventListener('click', () => {
                feedback.textContent = '';
                dialog.showModal();
            });
            cancel.addEventListener('click', () => dialog.close());
            dialog.addEventListener('cancel', event => {
                if (submit.disabled) event.preventDefault();
            });
            dialog.addEventListener('close', () => add.focus());
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (submit.disabled) return;
                submit.disabled = cancel.disabled = true;
                feedback.textContent = '';
                const timeout = new AbortController();
                const timer = setTimeout(() => timeout.abort(), 20000);
                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        headers: {Accept: 'application/json'},
                        body: new FormData(form),
                        signal: timeout.signal
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) throw new Error(Object.values(data.errors || {}).flat().join(' ') || 'No se pudo guardar el registro.');
                    selected.set(String(data.id), data);
                    renderSelected();
                    load();
                    form.reset();
                    dialog.close();
                } catch (error) {
                    feedback.textContent = error.name === 'AbortError'
                        ? 'La conexión tardó demasiado. Busca el registro antes de reintentar.'
                        : error.message;
                } finally {
                    clearTimeout(timer);
                    submit.disabled = cancel.disabled = false;
                }
            });
        }
        renderSelected(); load();
    });
})();
