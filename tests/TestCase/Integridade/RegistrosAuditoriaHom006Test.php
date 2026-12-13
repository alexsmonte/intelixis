<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006c')]
class RegistrosAuditoriaHom006Test extends Hom003Base
{
    private const CAMPOS = 'estabelecimento_id, cliente_id, servico_id, statu_id, profissional_id, local_id, convenio_id, data_hora_inicio, data_hora_fim, descricao, titulo';
    private const USUARIO_A = 9102;
    private const USUARIO_B = 9108;

    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->getTableLocator()->get('Agendamentos')->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function contexto(string $usuario): void
    {
        $this->banco()->execute("SELECT set_config('intelixis.usuario_id', :usuario, true)", ['usuario' => $usuario]);
    }

    private function criarAgenda(int $est = self::A, bool $comVinculos = false): int
    {
        $db = $this->banco();
        $dados = ['est' => $est, 'cliente' => null, 'servico' => null, 'profissional' => null, 'local' => null, 'convenio' => null];
        if ($comVinculos) {
            $dados['cliente'] = $db->execute("INSERT INTO public.clientes (estabelecimento_id, nome) VALUES (:est, 'HOM006 Paciente auditoria') RETURNING id", ['est' => $est])->fetch('assoc')['id'];
            $dados['servico'] = $this->servico($est)->id;
            $dados['profissional'] = $this->profissional($est)->id;
            $dados['local'] = $db->execute("INSERT INTO public.locais (estabelecimento_id, nome, endereco, ativar) VALUES (:est, 'HOM006 Local auditoria', 'Ficticio', true) RETURNING id", ['est' => $est])->fetch('assoc')['id'];
            $dados['convenio'] = $this->convenio($est)->id;
        }
        $row = $db->execute("INSERT INTO public.agendamentos (estabelecimento_id, cliente_id, servico_id, statu_id, profissional_id, local_id, convenio_id, data_hora_inicio, data_hora_fim, descricao, titulo, created, modified)
            VALUES (:est, :cliente, :servico, 1, :profissional, :local, :convenio, '2030-06-10 09:00:00.123456', '2030-06-10 09:30:00.654321', 'Observacao ficticia', 'HOM006 Auditoria', '2020-01-01', '2020-01-02') RETURNING id", $dados)->fetch('assoc');
        self::assertIsArray($row);
        return (int)$row['id'];
    }

    private function agenda(int $id): array
    {
        $row = $this->banco()->execute('SELECT ' . self::CAMPOS . ' FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc');
        self::assertIsArray($row);
        return $row;
    }

    private function historico(int $id): array
    {
        return $this->banco()->execute('SELECT *, liberado::int AS flag_liberado FROM public.registros WHERE agendamento_id = :id ORDER BY id', ['id' => $id])->fetchAll('assoc');
    }

    private function conferir(array $registro, array $snapshot, int $id, int $usuario, string $operacao): void
    {
        self::assertSame($id, (int)$registro['agendamento_id']);
        self::assertSame($usuario, (int)$registro['usuario_id']);
        self::assertSame($operacao, $registro['operacao']);
        foreach ($snapshot as $campo => $valor) {
            self::assertSame($valor, $registro[$campo], $campo);
        }
        self::assertSame(0, (int)$registro['flag_liberado']);
        self::assertNotEmpty($registro['created']);
        self::assertSame($registro['created'], $registro['modified']);
        self::assertNotSame('2020-01-01 00:00:00', $registro['created']);
        self::assertNotSame('2020-01-02 00:00:00', $registro['modified']);
    }

    private function negar(callable $operacao): void
    {
        $db = $this->banco();
        $erro = null;
        $db->execute('SAVEPOINT hom006_auditoria');
        try {
            $operacao();
        } catch (\Throwable $e) {
            $erro = $e;
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_auditoria');
            $db->execute('RELEASE SAVEPOINT hom006_auditoria');
        }
        self::assertNotNull($erro, 'A operacao deveria ser rejeitada.');
        $negado = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $negado = $negado || (string)$e->getCode() === '42501'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '42501');
        }
        self::assertTrue($negado, 'Esperado SQLSTATE 42501; recebido: ' . $erro->getMessage());
    }

    public function testC08InsertCopiaTodosOsCampos(): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda(self::A, true);
        $r = $this->historico($id);
        self::assertCount(1, $r, 'INSERT precisa gerar exatamente um registro.');
        $this->conferir($r[0], $this->agenda($id), $id, self::USUARIO_A, 'INSERT');
    }

    public function testC09UpdatePreservaRegistroAnteriorECopiaNovoEstado(): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda();
        $antes = $this->agenda($id);
        $this->contexto('9101');
        $this->banco()->execute("UPDATE public.agendamentos SET statu_id = 4, descricao = 'Confirmado', data_hora_inicio = '2030-06-10 10:00:00', data_hora_fim = '2030-06-10 10:30:00' WHERE id = :id", ['id' => $id]);
        $r = $this->historico($id);
        self::assertCount(2, $r);
        $this->conferir($r[0], $antes, $id, self::USUARIO_A, 'INSERT');
        $this->conferir($r[1], $this->agenda($id), $id, 9101, 'UPDATE');
        self::assertNotSame($r[0]['id'], $r[1]['id']);
    }

    public function testC10DeletePreservaUltimoEstadoEHistorico(): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda();
        $antes = $this->agenda($id);
        $this->contexto('9101');
        $this->banco()->execute('DELETE FROM public.agendamentos WHERE id = :id', ['id' => $id]);
        self::assertFalse($this->banco()->execute('SELECT id FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc'));
        $r = $this->historico($id);
        self::assertCount(2, $r);
        $this->conferir($r[0], $antes, $id, self::USUARIO_A, 'INSERT');
        $this->conferir($r[1], $antes, $id, 9101, 'DELETE');
    }

    public static function contextosInvalidos(): array
    {
        $casos = [];
        foreach (['INSERT', 'UPDATE', 'DELETE'] as $op) {
            foreach (['vazio' => '', 'malformado' => 'abc', 'zero' => '0', 'inexistente' => '2147483647', 'fora do limite' => '2147483648'] as $nome => $valor) {
                $casos[$op . ' / ' . $nome] = [$op, $valor];
            }
        }
        return $casos;
    }

    #[DataProvider('contextosInvalidos')]
    public function testC11OperacaoExigeUsuarioValido(string $op, string $usuario): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda();
        $antes = $this->agenda($id);
        $r = $this->historico($id);
        $this->contexto($usuario);
        $this->negar(function () use ($op, $id): void {
            if ($op === 'INSERT') {
                $this->criarAgenda();
            } elseif ($op === 'UPDATE') {
                $this->banco()->execute("UPDATE public.agendamentos SET descricao = 'Indevida' WHERE id = :id", ['id' => $id]);
            } else {
                $this->banco()->execute('DELETE FROM public.agendamentos WHERE id = :id', ['id' => $id]);
            }
        });
        self::assertSame($antes, $this->agenda($id));
        self::assertSame($r, $this->historico($id));
    }

    public function testC12AuditoriaAceitaUsuarioDeOutraConta(): void
    {
        $this->contexto((string)self::USUARIO_B);
        $id = $this->criarAgenda(self::A);
        $r = $this->historico($id);
        self::assertCount(1, $r);
        $this->conferir($r[0], $this->agenda($id), $id, self::USUARIO_B, 'INSERT');
    }

    public function testC13NaoPermiteInserirHistoricoDiretamente(): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda();
        $this->negar(fn() => $this->banco()->execute('INSERT INTO public.registros (agendamento_id, ' . self::CAMPOS . ", usuario_id, operacao, liberado, created, modified) SELECT id, " . self::CAMPOS . ", 9102, 'INSERT', false, localtimestamp, localtimestamp FROM public.agendamentos WHERE id = :id", ['id' => $id]));
    }

    public static function mutacoesHistorico(): array
    {
        return ['UPDATE' => ['UPDATE public.registros SET usuario_id = 9101 WHERE agendamento_id = :id'], 'DELETE' => ['DELETE FROM public.registros WHERE agendamento_id = :id'], 'TRUNCATE' => ['TRUNCATE public.registros']];
    }

    #[DataProvider('mutacoesHistorico')]
    public function testC14HistoricoImutavel(string $sql): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda();
        $r = $this->historico($id);
        self::assertCount(1, $r, 'Precisa existir historico real antes de tentar adulterar.');
        $this->negar(fn() => $this->banco()->execute($sql, str_contains($sql, ':id') ? ['id' => $id] : []));
        self::assertSame($r, $this->historico($id));
    }

    public function testC15RollbackDesfazAgendaEHistorico(): void
    {
        $this->contexto((string)self::USUARIO_A);
        $db = $this->banco();
        $db->execute('SAVEPOINT hom006_rollback');
        try {
            $id = $this->criarAgenda();
            self::assertCount(1, $this->historico($id));
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_rollback');
            $db->execute('RELEASE SAVEPOINT hom006_rollback');
        }
        self::assertFalse($db->execute('SELECT id FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc'));
        self::assertSame([], $this->historico($id));
    }

    public function testC16TruncateAgendaNaoPodeContornarAuditoria(): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda();
        $this->negar(fn() => $this->banco()->execute('TRUNCATE public.agendamentos'));
        self::assertNotEmpty($this->agenda($id));
    }

    private function chamarFuncaoLiberacao(?int $id, ?string $liberado, string $titulo, int $est = self::A, string $inicio = '2030-06-10 09:00:00.123456', string $fim = '2030-06-10 09:30:00.654321'): array
    {
        $row = $this->banco()->execute('SELECT * FROM public.fn_agendamento(
            CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint),
            CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS integer),
            CAST(? AS timestamp), CAST(? AS timestamp), CAST(? AS text), CAST(? AS varchar),
            CAST(? AS boolean))', [$id, $est, null, null, 1, null, null, null,
                $inicio, $fim, 'Auditoria de liberacao', $titulo, $liberado])->fetch('assoc');
        self::assertIsArray($row);
        return $row;
    }

    public function testC23FuncaoRegistraLiberacaoSemPropagarParaOperacoesSeguintes(): void
    {
        $this->contexto((string)self::USUARIO_A);
        $titulo = $this->nome();
        $ret = $this->chamarFuncaoLiberacao(null, 'true', $titulo);
        self::assertSame(1, (int)$ret['code'], json_encode($ret));
        $row = $this->banco()->execute('SELECT id FROM public.agendamentos WHERE estabelecimento_id = :est AND titulo = :titulo',
            ['est' => self::A, 'titulo' => $titulo])->fetch('assoc');
        self::assertIsArray($row);
        $id = (int)$row['id'];
        $ret = $this->chamarFuncaoLiberacao($id, 'false', $titulo);
        self::assertSame(1, (int)$ret['code'], json_encode($ret));
        $this->banco()->execute("UPDATE public.agendamentos SET descricao = 'Edicao direta' WHERE id = :id", ['id' => $id]);
        $this->banco()->execute('DELETE FROM public.agendamentos WHERE id = :id', ['id' => $id]);
        $r = $this->historico($id);
        self::assertCount(4, $r);
        self::assertSame(['INSERT', 'UPDATE', 'UPDATE', 'DELETE'], array_column($r, 'operacao'));
        self::assertSame([self::USUARIO_A, self::USUARIO_A, self::USUARIO_A, self::USUARIO_A], array_map('intval', array_column($r, 'usuario_id')));
        self::assertSame([1, 0, 0, 0], array_map('intval', array_column($r, 'flag_liberado')));
    }

    public static function valoresLiberacao(): array
    {
        return ['true' => ['true', 1], 'false' => ['false', 0], 'null' => [null, 0]];
    }

    #[DataProvider('valoresLiberacao')]
    public function testC24FuncaoRegistraParametroDaOperacao(?string $liberado, int $esperado): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda();
        $antes = $this->historico($id);
        $ret = $this->chamarFuncaoLiberacao($id, $liberado, $this->nome());
        self::assertSame(1, (int)$ret['code'], json_encode($ret));
        self::assertSame('Auditoria de liberacao', $this->agenda($id)['descricao']);
        $r = $this->historico($id);
        self::assertCount(2, $r);
        self::assertSame($antes[0], $r[0]);
        self::assertSame('UPDATE', $r[1]['operacao']);
        self::assertSame($esperado, (int)$r[1]['flag_liberado']);
    }

    public function testC25LiberacaoNegadaNaoGeraHistorico(): void
    {
        $this->contexto((string)self::USUARIO_A);
        $id = $this->criarAgenda(self::B);
        $antes = $this->agenda($id);
        $historico = $this->historico($id);
        $ret = $this->chamarFuncaoLiberacao($id, 'true', $this->nome());
        self::assertSame(0, (int)$ret['code'], json_encode($ret));
        self::assertSame($antes, $this->agenda($id));
        self::assertSame($historico, $this->historico($id));
    }

    public static function falhasContextoC8(): array
    {
        return ['retorno false' => ['false'], 'excecao PHP' => ['php'], 'excecao SQL' => ['sql']];
    }

    #[DataProvider('falhasContextoC8')]
    public function testC37ContextoRestauraAtorAposRollback(string $modo): void
    {
        $db = $this->banco();
        $this->contexto((string)self::USUARIO_B);
        $id = null;
        $erro = null;
        $resultado = null;
        try {
            $resultado = \App\Service\ContextoAuditoria::executar($db, self::USUARIO_A,
                function (Connection $conexao) use ($modo, &$id) {
                    self::assertSame($this->banco(), $conexao);
                    $id = $this->criarAgenda();
                    $r = $this->historico($id);
                    self::assertCount(1, $r);
                    self::assertSame(self::USUARIO_A, (int)$r[0]['usuario_id']);
                    if ($modo === 'php') {
                        throw new \RuntimeException('HOM006 C8 falha PHP controlada');
                    }
                    if ($modo === 'sql') {
                        $conexao->execute('SELECT 1 / 0');
                        self::fail('A divisao por zero deveria falhar.');
                    }
                    return false;
                }
            );
        } catch (\Exception $e) {
            $erro = $e;
        }
        if ($modo === 'false') {
            self::assertNull($erro);
            self::assertFalse($resultado);
        } elseif ($modo === 'php') {
            self::assertInstanceOf(\RuntimeException::class, $erro);
            self::assertSame('HOM006 C8 falha PHP controlada', $erro->getMessage());
        } else {
            self::assertNotNull($erro);
            $state = false;
            for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
                $state = $state || (string)$e->getCode() === '22012'
                    || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '22012');
            }
            self::assertTrue($state, $erro->getMessage());
        }
        self::assertIsInt($id);
        self::assertTrue($db->inTransaction());
        self::assertFalse($db->execute('SELECT id FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc'));
        self::assertSame([], $this->historico($id));
        $ator = $db->execute("SELECT current_setting('intelixis.usuario_id', true) AS ator")->fetch('assoc');
        self::assertSame((string)self::USUARIO_B, $ator['ator']);
        // A transacao externa continua utilizavel, com o ator anterior.
        $novo = $this->criarAgenda(self::B);
        $r = $this->historico($novo);
        self::assertCount(1, $r);
        $this->conferir($r[0], $this->agenda($novo), $novo, self::USUARIO_B, 'INSERT');
    }

    public static function contextosLiberacaoC8(): array
    {
        return ['vazio' => [''], 'off' => ['off']];
    }

    #[DataProvider('contextosLiberacaoC8')]
    public function testC38FalhaNaAuditoriaRestauraLiberacao(string $anterior): void
    {
        $db = $this->banco();
        $this->contexto((string)self::USUARIO_A);
        $db->execute("SELECT set_config('intelixis.agendamento_liberado', :flag, true)", ['flag' => $anterior]);
        $titulo = 'HOM006 C8 falha controlada';
        // Restricao sintetica, revertida junto com a transacao da fixture.
        $db->execute("ALTER TABLE public.registros ADD CONSTRAINT hom006_c8_falha CHECK (titulo <> 'HOM006 C8 falha controlada')");
        $agendas = $db->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc');
        $historico = $db->execute('SELECT * FROM public.registros ORDER BY id')->fetchAll('assoc');
        $ret = $this->chamarFuncaoLiberacao(null, 'true', $titulo);
        self::assertSame(0, (int)$ret['code'], json_encode($ret));
        self::assertSame($agendas, $db->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc'));
        self::assertSame($historico, $db->execute('SELECT * FROM public.registros ORDER BY id')->fetchAll('assoc'));
        $flag = $db->execute("SELECT current_setting('intelixis.agendamento_liberado', true) AS flag")->fetch('assoc');
        self::assertSame($anterior, $flag['flag']);
        $id = $this->criarAgenda();
        $r = $this->historico($id);
        self::assertCount(1, $r);
        $this->conferir($r[0], $this->agenda($id), $id, self::USUARIO_A, 'INSERT');
    }

    public function testC39UsuarioComHistoricoPodeSerDesativadoMasNaoExcluido(): void
    {
        $db = $this->banco();
        // Usuario ativo de fixture sem vinculo com estabelecimento (9105).
        $usuario = 9105;
        $this->contexto((string)$usuario);
        $id = $this->criarAgenda();
        $r = $this->historico($id);
        self::assertCount(1, $r);
        self::assertSame($usuario, (int)$r[0]['usuario_id']);
        $db->execute('UPDATE public.usuarios SET ativar = false WHERE id = :id', ['id' => $usuario]);
        $row = $db->execute('SELECT ativar::int AS ativo FROM public.usuarios WHERE id = :id', ['id' => $usuario])->fetch('assoc');
        self::assertIsArray($row);
        self::assertSame(0, (int)$row['ativo']);
        $erro = null;
        $db->execute('SAVEPOINT hom006_c8_usuario');
        try {
            $db->execute('DELETE FROM public.usuarios WHERE id = :id', ['id' => $usuario]);
        } catch (\Exception $e) {
            $erro = $e;
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_c8_usuario');
            $db->execute('RELEASE SAVEPOINT hom006_c8_usuario');
        }
        self::assertNotNull($erro, 'Usuario com historico nao pode ser excluido.');
        $state = false;
        $mensagens = '';
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $state = $state || (string)$e->getCode() === '23503'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23503');
            $mensagens .= ' ' . $e->getMessage();
        }
        self::assertTrue($state, $mensagens);
        self::assertStringContainsString('registros_usuario_id_fkey', $mensagens);
        self::assertSame($row, $db->execute('SELECT ativar::int AS ativo FROM public.usuarios WHERE id = :id', ['id' => $usuario])->fetch('assoc'));
        self::assertSame($r, $this->historico($id));
    }

    public function testC40UsuarioSemHistoricoESemVinculosPodeSerExcluido(): void
    {
        $db = $this->banco();
        $usuario = 9105;
        self::assertIsArray($db->execute('SELECT id FROM public.usuarios WHERE id = :id', ['id' => $usuario])->fetch('assoc'));
        self::assertSame([], $db->execute('SELECT id FROM public.registros WHERE usuario_id = :id', ['id' => $usuario])->fetchAll('assoc'));
        $db->execute('DELETE FROM public.usuarios WHERE id = :id', ['id' => $usuario]);
        self::assertFalse($db->execute('SELECT id FROM public.usuarios WHERE id = :id', ['id' => $usuario])->fetch('assoc'));
    }
}
