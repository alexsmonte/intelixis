<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('hom002-profissionais')]
class ProfissionaisHom002Test extends TestCase
{
    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios',
        'app.Security/UsuariosEstabelecimentos',
    ];

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertSame($db, ConnectionManager::get('default'));
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function clinicas(): array
    {
        $rows = $this->banco()->execute('SELECT DISTINCT ON (conta_id) id FROM estabelecimentos WHERE conta_id IN (9101, 9102) ORDER BY conta_id, id')->fetchAll('assoc');
        self::assertGreaterThanOrEqual(2, count($rows));
        return [(int)$rows[0]['id'], (int)$rows[1]['id']];
    }

    private function cadastro(int $clinica, int $tipo = 1, string $documento = '00000987654')
    {
        $this->banco();
        $table = $this->getTableLocator()->get('Profissionais');
        return $table->newEntity([
            'estabelecimento_id' => $clinica, 'tipo' => $tipo, 'documento' => $documento,
            'nome' => 'Cadastro Ficticio HOM002', 'data_nascimento' => null, 'ativar' => true,
        ]);
    }

    public function testMesmoDocumentoEmClinicasDiferentes(): void
    {
        [$a, $b] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a);
        $q = $this->cadastro($b);
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        self::assertNotFalse($table->save($q), json_encode($q->getErrors()));
        self::assertNotSame($p->id, $q->id);
    }

    public function testMesmoDocumentoEmTiposDiferentesNaMesmaClinicaEProibido(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        foreach ([1, 2] as $tipo) {
            $documento = $tipo === 1 ? '00000987654' : '00000987655';
            $p = $this->cadastro($a, $tipo, $documento);
            $q = $this->cadastro($a, 3 - $tipo, $documento);
            self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
            self::assertFalse($table->save($q));
            self::assertArrayHasKey('documento', $q->getErrors());
        }
    }

    public function testInativoContinuaImpedindoDuplicidade(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a);
        $p->ativar = false;
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        $q = $this->cadastro($a);
        self::assertFalse($table->save($q));
        self::assertArrayHasKey('documento', $q->getErrors());
        $p->ativar = true;
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
    }

    public function testCadastroSemVinculosPodeSerExcluido(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a, 2);
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        self::assertTrue($table->excluirCadastro($p));
        self::assertFalse($table->exists(['id' => $p->id]));
    }

    public function testVinculoFinanceiroImpedeExclusaoMasPermiteDesativar(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a, 2);
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        $db = $this->banco();
        $id = $db->execute("INSERT INTO financas (estabelecimento_id, profissional_id, tipo, descricao, data_vencimento, valor) VALUES (:e, :p, 2, 'HOM002 ficticio', '2099-01-01', 1) RETURNING id", ['e' => $a, 'p' => $p->id])->fetch('num')[0];
        $this->deveFalhar(static fn() => $table->excluirCadastro($p), 'fk_financas_profissionais1');
        $p = $table->get($p->id);
        $p->ativar = false;
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        self::assertSame((int)$p->id, (int)$db->execute('SELECT profissional_id FROM financas WHERE id = :id', ['id' => $id])->fetch('num')[0]);
    }

    public function testBloqueioNaoPodeSerApagadoEmCascata(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a);
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        $db = $this->banco();
        $id = $db->execute("INSERT INTO periodos (estabelecimento_id, profissional_id, data_hora_inicio, data_hora_fim, dia_semana, cadeia_id, status) VALUES (:e, :p, '2030-06-10 08:00:00', '2030-06-10 12:00:00', 2, 3, true) RETURNING id", ['e' => $a, 'p' => $p->id])->fetch('num')[0];
        $antes = $db->execute('SELECT * FROM periodos WHERE id = :id', ['id' => $id])->fetch('assoc');
        self::assertIsArray($antes);
        self::assertSame(3, (int)$antes['cadeia_id']);
        $this->deveFalhar(static fn() => $table->excluirCadastro($p), 'fk_pt_profissional');
        self::assertTrue($table->exists(['id' => $p->id]));
        $this->deveFalharNoBanco('DELETE FROM profissionais WHERE id = :id', ['id' => $p->id], 'fk_pt_profissional');
        self::assertTrue($table->exists(['id' => $p->id]));
        self::assertSame($antes, $db->execute('SELECT * FROM periodos WHERE id = :id', ['id' => $id])->fetch('assoc'));
    }

    public function testPeriodoImpedeExclusaoSemPerderProgramacao(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a);
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        $db = $this->banco();
        $db->execute("INSERT INTO periodos (estabelecimento_id, profissional_id, data_hora_inicio, data_hora_fim, dia_semana, cadeia_id, status) VALUES (:e, :p, '2099-01-01 08:00:00', '2099-01-01 12:00:00', 2, 1, true)", ['e' => $a, 'p' => $p->id]);
        $this->deveFalhar(static fn() => $table->excluirCadastro($p), 'fk_pt_profissional');
        self::assertTrue($table->exists(['id' => $p->id]));
        self::assertTrue($table->Periodos->exists(['profissional_id' => $p->id]));
    }

    public function testConvenioImpedeExclusaoSemDesvincular(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a);
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        $db = $this->banco();
        $id = $db->execute("INSERT INTO convenios (estabelecimento_id, nome) VALUES (:e, 'Convenio Ficticio HOM002') RETURNING id", ['e' => $a])->fetch('num')[0];
        $db->execute('INSERT INTO convenios_profissionais (convenio_id, profissional_id) VALUES (:c, :p)', ['c' => $id, 'p' => $p->id]);
        $this->deveFalhar(static fn() => $table->excluirCadastro($p), 'fk_conv_prof_profissional');
        self::assertTrue($table->exists(['id' => $p->id]));
        self::assertTrue($table->Convenios->junction()->exists(['profissional_id' => $p->id, 'convenio_id' => $id]));
    }

    public function testServicoImpedeExclusaoSemDesvincular(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a);
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        $db = $this->banco();
        $id = $db->execute("INSERT INTO servicos (estabelecimento_id, nome, duracao) VALUES (:e, 'Servico Ficticio HOM002', 30) RETURNING id", ['e' => $a])->fetch('num')[0];
        $db->execute('INSERT INTO profissionais_servicos (servico_id, profissional_id) VALUES (:s, :p)', ['s' => $id, 'p' => $p->id]);
        $this->deveFalhar(static fn() => $table->excluirCadastro($p), 'fk_profissionais_has_servicos_profissionais1');
        self::assertTrue($table->exists(['id' => $p->id]));
        self::assertTrue($table->Servicos->junction()->exists(['profissional_id' => $p->id, 'servico_id' => $id]));
    }

    public function testRestricaoUnicaTambemImpedeInsertDireto(): void
    {
        [$a] = $this->clinicas();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $this->cadastro($a);
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        foreach ([1, 2] as $tipo) {
            $this->deveFalharNoBanco("INSERT INTO profissionais (estabelecimento_id, tipo, documento, nome) VALUES (:e, :t, :d, 'Duplicado Ficticio')", ['e' => $a, 't' => $tipo, 'd' => $p->documento], 'uq_documento_por_estabelecimento');
        }
    }

    private function deveFalharNoBanco(string $sql, array $params, string $constraint): void
    {
        $db = $this->banco();
        $this->deveFalhar(static fn() => $db->execute($sql, $params), $constraint);
    }

    private function deveFalhar(callable $operacao, string $constraint): void
    {
        $db = $this->banco();
        $db->execute('SAVEPOINT hom002_check');
        $erro = null;
        try {
            $operacao();
        } catch (\Exception $e) {
            $erro = $e;
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom002_check');
            $db->execute('RELEASE SAVEPOINT hom002_check');
        }
        self::assertNotNull($erro, 'O PostgreSQL deveria rejeitar a operacao.');
        self::assertStringContainsString($constraint, $erro->getMessage());
    }
}
