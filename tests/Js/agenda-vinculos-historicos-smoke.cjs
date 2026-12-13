'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const fonte = fs.readFileSync(path.resolve(__dirname, '../../templates/Agendamentos/index.php'), 'utf8');
const inicio = fonte.indexOf('        function prepararVinculosHistoricos(');
const fim = fonte.indexOf('        var calendarSelect', inicio);
assert.ok(inicio >= 0 && fim > inicio);
function elemento(tag) {
    return {tag, children: [], attrs: {}, value: '', textContent: '',
        setAttribute(k,v) {this.attrs[k]=v;},
        append(...els) {for(const el of els) {el.parent=this; this.children.push(el);}},
        remove() {this.parent.children=this.parent.children.filter(el=>el!==this);},
        get options() {return this.children;}
    };
}
const campos = ['profissional_id','servico_id','local_id','convenio_id'];
const selects = Object.fromEntries(campos.map(c=>[c,elemento('select')]));
for(const el of Object.values(selects)) {const opt=elemento('option'); opt.value='1'; el.append(opt);}
const status=elemento('div'); const radio=elemento('input'); radio.value='1'; radio.name='statu_id'; status.append(radio);
function todos() {function lista(el) {return [el,...el.children.flatMap(lista)];} return [...Object.values(selects),status].flatMap(lista);}
const form={elements:selects,querySelector:()=>status,querySelectorAll(sel) {return todos().filter(el=>sel.startsWith('[')?Object.hasOwn(el.attrs,'data-vinculo-historico'):el.tag==='input'&&el.name==='statu_id');}};
const preparar=new Function('document',fonte.slice(inicio,fim)+'\nreturn prepararVinculosHistoricos;')({createElement:elemento});
const texto='<img src=x onerror=alert(1)>';
preparar(form,Object.fromEntries([...campos,'statu_id'].map(c=>[c,{id:9,nome:texto}])));
for(const c of campos) {assert.equal(selects[c].options[1].value,'9'); assert.equal(selects[c].options[1].textContent,texto+' (histórico)');}
assert.equal(form.querySelectorAll('input[name="statu_id"]').at(-1).value,'9');
assert.equal(todos().find(el=>el.tag==='label').textContent,texto+' (histórico)');
console.log('OK vinculos historicos e status como texto seguro');
preparar(form,null);
assert.ok(campos.every(c=>selects[c].options.length===1)); assert.equal(status.children.length,1);
console.log('OK novo agendamento nao herda vinculos historicos');
preparar(form,{profissional_id:{id:1,nome:'Ativo'},statu_id:{id:1,nome:'Ativo'},local_id:{id:'x',nome:'Invalido'}});
assert.ok(campos.every(c=>selects[c].options.length===1)); assert.equal(status.children.length,1);
assert.match(fonte,/prepararVinculosHistoricos\(formAgendar, id \? info.event\?\.extendedProps\?\.vinculos_historicos : null\)/);
assert.match(fonte,/<select class="form-select" id="filtrar-convenio">[\s\S]*?<option value="<\?= h\(\$id\) \?>">/);
console.log('OK sem duplicacao de ativos; filtro convenio usa id');
console.log('OK (3 verificacoes JavaScript)');
