'use strict';
// Teste de integracao isolada entre retorno do modal e formulario da agenda.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const modalPath = process.env.GENERIC_MODAL_JS || path.resolve(__dirname, '../../webroot/js/vue/generic-modal.js');
const agendaPath = process.env.AGENDA_TEMPLATE || path.resolve(__dirname, '../../templates/Agendamentos/index.php');
const modalSource = fs.readFileSync(modalPath, 'utf8');
const agendaSource = fs.readFileSync(agendaPath, 'utf8');
const match = agendaSource.match(/<!-- INTELIXIS-INT03-CLIENTE-CRIADO -->\s*<script>([\s\S]*?)<\/script>\s*<!-- FIM INTELIXIS-INT03-CLIENTE-CRIADO -->/);
assert.ok(match, 'handler de cadastro rapido presente no template da agenda');
const listeners = new Map();
const inputId = {value: ''};
const inputNome = {value: '', eventos: [], dispatchEvent(event) { this.eventos.push(event.type); }};
const elementos = {
  titulo: inputNome,
  'lista-sugestoes': {textContent: 'antigo'},
  'lista-retorno': {textContent: 'antigo'},
  'box-sugestoes': {style: {display: 'block'}},
  'box-retorno': {style: {display: 'block'}},
};
const elModal = {dataset: {modalSize: '', submitUrl: '/clientes/novo', fields: '[]', title: 'Cliente', triggerBtn: '#abrir'}};
const formEl = {id: 'genericModalForm'};
let vmInstance = null;
const document = {
  addEventListener(nome, callback) { listeners.set(nome, callback); },
  dispatchEvent(event) { const fn = listeners.get(event.type); if (fn) fn(event); },
  querySelectorAll(selector) { return selector === '[data-vue="generic-modal"]' ? [elModal] : []; },
  querySelector(selector) {
    if (selector === 'meta[name="csrfToken"]') return {getAttribute: () => 'token-ficticio'};
    if (selector === '#frmAgendarConsulta input[name="cliente_id"]') return inputId;
    return null;
  },
  getElementById(id) { return id === 'genericModalForm' ? formEl : id === 'genericModal' ? elModal : elementos[id] ?? null; }
};
const Vue = {
  reactive(value) { return value; },
  createApp(component, props) {
    return {
      directive() { return this; },
      mount() {
        vmInstance = component.setup(props);
        component.mounted.call(vmInstance);
        return vmInstance;
      }
    };
  }
};
let retorno = {success: true, message: 'Paciente criado', data: {id: 98765, nome: '  Paciente Ficticio  '}};
const alertas = [];
const context = {
  document, Vue, window: {VueMasks: {directive: {}}}, console,
  FormData: class { constructor(el) { assert.equal(el, formEl); } },
  bootstrap: {Modal: class { show() {} hide() {} }},
  Event: class { constructor(type) { this.type = type; } },
  CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init.detail; } },
  Swal: {fire(obj) { alertas.push(obj); }},
  fetch: async (_url, opts) => {
    assert.equal(opts.headers['X-CSRF-Token'], 'token-ficticio');
    return {json: async () => retorno};
  }
};
vm.runInNewContext(match[1], context, {filename: agendaPath});
vm.runInNewContext(modalSource, context, {filename: modalPath});
listeners.get('DOMContentLoaded')();
assert.ok(vmInstance, 'modal montado');
(async () => {
  await vmInstance.submitForm();
  assert.equal(inputId.value, '98765', 'ID gerado deve ficar no agendamento');
  assert.equal(inputNome.value, 'Paciente Ficticio', 'Nome gerado deve ficar no agendamento');
  assert.deepEqual(inputNome.eventos, ['change']);
  assert.equal(elementos['lista-sugestoes'].textContent, '');
  assert.equal(elementos['box-sugestoes'].style.display, 'none');
  assert.equal(alertas.at(-1).icon, 'success');
  console.log('OK: cadastro rapido preenche o paciente da agenda.');

  // Uma resposta sem paciente valido nao deve sobrescrever o cliente selecionado.
  retorno = {success: true, message: 'OK', data: {id: 'invalido', nome: 'Invalido'}};
  await vmInstance.submitForm();
  assert.equal(inputId.value, '98765');
  assert.equal(inputNome.value, 'Paciente Ficticio');
  console.log('OK: retorno sem paciente valido nao altera selecao.');

  retorno = {success: true, message: 'OK', data: {id: 98766, nome: 'Nome Civil Ficticio', nome_exibicao: '  Nome Social Ficticio  '}};
  await vmInstance.submitForm();
  assert.equal(inputId.value, '98766');
  assert.equal(inputNome.value, 'Nome Social Ficticio');
  console.log('OK: cadastro rapido prioriza nome de exibicao.');

  retorno = {success: true, message: 'OK', data: {id: 98767, nome: 'Nome Civil Ficticio', nome_exibicao: '   '}};
  await vmInstance.submitForm();
  assert.equal(inputId.value, '98767');
  assert.equal(inputNome.value, 'Nome Civil Ficticio');
  console.log('OK: nome de exibicao vazio preserva fallback civil.');
})().catch(error => { console.error(error); process.exitCode = 1; });
