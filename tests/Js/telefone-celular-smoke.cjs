const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// Testa o registro e a integracao, sem simular a formatacao interna do IMask.
const chamadas = [];
const campo = {
    value: '',
    getAttribute: () => "'telefone_celular'",
    dispatchEvent() {},
};
const contexto = {
    window: {},
    document: { readyState: 'complete', querySelectorAll: () => [campo] },
    IMask(el, config) {
        chamadas.push({ el, config });
        return { on() {}, destroy() {} };
    },
    console,
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../webroot/js/vue/vue-masks.js'), 'utf8'), contexto);
const { maskRegistry, directive } = contexto.window.VueMasks;
const combinado = maskRegistry.telefone_celular;
assert.equal(JSON.stringify(combinado.mask), JSON.stringify([
    { mask: '(00) 0000-0000' }, { mask: '(00) 00000-0000' },
]));
assert.equal(maskRegistry.telefone.mask, '(00) 0000-0000');
assert.equal(maskRegistry.celular.mask, '(00) 00000-0000');
console.log('OK: mascara combinada registrada; mascaras anteriores preservadas.');
assert.equal(chamadas.length, 1);
assert.equal(chamadas[0].config, combinado);
assert.equal(chamadas[0].el, campo);
assert.ok(campo._imaskInstance);
console.log('OK: inicializacao automatica usa mascara combinada.');
directive.mounted(campo, { value: 'telefone_celular' });
assert.equal(chamadas.length, 1);
const outro = { value: '', dispatchEvent() {} };
directive.mounted(outro, { value: 'telefone_celular' });
assert.equal(chamadas.length, 2);
assert.equal(chamadas[1].config, combinado);
directive.unmounted(outro);
assert.equal(outro._imaskInstance, undefined);
console.log('OK: diretiva Vue inicializa e desmonta sem duplicar instancias.');

// Opcional: exercita a biblioteca real usada no navegador, sem instalar dependencias.
if (process.argv[2]) {
    const biblioteca = require(path.resolve(process.argv[2]));
    const criarMascara = biblioteca.createMask || biblioteca.default?.createMask;
    assert.equal(typeof criarMascara, 'function');
    const mascara = criarMascara(JSON.parse(JSON.stringify(combinado)));
    for (const [entrada, digitos, formatado] of [
        ['9232345678', '9232345678', '(92) 3234-5678'],
        ['(92) 3234-5678', '9232345678', '(92) 3234-5678'],
        ['92991234567', '92991234567', '(92) 99123-4567'],
        ['(92) 99123-4567', '92991234567', '(92) 99123-4567'],
        ['', '', ''],
    ]) {
        mascara.resolve(entrada);
        assert.equal(mascara.value, formatado);
        assert.equal(mascara.unmaskedValue, digitos);
    }
    mascara.resolve('');
    for (const digito of '92991234567') mascara.append(digito);
    assert.equal(mascara.value, '(92) 99123-4567');
    console.log('OK: IMask real formata fixo, celular, colagem, vazio e digitacao progressiva.');
} else {
    console.log('INFO: IMask real nao fornecido; executados apenas os testes de integracao simulada.');
}
