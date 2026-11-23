'use strict';
// Smoke test isolado da inicializacao global, diretiva v-mask e mascara monetaria.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const file = process.env.VUE_MASKS_JS || path.resolve(__dirname, '../../webroot/js/vue/vue-masks.js');
const source = fs.readFileSync(file, 'utf8');
const listeners = new Map();
const input = {
  value: '12345678901', _events: [],
  getAttribute: () => "'cpf'",
  addEventListener(event, cb) { listeners.set(event, cb); },
  dispatchEvent(e) { this._events.push(e.type); }
};
let imaskCalls = 0, acceptCallback;
const window = {};
const document = {
  readyState: 'loading',
  addEventListener(name, cb) { listeners.set(name, cb); },
  querySelectorAll(selector) { return selector === 'input[v-mask]' ? [input] : []; }
};
function IMask(el, opts) {
  assert.equal(el, input);
  assert.equal(opts.mask, '000.000.000-00');
  imaskCalls++;
  return {on(event, cb) { if (event === 'accept') acceptCallback = cb; }, destroy() {}};
}
vm.runInNewContext(source, {window, document, IMask, console, Event: class {constructor(type) {this.type = type;}}, setTimeout}, {filename:file});
assert.equal(typeof window.VueMasks.directive.mounted, 'function');
listeners.get('DOMContentLoaded')();
assert.equal(imaskCalls, 1);
window.VueMasks.directive.mounted(input, {value:'cpf'});
assert.equal(imaskCalls, 1, 'mascara nao pode duplicar ao montar Vue');
acceptCallback();
assert.deepEqual(input._events, ['input']);
const dinheiro = {
  value: '150.00',
  addEventListener(name, cb) { listeners.set('money:'+name, cb); },
  dispatchEvent() {},
  select() {}
};
window.VueMasks.aplicarMascaraMonetariaCustom(dinheiro);
assert.equal(dinheiro.value, '150,00');
console.log('OK: 2 cenarios JS (v-mask sem inicializacao duplicada e moeda).');
