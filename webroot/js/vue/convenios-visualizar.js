(() => {
    'use strict';
    const list = document.getElementById('app');
    const modal = document.getElementById('convenioResumoModal');
    if (!list || !modal) return;
    const body = modal.querySelector('.modal-body');
    let pending = null;
    modal.addEventListener('hidden.bs.modal', () => {
        pending?.abort();
        pending = null;
        body.textContent = '';
    });
    list.addEventListener('click', async (event) => {
        const link = event.target.closest('[data-convenio-visualizar]');
        if (!link || !window.bootstrap?.Modal) return;
        event.preventDefault();
        pending?.abort();
        const controller = new AbortController();
        pending = controller;
        body.textContent = 'Carregando...';
        window.bootstrap.Modal.getOrCreateInstance(modal).show();
        try {
            const response = await fetch(link.href, {
                credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            if (!response.ok || response.redirected) throw new Error('Falha ao carregar');
            const html = await response.text();
            if (pending === controller) body.innerHTML = html;
        } catch (error) {
            if (error.name !== 'AbortError' && pending === controller) {
                body.textContent = 'Não foi possível carregar o convênio. Verifique sua sessão e tente novamente.';
            }
        }
    });
})();
