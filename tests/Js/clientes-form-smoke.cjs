const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const script = fs.readFileSync(path.join(__dirname, '../../webroot/js/clientes-form.js'), 'utf8');

function ambiente(valores = {}, loading = false) {
    const nomes = ['nome_social', 'nome_responsavel', 'documento_responsavel', 'telefone_responsavel', 'parentesco_responsavel'];
    const campos = Object.fromEntries(nomes.map(nome => [nome, { value: valores[nome] || '', disabled: false }]));
    function grupo(lista) {
        const toggle = { checked: false, setAttribute(k, v) { this[k] = v; }, addEventListener(k, fn) { this[k] = fn; } };
        const container = { hidden: true, querySelector(s) { return lista.includes(s.slice(7, -2)) ? campos[s.slice(7, -2)] : null; } };
        container.classList = { toggle(k, hide) { assert.equal(k, 'd-none'); container.hidden = hide; } };
        return { toggle, container, mudar(checked) { toggle.checked = checked; toggle.change(); } };
    }
    const social = grupo(nomes.slice(0, 1));
    const responsavel = grupo(nomes.slice(1));
    const elementos = { '#toggleNomeSocial': social.toggle, '#nomeSocialContainer': social.container,
        '#toggleResponsavel': responsavel.toggle, '#responsavelContainer': responsavel.container };
    const form = { querySelector(s) { return elementos[s]; } };
    const document = { readyState: loading ? 'loading' : 'complete', getElementById(id) { return id === 'cliente-form' ? form : null; },
        addEventListener(k, fn) { assert.equal(k, 'DOMContentLoaded'); this.iniciar = fn; } };
    vm.runInNewContext(script, { document });
    if (loading) document.iniciar();
    return { campos, social, responsavel };
}

{
    const { social, responsavel } = ambiente({}, true);
    assert.equal(social.container.hidden, true);
    assert.equal(responsavel.container.hidden, true);
    assert.equal(social.toggle['aria-expanded'], 'false');
    console.log('OK: cadastro vazio inicia com grupos fechados.');
}
{
    const { campos, social, responsavel } = ambiente({ nome_social: 'Nome Social Ficticio', documento_responsavel: '00000500321' });
    assert.equal(social.container.hidden, false);
    assert.equal(responsavel.container.hidden, false);
    assert.equal(campos.documento_responsavel.value, '00000500321');
    console.log('OK: dados parciais e preenchidos permanecem visiveis.');
}
{
    const { campos, social } = ambiente({ nome_social: 'Nome Social Ficticio', nome_responsavel: 'Responsavel Ficticio' });
    social.mudar(false);
    assert.equal(campos.nome_social.value, '');
    assert.equal(campos.nome_social.disabled, false);
    assert.equal(campos.nome_responsavel.value, 'Responsavel Ficticio');
    assert.equal(social.container.hidden, true);
    social.mudar(true);
    assert.equal(campos.nome_social.value, 'Nome Social Ficticio');
    assert.equal(social.container.hidden, false);
    console.log('OK: nome social pode ser removido ou restaurado antes de salvar.');
}
{
    const { campos, responsavel } = ambiente({ nome_responsavel: 'Responsavel Ficticio', documento_responsavel: '00000500321', telefone_responsavel: '92900000000', parentesco_responsavel: 'Mae', nome_social: 'Nome Social Ficticio' });
    responsavel.mudar(false);
    for (const nome of Object.keys(campos).filter(n => n.endsWith('_responsavel'))) {
        assert.equal(campos[nome].value, '');
        assert.equal(campos[nome].disabled, false);
    }
    assert.equal(campos.nome_social.value, 'Nome Social Ficticio');
    responsavel.mudar(true);
    assert.equal(campos.nome_responsavel.value, 'Responsavel Ficticio');
    assert.equal(campos.documento_responsavel.value, '00000500321');
    assert.equal(campos.telefone_responsavel.value, '92900000000');
    assert.equal(campos.parentesco_responsavel.value, 'Mae');
    console.log('OK: responsavel pode ser removido ou restaurado antes de salvar.');
}
