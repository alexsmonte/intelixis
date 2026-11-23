'use strict';
// Testa o renderizador real do autocomplete com DOM simulado (sem browser externo).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const filename = process.env.AGENDA_TEMPLATE || path.resolve(__dirname, '../../templates/Agendamentos/index.php');
const source = fs.readFileSync(filename, 'utf8');
const match = source.match(/\$\.ui\.autocomplete\.prototype\._renderItem = function \(ul, item\) \{[\s\S]*?\n        \};/);
assert.ok(match, 'renderizador do autocomplete encontrado no template');
function $(tag) {
  assert.match(tag, /^<(li|table|tr|td|img|br)>$/, 'Somente criar elementos DOM conhecidos');
  const node = {tag:tag.slice(1,-1),children:[], attributes:{}, textValue:null, classes:[],
    addClass(v) {this.classes.push(v); return this;},
    attr(v) { Object.assign(this.attributes,v); return this;},
    css() { return this; },
    text(v) {this.textValue=v; return this;},
    append(...children) {this.children.push(...children); return this;},
    appendTo(parent) { parent.push(this); return this; },
    data(k,v) {this.dataKey=k;this.dataValue=v;return this;}
  };
  return node;
}
$.ui={autocomplete:{prototype:{}}};
const context={ $, document:{createTextNode(v){return {tag:'#text',textValue:v,children:[]};}} };
// O PHP so e expandido pelo servidor: simular URLs ja renderizadas no teste JS.
vm.runInNewContext(match[0].replace(/<\?=[\s\S]*?\?>/g, '/img/'),context,{filename});
const malicious='<img src=x onerror=alert(1)><script>alert(2)</script>';
const targets=[];
const rendered=$.ui.autocomplete.prototype._renderItem(targets,{value:malicious,aniversario:true,avatar:'../../malicioso.png'});
assert.equal(targets.length,1);
function flatten(node) {return [node,...(node.children||[]).flatMap(flatten)];}
const children=flatten(rendered);
const label=children.find(x=>x.tag==='td'&&x.textValue===malicious);
assert.ok(label,'Nome malicioso precisa permanecer texto literal, sem interpretacao como HTML');
assert.equal(children.filter(x=>x.tag==='script').length,0,'Nenhum elemento de script criado');
const image=children.find(x=>x.tag==='img');
assert.ok(image,'Avatar exibido');
assert.ok(image.attributes.src.endsWith('usuario-padrao.png'),'Avatar com traversal usa imagem padrao');
assert.ok(children.some(x=>x.tag==='#text'&&x.textValue==='Feliz aniversário!!!'),'Mensagem de aniversario preservada');
console.log('OK: autocomplete apresenta nome como texto seguro e preserva avatar/aniversario.');
