'use strict';
// Teste isolado do hook real do FullCalendar e dos seletores de apresentacao.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(process.env.AGENDA_TEMPLATE || path.resolve(__dirname, '../../templates/Agendamentos/index.php'), 'utf8');
const match = source.match(/eventClassNames:\s*(\(\{ event \}\) => event\.extendedProps\.aniversario === true\s*\? \['agenda-aniversario'\] : \[\]),/);
assert.ok(match, 'hook de aniversario encontrado');
const classes = vm.runInNewContext(match[1]);
const evento = Object.freeze({title: 'Paciente Ficticio', backgroundColor: '#123456', borderColor: '#abcdef', extendedProps: Object.freeze({aniversario: true, statu_id: 4})});
assert.deepEqual(Array.from(classes({event: evento})), ['agenda-aniversario']);
assert.equal(evento.backgroundColor, '#123456');
assert.equal(evento.borderColor, '#abcdef');
assert.equal(evento.title, 'Paciente Ficticio');
console.log('OK aniversario verdadeiro marca evento sem alterar titulo, status ou cores');
for (const valor of [false, null, undefined, 'true', 1]) {
    assert.deepEqual(Array.from(classes({event: {extendedProps: {aniversario: valor}}})), []);
}
assert.deepEqual(Array.from(classes({event: {extendedProps: {disponivel: true}}})), []);
console.log('OK evento comum, resposta invalida e disponibilidade nao recebem decoracao');
const css = source.match(/#calendar \.agenda-aniversario \.fc-event-title::before,\s*#calendar \.agenda-aniversario \.fc-list-event-title::before\s*\{([^}]+)\}/);
assert.ok(css, 'icone nas visoes de grade e lista');
assert.match(css[1], /content:\s*"\\f00f"/);
assert.match(css[1], /font-family:\s*tabler-icons/);
assert.doesNotMatch(css[1], /(?:background|border|pointer-events|position|url\s*\()/);
console.log('OK icone local nas visoes de grade e lista, sem alterar fundo ou interacao');
console.log('OK (3 verificacoes JavaScript)');
