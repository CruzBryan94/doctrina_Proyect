(() => {
    document.querySelectorAll('.responsible-query').forEach(input => {
        if (input.disabled) return;
        const cell = input.closest('.edition-cell');
        const field = cell.querySelector('[data-field="responsible_user_id"]');
        const status = cell.querySelector('.responsible-state');
        const unassigned = 'Sin asignar';
        let selectedLabel = input.value;
        let choices = new Map([[unassigned, '']]);
        let timer, controller, sequence = 0;

        const search = async (query, current) => {
            controller = new AbortController();
            const request = controller;
            const timeout = setTimeout(() => request.abort(), 15000);
            try {
                const url = new URL(input.dataset.url);
                url.searchParams.set('q', query.slice(0, 100));
                const response = await fetch(url, {headers: {Accept: 'application/json'}, signal: request.signal});
                if (!response.ok) throw new Error();
                const {items} = await response.json();
                if (current !== sequence) return;
                choices = new Map([[unassigned, ''], ...items.map(user => [user.label, String(user.id)])]);
                input.list.replaceChildren(...[...choices.keys()].map(label => new Option(label, label)));
                status.textContent = items.length ? 'Elige un responsable de la lista.' : 'Sin coincidencias. Prueba con otro apellido.';
            } catch {
                if (current === sequence) status.textContent = 'No se pudo buscar. Escribe para reintentar.';
            } finally {
                clearTimeout(timeout);
            }
        };

        const cancelSearch = () => {
            clearTimeout(timer);
            controller?.abort();
            return ++sequence;
        };
        input.addEventListener('focus', () => {
            input.select();
            search('', cancelSearch());
        });
        input.addEventListener('input', () => {
            const current = cancelSearch();
            if (choices.has(input.value)) {
                const id = choices.get(input.value);
                selectedLabel = id ? input.value : '';
                input.value = selectedLabel;
                status.textContent = id ? 'Responsable seleccionado.' : 'Sin asignar.';
                if (field.value !== id) {
                    field.value = id;
                    field.dispatchEvent(new Event('input', {bubbles: true}));
                    field.dispatchEvent(new Event('change', {bubbles: true}));
                }
                return;
            }
            status.textContent = 'Buscando usuarios…';
            timer = setTimeout(() => search(input.value.trim(), current), 250);
        });
        input.addEventListener('blur', () => {
            cancelSearch();
            if (input.value !== selectedLabel) {
                input.value = selectedLabel;
                status.textContent = 'La asignación se conserva. Elige una sugerencia para cambiarla.';
            }
        });
    });
})();
