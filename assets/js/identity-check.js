(() => {
    'use strict';

    document.addEventListener('DOMContentLoaded', () => {

        const form = document.getElementById(
            'ccds-identity-form'
        );

        const result = document.getElementById(
            'ccds-identity-result'
        );

        const settings = window.ccdsIdentitySettings;

        if (!form || !result || !settings) {
            return;
        }

        const button = form.querySelector(
            'button[type="submit"]'
        );

        let busy = false;

            function showMessage(message, type, detail = '') {

                result.replaceChildren();

                // Resultado principal.
                const notice = document.createElement('div');
                notice.className = `notice notice-${type} inline`;

                const paragraph = document.createElement('p');
                paragraph.textContent = message;

                notice.appendChild(paragraph);
                result.appendChild(notice);

                // Informacion adicional del SKU.
                if (typeof detail === 'string' && detail !== '') {

                    const extra = document.createElement('div');
                    extra.className = 'notice notice-info inline';

                    const title = document.createElement('p');
                    const strong = document.createElement('strong');

                    strong.textContent = 'Auditoria de vinculaciones';

                    title.appendChild(strong);

                    const description = document.createElement('p');
                    description.textContent = detail;

                    extra.appendChild(title);
                    extra.appendChild(description);

                    result.appendChild(extra);
                }
            }

        form.addEventListener('submit', async (event) => {

            event.preventDefault();

            if (busy) {
                return;
            }

            busy = true;
            button.disabled = true;

            showMessage('Comprobando vinculacion...', 'info');

            const data = new FormData(form);

            data.set('action', 'ccds_identity_check');
            data.set('nonce', settings.nonce);

            let responseReceived = false;

            try {

                const response = await fetch(settings.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: data
                });

                const payload = await response.json();
                responseReceived = true;

                if (!response.ok || !payload.success) {
                    throw new Error(
                        payload?.data?.message ||
                        'No se pudo realizar la comprobacion.'
                    );
                }

                showMessage(
                    payload.data.message,
                    payload.data.matched ? 'success' : 'warning',
                    payload.data.link_audit_message || ''
                );

                // Mostrar la simulacion en un desplegable.
                const previewMessage =
                    payload.data.link_preview_message;

                if (
                    typeof previewMessage === 'string' &&
                    previewMessage !== ''
                ) {

                    const panel = document.createElement('details');

                    panel.style.marginTop = '12px';
                    panel.style.padding = '12px';
                    panel.style.border = '1px solid #c3c4c7';
                    panel.style.borderRadius = '5px';

                    const heading = document.createElement('summary');

                    heading.textContent =
                        'Previsualizacion de vinculacion (solo lectura)';

                    heading.style.cursor = 'pointer';
                    heading.style.fontWeight = '600';

                    const description = document.createElement('p');

                    description.textContent = previewMessage;

                    panel.appendChild(heading);
                    panel.appendChild(description);

                    result.appendChild(panel);
                }

            } catch (error) {

                if (!responseReceived) {
                    // La comprobación de identidad sólo lee datos locales.
                    showMessage('No se pudo cargar el resultado. Usando la consulta normal…', 'warning');
                    const url = new URL(form.getAttribute('action'), window.location.href);
                    url.search = '';
                    new FormData(form).forEach((value, name) => {
                        if (typeof value === 'string') {
                            url.searchParams.append(name, value);
                        }
                    });
                    window.location.assign(url.href);
                    return;
                }

                showMessage(
                    error.message || 'Error inesperado.',
                    'error'
                );

            } finally {

                busy = false;
                button.disabled = false;
            }
        });
    });
})();