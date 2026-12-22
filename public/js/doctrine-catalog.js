(() => {
    const tree = document.getElementById('catalog-tree');
    const dialog = document.getElementById('catalog-editor');
    const form = document.getElementById('catalog-form');
    const error = document.getElementById('catalog-error');
    const submit = form.querySelector('[type=submit]');
    const labels = {type: 'tipo', category: 'categoría', subcategory: 'subcategoría', map: 'mapa'};
    const field = name => form.elements.namedItem(name);
    const storageKey = 'catalog-open-' + tree.dataset.map;
    let change;
    let busy = false;

    document.querySelectorAll('[data-publication-delete]').forEach(deleteForm => {
        deleteForm.addEventListener('submit', async event => {
            event.preventDefault();
            const button = deleteForm.querySelector('[type=submit]');
            if (button.disabled) return;
            button.disabled = true;
            try {
                if (await window.ArtemisAlerts.confirm('Se eliminará «' + deleteForm.dataset.publicationDelete + '» del catálogo de manual publicado.', 'Eliminar opción', 'Eliminar')) {
                    HTMLFormElement.prototype.submit.call(deleteForm);
                    return;
                }
            } finally {
                button.disabled = false;
            }
        });
    });

    function visible(name, show) {
        field(name).disabled = !show;
        field(name).parentElement.hidden = !show;
    }

    function openEditor(button) {
        const node = button.closest('[data-kind]')?.dataset || {};
        const action = button.dataset.command;
        const kind = button.dataset.new || node.kind;
        const creating = action === 'create';
        const preparing = action === 'prepare';
        change = {kind, action, map_id: tree.dataset.map, revision: tree.dataset.revision};
        if (!creating && kind !== 'map') change.id = node.id;
        if (action === 'delete') {
            save(change);
            return;
        }

        form.reset();
        error.textContent = '';
        document.getElementById('catalog-title').textContent = preparing ? 'Preparar respaldo'
            : (creating ? 'Agregar ' : kind === 'map' ? 'Renombrar ' : 'Editar o mover ') + labels[kind];
        document.getElementById('catalog-context').textContent = preparing
            ? 'Se crearán los elementos protegidos «Por clasificar» que faltan en este mapa. El código del tipo debe ser único.'
            : creating && kind === 'subcategory' ? node.name : tree.querySelector('.catalog-root').dataset.name;
        visible('name', !preparing);
        visible('code', kind === 'type' || (preparing && node.needsCode === '1'));
        const fixedCode = kind === 'type' && !creating;
        document.getElementById('fixed-code').hidden = !fixedCode;
        if (fixedCode) {
            field('code').value = node.code;
            field('code').disabled = true;
        }
        visible('map', kind === 'category' || kind === 'type');
        visible('category', kind === 'subcategory');
        field('name').maxLength = kind === 'map' ? 150 : kind === 'type' ? 50 : 100;
        field('name').value = creating || preparing ? '' : node.name;
        field('map').value = node.parent && kind !== 'subcategory' ? node.parent : tree.dataset.map;
        field('map').disabled = creating || field('map').parentElement.hidden;
        if (kind === 'subcategory') {
            field('category').value = creating ? node.id : node.parent;
            field('category').disabled = creating;
        }
        dialog.showModal();
        (preparing ? (field('code').disabled ? submit : field('code')) : field('name')).focus();
    }

    async function send(data, ordering = false) {
        const response = await fetch(ordering ? tree.dataset.orderUrl : tree.dataset.url, {
            method: ordering ? 'PATCH' : 'POST',
            headers: {
                'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(data),
        });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') ||
            result.message || 'No se pudo guardar. Recarga el catálogo y vuelve a intentarlo.');
        return result;
    }

    function reloadCatalog(data) {
        const opened = [...tree.querySelectorAll('details[open]')].map(group => group.dataset.id);
        if (data.kind === 'subcategory') opened.push(String(data.parent_id));
        try {
            sessionStorage.setItem(storageKey, JSON.stringify(opened));
        } catch { /* Storage is optional. */ }
        location.reload();
    }

    async function reorder(button) {
        const node = button.closest('[data-kind]').dataset;
        const siblings = [...tree.querySelectorAll('[data-kind][data-id]')]
            .map(element => element.dataset)
            .filter(item => item.kind === node.kind && item.parent === node.parent);
        const previous = siblings.map(item => item.id);
        const ordered = [...previous];
        const index = ordered.indexOf(node.id);
        const destination = index + Number(button.dataset.order);
        if (index < 0 || destination < 0 || destination >= ordered.length) return;
        [ordered[index], ordered[destination]] = [ordered[destination], ordered[index]];
        const data = {kind: node.kind, map_id: tree.dataset.map, parent_id: node.parent,
            revision: tree.dataset.revision, previous_ids: previous, ordered_ids: ordered};
        busy = true;
        try {
            await send(data, true);
            reloadCatalog(data);
        } catch (exception) {
            window.ArtemisAlerts.error(exception.message);
        } finally {
            busy = false;
        }
    }

    async function save(data) {
        if (busy) return;
        busy = submit.disabled = true;
        error.textContent = '';
        try {
            let result = await send(data);
            if (result.impact) {
                const impact = result.impact;
                const removing = data.action === 'delete';
                const messages = [
                    removing ? 'Se eliminará «' + impact.node + '».' : 'Se moverá «' + impact.node + '» a «' + impact.destination + '».',
                    'Manuales afectados: ' + impact.count + '. Inactivos o en papelera: ' + impact.inactive + '.',
                ];
                if (impact.children.length) messages.push((removing ? 'También se eliminarán: ' : 'También se moverán: ') + impact.children.join(', ') + '.');
                if (impact.transfer) messages.push('Todos los afectados pasarán al tipo y la subcategoría «Por clasificar» de ' + impact.origin + '. Se conservarán sus avances.');
                else if (!removing && impact.count) messages.push('Se mantienen las asignaciones dentro del mapa.');
                if (!await window.ArtemisAlerts.confirm(messages.join('\n\n'), 'Revisa el impacto', removing ? 'Confirmar eliminación' : 'Confirmar traslado')) return;
                result = await send({...data, confirmation: result.confirmation});
            }
            if (!result.saved) throw new Error('No se confirmó el cambio. Recarga antes de reintentar.');
            dialog.close();
            reloadCatalog(data);
        } catch (exception) {
            if (dialog.open) error.textContent = exception.message;
            else window.ArtemisAlerts.error(exception.message);
        } finally {
            busy = submit.disabled = false;
        }
    }

    tree.addEventListener('click', event => {
        const orderButton = event.target.closest('[data-order]');
        if (orderButton) {
            event.preventDefault();
            if (!busy && !orderButton.disabled) reorder(orderButton);
            return;
        }
        const button = event.target.closest('[data-command]');
        if (button && !busy) openEditor(button);
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        const data = {...change};
        if (!field('name').disabled) data.name = field('name').value.trim();
        if (!field('code').disabled) data.code = field('code').value.trim();
        if (data.kind !== 'map') data.parent_id = field(data.kind === 'subcategory' ? 'category' : 'map').value;
        save(data);
    });
    form.querySelector('[data-close]').addEventListener('click', () => { if (!busy) dialog.close(); });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    try {
        const opened = JSON.parse(sessionStorage.getItem(storageKey));
        if (Array.isArray(opened)) {
            tree.querySelectorAll('details').forEach(group => group.open = opened.includes(group.dataset.id));
            sessionStorage.removeItem(storageKey);
        }
    } catch { /* Default expansion remains available. */ }
})();
