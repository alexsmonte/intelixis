<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('integridade-procedimentos')]
class ProcedimentosIntegridadeTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios', 'app.Security/UsuariosEstabelecimentos',
    ];

    private ?string $hostAnterior = null;

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        parent::setUp();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            if ($this->hostAnterior === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $this->hostAnterior;
            }
        }
    }

    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        $this->assertSame('intelixis_test', $db->execute('SELECT current_database() AS banco')->fetch('assoc')['banco']);
        $this->assertSame($db, ConnectionManager::get('default'));
        $this->assertTrue($db->inTransaction(), 'Exige transacao ativa; nenhuma escrita fora dela.');
        return $db;
    }

    private function preparar(bool $login = true): void
    {
        $db = $this->banco();
        $db->execute("INSERT INTO clientes (id, estabelecimento_id, nome, documento, sexo) VALUES
            (96101, 9111, 'Paciente Ficticio Um', '00000096101', 'I'),
            (96102, 9111, 'Paciente Ficticio Dois', '00000096102', 'I'),
            (96103, 9121, 'Paciente Ficticio Tres', '00000096103', 'I')");
        $db->execute("INSERT INTO convenios (id, estabelecimento_id, nome, ativar) VALUES
            (96201, 9111, 'Convenio Ficticio A', true),
            (96202, 9121, 'Convenio Ficticio B', true),
            (96203, 9111, 'Convenio Ficticio Desativado', false)");
        // O vinculo 96305 e deliberadamente inconsistente para verificar a regra da aplicacao.
        $db->execute("INSERT INTO clientes_convenios (id, cliente_id, convenio_id, numero_carteirinha, nome_titular, cpf_titular, status) VALUES
            (96301, 96101, 96201, 'ATIVO-1', 'Titular Ficticio Um', '00000096101', 'ATIVO'),
            (96302, 96102, 96201, 'OUTRO-1', 'Titular Ficticio Dois', '00000096102', 'ATIVO'),
            (96303, 96101, 96201, 'CANCELADO-1', 'Titular Ficticio Um', '00000096101', 'CANCELADO'),
            (96304, 96101, 96201, 'SUSPENSO-1', 'Titular Ficticio Um', '00000096101', 'SUSPENSO'),
            (96305, 96101, 96202, 'OUTRA-CLINICA', 'Titular Ficticio Um', '00000096101', 'ATIVO'),
            (96306, 96101, 96203, 'DESATIVADO-1', 'Titular Ficticio Um', '00000096101', 'ATIVO'),
            (96307, 96101, 96201, 'ATIVO-2', 'Titular Ficticio Um', '00000096101', 'ATIVO')");
        $db->execute("INSERT INTO consultas (id, estabelecimento_id, cliente_id) OVERRIDING SYSTEM VALUE VALUES
            (96401, 9111, 96101), (96402, 9111, 96102), (96403, 9121, 96103)");
        $db->execute("INSERT INTO profissionais (id, estabelecimento_id, nome, tipo, documento, ativar) VALUES
            (96501, 9111, 'Profissional Ficticio A', 1, '00000096501', true),
            (96502, 9121, 'Profissional Ficticio B', 1, '00000096502', true)");
        $db->execute("INSERT INTO servicos (id, estabelecimento_id, nome, duracao, ativar, valor) VALUES
            (96601, 9111, 'Servico Ficticio A', 30, true, 100),
            (96602, 9121, 'Servico Ficticio B', 30, true, 100)");
        if (!$login) {
            return;
        }
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function dados(?int $carteira, array $extras = []): array
    {
        return array_replace([
            'consulta_id' => 96401, 'servico_id' => 96601, 'profissional_id' => 96501,
            'quantidade' => 1, 'valor_unitario' => '100.00', 'desconto' => '0.00',
            'aprovar' => false, 'parcelar' => false, 'parcelas' => 1,
            'clientes_convenio_id' => $carteira,
        ], $extras);
    }

    private function enviar(array $data): void
    {
        $this->enableCsrfToken();
        $this->post('/procedimentos/salvar', $data);
    }

    private function resposta(): array
    {
        $this->assertResponseCode(200);
        $body = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($body);
        return $body;
    }

    private function total(): int
    {
        return (int)$this->banco()->execute('SELECT COUNT(*) AS total FROM procedimentos WHERE consulta_id IN (96401,96402,96403)')->fetch('assoc')['total'];
    }

    private function registro(int $id): array
    {
        $row = $this->banco()->execute('SELECT * FROM procedimentos WHERE id = :id', ['id' => $id], ['id' => 'integer'])->fetch('assoc');
        $this->assertIsArray($row);
        return $row;
    }

    private function inserirHistorico(int $carteira = 96301, bool $aprovado = false): void
    {
        $this->banco()->execute('INSERT INTO procedimentos (id, consulta_id, servico_id, profissional_id, quantidade, valor_unitario, aprovar, clientes_convenio_id) VALUES (96701, 96401, 96601, 96501, 1, 100, :aprovado, :carteira)',
            ['aprovado' => $aprovado, 'carteira' => $carteira], ['aprovado' => 'boolean', 'carteira' => 'integer']);
    }

    private function rejeicaoCarteira(): void
    {
        $body = $this->resposta();
        $this->assertFalse($body['success'] ?? null, json_encode($body));
        $this->assertArrayHasKey('clientes_convenio_id', $body['errors'] ?? [], json_encode($body));
    }

    private function violacaoFK(string $sql): void
    {
        $db = $this->banco();
        $db->execute('SAVEPOINT proc_fk_teste');
        $erro = null;
        try {
            $db->execute($sql);
        } catch (\Exception $e) {
            $erro = $e;
        } finally {
            // Recupera a transacao PostgreSQL mesmo apos erro SQLSTATE 23503.
            $db->execute('ROLLBACK TO SAVEPOINT proc_fk_teste');
            $db->execute('RELEASE SAVEPOINT proc_fk_teste');
        }
        $this->assertNotNull($erro, 'O PostgreSQL deveria rejeitar a operacao.');
        $mensagens = '';
        $sqlstate = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $mensagens .= ' ' . $e->getMessage();
            $sqlstate = $sqlstate || (string)$e->getCode() === '23503' || str_contains($e->getMessage(), '23503');
            if ($e instanceof \PDOException) {
                $sqlstate = $sqlstate || ($e->errorInfo[0] ?? null) === '23503';
            }
        }
        $this->assertTrue($sqlstate, $mensagens);
        $this->assertStringContainsString('fk_procedimentos_clientes_convenios', $mensagens);
        $this->assertTrue($db->inTransaction());
    }

    public function testProc001FkRejeitaCarteiraInexistente(): void
    {
        $this->preparar(false);
        $this->violacaoFK('INSERT INTO procedimentos (id, consulta_id, servico_id, profissional_id, quantidade, valor_unitario, clientes_convenio_id) VALUES (96701,96401,96601,96501,1,100,96999)');
        $this->assertSame(0, $this->total());
    }

    public function testProc002FkBloqueiaExclusaoDaCarteiraUtilizada(): void
    {
        $this->preparar(false);
        $this->inserirHistorico();
        $this->violacaoFK('DELETE FROM clientes_convenios WHERE id = 96301');
        $this->assertSame(96301, (int)$this->registro(96701)['clientes_convenio_id']);
        $this->assertSame(1, (int)$this->banco()->execute('SELECT COUNT(*) AS total FROM clientes_convenios WHERE id = 96301')->fetch('assoc')['total']);
    }

    public static function carteirasInvalidas(): array
    {
        return [
            'PROC-003 outro paciente' => [96302],
            'PROC-004 cancelada' => [96303],
            'PROC-008 outro estabelecimento' => [96305],
            'PROC-012 suspensa' => [96304],
            'PROC-013 operadora desativada' => [96306],
            'PROC-015 inexistente via controller' => [96999],
        ];
    }

    #[DataProvider('carteirasInvalidas')]
    public function testRejeitaCarteiraInvalida(int $id): void
    {
        $this->preparar();
        $this->enviar($this->dados($id));
        $this->rejeicaoCarteira();
        $this->assertSame(0, $this->total());
    }

    public function testProc005PermiteParticular(): void
    {
        $this->preparar();
        $this->enviar($this->dados(null));
        $body = $this->resposta();
        $this->assertTrue($body['success'] ?? null, json_encode($body));
        $this->assertNull($this->registro((int)$body['id'])['clientes_convenio_id']);
        $this->assertSame(1, $this->total());
    }

    public function testProc006MantemCarteiraHistoricaAoEditar(): void
    {
        $this->preparar();
        $this->inserirHistorico(96303);
        $this->enviar($this->dados(96303, ['id' => 96701, 'quantidade' => 2]));
        $body = $this->resposta();
        $this->assertTrue($body['success'] ?? null, json_encode($body));
        $row = $this->registro(96701);
        $this->assertSame(96303, (int)$row['clientes_convenio_id']);
        $this->assertSame(2, (int)$row['quantidade']);
        $this->assertSame(1, $this->total());
    }

    public static function trocasHistoricas(): array
    {
        return ['remover para particular' => [null], 'substituir por ativa' => [96307]];
    }

    #[DataProvider('trocasHistoricas')]
    public function testProc007BloqueiaTrocaHistorica(?int $nova): void
    {
        $this->preparar();
        $this->inserirHistorico(96303);
        $antes = $this->registro(96701);
        $this->enviar($this->dados($nova, ['id' => 96701, 'quantidade' => 2]));
        $this->rejeicaoCarteira();
        $this->assertSame($antes, $this->registro(96701));
    }

    public function testProc009PermiteCarteiraAtiva(): void
    {
        $this->preparar();
        $this->enviar($this->dados(96301));
        $body = $this->resposta();
        $this->assertTrue($body['success'] ?? null, json_encode($body));
        $row = $this->registro((int)$body['id']);
        $this->assertSame(96301, (int)$row['clientes_convenio_id']);
        $this->assertSame(96401, (int)$row['consulta_id']);
        $this->assertSame(1, $this->total());
    }

    public function testProc010RejeitaConsultaDeOutraClinica(): void
    {
        $this->preparar();
        $this->enviar($this->dados(null, ['consulta_id' => 96403, 'servico_id' => 96602, 'profissional_id' => 96502]));
        $this->assertResponseCode(404);
        $this->assertSame(0, $this->total());
    }

    public function testProc011RejeitaTrocaAposAprovacao(): void
    {
        $this->preparar();
        $this->inserirHistorico(96301, true);
        $antes = $this->registro(96701);
        // Mesmo se o cliente tentar enviar aprovar=false, a regra usa o valor gravado.
        $this->enviar($this->dados(96307, ['id' => 96701, 'aprovar' => false]));
        $this->rejeicaoCarteira();
        $this->assertSame($antes, $this->registro(96701));
    }

    public function testProc014RejeitaTransferenciaEntreConsultas(): void
    {
        $this->preparar();
        $this->inserirHistorico();
        $antes = $this->registro(96701);
        $this->enviar($this->dados(96302, ['id' => 96701, 'consulta_id' => 96402]));
        $this->assertResponseCode(400);
        $this->assertSame($antes, $this->registro(96701));
    }
}
