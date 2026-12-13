<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Datasource\ConnectionManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006d')]
class AgendamentosPreparacaoHom006Test extends Hom003Base
{
    private function preparar(array $extra = []): array
    {
        $dados = array_replace([
            'titulo' => 'Reuniao', 'cliente_id' => null, 'statu_id' => 1,
            'data_inicio' => '2030-06-10', 'hora_inicio' => '09:00',
        ], $extra);
        return $this->getTableLocator()->get('Agendamentos')->prepararLoteAgendamento($dados, self::A);
    }

    public static function liberacoes(): array
    {
        return [
            'oculto vazio' => ['', false], 'string true' => ['true', true],
            'string false' => ['false', false], 'formulario um' => ['1', true],
            'formulario zero' => ['0', false], 'nulo' => [null, false],
        ];
    }

    #[DataProvider('liberacoes')]
    public function testD22PreparacaoNormalizaLiberacaoSemCalcularFim(mixed $valor, bool $esperado): void
    {
        $r = $this->preparar(['liberado' => $valor, 'estabelecimento_id' => self::B]);
        self::assertSame([], $r['erros']);
        self::assertSame($esperado, $r['base']['liberado']);
        self::assertSame(self::A, $r['base']['estabelecimento_id']);
        self::assertSame(['inicio' => '2030-06-10 09:00:00', 'fim' => null], $r['intervalos']['principal']);
    }

    public function testD23PreparacaoNormalizaLoteSemDescartarDataFinal(): void
    {
        $r = $this->preparar([
            'data_fim' => '2030-06-12', 'hora_fim' => '08:00',
            'retorno' => ['data_inicio' => '2030-06-13', 'hora_inicio' => '09:00'],
            'agenda_recorrente' => [2 => ['data_inicio' => '2030-06-20', 'hora_inicio' => '23:45', 'data_fim' => '2030-06-21', 'hora_fim' => '00:15']],
        ]);
        self::assertSame([], $r['erros']);
        self::assertSame([
            'principal' => ['inicio' => '2030-06-10 09:00:00', 'fim' => '2030-06-12 08:00:00'],
            'retorno' => ['inicio' => '2030-06-13 09:00:00', 'fim' => null],
            'agenda_recorrente.2' => ['inicio' => '2030-06-20 23:45:00', 'fim' => '2030-06-21 00:15:00'],
        ], $r['intervalos']);
    }

    public static function entradasInvalidas(): array
    {
        return [
            'liberacao arbitraria' => [['liberado' => 'sim'], 'liberado'],
            'liberacao array' => [['liberado' => [true]], 'liberado'],
            'termino incompleto' => [['data_fim' => '2030-06-11'], 'hora_fim'],
            'retorno escalar' => [['retorno' => 'invalido'], 'retorno'],
            'retorno invertido' => [['retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '09:00', 'hora_fim' => '08:59']], 'retorno'],
            'recorrencias escalares' => [['agenda_recorrente' => 'invalido'], 'agenda_recorrente'],
            'recorrencia escalar' => [['agenda_recorrente' => ['invalido']], 'agenda_recorrente.0'],
            'recorrencia data invalida' => [['agenda_recorrente' => [['data_inicio' => '2030-02-30', 'hora_inicio' => '09:00']]], 'agenda_recorrente.0'],
        ];
    }

    #[DataProvider('entradasInvalidas')]
    public function testD24PreparacaoRejeitaLoteCompleto(array $extra, string $campo): void
    {
        $r = $this->preparar($extra);
        self::assertArrayHasKey($campo, $r['erros']);
        self::assertSame([], $r['base']);
        self::assertSame([], $r['intervalos']);
    }

    private function paciente(int $est, ?string $social, ?string $celular, ?string $telefone): int
    {
        $db = ConnectionManager::get('test');
        self::assertTrue($db->inTransaction());
        $r = $db->execute('INSERT INTO public.clientes (estabelecimento_id, nome, nome_social, celular, telefone)
            VALUES (:est, :nome, :social, :celular, :telefone) RETURNING id', [
            'est' => $est, 'nome' => 'Maria da Silva', 'social' => $social, 'celular' => $celular, 'telefone' => $telefone,
        ])->fetch('assoc');
        self::assertIsArray($r);
        return (int)$r['id'];
    }

    public static function titulos(): array
    {
        return [
            'celular prevalece' => [null, '92999991234', '9233331234', 'Maria da Silva - 92999991234'],
            'telefone fixo' => [null, '   ', '9233331234', 'Maria da Silva - 9233331234'],
            'sem telefone' => [null, null, null, 'Maria da Silva'],
            'nome social preservado' => ['Maria Souza', '92999991234', null, 'Maria Souza - 92999991234'],
        ];
    }

    #[DataProvider('titulos')]
    public function testD25PreparacaoGeraTituloConfiavel(?string $social, ?string $celular, ?string $telefone, string $esperado): void
    {
        $id = $this->paciente(self::A, $social, $celular, $telefone);
        $r = $this->preparar(['cliente_id' => $id, 'titulo' => 'Forjado']);
        self::assertSame([], $r['erros']);
        self::assertSame($esperado, $r['base']['titulo']);
    }

    public function testD26PreparacaoNaoConsultaDadosPacienteExterno(): void
    {
        $id = $this->paciente(self::B, 'Nome externo', '92999991234', null);
        $r = $this->preparar(['cliente_id' => $id]);
        self::assertArrayHasKey('cliente_id', $r['erros']);
        self::assertSame([], $r['base']);
        self::assertSame([], $r['intervalos']);
    }
}
