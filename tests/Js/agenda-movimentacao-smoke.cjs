'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const fonte = fs.readFileSync(path.join(root, 'templates/Agendamentos/index.php'), 'utf8');
const controller = fs.readFileSync(path.join(root, 'src/Controller/AgendamentosController.php'), 'utf8');
const inicio = fonte.indexOf('        // HOM-006-H2:');
const fim = fonte.indexOf('        function carregarEventos(', inicio);
assert.ok(inicio >= 0 && fim > inicio);
// PHP inline substituido apenas para executar os callbacks reais com AJAX simulado.
const trecho = fonte.slice(inicio, fim).replace(/<\?=[\s\S]*?\?>/g, 'mock');
function moment(valor) {
    let d = new Date(typeof valor === 'string' && !/Z$/.test(valor) ? valor + 'Z' : valor);
    return {
        format: fmt => Number.isNaN(+d) ? 'Invalid date' : fmt === 'HH:mm' ? d.toISOString().slice(11,16) : d.toISOString().slice(0,10),
        diff: (outro, unidade) => (+d - outro.valueOf()) / 60000,
        add(minutos) { d = new Date(+d + minutos * 60000); return this; },
        isValid: () => !Number.isNaN(+d), valueOf: () => +d
    };
}
moment.utc = moment;
const campos = ['id', 'titulo', 'data_inicio', 'hora_inicio', 'data_fim', 'hora_fim', 'cliente_id', 'profissional_id', 'servico_id', 'local_id', 'convenio_id', 'descricao'];
function ambiente() {
    const elements = Object.fromEntries(campos.map(c => [c,{value:'',disabled:false}]));
    const form = { elements, dataset:{}, reset(){ for(const c of Object.values(elements)) c.value=''; }, querySelectorAll(){ return []; } };
    const pedidos = [], dialogos = []; let refresh = 0, reversoes = 0;
    const $ = () => ({prop(){}, trigger(){}, html(){}, hide(){}});
    $.ajax = options => pedidos.push(options);
    const Swal = {fire(...args){dialogos.push(args); return Promise.resolve({isConfirmed:true});}};
    const calendar = {refetchEvents(){refresh++;}};
    const mdlAgendamento = {show(){}};
    const document = {getElementById:()=>form};
    const toNullInt = v => v === '' || v == null ? null : Number(v);
    const api = new Function('moment','$','document','mdlAgendamento','Swal','calendar','toNullInt', trecho + '\nreturn {calendarSelect,salvarEventAgendamento,prepararTerminoEdicao};')(moment,$,document,mdlAgendamento,Swal,calendar,toNullInt);
    const evento = (id='123', tipo='agendado') => ({event:{id,start:'2030-06-10T23:30:00',end:'2030-06-11T01:00:00',title:'Paciente',extendedProps:{tipo,cliente_id:1,profissional_id:2,servico_id:3,local_id:4,convenio_id:5,statu_id:1,descricao:'Preservar',liberado:true}},revert(){reversoes++;}});
    return { ...api,form,pedidos,dialogos,evento,refresh:()=>refresh,reversoes:()=>reversoes };
}
(async()=>{
    let a=ambiente();
    assert.match(fonte,/control\('data_fim', \['type' => 'hidden', 'disabled' => true/);
    assert.match(fonte,/control\('hora_fim', \['type' => 'hidden', 'disabled' => true/);
    a.calendarSelect('select',{startStr:'2030-06-10T09:00:00',endStr:'2030-06-10T09:30:00'});
    assert.equal(a.form.elements.id.value,'');
    assert.equal(a.prepararTerminoEdicao(a.form),true);
    assert.equal(a.form.elements.data_fim.disabled,true);
    assert.equal(a.form.elements.hora_fim.disabled,true);
    console.log('OK novo: somente inicio; termino omitido');
    a.calendarSelect('eventClick',a.evento());
    assert.equal(a.prepararTerminoEdicao(a.form),true);
    assert.equal(a.form.elements.data_fim.disabled,false);
    assert.equal(a.form.elements.data_fim.value,'2030-06-11');
    assert.equal(a.form.elements.hora_fim.value,'01:00');
    assert.equal(a.form.elements.descricao.value,'Preservar');
    a.form.elements.hora_inicio.value='22:00';
    assert.equal(a.prepararTerminoEdicao(a.form),true);
    assert.equal(a.form.elements.data_fim.value,'2030-06-10');
    assert.equal(a.form.elements.hora_fim.value,'23:30');
    console.log('OK edicao: preserva 90 minutos e data final');
    a.calendarSelect('eventClick',a.evento('disp-1','disponivel'));
    assert.equal(a.form.elements.id.value,'');
    assert.equal(a.form.elements.hora_fim.disabled,true);
    a.salvarEventAgendamento(a.evento('disp-1','disponivel'));
    assert.equal(a.pedidos.length,0); assert.equal(a.reversoes(),1);
    assert.match(fonte,/editable: false,\s*startEditable: false,\s*durationEditable: false,\s*className: 'fc-event-disponivel'/);
    console.log('OK disponibilidade nao pode ser arrastada');
    a=ambiente(); a.salvarEventAgendamento(a.evento());
    const p=a.pedidos[0];
    assert.equal(p.data.id,'123'); assert.equal(p.data.agendamento_id,undefined);
    assert.equal(p.data.data_inicio,'2030-06-10'); assert.equal(p.data.data_fim,'2030-06-11');
    assert.equal(p.data.hora_fim,'01:00'); assert.equal(p.data.descricao,'Preservar');
    assert.equal(p.data.liberado,false);
    p.success({success:true}); assert.equal(a.refresh(),1);
    console.log('OK drag/resize: id, fim civil, descricao, atualizacao do calendario');
    a=ambiente(); a.salvarEventAgendamento(a.evento()); a.pedidos[0].success({success:false,error_code:2});
    await Promise.resolve();
    assert.equal(a.pedidos[1].data.id,'123'); assert.equal(a.pedidos[1].data.liberado,'true');
    a.pedidos[1].success({success:true}); assert.equal(a.refresh(),1);
    console.log('OK liberacao exige confirmacao e preserva id');
    assert.ok(controller.includes('$agenda[$chave]["descricao"] = $agendamento->descricao;'));
    assert.match(fonte,/if \(!prepararTerminoEdicao\(this\)\)/);
    console.log('OK descricao fornecida pela API e termino preparado antes do submit');
    console.log('OK (6 verificacoes JavaScript)');
})().catch(e=>{ console.error(e); process.exitCode=1; });
