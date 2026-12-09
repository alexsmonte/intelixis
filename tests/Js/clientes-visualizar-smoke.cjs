'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../webroot/js/vue/clientes-visualizar.js'), 'utf8');

function ambiente() {
    const eventos = {};
    const chamadas = [];
    const body = { textContent: '', replaceChildren(node) { this.textContent = node.textContent; } };
    const modal = { querySelector: () => body, addEventListener: (nome, fn) => { eventos[nome] = fn; } };
    const list = { addEventListener: (nome, fn) => { eventos[nome] = fn; } };
    let aberturas = 0;
    const document = {
        getElementById(id) { return id === 'app' ? list : id === 'clienteResumoModal' ? modal : null; },
        createElement(tag) {
            assert.equal(tag, 'template');
            return { content: {}, set innerHTML(html) {
                // Mock do contrato DOM: o parser real sera validado no navegador.
                const node = { textContent: html, matches: selector => selector === 'section.cliente-resumo' && html.startsWith('resumo:') };
                this.content = { firstElementChild: node, children: [node] };
            } };
        }
    };
    vm.runInNewContext(source, {
        document, AbortController,
        window: { bootstrap: { Modal: { getOrCreateInstance: () => ({ show() { aberturas++; } }) } } },
        fetch(url, options) { return new Promise(resolve => chamadas.push({ url, options, resolve })); }
    });
    function clicar(id, modificadores = {}) {
        let evitou = false;
        const promessa = eventos.click({ target: { closest: () => ({ href: '/clientes/visualizar/' + id }) },
            preventDefault() { evitou = true; }, ...modificadores });
        return { promessa, evitou };
    }
    function responder(i, html, extras = {}) {
        chamadas[i].resolve({ ok: true, redirected: false, text: async () => html, ...extras });
    }
    return { body, chamadas, clicar, responder, fechar: () => eventos['hidden.bs.modal'](), aberturas: () => aberturas };
}

(async () => {
    {
        const a = ambiente();
        const c = a.clicar(1);
        assert.equal(c.evitou, true);
        assert.equal(a.aberturas(), 1);
        assert.equal(a.chamadas[0].options.credentials, 'same-origin');
        assert.equal(a.chamadas[0].options.headers['X-Requested-With'], 'XMLHttpRequest');
        a.responder(0, 'resumo: paciente 1');
        await c.promessa;
        assert.equal(a.body.textContent, 'resumo: paciente 1');
        console.log('OK: modal carrega resumo via requisicao autenticada.');
    }
    {
        const a = ambiente();
        const antigo = a.clicar(1);
        const novo = a.clicar(2);
        assert.equal(a.chamadas[0].options.signal.aborted, true);
        a.responder(1, 'resumo: paciente 2');
        await novo.promessa;
        a.responder(0, 'resumo: paciente 1');
        await antigo.promessa;
        assert.equal(a.body.textContent, 'resumo: paciente 2');
        console.log('OK: resposta antiga nao substitui paciente selecionado.');
    }
    {
        const a = ambiente();
        const c = a.clicar(1);
        a.fechar();
        assert.equal(a.chamadas[0].options.signal.aborted, true);
        a.responder(0, 'resumo: paciente 1');
        await c.promessa;
        assert.equal(a.body.textContent, '');
        console.log('OK: fechar modal cancela requisicao e limpa conteudo.');
    }
    for (const [nome, html, extras] of [
        ['HTTP 404', 'erro', { ok: false }],
        ['redirecionamento', 'login', { redirected: true }],
        ['fragmento inesperado', 'pagina completa', {}]
    ]) {
        const a = ambiente();
        const c = a.clicar(1);
        a.responder(0, html, extras);
        await c.promessa;
        assert.match(a.body.textContent, /Não foi possível carregar o paciente/);
        console.log('OK: modal rejeita ' + nome + '.');
    }
    {
        const a = ambiente();
        const c = a.clicar(1, { ctrlKey: true });
        await c.promessa;
        assert.equal(c.evitou, false);
        assert.equal(a.chamadas.length, 0);
        console.log('OK: clique modificado preserva navegacao convencional.');
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
