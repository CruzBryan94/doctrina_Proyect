/* The named native control remains the ISO value sent to Laravel. */
(() => {
    const display = iso => iso.split('-').reverse().join('/');
    function readDate(value, min = '', max = '') {
        if (!value) return {iso: '', error: ''};
        const parts = /^(\d{1,2})[./-](\d{1,2})[./-](\d{4})$/.exec(value.trim());
        if (!parts) return {error: 'Completa la fecha en formato DD/MM/AAAA.'};
        const [, day, month, year] = parts;
        const iso = [year, month.padStart(2, '0'), day.padStart(2, '0')].join('-');
        const date = new Date(iso + 'T00:00:00Z');
        if (year === '0000' || isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== iso)
            return {error: 'La fecha no existe. Revisa el día y el mes.'};
        if (min && iso < min) return {error: 'La fecha mínima es ' + display(min) + '.'};
        if (max && iso > max) return {error: 'La fecha máxima es ' + display(max) + '.'};
        return {iso, error: ''};
    }

    function format(value) {
        if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return display(value);
        if (!/^\d{3,8}$/.test(value)) return value;
        return [value.slice(0, 2), value.slice(2, 4), value.slice(4)].filter(Boolean).join('/');
    }

    const controls = new WeakMap();
    window.ArtemisDates = {
        readDate, format,
        sync: native => controls.get(native)?.sync(),
        focus: native => (controls.get(native)?.text || native).focus(),
    };

    document.querySelectorAll('input[type="date"]').forEach((native, index) => {
        if (typeof native.showPicker !== 'function' || native.readOnly) return;
        const wrap = document.createElement('span');
        wrap.className = 'date-entry';
        const text = document.createElement('input');
        text.type = 'text';
        text.className = 'date-text';
        text.inputMode = 'numeric';
        text.placeholder = 'DD/MM/AAAA';
        text.autocomplete = 'off';
        text.required = native.required;
        const label = native.getAttribute('aria-label') || native.labels?.[0]?.textContent.trim() || 'Fecha';
        text.id = native.id || 'date-entry-' + index;
        native.removeAttribute('id');
        native.required = false;
        native.tabIndex = -1;
        native.setAttribute('aria-hidden', 'true');
        text.setAttribute('aria-label', label);
        const message = document.createElement('span');
        message.id = text.id + '-error';
        message.className = 'date-error';
        message.setAttribute('aria-live', 'polite');
        text.setAttribute('aria-describedby', message.id);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'date-picker';
        button.title = 'Abrir calendario';
        button.setAttribute('aria-label', 'Abrir calendario · ' + label);
        button.innerHTML = '<i class="fas fa-calendar-alt" aria-hidden="true"></i>';
        native.before(wrap);
        wrap.append(text, button, native, message);

        function validate(error, show) {
            text.setCustomValidity(error);
            if (!native.form) native.setCustomValidity(error);
            message.textContent = show ? error : '';
            text.setAttribute('aria-invalid', String(Boolean(show && error)));
        }
        function sync() {
            text.disabled = button.disabled = native.disabled;
            text.value = display(native.value);
            validate('', false);
        }
        controls.set(native, {sync, text});
        sync();
        new MutationObserver(() => {
            text.disabled = button.disabled = native.disabled;
        }).observe(native, {attributes: true, attributeFilter: ['disabled']});
        native.form?.addEventListener('reset', () => queueMicrotask(sync));
        button.addEventListener('click', () => {
            if (native.disabled) return;
            try { native.showPicker(); } catch { text.focus(); }
        });
        native.addEventListener('change', sync);
        text.addEventListener('invalid', () => validate(text.validationMessage, true));
        text.addEventListener('input', event => {
            event.stopPropagation();
            const cursor = text.selectionStart;
            const value = text.value;
            if (cursor === value.length && !event.inputType?.startsWith('delete')) {
                const compact = /^\d{2}\/\d{3,6}$/.test(value) ? value.replace('/', '') : value;
                text.value = format(compact);
            }
            const {iso, error} = readDate(text.value, native.min, native.max);
            native.value = iso || '';
            validate(error, false);
            native.dispatchEvent(new Event('input', {bubbles: true}));
        });
        text.addEventListener('change', event => {
            event.stopPropagation();
            const {iso, error} = readDate(text.value, native.min, native.max);
            if (error) return validate(error, true);
            native.value = iso;
            native.dispatchEvent(new Event('change', {bubbles: true}));
        });
        text.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                const saved = native.closest('.matrix-cell')?.dataset.date;
                if (native.classList.contains('completion-date')) native.value = saved || '';
                else if (native.classList.contains('phase-start') || native.form) native.value = native.defaultValue;
                else return;
                sync();
                native.dispatchEvent(new Event('input', {bubbles: true}));
                if (native.classList.contains('completion-date')) native.dispatchEvent(new Event('change', {bubbles: true}));
                text.select();
            }
            if (event.key === 'Enter' && !text.form) {
                event.preventDefault();
                if (native.classList.contains('phase-start')) {
                    wrap.parentElement.querySelector('.save-start')?.click();
                } else {
                    text.blur();
                }
            }
        });
    });
})();
