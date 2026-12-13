'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const fonte = fs.readFileSync(path.resolve(__dirname, '../../templates/Agendamentos/index.php'), 'utf8');
function trecho(a,b) {
    const i = fonte.indexOf(a), j = fonte.indexOf(b,i);
    assert.ok(i >= 0 && j > i);
    return fonte.slice(i,j).replace(/<\?=[\s\S]*?\?>/g,'mock');
}
const helpers = trecho('        // HOM-006-H4: mensagens','        function carregarEventos(');
const formulario = trecho('        // HOM-006-H4: uma gravacao','        (function () {');
function ambiente() {
    const requests=[], dialogs=[], handlers={}, feedback=[];
    let disabled=false, closed=0, refresh=0, reverted=0, confirm=true;
    const payload=[{name:'id',value:'123'},{name:'titulo',value:'Paciente'},{name:'liberado',value:''},{name:'retorno[data_inicio]',value:'2030-06-10'}];
    const input={name:'titulo'};
    const selection={length:1,addClass(){return this;},closest(){return {length:0};},last(){return this;},after(node){feedback.push(node.value);}};
    const form={find(sel){if(sel===':input')return {filter(fn){return fn.call(input)?selection:{length:0};}};return {removeClass(){},remove(){}};},data(){},serializeArray(){return payload.map(x=>({...x}));},on(ev,fn){handlers[ev]=fn;},submit(){handlers.submit.call(form,{preventDefault(){}});}};
    const $=arg=>{
        if(arg==='<div>')return {addClass(){return this;},text(value){this.value=value;return this;}};
        if(arg==='.btn-salvar-agendamento')return {prop(k,v){disabled=v;}};
        return form;
    };
    $.ajax=opts=>requests.push(opts);
    const Swal={fire(obj){assert.equal(typeof obj,'object');assert.equal(typeof obj.text,'string');assert.ok(!('html' in obj));dialogs.push(obj);return Promise.resolve({isConfirmed:confirm});}};
    const calendar={refetchEvents(){refresh++;}};
    const mdlAgendamento={hide(){closed++;}};
    const salvarAgendamento={addEventListener(ev,fn){handlers.click=fn;}};
    const api=new Function('$','Swal','calendar','mdlAgendamento','salvarAgendamento','prepararTerminoEdicao','idPersistido','intervaloCalendario','toNullInt',helpers+formulario+'\nreturn {salvarEventAgendamento};')($,Swal,calendar,mdlAgendamento,salvarAgendamento,()=>true,e=>e.id,()=>({data_inicio:'2030-06-10',hora_inicio:'09:00',data_fim:'2030-06-10',hora_fim:'10:00'}),v=>v??null);
    return {requests,dialogs,feedback,payload,submit:()=>form.submit(),setConfirm:v=>confirm=v,disabled:()=>disabled,closed:()=>closed,refresh:()=>refresh,reverted:()=>reverted,hideBlocked(){let blocked=false;handlers['hide.bs.modal']({preventDefault(){blocked=true;}});return blocked;},move:()=>api.salvarEventAgendamento({event:{id:'123',title:'Paciente',extendedProps:{}},revert(){reverted++;}})};
}
(async()=>{
    let a=ambiente();a.submit();a.submit();assert.equal(a.requests.length,1);assert.equal(a.disabled(),true);assert.equal(a.hideBlocked(),true);a.requests[0].success({success:true});assert.equal(a.closed(),1);assert.equal(a.refresh(),1);assert.equal(a.disabled(),false);console.log('OK sucesso e bloqueio de submit duplicado');
    a=ambiente();a.submit();a.requests[0].error({status:422,responseJSON:{success:false,errors:{titulo:'<img onerror=evil>', 'campo"]':{regra:'<script>evil</script>'}}}});assert.equal(a.feedback[0],'<img onerror=evil>');assert.match(a.dialogs[0].text,/<script>/);assert.equal(a.closed(),0);assert.equal(a.disabled(),false);console.log('OK HTTP 422 e mensagens como texto seguro');
    a=ambiente();a.submit();a.requests[0].success({success:false,errors:{retorno:{data_inicio:{regra:'Data inválida'}}}});assert.match(a.dialogs[0].text,/Data inválida/);assert.equal(a.closed(),0);assert.equal(a.disabled(),false);console.log('OK validacao aninhada em HTTP 200');
    for(const raw of [null,'<html>',{},'null']){a=ambiente();a.submit();a.requests[0].success(raw);assert.equal(a.closed(),0);assert.equal(a.disabled(),false);}console.log('OK respostas inesperadas recuperam formulario');
    a=ambiente();a.submit();a.requests[0].error({status:500,responseJSON:{success:false,message:'SQL segredo'},responseText:'segredo'});assert.doesNotMatch(a.dialogs[0].text,/segredo/);assert.equal(a.disabled(),false);assert.equal(a.closed(),0);console.log('OK falha 500 nao divulga detalhes');
    a=ambiente();a.setConfirm(false);a.submit();a.requests[0].success({success:false,error_code:2});await Promise.resolve();assert.equal(a.requests.length,1);assert.equal(a.disabled(),false);assert.equal(a.closed(),0);console.log('OK cancelar liberacao preserva formulario');
    a=ambiente();a.submit();a.requests[0].success({success:false,error_code:2});a.payload[1].value='Outro';await Promise.resolve();const dados=a.requests[1].data;assert.equal(dados.find(x=>x.name==='titulo').value,'Paciente');assert.deepEqual(dados.filter(x=>x.name==='liberado'),[{name:'liberado',value:'true'}]);assert.equal(dados.find(x=>x.name==='retorno[data_inicio]').value,'2030-06-10');a.requests[1].success({success:false,error_code:2});assert.equal(a.requests.length,2);assert.equal(a.disabled(),false);assert.equal(a.closed(),0);console.log('OK liberacao reenvia lote original uma unica vez');
    a=ambiente();a.submit();a.requests[0].success({success:false,error_code:2});await Promise.resolve();a.requests[1].error({status:0});assert.equal(a.disabled(),false);assert.equal(a.closed(),0);a.submit();assert.deepEqual(a.requests[2].data.filter(x=>x.name==='liberado'),[{name:'liberado',value:'false'}]);console.log('OK falha no reenvio nao herda liberacao');
    a=ambiente();a.move();a.requests[0].success({success:false,errors:{titulo:'<b>erro</b>'}});assert.equal(a.reverted(),1);assert.match(a.dialogs[0].text,/<b>/);a=ambiente();a.move();a.requests[0].error({status:500,responseText:'SQL segredo'});assert.equal(a.reverted(),1);assert.doesNotMatch(a.dialogs[0].text,/segredo/);console.log('OK movimentacao rejeitada reverte sem divulgar detalhes');
    a=ambiente();a.setConfirm(false);a.move();a.requests[0].success({success:false,error_code:2});await Promise.resolve();assert.equal(a.reverted(),1);assert.equal(a.requests.length,1);console.log('OK cancelamento do resize reverte evento');
    assert.match(fonte,/h\(\$dadosStatus->nome\)/);assert.match(fonte,/form-check-status-<\?= \(int\)\$dadosStatus->id \?>/);assert.match(fonte,/preg_match\('\/\\A#\(\?:\[0-9a-fA-F\]\{3\}\|\[0-9a-fA-F\]\{6\}\)\\z\/'/);assert.doesNotMatch(fonte,/console\.(log|error)\(/);console.log('OK escape de status, cor restrita e ausencia de logs no template');
    console.log('OK (11 verificacoes JavaScript)');
})().catch(e=>{console.error(e);process.exitCode=1;});
