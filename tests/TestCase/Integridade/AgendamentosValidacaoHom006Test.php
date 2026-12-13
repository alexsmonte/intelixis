<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006d')]
class AgendamentosValidacaoHom006Test extends Hom003Base
{
    private function dadosAgendamento(): array
    {
        return [
            'estabelecimento_id' => self::A,
            'cliente_id' => null,
            'profissional_id' => null,
            'servico_id' => null,
            'convenio_id' => null,
            'local_id' => null,
            'statu_id' => 1,
            'titulo' => 'Compromisso de teste',
            'descricao' => '',
            'data_inicio' => '2030-06-10',
            'hora_inicio' => '09:00',
            'hora_fim' => '09:30',
            'liberado' => false,
        ];
    }

    private function validar(array $alteracoes, array $omitir = []): array
    {
        $dados = array_replace($this->dadosAgendamento(), $alteracoes);
        foreach ($omitir as $campo) {
            unset($dados[$campo]);
        }

        return $this->getTableLocator()->get('Agendamentos')
            ->getValidator('agendar')->validate($dados, true);
    }

    public static function intervalosInvalidos(): array
    {
        return [
            'data inicial ausente' => [[], ['data_inicio'], 'data_inicio'],
            'data inicial impossivel' => [['data_inicio' => '2030-02-30'], [], 'data_inicio'],
            'data inicial relativa' => [['data_inicio' => 'tomorrow'], [], 'data_inicio'],
            'data inicial como array' => [['data_inicio' => ['2030-06-10']], [], 'data_inicio'],
            'hora inicial ausente' => [[], ['hora_inicio'], 'hora_inicio'],
            'hora inicial fora do limite' => [['hora_inicio' => '24:00'], [], 'hora_inicio'],
            'hora inicial como array' => [['hora_inicio' => ['09:00']], [], 'hora_inicio'],
            'hora final vazia' => [['hora_fim' => ''], [], 'hora_fim'],
            'hora final fora do limite' => [['hora_fim' => '09:60'], [], 'hora_fim'],
            'hora final como array' => [['hora_fim' => ['09:30']], [], 'hora_fim'],
            'intervalo de zero minutos' => [['hora_fim' => '09:00'], [], 'hora_fim'],
            'intervalo invertido' => [['hora_fim' => '08:59'], [], 'hora_fim'],
            'data final impossivel' => [['data_fim' => '2030-02-30'], [], 'data_fim'],
            'data final relativa' => [['data_fim' => 'tomorrow'], [], 'data_fim'],
            'data final como array' => [['data_fim' => ['2030-06-11']], [], 'data_fim'],
            'data final anterior' => [['data_fim' => '2030-06-09'], [], 'data_fim'],
            'mesmo dia explicito com hora invertida' => [['data_fim' => '2030-06-10', 'hora_fim' => '08:59'], [], 'hora_fim'],
        ];
    }

    #[DataProvider('intervalosInvalidos')]
    public function testD01AgendarRejeitaIntervaloInvalidoMesmoLiberado(array $alteracoes, array $omitir, string $campo): void
    {
        // A mesma regra estrutural vale com ou sem liberacao operacional.
        foreach ([false, true] as $liberado) {
            $erros = $this->validar(array_replace($alteracoes, ['liberado' => $liberado]), $omitir);
            self::assertArrayHasKey($campo, $erros, json_encode($erros, JSON_UNESCAPED_UNICODE));
        }
    }

    public static function intervalosValidos(): array
    {
        return [
            'formulario atual sem data final' => [[]],
            'termino calculado quando omitido' => [[], ['hora_fim']],
            'data final igual a inicial' => [['data_fim' => '2030-06-10']],
            'um minuto' => [['hora_fim' => '09:01']],
            'atravessa meia noite' => [['hora_inicio' => '23:30', 'data_fim' => '2030-06-11', 'hora_fim' => '00:30']],
            'evento de dois dias' => [['data_fim' => '2030-06-12', 'hora_fim' => '08:00']],
            'retroativo' => [['data_inicio' => '2020-01-02']],
            'dia bissexto' => [['data_inicio' => '2032-02-29']],
        ];
    }

    #[DataProvider('intervalosValidos')]
    public function testD02AgendarAceitaIntervaloValido(array $alteracoes, array $omitir = []): void
    {
        foreach ([false, true] as $liberado) {
            self::assertSame([], $this->validar(array_replace($alteracoes, ['liberado' => $liberado]), $omitir));
        }
    }

    public static function liberacoesInvalidas(): array
    {
        return [
            'texto arbitrario' => ['sim'],
            'inteiro diferente de zero ou um' => [2],
            'numero negativo' => [-1],
            'array' => [[true]],
        ];
    }

    #[DataProvider('liberacoesInvalidas')]
    public function testD03AgendarRejeitaLiberacaoInvalida(mixed $valor): void
    {
        self::assertArrayHasKey('liberado', $this->validar(['liberado' => $valor]));
    }

    public static function liberacoesValidas(): array
    {
        return [
            'booleano verdadeiro' => [true],
            'booleano falso' => [false],
            'inteiro um' => [1],
            'inteiro zero' => [0],
            'formulario um' => ['1'],
            'formulario zero' => ['0'],
            'nulo sem liberacao' => [null],
        ];
    }

    #[DataProvider('liberacoesValidas')]
    public function testD04AgendarAceitaLiberacaoValida(mixed $valor): void
    {
        self::assertSame([], $this->validar(['liberado' => $valor]));
    }

    public function testD05AgendarAceitaOmissaoDeLiberacao(): void
    {
        self::assertSame([], $this->validar([], ['liberado']));
    }

    public static function titulosInvalidos(): array
    {
        return [
            'avulso sem titulo' => [[], ['titulo']],
            'avulso titulo nulo' => [['titulo' => null], []],
            'avulso titulo vazio' => [['titulo' => ''], []],
            'avulso somente espacos' => [['titulo' => '   '], []],
            'avulso titulo como array' => [['titulo' => ['Compromisso']], []],
            'avulso acima de 300 caracteres' => [['titulo' => str_repeat('á', 301)], []],
        ];
    }

    #[DataProvider('titulosInvalidos')]
    public function testD06AvulsoRejeitaTituloInvalido(array $alteracoes, array $omitir): void
    {
        foreach ([false, true] as $liberado) {
            $erros = $this->validar(array_replace($alteracoes, ['liberado' => $liberado]), $omitir);
            self::assertArrayHasKey('titulo', $erros, json_encode($erros, JSON_UNESCAPED_UNICODE));
        }
    }

    public static function titulosValidos(): array
    {
        return [
            'avulso normal' => [['titulo' => 'Reuniao administrativa'], []],
            'avulso no limite Unicode' => [['titulo' => str_repeat('á', 300)], []],
            'paciente sem titulo informado' => [['cliente_id' => 99511], ['titulo']],
            'paciente com titulo vazio' => [['cliente_id' => 99511, 'titulo' => ''], []],
        ];
    }

    #[DataProvider('titulosValidos')]
    public function testD07AgendarAceitaTituloValidoOuGerado(array $alteracoes, array $omitir): void
    {
        // Validator estrutural: existencia e escopo do paciente sao verificados separadamente.
        foreach ([false, true] as $liberado) {
            self::assertSame([], $this->validar(array_replace($alteracoes, ['liberado' => $liberado]), $omitir));
        }
    }

    public static function tabelasTitulo(): array
    {
        return [['agendamentos'], ['registros']];
    }

    #[DataProvider('tabelasTitulo')]
    public function testD08TituloTemCapacidadeAprovada(string $tabela): void
    {
        $db = $this->getTableLocator()->get('Agendamentos')->getConnection();
        self::assertTrue($db->inTransaction());
        $row = $db->execute("SELECT pg_catalog.format_type(a.atttypid, a.atttypmod) AS tipo
            FROM pg_catalog.pg_attribute a
            WHERE a.attrelid = pg_catalog.to_regclass(:tabela)
              AND a.attname = 'titulo' AND NOT a.attisdropped",
            ['tabela' => 'public.' . $tabela])->fetch('assoc');
        self::assertIsArray($row);
        self::assertSame('character varying(300)', $row['tipo']);
    }

    public function testD09TituloLongoPreservadoNaAgendaEAuditoria(): void
    {
        $db = $this->getTableLocator()->get('Agendamentos')->getConnection();
        self::assertTrue($db->inTransaction());
        $titulo = str_repeat('á', 255) . ' - ' . str_repeat('9', 20);
        try {
            $id = \App\Service\ContextoAuditoria::executar($db, 9102,
                static function (\Cake\Database\Connection $connection) use ($titulo): int {
                    $row = $connection->execute("INSERT INTO public.agendamentos
                        (estabelecimento_id, statu_id, titulo, data_hora_inicio, data_hora_fim)
                        VALUES (:est, 1, :titulo, '2030-06-10 09:00:00', '2030-06-10 09:30:00') RETURNING id",
                        ['est' => self::A, 'titulo' => $titulo])->fetch('assoc');
                    return (int)$row['id'];
                });
        } catch (\Throwable $e) {
            self::fail('Titulo completo deveria ser persistido: ' . $e->getMessage());
        }
        $agenda = $db->execute('SELECT titulo FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc');
        self::assertSame($titulo, $agenda['titulo']);
        $historico = $db->execute('SELECT titulo, usuario_id, operacao FROM public.registros WHERE agendamento_id = :id ORDER BY id', ['id' => $id])->fetchAll('assoc');
        self::assertCount(1, $historico);
        self::assertSame($titulo, $historico[0]['titulo']);
        self::assertSame(9102, (int)$historico[0]['usuario_id']);
        self::assertSame('INSERT', $historico[0]['operacao']);
    }
}
