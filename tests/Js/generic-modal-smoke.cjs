'use strict';
// Smoke test isolado (sem navegador e sem rede) do GenericModal em Vue 3.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const file = process.env.GENERIC_MODAL_JS || path.resolve(__dirname, '../../webroot/js/vue/generic-modal.js');
const source = fs.readFileSync(file, 'utf8');
const alerts = [];
const requests = [];
const listeners = new Map();
const modalEl = {dataset: {modalSize: 'modal-xl', submitUrl: '/clientes/novo', fields: '[]', title: 'Teste', triggerBtn: '#abrir'}};
const formEl = {id: 'genericModalForm'};
const buttonEl = {addEventListener(event, cb) { if (event === 'click') listeners.set('open', cb); }};
let instance;
const dom = {
  addEventListener(event, cb) { if (event === 'DOMContentLoaded') listeners.set('domReady', cb); },
  querySelectorAll(sel) { return sel === '[data-vue="generic-modal"]' ? [modalEl] : []; },
  querySelector(sel) {
    if (sel === 'meta[name="csrfToken"]') return {getAttribute: () => 'csrf-falso'};
    return sel === '#abrir' ? buttonEl : null;
  },
  getElementById(id) { return id === 'genericModalForm' ? formEl : (id === 'genericModal' ? modalEl : null); }
};
const fakeVue = {
  reactive(value) { return value; },
  createApp(component, props) {
    return {
      directive() { return this; },
      mount() {
        instance = component.setup(props);
        component.mounted.call(instance);
        assert.match(component.template, /:name="f.name" :value="form\[f.name\] \? '1' : '0'"/,
          'switch deve enviar valor mesmo quando desmarcado');
        return instance;
      }
    };
  }
};
let result = {success: false, errors: {nome: {_empty: '<img src=x onerror=alert(1)>'}}};
const ctx = {
  Vue: fakeVue,
  window: {},
  document: dom,
  console,
  FormData: class { constructor(element) { assert.equal(element, formEl); } },
  bootstrap: {Modal: class { show() {} hide() {} }},
  Swal: {fire(opts) { alerts.push(opts); }},
  fetch: async (url, options) => {
    requests.push({url, options});
    return {json: async () => result};
  }
};
vm.runInNewContext(source, ctx, {filename: file});
listeners.get('domReady')();
assert.ok(instance);
assert.equal(typeof listeners.get('open'), 'function');
(async () => {
  await instance.submitForm();
  assert.equal(requests.length, 1);
  assert.equal(requests[0].options.headers['X-CSRF-Token'], 'csrf-falso');
  assert.equal(alerts[0].html, undefined, 'resposta do servidor nunca pode ser injetada em html');
  assert.match(alerts[0].text, /<img src=x/);
  result = {success: true, message: 'Paciente criado'};
  await instance.submitForm();
  assert.equal(alerts[1].icon, 'success');
  assert.equal(alerts[1].text, 'Paciente criado');
  console.log('OK: 2 cenarios JS (erros tratados como texto, envio com CSRF e sucesso).');
})().catch(error => { console.error(error); process.exitCode = 1; });
