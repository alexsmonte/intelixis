'use strict';
// HOM-006-G5: executar os callbacks reais do template com DOM/jQuery/AJAX simulados.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const fonte = fs.readFileSync(path.resolve(__dirname, '../../templates/Agendamentos/index.php'), 'utf8');
const marcador = '    $(document).ready(function () {\n        // HOM-006-G5:';
const inicio = fonte.indexOf(marcador);
assert.ok(inicio >= 0, 'Bloco G5 não encontrado');
const fim = fonte.indexOf('\n</script>', inicio);
assert.ok(fim > inicio);
const trecho = fonte.slice(inicio, fim).replace(/<\?=[\s\S]*?\?>/g, 'mock');
const executar = new Function('$', 'document', 'window', trecho);
const item = (dia = '2030-06-10', hora = '09:00', nome = 'Segunda-feira') => ({ dia, horario_inicio: hora, horario_fim: '00:00', dia_semana_nome: nome });
function ambiente() {
    const elementos = new Map(), campos = new Map(), requests = [], avisos = [], confirmacoes = [], eventosDoc = {};
    let aceitar = true, change;
    class Elemento {
        constructor(tag = '') { this.tag = tag; this.attrs = {}; this.filhos = []; this.valor = ''; this.checked = false; this.texto = ''; this.eventos = {}; this.dados = {}; }
        attr(a) { Object.assign(this.attrs, a); return this; }
        val() { return this.valor; }
        is() { return this.checked; }
        text(t) { this.texto = t; this.filhos = []; return this; }
        empty() { return this.text(''); }
        show() { this.visivel = true; return this; }
        hide() { this.visivel = false; return this; }
        addClass() { return this; }
        append(e) { this.filhos.push(e); return this; }
        data(k,v) { if (arguments.length === 1) return this.dados[k]; this.dados[k] = v; return this; }
        on(k,fn) { this.eventos[k] = fn; return this; }
        find(sel) { if (sel.includes(',')) return { on(k,fn) { change = fn; } }; return campo(sel); }
    }
    const obter = (map,k) => { if (!map.has(k)) map.set(k,new Elemento()); return map.get(k); };
    const campo = sel => obter(campos,sel);
    const el = sel => obter(elementos,sel);
    const doc = { addEventListener(k,fn) { eventosDoc[k] = fn; } };
    const $ = sel => {
        if (sel === doc) return { ready: fn => fn() };
        if (sel.startsWith('<')) return new Elemento(sel);
        if (sel.includes(',')) return { empty() { sel.split(',').forEach(k=>el(k.trim()).empty()); return this; }, hide() { sel.split(',').forEach(k=>el(k.trim()).hide()); return this; } };
        return el(sel);
    };
    $.ajax = req => requests.push(req);
    campo('input[name="data_inicio"]').valor = '2030-06-03';
    campo('input[name="hora_inicio"]').valor = '09:00';
    campo('select[name="peridos"]').valor = 'semanal';
    executar($,doc,{ alert: t => avisos.push(t), confirm: t => { confirmacoes.push(t); return aceitar; } });
    const qtd = campo('input[name="recorrencia"]');
    const retorno = campo('#chkRetorno');
    const lista = tipo => el(tipo === 'retorno' ? '#lista-retorno' : '#lista-sugestoes');
    const todos = e => [e,...e.filhos.flatMap(todos)];
    return { qtd, retorno, campo, requests, avisos, confirmacoes, lista, el, mudar: () => change(),
        responder: (req,horarios) => req.success({success:true,horarios}),
        salvar: () => el('#frmAgendarConsulta').data('intelixisSugestoesValidar')(),
        aceitar: v => aceitar=v, textos: tipo => todos(lista(tipo)).map(e=>e.texto).join(' '),
        inputs: tipo => todos(lista(tipo)).filter(e=>e.tag==='<input>').map(e=>e.attrs),
        reset: () => el('#frmAgendarConsulta').eventos['intelixis:sugestoes-reset'](),
        fechar: () => el('#mdlAgendamento').eventos['hidden.bs.modal'](),
        cliente: () => eventosDoc['intelixis:cliente-criado']() };
}
let total=0;
function teste(nome,fn) { fn(); total++; console.log('OK '+nome); }
teste('limites no campo; principal sem sugestões',()=>{const a=ambiente();assert.deepEqual(a.qtd.attrs,{min:1,max:52,step:1});assert.equal(a.salvar(),true);assert.equal(a.requests.length,0);});
teste('recorrência completa sem confirmação adicional',()=>{const a=ambiente();a.qtd.valor='2';a.mudar();a.responder(a.requests[0],[item(),item('2030-06-17')]);assert.equal(a.inputs('recorrencia').length,4);assert.equal(a.salvar(),true);assert.equal(a.confirmacoes.length,0);});
teste('parcial informa quantidade e exige confirmação',()=>{const a=ambiente();a.qtd.valor='10';a.mudar();a.responder(a.requests[0],Array.from({length:7},(_,i)=>item(`2030-06-${10+i}`)));assert.match(a.textos('recorrencia'),/7 das 10/);assert.equal(a.inputs('recorrencia').length,14);a.aceitar(false);assert.equal(a.salvar(),false);a.aceitar(true);assert.equal(a.salvar(),true);assert.equal(a.confirmacoes.length,2);});
teste('sem disponibilidade não salva silenciosamente',()=>{const a=ambiente();a.qtd.valor='3';a.mudar();a.responder(a.requests[0],[]);assert.match(a.textos('recorrencia'),/Nenhum horário/);assert.equal(a.salvar(),false);a.qtd.valor='';a.mudar();assert.equal(a.salvar(),true);});
teste('retorno usa início e delega término real ao motor',()=>{const a=ambiente();a.retorno.checked=true;a.mudar();a.responder(a.requests[0],[item('2030-06-10','23:30')]);assert.deepEqual(a.inputs('retorno'),[{type:'hidden',name:'retorno[data_inicio]',value:'2030-06-10'},{type:'hidden',name:'retorno[hora_inicio]',value:'23:30'}]);assert.equal(a.salvar(),true);});
teste('quantidade inválida não consulta',()=>{for(const q of ['53','0','2abc','2.5','-1']){const a=ambiente();a.qtd.valor=q;a.mudar();assert.equal(a.requests.length,0);assert.match(a.textos('recorrencia'),/1 a 52/);assert.equal(a.salvar(),false);}});
teste('erro 422 amigável, sem HTML nem campos ocultos',()=>{const a=ambiente();a.retorno.checked=true;a.mudar();a.requests[0].error({status:422,responseJSON:{success:false,error:'<b>Configure o prazo</b>'}});assert.equal(a.textos('retorno'),'<b>Configure o prazo</b>');assert.equal(a.inputs('retorno').length,0);assert.equal(a.salvar(),false);});
teste('erro 500 não divulga detalhes',()=>{const a=ambiente();a.qtd.valor='1';a.mudar();a.requests[0].error({status:500,responseJSON:{success:false,error:'SQL interno'}});assert.match(a.textos('recorrencia'),/Erro ao obter sugestões/);assert.equal(a.salvar(),false);});
teste('resposta antiga não substitui filtros atuais',()=>{const a=ambiente();a.qtd.valor='1';a.mudar();a.qtd.valor='2';a.mudar();a.responder(a.requests[1],[item(),item('2030-06-17')]);a.requests[0].error({status:500});assert.equal(a.inputs('recorrencia').length,4);assert.equal(a.salvar(),true);});
teste('retorno e recorrências atualizados juntos',()=>{const a=ambiente();a.qtd.valor='2';a.retorno.checked=true;a.mudar();assert.deepEqual(a.requests.map(r=>r.data.p_tipo),['retorno','recorrencia']);a.responder(a.requests[1],[item(),item('2030-06-17')]);assert.equal(a.salvar(),false);a.responder(a.requests[0],[item('2030-07-03')]);assert.equal(a.salvar(),true);assert.equal(a.inputs('retorno').length,2);});
teste('reset, fechamento e paciente criado invalidam resposta',()=>{for(const acao of ['reset','fechar','cliente']){const a=ambiente();a.qtd.valor='1';a.mudar();a[acao]();a.responder(a.requests[0],[item()]);assert.equal(a.inputs('recorrencia').length,0);assert.equal(a.salvar(),false);}});
teste('mudança sem evento não autoriza salvar sugestão antiga',()=>{const a=ambiente();a.qtd.valor='1';a.mudar();a.responder(a.requests[0],[item()]);a.campo('select[name="profissional_id"]').valor='99';assert.equal(a.salvar(),false);assert.equal(a.requests.length,2);assert.equal(a.inputs('recorrencia').length,0);});
teste('resposta malformada não cria campos ocultos',()=>{const a=ambiente();a.qtd.valor='1';a.mudar();a.responder(a.requests[0],[item('x" onclick="evil')]);assert.equal(a.inputs('recorrencia').length,0);assert.equal(a.salvar(),false);});
console.log(`OK (${total} verificações JavaScript)`);
