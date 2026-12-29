(function () {
    'use strict';
    const controls = document.getElementById('ccds-full-live-controls');
    const panel = document.getElementById('ccds-full-live-panel');
    const message = document.getElementById('ccds-full-live-message');
    const refresh = document.getElementById('ccds-full-live-refresh');
    const toggle = document.getElementById('ccds-full-live-toggle');
    if (!controls || !panel || !message || !refresh || !toggle || !window.fetch || typeof AbortController !== 'function' || !controls.dataset.url || !controls.dataset.nonce) return;

    let timer = null, inFlight = false, paused = false, expired = false;
    let last = message.textContent.trim();
    const clear = () => { if (timer !== null) { window.clearTimeout(timer); timer = null; } };
    const status = suffix => { message.textContent = last + (suffix ? ' · ' + suffix : ''); };
    function queue(delay = 15000) {
        clear();
        if (!paused && !expired && !document.hidden) timer = window.setTimeout(() => { timer = null; update(false); }, delay);
    }
    async function update(manual) {
        if (inFlight || expired || document.hidden || (paused && !manual)) return;
        clear();
        // Do not replace links while the user is operating them with the keyboard.
        if (!manual && panel.contains(document.activeElement)) { queue(); return; }
        inFlight = true;
        refresh.disabled = true;
        let delay = 15000;
        const controller = new AbortController();
        const deadline = window.setTimeout(() => controller.abort(), 12000);
        try {
            const data = new URLSearchParams({action: 'ccds_full_live_status', nonce: controls.dataset.nonce});
            const response = await window.fetch(controls.dataset.url, {method: 'POST', credentials: 'same-origin', cache: 'no-store', body: data, signal: controller.signal});
            if (response.status === 401 || response.status === 403) {
                expired = true;
                toggle.disabled = true;
                status('Sesión vencida o sin permisos. Recarga la página.');
                return;
            }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const result = await response.json();
            if (!result.success || typeof result.data?.html !== 'string' || typeof result.data?.time !== 'string') throw new Error('Respuesta no válida');
            if ((!paused || manual) && !document.hidden && (manual || !panel.contains(document.activeElement))) {
                panel.innerHTML = result.data.html; // Generated and escaped by the authenticated local PHP fragment.
                last = 'Última lectura: ' + result.data.time;
                status(paused ? 'Actualización visual detenida' : 'Actualización automática activa');
            }
        } catch (err) {
            delay = 45000;
            if (!paused) status('No se pudo actualizar. Se conservan los datos mostrados; nuevo intento en 45 s.');
            else status('Actualización visual detenida; no se pudo realizar la lectura manual.');
        } finally {
            window.clearTimeout(deadline);
            inFlight = false;
            refresh.disabled = expired;
            queue(delay);
        }
    }
    refresh.hidden = false;
    toggle.hidden = false;
    refresh.addEventListener('click', () => update(true));
    toggle.addEventListener('click', () => {
        paused = !paused;
        toggle.textContent = paused ? 'Reanudar actualización visual' : 'Detener actualización visual';
        if (paused) { clear(); status('Actualización visual detenida'); }
        else { status('Actualización automática activa'); update(false); }
    });
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clear();
        else if (!paused && !expired) update(false);
    });
    status('Actualización automática activa');
    queue();
})();
