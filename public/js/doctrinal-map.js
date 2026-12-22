(() => {
    const scroll = document.querySelector('.map-scroll');
    if (!scroll) return;
    const groupHeader = scroll.querySelector('thead tr');
    if (groupHeader && window.ResizeObserver) {
        const updateHeader = () => scroll.style.setProperty('--map-header-height', groupHeader.offsetHeight + 'px');
        new ResizeObserver(updateHeader).observe(groupHeader);
        updateHeader();
    }
    const cards = [...scroll.querySelectorAll('.map-card')];
    const pills = [...document.querySelectorAll('.map-pill')];
    const search = document.getElementById('map-search');
    const unclassified = document.getElementById('map-unclassified');
    const density = document.getElementById('map-density');
    const count = document.getElementById('map-visible-count');
    const viewer = document.getElementById('map-viewer');
    const fullscreen = document.getElementById('map-fullscreen');
    const fit = document.getElementById('map-fit');
    const matrix = scroll.querySelector('.map-matrix');
    let fitting = false;
    let fallback = false;
    let frame = 0;
    function updateFit() {
        if (!fitting) return;
        matrix.style.zoom = '1';
        const full = document.fullscreenElement === viewer || fallback;
        const availableWidth = scroll.clientWidth || scroll.offsetWidth;
        const availableHeight = full ? scroll.clientHeight : Math.min(
            window.innerHeight - scroll.getBoundingClientRect().top - 12,
            parseFloat(getComputedStyle(scroll).maxHeight) || window.innerHeight
        );
        const scale = Math.max(0.001, Math.min(1, Math.max(1, availableWidth - 2) / Math.max(1, matrix.offsetWidth),
            Math.max(1, availableHeight - 3) / Math.max(1, matrix.offsetHeight)));
        matrix.style.zoom = String(scale);
        fit.querySelector('span').textContent = 'Ajuste: ' + Math.round(scale * 100) + '%';
    }
    function scheduleFit() {
        if (!fitting) return;
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(updateFit);
    }
    function syncFullscreen() {
        const active = document.fullscreenElement === viewer || fallback;
        fullscreen.setAttribute('aria-pressed', String(active));
        fullscreen.querySelector('span').textContent = active ? 'Salir de pantalla completa' : 'Pantalla completa';
        scheduleFit();
    }
    function leaveFallback() {
        fallback = false;
        viewer.classList.remove('map-fullscreen-fallback');
        syncFullscreen();
    }
    fullscreen.addEventListener('click', async () => {
        if (fallback) {
            leaveFallback();
        } else if (document.fullscreenElement === viewer) {
            await document.exitFullscreen();
        } else {
            try {
                if (!viewer.requestFullscreen) throw new Error('Fullscreen unavailable');
                await viewer.requestFullscreen();
            } catch {
                fallback = true;
                viewer.classList.add('map-fullscreen-fallback');
                syncFullscreen();
            }
        }
    });
    document.addEventListener('fullscreenchange', syncFullscreen);
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && fallback) leaveFallback();
    });
    fit.addEventListener('click', () => {
        fitting = !fitting;
        fit.setAttribute('aria-pressed', String(fitting));
        scroll.classList.toggle('map-fit', fitting);
        if (fitting) updateFit();
        else {
            matrix.style.zoom = '';
            fit.querySelector('span').textContent = 'Ajustar al mapa';
        }
    });
    window.addEventListener('resize', scheduleFit);
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    let status = '';
    let onlyUnclassified = false;
    function filter() {
        const query = normalize(search.value);
        let visible = 0;
        cards.forEach(card => {
            const matches = (!status || card.dataset.status === status)
                && (!onlyUnclassified || card.dataset.unclassified === '1')
                && (!query || normalize(card.textContent).includes(query));
            card.hidden = !matches;
            if (matches) visible++;
        });
        count.textContent = String(visible);
        pills.forEach(pill => pill.setAttribute('aria-pressed', String(pill.dataset.status === status)));
        unclassified.setAttribute('aria-pressed', String(onlyUnclassified));
        scheduleFit();
    }
    pills.forEach(pill => pill.addEventListener('click', () => {
        status = status === pill.dataset.status ? '' : pill.dataset.status;
        filter();
    }));
    search.addEventListener('input', filter);
    unclassified.addEventListener('click', () => {
        onlyUnclassified = !onlyUnclassified;
        filter();
        if (onlyUnclassified) scroll.querySelector('[data-unclassified-heading]')?.scrollIntoView({block:'nearest', inline:'end'});
    });
    density.addEventListener('click', () => {
        const compact = scroll.classList.toggle('map-compact');
        density.setAttribute('aria-pressed', String(compact));
        density.querySelector('span').textContent = compact ? 'Densidad: Compacta' : 'Densidad: Estándar';
        scheduleFit();
    });
})();
