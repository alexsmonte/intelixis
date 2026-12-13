<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006d')]
class AgendamentosDuracaoHom006Test extends Hom003Base
{
    private function banco(): Connection
    {
        $db = $this->getTableLocator()->get('Agendamentos')->getConnection();
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function configurarDuracao(?int $minutos): void
    {
        $this->banco()->execute('UPDATE public.estabelecimentos SET intervalo_atendimento = :minutos WHERE id = :est',
            ['minutos' => $minutos, 'est' => self::A]);
    }

    private function chamarAgenda(string $titulo, ?int $servico, ?string $inicio, ?string $fim, bool $liberado, ?int $id = null): array
    {
        return \App\Service\ContextoAuditoria::executar($this->banco(), 9102,
            static function (Connection $db) use ($titulo, $servico, $inicio, $fim, $liberado, $id): array {
                $ret = $db->execute('SELECT * FROM public.fn_agendamento(
                    CAST(:id AS bigint), CAST(:est AS bigint), NULL::bigint,
                    CAST(:servico AS bigint), 1::bigint, NULL::bigint, NULL::bigint,
                    NULL::integer, CAST(:inicio AS timestamp without time zone),
                    CAST(:fim AS timestamp without time zone), NULL::text,
                    CAST(:titulo AS varchar), CAST(:liberado AS boolean))', [
                        'id' => $id, 'est' => self::A, 'servico' => $servico, 'inicio' => $inicio,
                        'fim' => $fim, 'titulo' => $titulo, 'liberado' => $liberado ? 'true' : 'false',
                    ])->fetch('assoc');
                self::assertIsArray($ret);
                return $ret;
            });
    }

    private function estado(): array
    {
        $db = $this->banco();
        return [
            'agenda' => $db->execute('SELECT * FROM public.agendamentos WHERE estabelecimento_id = :est ORDER BY id', ['est' => self::A])->fetchAll('assoc'),
            'historico' => $db->execute('SELECT * FROM public.registros WHERE estabelecimento_id = :est ORDER BY id', ['est' => self::A])->fetchAll('assoc'),
        ];
    }

    public static function duracoesValidas(): array
    {
        return [
            'padrao de 5 minutos' => [5, null, '2030-06-10 09:00:00', null, '2030-06-10 09:05:00'],
            'padrao de 15 minutos' => [15, null, '2030-06-10 09:00:00', null, '2030-06-10 09:15:00'],
            'padrao de 29 minutos' => [29, null, '2030-06-10 09:00:00', null, '2030-06-10 09:29:00'],
            'padrao de 30 minutos' => [30, null, '2030-06-10 09:00:00', null, '2030-06-10 09:30:00'],
            'padrao de 45 minutos' => [45, null, '2030-06-10 09:00:00', null, '2030-06-10 09:45:00'],
            'servico prevalece sobre padrao' => [30, 45, '2030-06-10 09:00:00', null, '2030-06-10 09:45:00'],
            'servico inferior ao intervalo padrao' => [30, 15, '2030-06-10 09:00:00', null, '2030-06-10 09:15:00'],
            'calculo atravessa meia noite' => [30, null, '2030-06-10 23:45:00', null, '2030-06-11 00:15:00'],
            'termino explicito prevalece sobre servico' => [30, 45, '2030-06-10 09:00:00', '2030-06-10 10:10:00', '2030-06-10 10:10:00'],
            'intervalo explicito de um minuto' => [30, null, '2030-06-10 09:00:00', '2030-06-10 09:01:00', '2030-06-10 09:01:00'],
            'evento de varios dias' => [30, null, '2030-06-10 09:00:00', '2030-06-12 08:00:00', '2030-06-12 08:00:00'],
        ];
    }

    #[DataProvider('duracoesValidas')]
    public function testD10FuncaoCalculaOuPreservaTerminoEHistorico(int $padrao, ?int $duracaoServico, string $inicio, ?string $fim, string $esperado): void
    {
        $this->configurarDuracao($padrao);
        $servico = $duracaoServico === null ? null : (int)$this->servico(self::A, ['duracao' => (string)$duracaoServico])->id;
        $titulo = $this->nome();
        // Liberacao explicita isola o calculo estrutural do motor de disponibilidade (bloco E).
        $ret = $this->chamarAgenda($titulo, $servico, $inicio, $fim, true);
        self::assertSame(1, (int)$ret['code'], json_encode($ret, JSON_UNESCAPED_UNICODE));
        $db = $this->banco();
        $agendas = $db->execute('SELECT id, data_hora_inicio, data_hora_fim FROM public.agendamentos
            WHERE estabelecimento_id = :est AND btrim(titulo) = :titulo', ['est' => self::A, 'titulo' => $titulo])->fetchAll('assoc');
        self::assertCount(1, $agendas);
        $this->assertRetornoGravado($ret, (int)$agendas[0]['id'], $inicio, $esperado);
        self::assertSame($inicio, $agendas[0]['data_hora_inicio']);
        self::assertSame($esperado, $agendas[0]['data_hora_fim']);
        $historico = $db->execute('SELECT data_hora_inicio, data_hora_fim, usuario_id, operacao FROM public.registros
            WHERE agendamento_id = :id AND estabelecimento_id = :est ORDER BY id',
            ['id' => $agendas[0]['id'], 'est' => self::A])->fetchAll('assoc');
        self::assertCount(1, $historico);
        self::assertSame($inicio, $historico[0]['data_hora_inicio']);
        self::assertSame($esperado, $historico[0]['data_hora_fim']);
        self::assertSame(9102, (int)$historico[0]['usuario_id']);
        self::assertSame('INSERT', $historico[0]['operacao']);
    }

    public static function intervalosInvalidos(): array
    {
        $casos = [
            'inicio nulo' => [null, '2030-06-10 09:30:00'],
            'fim igual ao inicio' => ['2030-06-10 09:00:00', '2030-06-10 09:00:00'],
            'fim anterior ao inicio' => ['2030-06-10 09:00:00', '2030-06-10 08:59:00'],
        ];
        $dados = [];
        foreach ($casos as $nome => [$inicio, $fim]) {
            foreach ([true, false] as $liberado) {
                $dados[$nome . ($liberado ? ' / liberado' : ' / normal')] = [$inicio, $fim, $liberado];
            }
        }
        return $dados;
    }

    #[DataProvider('intervalosInvalidos')]
    public function testD11FuncaoRejeitaIntervaloInvalidoSemGravacao(?string $inicio, ?string $fim, bool $liberado): void
    {
        $this->configurarDuracao(30);
        $antes = $this->estado();
        $ret = $this->chamarAgenda($this->nome(), null, $inicio, $fim, $liberado);
        self::assertSame($antes, $this->estado(), 'Intervalo invalido nao pode gerar agenda ou auditoria.');
        self::assertSame(0, (int)$ret['code'], 'Erro estrutural deve ser rejeitado antes da disponibilidade: ' . json_encode($ret, JSON_UNESCAPED_UNICODE));
        $this->assertRetornoSemRegistro($ret);
    }

    public static function configuracoesInvalidas(): array
    {
        $casos = ['nulo' => null, 'zero' => 0, 'negativo' => -5];
        $dados = [];
        foreach ($casos as $nome => $minutos) {
            foreach ([true, false] as $liberado) {
                $dados[$nome . ($liberado ? ' / liberado' : ' / normal')] = [$minutos, $liberado];
            }
        }
        return $dados;
    }

    #[DataProvider('configuracoesInvalidas')]
    public function testD12FuncaoRejeitaCalculoSemPadraoValido(?int $minutos, bool $liberado): void
    {
        // Simula configuracao legada invalida apenas na transacao do teste.
        $this->configurarDuracao($minutos);
        $antes = $this->estado();
        $ret = $this->chamarAgenda($this->nome(), null, '2030-06-10 09:00:00', null, $liberado);
        self::assertSame($antes, $this->estado(), 'Configuracao invalida nao pode gerar agenda ou auditoria.');
        // Codigo especifico para o painel traduzir; nao encaminhar instrucoes administrativas ao paciente.
        self::assertSame(3, (int)$ret['code'], json_encode($ret, JSON_UNESCAPED_UNICODE));
        self::assertFalse((bool)$ret['status']);
        self::assertSame('Não foi possível calcular a duração do agendamento.', $ret['message']);
        $this->assertRetornoSemRegistro($ret);
    }

    private function assertRetornoGravado(array $ret, int $id, string $inicio, string $fim): void
    {
        self::assertSame(1, (int)$ret['code']);
        self::assertTrue((bool)$ret['status']);
        foreach (['agendamento_id', 'data_hora_inicio', 'data_hora_fim'] as $campo) {
            self::assertArrayHasKey($campo, $ret);
        }
        self::assertSame($id, (int)$ret['agendamento_id']);
        self::assertSame($inicio, $ret['data_hora_inicio']);
        self::assertSame($fim, $ret['data_hora_fim']);
    }

    private function assertRetornoSemRegistro(array $ret): void
    {
        self::assertFalse((bool)$ret['status']);
        foreach (['agendamento_id', 'data_hora_inicio', 'data_hora_fim'] as $campo) {
            self::assertArrayHasKey($campo, $ret);
            self::assertNull($ret[$campo]);
        }
    }

    public function testD27FuncaoRetornaMesmoIdEIntervaloAtualizado(): void
    {
        $this->configurarDuracao(15);
        $titulo = $this->nome();
        $inicio = '2030-06-10 09:00:00';
        $fim = '2030-06-10 09:30:00';
        $ret = $this->chamarAgenda($titulo, null, $inicio, $fim, true);
        self::assertSame(1, (int)$ret['code']);
        $antes = $this->estado();
        self::assertCount(1, $antes['agenda']);
        self::assertCount(1, $antes['historico']);
        $id = (int)$antes['agenda'][0]['id'];
        $this->assertRetornoGravado($ret, $id, $inicio, $fim);
        $novoInicio = '2030-06-10 10:00:00';
        $novoFim = '2030-06-10 10:15:00';
        $ret = $this->chamarAgenda($titulo, null, $novoInicio, null, true, $id);
        $this->assertRetornoGravado($ret, $id, $novoInicio, $novoFim);
        $depois = $this->estado();
        self::assertCount(1, $depois['agenda']);
        self::assertCount(2, $depois['historico']);
        self::assertSame($antes['historico'][0], $depois['historico'][0]);
        self::assertSame('UPDATE', $depois['historico'][1]['operacao']);
        foreach ([$depois['agenda'][0], $depois['historico'][1]] as $linha) {
            self::assertSame($novoInicio, $linha['data_hora_inicio']);
            self::assertSame($novoFim, $linha['data_hora_fim']);
        }
        self::assertSame($id, (int)$depois['agenda'][0]['id']);
        self::assertSame($id, (int)$depois['historico'][1]['agendamento_id']);
    }

    public function testD28FuncaoNaoRetornaIdentidadeEmErro(): void
    {
        $antes = $this->estado();
        $ret = $this->chamarAgenda($this->nome(), null, '2030-06-10 09:00:00', '2030-06-10 09:30:00', true, -1);
        self::assertSame(0, (int)$ret['code']);
        self::assertSame($antes, $this->estado());
        $this->assertRetornoSemRegistro($ret);
    }

    public static function datasInfinitas(): array
    {
        return [
            'inicio infinito / liberado' => ['-infinity', '2030-06-10 09:30:00', true],
            'inicio infinito / normal' => ['-infinity', '2030-06-10 09:30:00', false],
            'fim infinito / liberado' => ['2030-06-10 09:00:00', 'infinity', true],
            'fim infinito / normal' => ['2030-06-10 09:00:00', 'infinity', false],
        ];
    }

    #[DataProvider('datasInfinitas')]
    public function testD32FuncaoRejeitaDatasInfinitas(string $inicio, string $fim, bool $liberado): void
    {
        $antes = $this->estado();
        $ret = $this->chamarAgenda($this->nome(), null, $inicio, $fim, $liberado);
        self::assertSame(0, (int)$ret['code']);
        $this->assertRetornoSemRegistro($ret);
        self::assertSame($antes, $this->estado());
    }
}
