const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const fonte = fs.readFileSync(path.join(__dirname, '../../templates/Agendamentos/index.php'), 'utf8');
function trecho(inicio, fim) {
    const a = fonte.indexOf(inicio), b = fonte.indexOf(fim, a);
    assert.ok(a >= 0 && b > a, inicio);
    return fonte.slice(a, b);
}
const estado = trecho('const camposBusca =', 'var calendar = new FullCalendar.Calendar');
const consulta = trecho('function carregarEventos(', '// DEC-099:')
    .replace(/<\?=[\s\S]*?\?>/, '/agendamentos/view');
const disponibilidade = trecho('var { profissional, servico, convenio, local } = disponibilidadeAplicada;', '// Uma mensagem por calendario');
const eventos = [];
const elementos = new Map();
const handlers = new Map();
for (const id of ['buscar-profissional','buscar-servicos','buscar-convenios','buscar-local','buscar-titulo',
    'filtrar-profissional','filtrar-servico','filtrar-convenio','filtrar-local','btnAplicarFiltros','btnLimparFiltros','buscar','limpar']) {
    const multiple = id.startsWith('buscar-') && id !== 'buscar-titulo';
    elementos.set(id, { id, multiple, valor: multiple ? [] : '', classList: { contains: c => multiple && c === 'selectpicker' },
        addEventListener: (_, fn) => handlers.set(id, fn) });
}
let refreshes = 0;
function $(el) {
    if (typeof el === 'string') el = elementos.get(el.slice(1));
    assert.ok(el);
    return { val(...args) { if (args.length) { el.valor = args[0]; return this; } return el.valor; },
        click(fn) { handlers.set(el.id, fn); }, selectpicker(acao) { assert.equal(acao, 'refresh'); refreshes++; } };
}
const document = { getElementById: id => elementos.get(id) };
const calendar = { refetchEvents() { eventos.push('refetch'); } };
const mdlBusca = { hide() { eventos.push('hide-busca'); } };
const mdlFiltrar = { hide() { eventos.push('hide-filtro'); } };
const requests = [];
const fetch = url => { requests.push(new URL(url, 'https://example.invalid').searchParams); return Promise.resolve({ json: async () => [] }); };
class FormData { constructor() { this.campos = {}; } append(k,v) { this.campos[k]=v; } }
const botoesBusca = trecho("$('#buscar').click(", "$('#dataPickerHidden').datepicker(");
const botoesFiltro = trecho('document.getElementById("btnAplicarFiltros")?.addEventListener', '\n    });');
const api = new Function('$','document','calendar','mdlBusca','mdlFiltrar','fetch','FormData',
    estado + consulta + botoesBusca + botoesFiltro + '\nreturn { carregarEventos, disponibilidade(fetchInfo) { '+ disponibilidade +'\nreturn fd.campos; } };')($,document,calendar,mdlBusca,mdlFiltrar,fetch,FormData);
const set = (id,v) => { elementos.get(id).valor = v; };
const click = id => handlers.get(id)();
function consultar(dia='2030-06-10', fim='2030-06-11') {
    const info = { startStr: dia+'T00:00:00-04:00', endStr: fim+'T00:00:00-04:00' };
    api.carregarEventos(info, () => {}, err => { throw err; });
    return { busca: Object.fromEntries(requests.at(-1)), disponibilidade: api.disponibilidade(info) };
}
let r = consultar();
assert.equal(r.busca.profissional,''); assert.equal(r.disponibilidade.profissional_id,'');
console.log('OK estado inicial independente');
set('filtrar-profissional','22'); set('filtrar-servico','33'); set('filtrar-convenio','44'); set('filtrar-local','55'); click('btnAplicarFiltros');
r=consultar(); assert.equal(r.busca.profissional,''); assert.equal(r.busca.servico,'');
assert.deepEqual(r.disponibilidade,{profissional_id:'22',servico_id:'33',convenio_id:'44',local_id:'55',data_inicio:'2030-06-10',data_fim:'2030-06-10'});
console.log('OK disponibilidade nao filtra eventos existentes');
set('buscar-profissional',['11','12']); set('buscar-servicos',['13']); set('buscar-convenios',['14']); set('buscar-local',['15']); set('buscar-titulo','Maria & Silva'); click('buscar');
r=consultar(); assert.equal(r.busca.profissional,'11,12'); assert.equal(r.busca.titulo,'Maria & Silva'); assert.equal(r.busca.servico,'13'); assert.equal(r.busca.convenio,'14'); assert.equal(r.busca.local,'15'); assert.equal(r.disponibilidade.profissional_id,'22'); assert.equal(r.disponibilidade.convenio_id,'44');
console.log('OK busca multipla nao altera disponibilidade');
set('buscar-titulo','Rascunho'); set('filtrar-profissional','99'); r=consultar('2030-07-01','2030-08-01'); assert.equal(r.busca.titulo,'Maria & Silva'); assert.equal(r.disponibilidade.profissional_id,'22'); assert.equal(r.disponibilidade.data_fim,'2030-07-31'); assert.equal(r.busca.start,'2030-07-01T00:00:00-04:00');
console.log('OK navegacao preserva filtros aplicados, sem aplicar rascunhos');
click('limpar'); r=consultar(); assert.equal(r.busca.titulo,''); assert.equal(r.busca.profissional,''); assert.equal(r.busca.local,''); assert.equal(r.disponibilidade.profissional_id,'22'); assert.equal(refreshes,4); assert.deepEqual(elementos.get('buscar-profissional').valor,[]);
console.log('OK limpar busca preserva disponibilidade e atualiza selects');
set('buscar-titulo','Joao'); click('buscar'); click('btnLimparFiltros'); r=consultar(); assert.equal(r.busca.titulo,'Joao'); for (const k of ['profissional_id','servico_id','convenio_id','local_id']) assert.equal(r.disponibilidade[k],'');
assert.equal(eventos.filter(e=>e==='refetch').length,5);
console.log('OK limpar disponibilidade preserva busca');
console.log('OK (6 verificacoes JavaScript)');
