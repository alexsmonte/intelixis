<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Service\ContextoAuditoria;
use Cake\Database\Connection;
use Cake\I18n\DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006d')]
class AgendamentosIntervaloIntegridadeHom006Test extends Hom003Base
{
    private const INICIO = '2030-06-10 09:00:00';
    private const FIM = '2030-06-10 09:30:00';

    private function banco(): Connection
    {
        $db = $this->getTableLocator()->get('Agendamentos')->getConnection();
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function inserir(Connection $db, string $inicio, string $fim): int
    {
        $row = $db->execute('INSERT INTO public.agendamentos
            (estabelecimento_id, statu_id, titulo, data_hora_inicio, data_hora_fim)
            VALUES (:est, 1, :titulo, :inicio, :fim) RETURNING id',
            ['est' => self::A, 'titulo' => $this->nome(), 'inicio' => $inicio, 'fim' => $fim])->fetch('assoc');
        return (int)$row['id'];
    }

    private function criarAgendaValida(): int
    {
        return ContextoAuditoria::executar($this->banco(), 9102,
            fn(Connection $db): int => $this->inserir($db, self::INICIO, self::FIM));
    }

    private function estado(): array
    {
        $db = $this->banco();
        return [
            'agenda' => $db->execute('SELECT * FROM public.agendamentos WHERE estabelecimento_id = :est ORDER BY id',
                ['est' => self::A])->fetchAll('assoc'),
            'historico' => $db->execute('SELECT * FROM public.registros WHERE estabelecimento_id = :est ORDER BY id',
                ['est' => self::A])->fetchAll('assoc'),
        ];
    }

    public static function intervalosInvalidos(): array
    {
        return [
            'inclusao / zero' => [false, self::INICIO],
            'inclusao / negativo' => [false, '2030-06-10 08:59:00'],
            'edicao / zero' => [true, self::INICIO],
            'edicao / negativo' => [true, '2030-06-10 08:59:00'],
        ];
    }

    #[DataProvider('intervalosInvalidos')]
    public function testD18BancoRejeitaIntervaloInvalidoMesmoForaDaFuncao(bool $editar, string $fim): void
    {
        $id = $editar ? $this->criarAgendaValida() : null;
        $antes = $this->estado();
        $erro = null;
        try {
            ContextoAuditoria::executar($this->banco(), 9102,
                function (Connection $db) use ($id, $fim): bool {
                    if ($id === null) {
                        $this->inserir($db, self::INICIO, $fim);
                    } else {
                        $db->execute('UPDATE public.agendamentos SET data_hora_fim = :fim WHERE id = :id',
                            ['fim' => $fim, 'id' => $id]);
                    }
                    return true;
                });
        } catch (\Exception $e) {
            $erro = $e;
        }
        self::assertSame($antes, $this->estado(), 'Intervalo invalido alterou a agenda ou a auditoria.');
        self::assertNotNull($erro, 'Banco deve rejeitar intervalo invalido.');
        $check = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $check = $check || (string)$e->getCode() === '23514'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23514');
        }
        self::assertTrue($check, $erro->getMessage());
    }

    public static function intervalosValidos(): array
    {
        return [
            'um minuto' => [self::INICIO, '2030-06-10 09:01:00'],
            'atravessa meia noite' => ['2030-06-10 23:45:00', '2030-06-11 00:15:00'],
            'varios dias' => [self::INICIO, '2030-06-12 08:00:00'],
        ];
    }

    #[DataProvider('intervalosValidos')]
    public function testD19BancoPermiteIntervaloPositivoERegistraHistorico(string $inicio, string $fim): void
    {
        $id = ContextoAuditoria::executar($this->banco(), 9102,
            fn(Connection $db): int => $this->inserir($db, $inicio, $fim));
        $db = $this->banco();
        $agenda = $db->execute('SELECT data_hora_inicio, data_hora_fim FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc');
        self::assertSame(['data_hora_inicio' => $inicio, 'data_hora_fim' => $fim], $agenda);
        $historico = $db->execute('SELECT data_hora_inicio, data_hora_fim, usuario_id, operacao FROM public.registros
            WHERE agendamento_id = :id ORDER BY id', ['id' => $id])->fetchAll('assoc');
        self::assertCount(1, $historico);
        self::assertSame($inicio, $historico[0]['data_hora_inicio']);
        self::assertSame($fim, $historico[0]['data_hora_fim']);
        self::assertSame(9102, (int)$historico[0]['usuario_id']);
        self::assertSame('INSERT', $historico[0]['operacao']);
    }

    #[DataProvider('intervalosInvalidos')]
    public function testD20OrmRejeitaIntervaloInvalidoComErroDeCampo(bool $editar, string $fim): void
    {
        $agenda = $this->getTableLocator()->get('Agendamentos');
        $entity = $editar ? $agenda->get($this->criarAgendaValida()) : $agenda->newEmptyEntity();
        if (!$editar) {
            $entity->set('estabelecimento_id', self::A);
            $entity->set('statu_id', 1);
            $entity->set('titulo', $this->nome());
            $entity->set('data_hora_inicio', new DateTime(self::INICIO));
        }
        $entity->set('data_hora_fim', new DateTime($fim));
        $antes = $this->estado();
        // Atribuicao direta testa o RulesChecker, sem depender de patchEntity.
        try {
            $resultado = ContextoAuditoria::executar($this->banco(), 9102,
                static fn() => $agenda->save($entity, ['associated' => []]));
        } catch (\Exception $e) {
            self::fail('ORM deve rejeitar com erro de campo, nao excecao SQL: ' . $e->getMessage());
        }
        self::assertSame($antes, $this->estado());
        self::assertFalse($resultado);
        self::assertNotEmpty($entity->getError('data_hora_fim'));
    }

    public function testD21OrmPermiteEdicaoDeIntervaloPositivo(): void
    {
        $agenda = $this->getTableLocator()->get('Agendamentos');
        $id = $this->criarAgendaValida();
        $entity = $agenda->get($id);
        $entity->set('data_hora_fim', new DateTime('2030-06-12 08:00:00'));
        $resultado = ContextoAuditoria::executar($this->banco(), 9102,
            static fn() => $agenda->save($entity, ['associated' => []]));
        self::assertNotFalse($resultado, json_encode($entity->getErrors(), JSON_UNESCAPED_UNICODE));
        $historico = $this->banco()->execute('SELECT operacao, data_hora_fim FROM public.registros WHERE agendamento_id = :id ORDER BY id',
            ['id' => $id])->fetchAll('assoc');
        self::assertSame([
            ['operacao' => 'INSERT', 'data_hora_fim' => self::FIM],
            ['operacao' => 'UPDATE', 'data_hora_fim' => '2030-06-12 08:00:00'],
        ], $historico);
    }
}
