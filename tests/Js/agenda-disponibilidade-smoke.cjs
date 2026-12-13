'use strict';

// HOM-006-E9.1D.3: executa os callbacks reais dos templates com Fetch e DOM simulados.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const mensagem = 'Configure o intervalo de atendimento nas configurações do estabelecimento.';
const generica = 'Não foi possível consultar os horários.';
const agendado = { title: 'Atendimento existente', extendedProps: { tipo: 'agendado' } };
const horario = { dia: '2030-06-10', data_fim: '2030-06-10', horario_inicio: '09:00', horario_fim: '10:00' };

function criarAmbiente(tipo) {
    const agenda = tipo === 'agenda';
    const arquivo = agenda ? 'templates/Agendamentos/index.php' : 'templates/Horarios/agendamentos.php';
    const fonte = fs.readFileSync(path.join(root, arquivo), 'utf8');
    const inicio = fonte.indexOf('// Uma mensagem por calendario, sem interromper o agendamento manual.');
    assert.ok(inicio >= 0, arquivo);
    const fim = agenda ? fonte.indexOf('} catch (e)', inicio) : fonte.indexOf('.finally(() => document.getElementById(\'loading2\').classList.add(\'d-none\'));', inicio);
    assert.ok(fim > inicio, arquivo);
    const trecho = fonte.slice(inicio, agenda ? fim : fonte.indexOf(';', fim) + 1)
        .replace(/fetch\((?:'\s*)?<\?=[\s\S]*?\?>(?:\s*')?,\s*\{/, "fetch('mock', {");
    const elementos = new Map();
    const documento = {
        getElementById: id => elementos.get(id) || null,
        createElement: () => ({ id: '', dataset: {}, hidden: false, setAttribute() {} }),
    };
    elementos.set('loading2', { classList: { add() {} } });
    const calendario = { el: { before: el => { assert.ok(!elementos.has(el.id)); elementos.set(el.id, el); } } };
    const executar = new Function('document', 'calendar', 'calendar2', 'fetch', 'fd', '$', 'formData', 'csrfToken', 'debugInfo2', 'eventosAgendados', 'successCallback', 'failureCallback', 'console', trecho);
    const pendentes = [];
    function iniciar() {
        const resultado = { sucesso: [], falhas: [] };
        executar(documento, calendario, calendario,
            () => new Promise((resolve, reject) => pendentes.push({ resolve, reject })), {},
            () => ({ attr: () => 'csrf' }), {}, 'csrf', { textContent: '' }, [agendado],
            eventos => resultado.sucesso.push(eventos), err => resultado.falhas.push(err), { error() {} });
        return resultado;
    }
    return { iniciar, pendentes, aviso: () => elementos.get('aviso-disponibilidade-' + tipo) };
}
// FullCalendar usa fim exclusivo; a consulta PostgreSQL usa datas inclusivas.
// O servidor, e nao o relogio do navegador, recorta o passado (DEC-006-80).
function conferirPeriodo(tipo, inicio, fimExclusivo, fimInclusivo) {
    const agenda = tipo === 'agenda';
    const arquivo = agenda ? 'templates/Agendamentos/index.php' : 'templates/Horarios/agendamentos.php';
    const fonte = fs.readFileSync(path.join(root, arquivo), 'utf8');
    const comeco = fonte.indexOf(agenda ? '// garantir datas em formato YYYY-MM-DD' : '// Disponíveis via AJAX');
    const final = fonte.indexOf('// Uma mensagem por calendario, sem interromper o agendamento manual.', comeco);
    assert.ok(comeco >= 0 && final > comeco, arquivo);
    const montar = new Function('fetchInfo', 'FormData', 'profissional', 'servico', 'convenio', 'local', 'filtros', 'Date',
        fonte.slice(comeco, final) + (agenda ? '\nreturn fd;' : '\nreturn formData;'));
    class Formulario {
        constructor() { this.campos = new Map(); }
        append(chave, valor) { this.campos.set(chave, valor); }
    }
    class Relogio extends Date {
        constructor(...args) { super(...(args.length ? args : ['2026-12-10T21:00:00Z'])); }
        static now() { return Date.parse('2026-12-10T21:00:00Z'); }
    }
    const filtros = { profissional_id: '11', servico_id: '22', convenio_id: '33', local_id: '44' };
    const { campos } = montar({ startStr: inicio + 'T00:00:00-04:00', endStr: fimExclusivo + 'T00:00:00-04:00' },
        Formulario, '11', '22', '33', '44', filtros, Relogio);
    assert.deepEqual(Object.fromEntries(campos), {
        ...filtros, data_inicio: inicio, data_fim: fimInclusivo,
    });
}

const tick = () => new Promise(resolve => setImmediate(resolve));
async function responder(pendente, status, dados) {
    pendente.resolve({ status, ok: status >= 200 && status < 300, json: async () => dados });
    await tick();
}
function conferirExistentes(tipo, resultado) {
    assert.equal(resultado.falhas.length, 0);
    assert.deepEqual(resultado.sucesso, [tipo === 'agenda' ? [] : [agendado]]);
}
(async () => {
    let total = 0;
    const periodos = [
        ['semana', '2030-06-10', '2030-06-17', '2030-06-16'],
        ['mes', '2030-07-01', '2030-08-01', '2030-07-31'],
        ['dia', '2030-06-10', '2030-06-11', '2030-06-10'],
        ['passado e futuro', '2026-12-07', '2026-12-14', '2026-12-13'],
        ['passado integral', '2026-12-01', '2026-12-08', '2026-12-07'],
    ];
    let falhasPeriodo = 0;
    for (const tipo of ['agenda', 'horarios']) {
        for (const [nome, inicio, fimExclusivo, fimInclusivo] of periodos) {
            try {
                conferirPeriodo(tipo, inicio, fimExclusivo, fimInclusivo);
                console.log(`OK ${tipo}: periodo ${nome}`); total++;
            } catch (err) {
                console.error(`FAIL ${tipo}: periodo ${nome}: ${err.message}`); falhasPeriodo++;
            }
        }
    }
    for (const tipo of ['agenda', 'horarios']) {
        const ambiente = criarAmbiente(tipo);
        let r = ambiente.iniciar();
        await responder(ambiente.pendentes.shift(), 422, { success: false, error: mensagem, horarios: [] });
        assert.equal(ambiente.aviso().textContent, mensagem);
        assert.equal(ambiente.aviso().hidden, false);
        conferirExistentes(tipo, r); total++;

        r = ambiente.iniciar();
        await responder(ambiente.pendentes.shift(), 200, { success: true, horarios: [] });
        assert.equal(ambiente.aviso().hidden, true);
        conferirExistentes(tipo, r); total++;

        r = ambiente.iniciar();
        await responder(ambiente.pendentes.shift(), 200, { success: true, horarios: [horario] });
        assert.equal(ambiente.aviso().hidden, true);
        assert.equal(r.sucesso.length, 1);
        assert.equal(r.sucesso[0].length, tipo === 'agenda' ? 1 : 2);
        assert.equal(r.sucesso[0].at(-1).start, '2030-06-10T09:00:00');
        assert.equal(r.sucesso[0].at(-1).end, '2030-06-10T10:00:00'); total++;

        r = ambiente.iniciar();
        await responder(ambiente.pendentes.shift(), 500, { success: false, error: 'Detalhe interno', horarios: [] });
        assert.equal(ambiente.aviso().textContent, generica);
        conferirExistentes(tipo, r); total++;

        r = ambiente.iniciar();
        ambiente.pendentes.shift().reject(new Error('Rede indisponível'));
        await tick();
        assert.equal(ambiente.aviso().textContent, generica);
        if (tipo === 'agenda') { assert.equal(r.falhas.length, 1); assert.equal(r.sucesso.length, 0); }
        else conferirExistentes(tipo, r);
        total++;

        ambiente.iniciar(); ambiente.iniciar();
        const antiga = ambiente.pendentes.shift();
        await responder(ambiente.pendentes.shift(), 200, { success: true, horarios: [] });
        await responder(antiga, 422, { success: false, error: mensagem, horarios: [] });
        assert.equal(ambiente.aviso().hidden, true); total++;
        console.log(`OK ${tipo}: 6 cenários de disponibilidade`);
        if (tipo === 'agenda') {
            const vinculos = { profissional_id: 11, servico_id: 22, local_id: null, convenio_id: 44 };
            r = ambiente.iniciar();
            await responder(ambiente.pendentes.shift(), 200, { success: true, vinculos, horarios: [
                { dia: '2030-06-10', data_fim: '2030-06-11', horario_inicio: '23:30', horario_fim: '00:00' },
                { dia: '2030-06-10', data_fim: '2030-06-12', horario_inicio: '23:30', horario_fim: '00:00' }
            ] });
            assert.equal(r.sucesso.length, 1);
            const [noturno, longo] = r.sucesso[0];
            assert.equal(noturno.start, '2030-06-10T23:30:00');
            assert.equal(noturno.end, '2030-06-11T00:00:00');
            assert.equal(longo.end, '2030-06-12T00:00:00');
            assert.equal(noturno.editable, false);
            for (const [campo, valor] of Object.entries(vinculos)) assert.equal(noturno.extendedProps[campo], valor);
            console.log('OK agenda: data final civil e vinculos da consulta'); total++;
        }
    }
    if (falhasPeriodo) {
        console.error(`FAIL (${total} verificações aprovadas; ${falhasPeriodo} falhas de período)`);
        process.exitCode = 1;
    } else {
        console.log(`OK (${total} verificações JavaScript)`);
    }
})().catch(err => { console.error(err); process.exitCode = 1; });
