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
    one(event, fn) { this.once = {event, fn}; return this; },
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
vm.runInNewContext(match[0].replace(/<\?=[\s\S]*?\?>/g, php => php.includes("'action' => 'foto'") ? '/painel/clientes/foto' : '/img/profile/'),context,{filename});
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

function imagem(item) {
  return flatten($.ui.autocomplete.prototype._renderItem([], {value:'Paciente', ...item})).find(x => x.tag === 'img');
}
const foto = imagem({id:'97101', foto:true, avatar:'https://externo.invalid/foto.jpg'});
assert.equal(foto.attributes.src, '/painel/clientes/foto/97101');
assert.equal(foto.once.event, 'error');
console.log('OK foto usa somente rota protegida e ID do paciente');
for (const item of [{id:'97101',foto:false}, {id:'97101',foto:'true'}, {id:'97101'}, {id:'97101',foto:1}]) {
  const img = imagem(item);
  assert.ok(img.attributes.src.endsWith('usuario-padrao.png'));
  assert.equal(img.once, undefined);
}
console.log('OK sem foto ou flag invalida utiliza avatar padrao');
for (const id of ['../97101', '1?x=2', 'https://externo.invalid', '0', '', null, '1/2', [97101], {}, 1.5, -1]) {
  const img = imagem({id,foto:true});
  assert.ok(img.attributes.src.endsWith('usuario-padrao.png'));
  assert.equal(img.once, undefined);
}
console.log('OK identificador invalido nao gera URL de fotografia');
const elemento = {src: foto.attributes.src};
foto.once.fn.call(elemento);
assert.ok(elemento.src.endsWith('usuario-padrao.png'));
console.log('OK erro de carregamento usa fallback de uma tentativa');
