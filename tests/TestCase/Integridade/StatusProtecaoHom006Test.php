<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006a')]
class StatusProtecaoHom006Test extends Hom003Base
{
    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->getTableLocator()->get('Status')->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function criarStatus(): int
    {
        $row = $this->banco()->execute(
            'INSERT INTO public.status (estabelecimento_id, nome, ativar)
             VALUES (:est, :nome, true) RETURNING id',
            ['est' => self::A, 'nome' => 'HOM006 ' . bin2hex(random_bytes(6))]
        )->fetch('assoc');
        self::assertNotEmpty($row['id']);
        return (int)$row['id'];
    }

    private function lerStatus(int $id): array|false
    {
        return $this->banco()->execute('SELECT * FROM public.status WHERE id = :id', ['id' => $id])->fetch('assoc');
    }

    private function statusGlobalAgendado(): array
    {
        $row = $this->banco()->execute(
            "SELECT * FROM public.status WHERE estabelecimento_id IS NULL AND nome = 'Agendado'"
        )->fetch('assoc');
        self::assertIsArray($row, 'Precondicao: status global Agendado ainda nao instalado.');
        return $row;
    }

    private function tentarAlteracao(string $sql, array $params): ?\Throwable
    {
        $db = $this->banco();
        $db->execute('SAVEPOINT hom006_status');
        try {
            $db->execute($sql, $params);
            return null;
        } catch (\Throwable $e) {
            return $e;
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_status');
            $db->execute('RELEASE SAVEPOINT hom006_status');
        }
    }

    public function testA01OcupaHorarioBooleanoObrigatorioComDefaultTrue(): void
    {
        $row = $this->banco()->execute("SELECT data_type, is_nullable FROM information_schema.columns
            WHERE table_schema = 'public' AND table_name = 'status' AND column_name = 'ocupa_horario'")->fetch('assoc');
        self::assertIsArray($row, 'Coluna ocupa_horario ausente.');
        self::assertSame('boolean', $row['data_type']);
        self::assertSame('NO', $row['is_nullable']);
        $id = $this->criarStatus();
        $r = $this->banco()->execute('SELECT ocupa_horario::int AS ocupa FROM public.status WHERE id = :id', ['id' => $id])->fetch('assoc');
        self::assertSame(1, (int)$r['ocupa'], 'O default deve ocupar horario.');
    }

    public function testA02PadroesGlobaisAtivosComOcupacaoCorreta(): void
    {
        $rows = $this->banco()->execute('SELECT * FROM public.status WHERE estabelecimento_id IS NULL ORDER BY nome')->fetchAll('assoc');
        $esperado = ['Agendado' => 1, 'Confirmado' => 1, 'Aguardando atendimento' => 1,
            'Em atendimento' => 1, 'Atendido' => 1, 'Cancelado' => 0, 'Faltou' => 0,
            'Reagendado' => 0];
        self::assertCount(count($esperado), $rows, 'Devem existir os oito status globais.');
        foreach ($rows as $row) {
            self::assertArrayHasKey($row['nome'], $esperado);
            self::assertArrayHasKey('ocupa_horario', $row);
            $flags = $this->banco()->execute('SELECT ativar::int AS ativo, ocupa_horario::int AS ocupa FROM public.status WHERE id = :id', ['id' => $row['id']])->fetch('assoc');
            self::assertSame(1, (int)$flags['ativo']);
            self::assertSame($esperado[$row['nome']], (int)$flags['ocupa']);
            unset($esperado[$row['nome']]);
        }
        self::assertSame([], $esperado);
    }

    public static function mudancasGlobais(): array
    {
        return [
            'nome' => ["UPDATE public.status SET nome = 'Alteracao indevida' WHERE id = :id"],
            'cor' => ["UPDATE public.status SET cor = '#010203' WHERE id = :id"],
            'desativacao' => ['UPDATE public.status SET ativar = false WHERE id = :id'],
            'ocupacao' => ['UPDATE public.status SET ocupa_horario = false WHERE id = :id'],
            'transferencia' => ['UPDATE public.status SET estabelecimento_id = 9111 WHERE id = :id'],
            'exclusao' => ['DELETE FROM public.status WHERE id = :id'],
        ];
    }

    #[DataProvider('mudancasGlobais')]
    public function testA03BancoProtegeStatusGlobal(string $sql): void
    {
        $antes = $this->statusGlobalAgendado();
        $erro = $this->tentarAlteracao($sql, ['id' => $antes['id']]);
        self::assertNotNull($erro, 'O banco deve rejeitar alteracao ou exclusao de status global.');
        self::assertSame($antes, $this->lerStatus((int)$antes['id']));
    }

    public function testA04FkStatusRestritivaValidada(): void
    {
        $row = $this->banco()->execute("SELECT confdeltype, convalidated::int AS validada FROM pg_constraint
            WHERE conname = 'fk_age_status' AND contype = 'f'
              AND conrelid = 'public.agendamentos'::regclass AND confrelid = 'public.status'::regclass")->fetch('assoc');
        self::assertIsArray($row);
        self::assertSame('r', $row['confdeltype'], 'ON DELETE RESTRICT obrigatorio.');
        self::assertSame(1, (int)$row['validada']);
    }

    private function agendamento(int $status): int
    {
        $row = \App\Service\ContextoAuditoria::executar($this->banco(), 9102, fn () => $this->banco()->execute("INSERT INTO public.agendamentos
            (estabelecimento_id, statu_id, titulo, data_hora_inicio, data_hora_fim)
            VALUES (:est, :status, 'HOM006 teste', '2027-01-12 09:00:00', '2027-01-12 09:30:00') RETURNING id",
            ['est' => self::A, 'status' => $status])->fetch('assoc'));
        self::assertNotEmpty($row['id']);
        return (int)$row['id'];
    }

    public function testA05BancoImpedeExcluirStatusVinculado(): void
    {
        $id = $this->criarStatus();
        $ag = $this->agendamento($id);
        $antes = $this->lerStatus($id);
        $erro = $this->tentarAlteracao('DELETE FROM public.status WHERE id = :id', ['id' => $id]);
        self::assertNotNull($erro, 'Status vinculado nao pode ser excluido.');
        $fk = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $fk = $fk || (string)$e->getCode() === '23503'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23503');
        }
        self::assertTrue($fk, $erro->getMessage());
        self::assertSame($antes, $this->lerStatus($id));
        self::assertSame(1, (int)$this->banco()->execute('SELECT count(*) AS total FROM public.agendamentos WHERE id = :id AND statu_id = :status', ['id' => $ag, 'status' => $id])->fetch('assoc')['total']);
    }

    public function testA06BancoPermiteExcluirStatusSemVinculo(): void
    {
        $id = $this->criarStatus();
        $this->banco()->execute('DELETE FROM public.status WHERE id = :id', ['id' => $id]);
        self::assertFalse($this->lerStatus($id));
    }

    public function testA07DesativacaoEReativacaoPreservamAgendamento(): void
    {
        $id = $this->criarStatus();
        $ag = $this->agendamento($id);
        $db = $this->banco();
        $antes = $db->execute('SELECT * FROM public.agendamentos WHERE id = :id', ['id' => $ag])->fetch('assoc');
        self::assertIsArray($antes);
        foreach ([0, 1] as $ativo) {
            $db->execute('UPDATE public.status SET ativar = CAST(:ativo AS integer) <> 0 WHERE id = :id', ['ativo' => $ativo, 'id' => $id]);
            $row = $db->execute('SELECT ativar::int AS ativo FROM public.status WHERE id = :id', ['id' => $id])->fetch('assoc');
            self::assertSame($ativo, (int)$row['ativo']);
            self::assertSame($antes, $db->execute('SELECT * FROM public.agendamentos WHERE id = :id', ['id' => $ag])->fetch('assoc'));
        }
    }

    private function assertProtecaoGlobal(?\Throwable $erro): void
    {
        self::assertNotNull($erro, 'A operacao deve ser rejeitada pelo PostgreSQL.');
        $protegido = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $protegido = $protegido || (string)$e->getCode() === '42501'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '42501');
        }
        self::assertTrue($protegido, $erro->getMessage());
    }

    public function testA22BancoImpedeCriarStatusGlobal(): void
    {
        $antes = $this->banco()->execute('SELECT * FROM public.status ORDER BY id')->fetchAll('assoc');
        $erro = $this->tentarAlteracao("INSERT INTO public.status (estabelecimento_id, nome, ativar)
            VALUES (NULL, 'HOM006 Global indevido', true)", []);
        $this->assertProtecaoGlobal($erro);
        self::assertSame($antes, $this->banco()->execute('SELECT * FROM public.status ORDER BY id')->fetchAll('assoc'));
    }

    public function testA23BancoImpedeConverterStatusPersonalizadoEmGlobal(): void
    {
        $id = $this->criarStatus();
        $antes = $this->lerStatus($id);
        $this->assertProtecaoGlobal($this->tentarAlteracao(
            'UPDATE public.status SET estabelecimento_id = NULL WHERE id = :id', ['id' => $id]));
        self::assertSame($antes, $this->lerStatus($id));
    }

    public function testA24BancoImpedeTruncateStatus(): void
    {
        $id = $this->criarStatus();
        $this->agendamento($id);
        $db = $this->banco();
        $statusAntes = $db->execute('SELECT * FROM public.status ORDER BY id')->fetchAll('assoc');
        $agendaAntes = $db->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc');
        // Sem CASCADE, sem RESTART IDENTITY; savepoint garante rollback ate se a protecao falhar.
        $this->assertProtecaoGlobal($this->tentarAlteracao('TRUNCATE TABLE public.agendamentos, public.status', []));
        self::assertSame($statusAntes, $db->execute('SELECT * FROM public.status ORDER BY id')->fetchAll('assoc'));
        self::assertSame($agendaAntes, $db->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc'));
        self::assertTrue($db->inTransaction());
    }

}
