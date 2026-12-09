(() => {
    'use strict';
    const list = document.getElementById('app');
    const modal = document.getElementById('clienteResumoModal');
    if (!list || !modal) return;
    const body = modal.querySelector('.modal-body');
    let pending = null;
    modal.addEventListener('hidden.bs.modal', () => {
        pending?.abort();
        pending = null;
        body.textContent = '';
    });
    list.addEventListener('click', async (event) => {
        const link = event.target.closest('[data-cliente-visualizar]');
        if (!link || !window.bootstrap?.Modal || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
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
            const fragment = document.createElement('template');
            fragment.innerHTML = html;
            const resumo = fragment.content.firstElementChild;
            if (fragment.content.children.length !== 1 || !resumo?.matches('section.cliente-resumo')) {
                throw new Error('Resposta inesperada');
            }
            if (pending === controller) body.replaceChildren(resumo);
        } catch (error) {
            if (error.name !== 'AbortError' && pending === controller) {
                body.textContent = 'Não foi possível carregar o paciente. Verifique sua sessão e tente novamente.';
            }
        }
    });
})();
