(() => {
    const table = document.getElementById('workflow-matrix');
    if (!table) return;
    const queues = new WeakMap();
    const dateTimers = new WeakMap();
    const pendingActivities = new WeakMap();
    const cancelDateSave = cell => {
        clearTimeout(dateTimers.get(cell));
        dateTimers.delete(cell);
    };
    const editionValues = cell => Object.fromEntries([...cell.querySelectorAll('.edition-field')].map(input => [input.dataset.field, input.value || null]));
    const cellDirty = cell => (cell.querySelector('.planned-date') && cell.querySelector('.planned-date').value !== (cell.dataset.due || '')) || cell.querySelector('.completion-toggle').checked !== (cell.dataset.saved === '1') || (cell.querySelector('.completion-toggle').checked && cell.querySelector('.completion-date') && cell.querySelector('.completion-date').value !== cell.dataset.date) || (cell.classList.contains('edition-cell') && JSON.stringify(editionValues(cell)) !== cell.dataset.fields);
    const ecuadorDate = (offset = 0) => {
        const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {timeZone:'America/Guayaquil', year:'numeric', month:'2-digit', day:'2-digit'}).formatToParts(new Date()).map(p => [p.type, p.value]));
        const day = new Date(parts.year + '-' + parts.month + '-' + parts.day + 'T12:00:00Z');
        day.setUTCDate(day.getUTCDate() + offset);
        return day.toISOString().slice(0, 10);
    };
    const refreshSchedules = () => {
        const today = ecuadorDate(), tomorrow = ecuadorDate(1);
        table.querySelectorAll('tr[data-manual]').forEach(row => {
            let alert = false;
            row.querySelectorAll('.matrix-cell:has(.planned-date)').forEach(cell => {
                const due = cell.dataset.due, completed = cell.dataset.saved === '1';
                const level = completed || !due ? '' : due < today ? 'late' : due <= tomorrow ? 'soon' : '';
                const label = completed ? 'Cumplida' : !due ? 'Sin programar' : due < today ? 'Vencida' : due === today ? 'Vence hoy' : due === tomorrow ? 'Vence mañana' : 'Programada';
                const status = cell.querySelector('.schedule-state');
                status.textContent = label;
                status.classList.toggle('soon', level === 'soon');
                status.classList.toggle('late', level === 'late');
                alert ||= !!level;
                cell.querySelector('.clear-plan').disabled = cell.querySelector('.planned-date').disabled || !due;
            });
            if (table.dataset.phase === 'research') row.querySelector('.sticky-name').classList.toggle('schedule-alert', alert);
        });
    };
    if (table.dataset.phase === 'research') {
        refreshSchedules();
        document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshSchedules(); });
        window.addEventListener('focus', refreshSchedules);
        setInterval(refreshSchedules, 60000);
    }
    const startDirty = row => {
        const start = row.querySelector('.phase-start');
        return start && (start.value !== start.defaultValue || !start.validity.valid);
    };
    const rowDirty = row => startDirty(row) || !!row.querySelector('.matrix-cell .date-text:invalid') ||
        [...row.querySelectorAll('.matrix-cell')].some(cellDirty);
    const refreshAdvance = row => {
        const button = row.querySelector('.advance');
        if (!button) return;
        button.disabled = !!row.dataset.conflict || !!row.dataset.moved || Number(row.dataset.queued) > 0 ||
            rowDirty(row) || Number(row.querySelector('.progress-track').getAttribute('aria-valuenow')) < 100 ||
            new URL(location.href).searchParams.get('published') === '1';
    };
    table.querySelectorAll('.edition-cell').forEach(cell => cell.dataset.fields = JSON.stringify(editionValues(cell)));
    table.querySelectorAll('.completion-date').forEach(input => {
        input.min = input.closest('tr').querySelector('.phase-start').value;
    });
    const updateSummary = (row, data) => {
        const inView = data.phase === table.dataset.phase && data.published === (new URL(location.href).searchParams.get('published') === '1');
        const before = {total:1, development:Number(row.dataset.summarySubstate === 'development'), validation:Number(row.dataset.summarySubstate === 'validation'), ready:Number(row.dataset.summaryReady || 0)};
        const after = {total:Number(inView), development:Number(inView && data.substate?.code === 'development'), validation:Number(inView && data.substate?.code === 'validation'), ready:Number(inView && !data.published && data.progress >= 100)};
        document.querySelectorAll('[data-matrix-count]').forEach(counter => {
            const key = counter.dataset.matrixCount;
            counter.textContent = Number(counter.textContent) + after[key] - before[key];
        });
        row.dataset.summarySubstate = inView ? data.substate?.code || '' : '';
        row.dataset.summaryReady = after.ready;
    };
    const notice = (message, error = false) => {
        return window.ArtemisAlerts[error ? 'error' : 'info'](message);
    };
    const confirmAdvance = async row => {
        if (row.dataset.confirming || row.dataset.moved || row.dataset.conflict || row.dataset.busy || rowDirty(row) || row.querySelector('.advance').disabled) return;
        row.dataset.confirming = '1';
        const title = row.querySelector('.manual-title').textContent.trim();
        const published = table.dataset.phase === 'cgft';
        try {
            if (await window.ArtemisAlerts.confirm(published
                ? `Se publicará el manual «${title}». ¿Deseas continuar?`
                : `El manual «${title}» pasará de ${table.dataset.phaseName} a ${table.dataset.nextPhase}. ¿Deseas continuar?`,
                published ? 'Confirmar publicación' : 'Confirmar cambio de fase', published ? 'Publicar manual' : 'Cambiar fase')) {
                save(row, {action:'advance', confirmed:true});
            }
        } finally { row.dataset.confirming = ''; }
    };
    const showCell = (cell, completed, date, label) => {
        cell.querySelector('.completion-toggle').checked = completed;
        const planned = cell.querySelector('.planned-date');
        if (planned) {
            planned.disabled = completed || planned.dataset.editable !== '1';
            window.ArtemisDates.sync(planned);
        }
        const input = cell.querySelector('.completion-date');
        if (input) {
            input.value = date || ''; input.disabled = !completed;
            window.ArtemisDates.sync(input);
        }
        cell.classList.toggle('done', completed);
        cell.querySelector('.cell-state').textContent = label;
        if (planned) refreshSchedules();
    };
    const save = (row, payload, cell = null) => {
        row.dataset.queued = Number(row.dataset.queued || 0) + 1;
        row.querySelector('.advance').disabled = true;
        const revision = cell?.dataset.revision || '0';
        const pending = cell ? {revision, payload: JSON.stringify(payload)} : null;
        if (cell) pendingActivities.set(cell, pending);
        const task = async () => {
            if (!row.isConnected || row.dataset.conflict || row.dataset.moved) {
                row.dataset.queued--;
                if (cell && pendingActivities.get(cell) === pending) pendingActivities.delete(cell);
                return;
            }
            row.dataset.busy = '1';
            row.querySelector('.advance').disabled = true;
            if (cell) { cell.classList.add('saving'); cell.classList.remove('error'); cell.querySelector('.cell-state').textContent = 'Guardando…'; }
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 20000);
            try {
                const response = await fetch(row.dataset.url, {
                    method: 'PATCH', signal: controller.signal,
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ ...payload, version: Number(row.dataset.version) })
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    if (response.status === 409) row.dataset.conflict = '1';
                    throw new Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'No se pudo guardar. Comprueba la conexión.');
                }
                row.dataset.version = data.version;
                if (payload.action === 'start') {
                    row.querySelector('.phase-start').defaultValue = payload.started_on;
                    row.querySelectorAll('.completion-date').forEach(input => input.min = payload.started_on);
                    row.querySelectorAll('.matrix-cell[data-needs-start]').forEach(cell => {
                        delete cell.dataset.needsStart;
                        cell.querySelector('.cell-state').textContent = 'Pendiente';
                    });
                }
                const deleteVersion = row.querySelector('form[data-confirm-action] input[name="version"]');
                if (deleteVersion) deleteVersion.value = data.version;
                updateSummary(row, data);
                if (cell) {
                    if (payload.action === 'plan') {
                        cell.dataset.due = data.activity_state?.due_on || '';
                        if ((cell.dataset.revision || '0') === revision) {
                            const planned = cell.querySelector('.planned-date');
                            planned.value = cell.dataset.due;
                            window.ArtemisDates.sync(planned);
                        }
                    } else {
                        cell.dataset.saved = payload.is_completed ? '1' : '0';
                        cell.dataset.date = payload.is_completed ? (data.activity_state?.completation_date || '') : '';
                    }
                    if (cell.classList.contains('edition-cell')) {
                        const saved = data.activity_state;
                        if ((cell.dataset.revision || '0') === revision) cell.querySelectorAll('.edition-field').forEach(input => {
                            input.value = saved?.[input.dataset.field] ?? '';
                            window.ArtemisDates.sync(input);
                        });
                        cell.dataset.fields = JSON.stringify(Object.fromEntries([...cell.querySelectorAll('.edition-field')].map(input => [input.dataset.field, saved?.[input.dataset.field] == null ? null : String(saved[input.dataset.field])])));
                        cell.querySelector('.deadline-state').textContent = saved?.deadline_status || '';
                    }
                    if (payload.action !== 'plan' && (cell.dataset.revision || '0') === revision) showCell(cell, !!payload.is_completed, cell.dataset.date, 'Guardado');
                    else if ((cell.dataset.revision || '0') !== revision) cell.querySelector('.cell-state').textContent = 'Sin guardar';
                    if (cell.querySelector('.planned-date')) refreshSchedules();
                    cell.querySelector('.retry-save')?.remove();
                }
                const oldPhase = table.dataset.phase;
                if (data.phase !== oldPhase || data.published !== (new URL(location.href).searchParams.get('published') === '1')) {
                    const title = row.querySelector('.manual-title').textContent.trim();
                    notice(title + ': ' + (data.published ? 'publicado correctamente.' : 'ahora está en ' + data.phase_name + '.'));
                    row.dataset.moved = '1';
                    const originProgress = data.phase !== oldPhase ? (payload.action === 'retreat' ? 0 : 100) : data.progress;
                    row.querySelector('.progress-label').textContent = originProgress.toLocaleString('es-EC', {minimumFractionDigits:2,maximumFractionDigits:2}) + ' %';
                    row.querySelector('.progress-track span').style.width = originProgress + '%';
                    row.style.opacity = '.45';
                    row.querySelectorAll('input,button,select,textarea').forEach(control => control.disabled = true);
                    setTimeout(() => row.remove(), 3000);
                } else {
                    row.querySelector('.progress-label').textContent = Number(data.progress).toLocaleString('es-EC', {minimumFractionDigits:2,maximumFractionDigits:2}) + ' %';
                    row.querySelector('.progress-track span').style.width = data.progress + '%';
                    row.querySelector('.progress-track').setAttribute('aria-valuenow', data.progress);
                    row.querySelector('.row-activity').textContent = data.activity;
                    const substate = row.querySelector('.manual-substate');
                    substate.hidden = !data.substate;
                    substate.textContent = data.substate?.label || '';
                    substate.className = 'manual-substate' + (['development', 'validation'].includes(data.substate?.code) ? ' substate-' + data.substate.code : '');
                    substate.title = data.substate ? `${data.substate.label} de ${data.phase_name} · Desde ${data.substate.started_on}` : '';
                    row.querySelector('.phase-days').textContent = data.timing.phase_days === null ? 'Sin iniciar' : data.timing.phase_days + ' días';
                    row.querySelector('.total-days').textContent = data.timing.total_days === null ? 'Sin inicio conocido' : data.timing.total_days + ' días';
                    row.querySelector('.timing-cell').classList.toggle('overdue', !!data.timing.phase_overdue);
                    row.querySelector('.phase-alert').hidden = !data.timing.phase_overdue;
                    if (data.timing.phase_duration_months) row.querySelector('.phase-alert').textContent = `Más de ${data.timing.phase_duration_months} meses en la fase`;
                    row.querySelector('.research-alert').hidden = !data.timing.research_overdue;
                    if (!cell) notice('Cambios guardados.');
                }
            } catch (error) {
                const message = error.name === 'AbortError' ? 'La conexión tardó demasiado. Recarga para comprobar si se guardó antes de reintentar.' : error.message;
                if (cell && (cell.dataset.revision || '0') === revision) {
                    cell.classList.add('error');
                    if (payload.action === 'plan') {
                        const planned = cell.querySelector('.planned-date');
                        planned.value = cell.dataset.due || '';
                        window.ArtemisDates.sync(planned);
                    } else showCell(cell, cell.dataset.saved === '1', cell.dataset.date, 'No guardado');
                    cell.querySelector('.cell-state').textContent = 'No guardado';
                    if (!row.dataset.conflict && !cell.querySelector('.retry-save')) {
                        const retry = document.createElement('button'); retry.type = 'button'; retry.className = 'btn btn-sm btn-link retry-save'; retry.textContent = 'Reintentar';
                        retry.addEventListener('click', () => { retry.remove(); save(row, payload, cell); }); cell.append(retry);
                    }
                }
                if (row.dataset.conflict) {
                    row.querySelectorAll('input,button,select,textarea').forEach(control => control.disabled = true);
                    notice(message + ' Recarga la página.', true);
                } else notice(message, true);
            } finally {
                clearTimeout(timeout); row.dataset.busy = ''; row.dataset.queued--; cell?.classList.remove('saving');
                if (cell && pendingActivities.get(cell) === pending) pendingActivities.delete(cell);
                refreshAdvance(row);
            }
        };
        queues.set(row, (queues.get(row) || Promise.resolve()).then(task));
    };
    table.addEventListener('input', event => {
        if (event.target.matches('.phase-start')) {
            refreshAdvance(event.target.closest('tr'));
            return;
        }
        const cell = event.target.closest('.matrix-cell');
        if (!cell || !event.target.matches('.edition-field,.completion-date,.completion-toggle,.planned-date')) return;
        cancelDateSave(cell);
        cell.querySelector('.retry-save')?.remove();
        cell.dataset.revision = Number(cell.dataset.revision || 0) + 1;
        cell.querySelector('.cell-state').textContent = 'Sin guardar';
        refreshAdvance(cell.closest('tr'));
        // A calendar or the DD/MM/YYYY adapter can emit input without a final change.
        // Save a complete, valid date even when focus stays in the same cell.
        if (event.target.matches('.completion-date') && cell.querySelector('.completion-toggle').checked &&
            event.target.value && event.target.validity.valid) {
            dateTimers.set(cell, setTimeout(() => {
                dateTimers.delete(cell);
                saveActivity(cell, event.target, false);
            }, 400));
        }
    });
    const saveActivity = (cell, target, reportInvalid = true) => {
        cancelDateSave(cell);
        const row = cell.closest('tr');
        if (!row.isConnected || row.dataset.conflict || row.dataset.moved) return;
        const checkbox = cell.querySelector('.completion-toggle');
        const date = cell.querySelector('.completion-date');
        if (checkbox.disabled) return;
        if (cell.querySelector('.planned-date')) {
            const start = row.querySelector('.phase-start');
            if (checkbox.checked && (!start.value || startDirty(row))) {
                checkbox.checked = false;
                notice('Guarda primero el inicio de fase.', true);
                window.ArtemisDates.focus(start);
                refreshAdvance(row);
                return;
            }
            if (checkbox.checked && (!cell.dataset.due || cell.dataset.due < start.value)) {
                checkbox.checked = false;
                notice('Guarda una fecha prevista igual o posterior al inicio de fase antes de marcar el cumplimiento.', true);
                window.ArtemisDates.focus(cell.querySelector('.planned-date'));
                refreshAdvance(row);
                return;
            }
            const payload = {action:'activity', activity_id:Number(cell.dataset.activity), is_completed:checkbox.checked};
            const pending = pendingActivities.get(cell);
            if (cellDirty(cell) && (!pending || pending.payload !== JSON.stringify(payload))) save(row, payload, cell);
            else refreshAdvance(row);
            return;
        }
        if (target === checkbox) {
            if (checkbox.checked) {
                const start = row.querySelector('.phase-start');
                if (cell.dataset.saved !== '1' && (!start.value || startDirty(row))) {
                    checkbox.checked = false;
                    cell.dataset.needsStart = '1';
                    cell.querySelector('.cell-state').textContent = 'Guarda primero el inicio de fase';
                    window.ArtemisDates.focus(start);
                    refreshAdvance(row);
                    return;
                }
                delete cell.dataset.needsStart;
                date.disabled = false;
                window.ArtemisDates.sync(date);
                if (!date.value) { cell.querySelector('.cell-state').textContent = 'Fecha obligatoria'; window.ArtemisDates.focus(date); return; }
            } else if (cell.dataset.saved === '0' && !pendingActivities.has(cell) && !cell.classList.contains('edition-cell')) {
                showCell(cell, false, '', 'Pendiente'); refreshAdvance(row); return;
            }
        }
        if (checkbox.checked && !date.value) { cell.querySelector('.cell-state').textContent = 'Fecha obligatoria'; return; }
        if (checkbox.checked && (!date.validity.valid || cell.querySelector('.date-text:invalid'))) {
            if (reportInvalid) notice('Ingresa una fecha de cumplimiento válida, dentro del período permitido.', true);
            return;
        }
        if (cell.querySelector('.edition-field:invalid')) return;
        if (!cellDirty(cell) && !pendingActivities.has(cell)) {
            showCell(cell, checkbox.checked, date.value, checkbox.checked ? 'Guardado' : 'Pendiente');
            refreshAdvance(row);
            return;
        }
        const payload = {action:'activity', activity_id:Number(cell.dataset.activity), is_completed:checkbox.checked, completation_date:checkbox.checked ? date.value : null, ...(cell.classList.contains('edition-cell') ? editionValues(cell) : {})};
        const pending = pendingActivities.get(cell);
        if (pending && pending.payload === JSON.stringify(payload) && pending.revision === (cell.dataset.revision || '0')) return;
        save(row, payload, cell);
    };
    table.addEventListener('change', event => {
        const cell = event.target.closest('.matrix-cell');
        if (cell && event.target.matches('.planned-date')) {
            if (event.target.validity.valid) save(cell.closest('tr'), {action:'plan', activity_id:Number(cell.dataset.activity), due_on:event.target.value || null}, cell);
            return;
        }
        if (!cell || !event.target.matches('.edition-field,.completion-date,.completion-toggle')) return;
        saveActivity(cell, event.target);
    });
    table.addEventListener('click', async event => {
        const row = event.target.closest('tr[data-manual]');
        if (!row) return;
        if (event.target.closest('.clear-plan')) {
            const cell = event.target.closest('.matrix-cell'), planned = cell.querySelector('.planned-date');
            planned.value = '';
            window.ArtemisDates.sync(planned);
            cell.dataset.revision = Number(cell.dataset.revision || 0) + 1;
            save(row, {action:'plan', activity_id:Number(cell.dataset.activity), due_on:null}, cell);
            return;
        }
        if (event.target.closest('.save-start')) {
            const date = row.querySelector('.phase-start');
            if (!date.value || !date.checkValidity()) { notice('Registra una fecha de inicio válida.', true); return; }
            save(row, {action:'start', started_on:date.value});
        }
        if (event.target.closest('.retreat')) {
            if (row.dataset.confirming) return;
            if (rowDirty(row) || Number(row.dataset.queued)) return notice('Guarda los cambios antes de retroceder.', true);
            row.dataset.confirming = '1';
            try {
                const title = row.querySelector('.manual-title').textContent.trim();
                if (await window.ArtemisAlerts.confirm(`El manual «${title}» retrocederá de ${table.dataset.phaseName} a ${table.dataset.previousPhase}. Solo se permite si todas las actividades actuales están pendientes. ¿Deseas continuar?`)) {
                    save(row, {action:'retreat', confirmed:true});
                }
            } finally { row.dataset.confirming = ''; }
        }
        if (event.target.closest('.advance')) confirmAdvance(row);
    });
    const pendingChanges = () => {
        return [...table.querySelectorAll('tr[data-manual]')].some(row => Number(row.dataset.queued || 0) > 0 || rowDirty(row));
    };
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || link.getAttribute('href').startsWith('#') || !pendingChanges()) return;
        event.preventDefault();
        notice('Hay cambios pendientes. Completa las fechas, guarda el inicio de fase y espera a que termine el guardado antes de salir de la matriz.', true);
    });
    document.addEventListener('submit', event => {
        if (pendingChanges()) {
            event.preventDefault();
            notice('Hay cambios pendientes. Completa las fechas y espera el guardado antes de continuar.', true);
        }
    });
})();
