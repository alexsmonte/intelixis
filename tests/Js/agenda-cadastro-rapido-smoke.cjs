'use strict';
// Exercita os componentes reais com DOM, Vue e rede simulados.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const raiz = path.resolve(__dirname, '../..');
const fonte = nome => fs.readFileSync(path.join(raiz, 'webroot/js/vue', nome), 'utf8');
const eventName = 'intelixis:limpar-cadastro-rapido';
const evento = tipo => ({type: tipo});
function alvo(extra = {}) {
    const handlers = new Map();
    return {...extra, addEventListener(tipo, fn) { handlers.set(tipo, fn); },
        dispatchEvent(ev) { handlers.get(ev.type)?.(ev); }};
}
const endereco = Object.fromEntries(['logradouro', 'bairro', 'cidade', 'uf', 'numero'].map(n => [n, {
    value: 'antigo', dispatchEvent() {}, focus() {}
}]));
const formEl = {elements: {namedItem: n => endereco[n]},
    querySelector: s => endereco[s.slice(1)], querySelectorAll: () => [cepEl, conveniosEl]};
const cepEl = alvo({dataset: {}, closest: () => formEl});
const conveniosEl = alvo({dataset: {conveniosOpcoes: '[]'}, classList: {add() {}}});
const modalEl = alvo();
let destruicoes = 0;
let selectAtivo = true;
const select = {hasClass: () => selectAtivo, select2(acao) {assert.equal(acao, 'destroy'); selectAtivo = false; ++destruicoes;}};
function $(el) {
    if (el === conveniosEl) return {find: () => ({each(fn) { if (selectAtivo) fn.call(select); }})};
    assert.equal(el, select); return select;
}
const pronto = [];
const document = {
    readyState: 'loading',
    addEventListener(tipo, fn) { if (tipo === 'DOMContentLoaded') pronto.push(fn); },
    getElementById(id) { return id === 'genericModalForm' ? formEl : id === 'genericModal' ? modalEl : null; },
    querySelector(sel) {
        if (sel === 'meta[name="csrfToken"]') return {getAttribute: () => 'token'};
        throw new Error('CEP não deve pesquisar campos fora de seu formulário: ' + sel);
    },
    querySelectorAll(sel) {
        if (sel === '[data-vue="cep-autocomplete"]') return [cepEl];
        if (sel.includes('convenios-cliente')) return [conveniosEl];
        return [];
    },
    createElement() { return {}; }, head: {appendChild() {}},
    dispatchEvent(ev) { selecionados.push(ev.detail.id); }
};
const selecionados = [], alertas = [], requisicoes = [];
let fechamentos = 0;
let cep, convenios;
const ctx = {document, $, window: {}, module: {exports: {}},
    Vue: {ref: value => ({value}), reactive: value => value, nextTick() {},
        createApp(comp, props) {return {directive() {return this;}, mount(el) {
            const inst = comp.setup(props);
            if (el === cepEl) cep = inst;
            if (el === conveniosEl) convenios = inst;
            return inst;
        }};}},
    Event: class {constructor(type) {this.type = type;}},
    CustomEvent: class {constructor(type, init) {this.type = type; this.detail = init.detail;}},
    FormData: class {constructor(el) {assert.equal(el, formEl);}},
    bootstrap: {Modal: class {show() {} hide() {++fechamentos;}}},
    Swal: {fire(opt) {alertas.push(opt);}},
    fetch(url) {return new Promise((resolve, reject) => requisicoes.push({url, resolve, reject}));}
};
vm.createContext(ctx);
vm.runInContext(fonte('cep-autocomplete.js'), ctx);
vm.runInContext(fonte('convenios-cliente.js'), ctx);
pronto.forEach(fn => fn());
assert.ok(cep && convenios);
vm.runInContext(fonte('generic-modal.js'), ctx);
const campos = [{name:'nome'}, {name:'documento'}, {name:'toggle_responsavel'}, {name:'nome_responsavel'},
    ...Object.keys(endereco).map(name => ({name, autocompleteField:true}))];
const modal = ctx.module.exports.setup({fields: campos, submitUrl:'/clientes/novo', resetOnSuccess:true});
modal.initBootstrap();
modal.form.nome = 'Paciente de teste'; modal.form.documento = '123'; modal.form.toggle_responsavel = true;
modal.form.nome_responsavel = 'Responsável de teste';
convenios.adicionarLinha(); convenios.linhas.value[0].numero_carteirinha = '123';
cep.cep.value = '69000-000';
const resp = (sucesso, status = 200) => ({ok:status < 400,status,json:async () => sucesso});
const sucesso = {success:true,message:'OK',data:{id:123,nome:'Paciente de teste'}};
function ok(msg) {console.log('OK ' + msg);}
(async () => {
    // Consulta ainda em andamento enquanto o cadastro é enviado.
    const antiga = cep.buscarCep();
    const pendente = modal.submitForm();
    await modal.submitForm();
    assert.equal(requisicoes.length, 2); assert.equal(modal.estado.enviando,true);
    let bloqueado = false;
    modalEl.dispatchEvent({type:'hide.bs.modal', preventDefault(){bloqueado=true;}});
    modal.fecharModal(); assert.equal(fechamentos,0); assert.equal(bloqueado,true);
    ok('duplo clique e fechamento durante gravacao bloqueados');
    requisicoes[1].resolve(resp({success:false,errors:{documento:{cpf:'CPF invalido'}}},422)); await pendente;
    assert.equal(modal.estado.enviando,false); assert.equal(modal.form.nome,'Paciente de teste');
    assert.equal(convenios.linhas.value.length,1); assert.equal(endereco.logradouro.value,'antigo');
    assert.equal(cep.cep.value,'69000-000'); assert.equal(fechamentos,0); assert.match(alertas.at(-1).text,/CPF invalido/);
    ok('erro 422 conserva dados, CEP e carteiras');
    const erro = modal.submitForm(); requisicoes[2].resolve(resp({success:false,message:'detalhe interno'},500)); await erro;
    assert.equal(modal.estado.enviando,false); assert.equal(modal.form.nome,'Paciente de teste');
    assert.doesNotMatch(alertas.at(-1).text,/detalhe interno/);
    ok('erro 500 recupera formulario sem expor detalhes');
    const envio = modal.submitForm(); requisicoes[3].resolve(resp(sucesso)); await envio;
    assert.deepEqual(selecionados,[123]); assert.equal(fechamentos,1);
    assert.ok(Object.values(modal.form).every(v => v === ''));
    assert.ok(Object.values(endereco).every(v => v.value === ''));
    assert.equal(convenios.linhas.value.length,0); assert.equal(destruicoes,1);
    assert.equal(cep.cep.value,''); assert.equal(cep.carregando.value,false);
    ok('sucesso seleciona paciente e limpa formulario rapido, endereco e carteiras');
    cep.cep.value = '69001-000'; const nova = cep.buscarCep();
    requisicoes[0].resolve({json:async()=>({cep:'69000-000',logradouro:'endereco antigo'})}); await antiga;
    assert.equal(cep.cep.value,'69001-000'); assert.equal(endereco.logradouro.value,''); assert.equal(cep.carregando.value,true);
    requisicoes[4].resolve({json:async()=>({cep:'69001-000',logradouro:'endereco novo',bairro:'bairro novo',localidade:'cidade nova',uf:'AM'})}); await nova;
    assert.equal(endereco.logradouro.value,'endereco novo'); assert.equal(cep.carregando.value,false);
    ok('CEP antigo nao contamina novo cadastro; consulta atual usa formulario correto');
    convenios.adicionarLinha(); assert.equal(convenios.linhas.value[0].numero_carteirinha,'');
    ok('nova carteira comeca vazia');
    const outro = ctx.module.exports.setup({fields:campos,submitUrl:'/outro',resetOnSuccess:false});
    outro.form.nome='Outro formulario'; const operacao=outro.submitForm(); requisicoes[5].resolve(resp({success:true,message:'OK'})); await operacao;
    assert.equal(outro.form.nome,'Outro formulario'); assert.equal(convenios.linhas.value.length,1);
    ok('outros usos do componente nao recebem limpeza automatica');
    console.log('OK (7 verificacoes JavaScript)');
})().catch(e=>{console.error(e);process.exitCode=1;});
