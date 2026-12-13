'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const fonte = fs.readFileSync(path.resolve(__dirname, '../../templates/Agendamentos/index.php'), 'utf8');
const inicio = fonte.indexOf('        // HOM-006-I3:');
const fim = fonte.indexOf('    });\n\n    document.addEventListener("show.bs.modal"', inicio);
assert.ok(inicio >= 0 && fim > inicio);
const codigo = fonte.slice(inicio, fim).replace(/<\?=[\s\S]*?\?>/g, '/mock');
function ambiente() {
    const eventos = {}, pedidos = [], avisos = [];
    const form = {dataset: {pacienteOriginal: ''}};
    const campos = {};
    for (const seletor of ['#titulo', '#cliente-id', '#frmAgendarConsulta', '#mdlAgendamento']) {
        campos[seletor] = {valor: '', 0: form, fechamentos: 0, dados: {},
            val(v) { if (arguments.length) { this.valor = v; return this; } return this.valor; },
            autocomplete(v) { if (v === 'close') this.fechamentos++; else this.config = v; return this; },
            on(ev, fn) { eventos[seletor + ':' + ev] = fn; return this; },
            data(k,v) { if (arguments.length === 2) this.dados[k] = v; return this.dados[k]; }
        };
    }
    const $ = seletor => campos[seletor];
    $.ajax = opts => pedidos.push(opts);
    $.ui = {autocomplete: {prototype: {}}};
    const document = {addEventListener(ev, fn) { eventos[ev] = fn; }};
    const Swal = {fire(v) { avisos.push(v); }};
    new Function('$','document','Swal',codigo)($,document,Swal);
    const titulo = campos['#titulo'], id = campos['#cliente-id'];
    const config = titulo.config;
    return {form,titulo,id,config,pedidos,avisos,
        validar: campos['#frmAgendarConsulta'].dados.intelixisPacienteValidar,
        selecionar(i,v) {return config.select({}, {item:{id:i,value:v}});},
        digitar(v) {titulo.val(v); eventos['#titulo:input']();},
        buscar(v) {const resultados=[];config.source({term:v}, r=>resultados.push(r));return resultados;},
        evento(ev) { eventos[ev](); }};
}
let a = ambiente();
a.selecionar(11,'Maria Silva'); assert.equal(a.id.val(),'11'); assert.equal(a.titulo.val(),'Maria Silva');
a.digitar('João'); assert.equal(a.id.val(),''); assert.equal(a.titulo.val(),'João'); assert.equal(a.validar(),true);
console.log('OK digitacao manual desvincula paciente e permite novo avulso');
a.selecionar(22,'João Santos'); assert.equal(a.id.val(),'22'); assert.equal(a.titulo.val(),'João Santos'); assert.equal(a.config.focus(),false);
console.log('OK nova selecao vincula paciente correto; foco nao modifica texto');
a.form.dataset.pacienteOriginal='22'; a.digitar('Outro'); assert.equal(a.validar(),false); assert.equal(a.avisos.length,1);
a.selecionar(33,'Outro Paciente'); assert.equal(a.validar(),true);
a.form.dataset.pacienteOriginal=''; a.digitar('Avulso'); assert.equal(a.validar(),true);
assert.match(fonte,/formAgendar\.dataset\.pacienteOriginal = String\(dados\.cliente_id \|\| ''\)/);
assert.match(fonte,/const validarPaciente = \$form\.data\('intelixisPacienteValidar'\);\s*if \(typeof validarPaciente === 'function' && !validarPaciente\(\)\) return false;/);
console.log('OK edicao vinculada exige selecao; novo formulario nao herda restricao');
a=ambiente(); let r=a.buscar('ana+teste & nome'); assert.deepEqual(a.pedidos[0].data,{termo:'ana+teste & nome'});
a.pedidos[0].success([{id:1,label:'Ana',aniversario:true,foto:true},null,{id:'bad',label:'Outro'},{id:2,label:''}]);
assert.deepEqual(r,[[{id:'1',value:'Ana',aniversario:true,foto:true}]]);
console.log('OK parametros codificados pelo jQuery e resposta validada');
a=ambiente(); let antiga=a.buscar('Maria'); a.digitar('João'); a.pedidos[0].success([{id:1,label:'Maria'}]); assert.deepEqual(antiga,[[]]);
let nova=a.buscar('João'); a.pedidos[1].success([{id:2,label:'João'}]); assert.equal(nova[0][0].id,'2');
console.log('OK resposta antiga nao aparece apos digitacao');
for (const ev of ['#frmAgendarConsulta:intelixis:sugestoes-reset','#mdlAgendamento:hidden.bs.modal','intelixis:cliente-criado']) {
    a=ambiente(); r=a.buscar('Maria'); a.id.val('99'); a.titulo.val('Paciente criado'); a.evento(ev);
    a.pedidos[0].success([{id:1,label:'Maria'}]); assert.deepEqual(r,[[]]); assert.equal(a.id.val(),'99'); assert.equal(a.titulo.val(),'Paciente criado');
}
console.log('OK reset, fechamento e cadastro rapido invalidam respostas sem apagar selecao');
a=ambiente(); r=a.buscar('Ana'); a.pedidos[0].error(); assert.deepEqual(r,[[]]);
r=a.buscar('Ana'); a.pedidos[1].success({error:'invalido'}); assert.deepEqual(r,[[]]);
console.log('OK erro HTTP e resposta malformada encerram consulta');
console.log('OK (7 verificacoes JavaScript)');
