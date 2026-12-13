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

#[Group('hom005')]
#[Group('hom005b')]
class ClientesProtecaoHom005Test extends TestCase
{
    use IntegrationTestTrait;
    use StorageFotosIsoladoTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios', 'app.Security/UsuariosEstabelecimentos',
    ];

    private const LOCAL = 99511;
    private const EXTERNO = 99512;
    private ?string $hostAnterior = null;
    private Connection $db;

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    private function destinoAutorizado(): Connection
    {
        $db = ConnectionManager::get('test');
        if ($db !== ConnectionManager::get('default')) {
            throw new \RuntimeException('TESTES BLOQUEADOS: conexoes diferentes.');
        }
        $info = $db->execute('SELECT current_database() AS db, current_user AS usr, host(inet_server_addr()) AS addr, inet_server_port() AS port')->fetch('assoc');
        if ($info['db'] !== 'intelixis_test' || $info['usr'] !== 'intelixis_test_app'
            || $info['addr'] !== '127.0.0.1' || (int)$info['port'] !== 5432) {
            throw new \RuntimeException('TESTES BLOQUEADOS: destino nao autorizado.');
        }
        return $db;
    }

    protected function setUp(): void
    {
        $this->db = $this->destinoAutorizado();
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        parent::setUp();
        self::assertTrue($this->db->inTransaction(), 'TransactionStrategy obrigatoria.');
        $this->db->enableSavePoints(true);
        $locator = $this->getTableLocator();
        foreach (['Clientes', 'ClientesConvenios', 'Convenios', 'Consultas', 'Estabelecimentos', 'Agendamentos', 'Financas', 'Orcamentos'] as $alias) {
            self::assertSame($this->db, $locator->get($alias)->getConnection());
        }
        $est = $locator->get('Estabelecimentos');
        self::assertNotSame((int)$est->get(9111)->conta_id, (int)$est->get(9121)->conta_id);
        $this->db->execute("INSERT INTO clientes (id, estabelecimento_id, nome, documento, sexo) VALUES
            (99511, 9111, 'Paciente HOM005 Protecao Local', '00000500160', 'I'),
            (99512, 9121, 'Paciente HOM005 Protecao Externo', '00000500240', 'I')");
        $this->iniciarStorageFotosIsolado();
    }

    protected function tearDown(): void
    {
        try {
            try {
                $this->finalizarStorageFotosIsolado();
            } finally {
                parent::tearDown();
            }
        } finally {
            if ($this->hostAnterior === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $this->hostAnterior;
            }
        }
    }

    private function login(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function excluirAjax(int $id): void
    {
        $this->configRequest(['headers' => [
            'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json',
        ]]);
        $this->enableCsrfToken();
        $this->post('/clientes/delete/' . $id);
    }

    private function json(): array
    {
        self::assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        return $json;
    }

    private function paciente(int $id): array|false
    {
        $row = $this->db->execute('SELECT * FROM clientes WHERE id = :id', ['id' => $id])->fetch('assoc');
        return is_array($row) ? $row : false;
    }

    public static function fksEmCascata(): array
    {
        return [
            'agendamentos' => ['agendamentos', 'fk_age_cliente'],
            'carteiras' => ['clientes_convenios', 'fk_cc_cliente'],
        ];
    }

    #[DataProvider('fksEmCascata')]
    public function testB01FkRestritivaValidada(string $tabela, string $constraint): void
    {
        $row = $this->db->execute("SELECT confdeltype, CASE WHEN convalidated THEN 1 ELSE 0 END AS validada
            FROM pg_constraint WHERE contype = 'f' AND conrelid = to_regclass(:tabela)
            AND confrelid = 'public.clientes'::regclass AND conname = :constraint",
            ['tabela' => 'public.' . $tabela, 'constraint' => $constraint])->fetch('assoc');
        self::assertIsArray($row);
        self::assertSame(1, (int)$row['validada']);
        self::assertSame('r', $row['confdeltype'], $constraint . ' deve usar ON DELETE RESTRICT');
    }

    public static function vinculos(): array
    {
        return [
            'carteira' => ['clientes_convenios', 'fk_cc_cliente'],
            'consulta' => ['consultas', 'fk_consultas_clientes1'],
            'agendamento' => ['agendamentos', 'fk_age_cliente'],
            'financa' => ['financas', 'fk_financas_clientes1'],
            'orcamento' => ['orcamentos', 'orcamentos_cliente_id_fkey'],
        ];
    }

    private function criarVinculo(string $tabela): void
    {
        if ($tabela === 'clientes_convenios') {
            $this->db->execute("INSERT INTO convenios (id, estabelecimento_id, nome, ativar)
                VALUES (99511, 9111, 'Convenio HOM005 Protecao', true)");
            $this->db->execute("INSERT INTO clientes_convenios (id, cliente_id, convenio_id, numero_carteirinha, nome_titular, cpf_titular, status)
                VALUES (99511, 99511, 99511, 'HOM005-B-001', 'Titular Ficticio Local', '00000500160', 'ATIVO')");
        } elseif ($tabela === 'consultas') {
            $this->db->execute('INSERT INTO consultas (id, estabelecimento_id, cliente_id) OVERRIDING SYSTEM VALUE VALUES (99511, 9111, 99511)');
        } elseif ($tabela === 'agendamentos') {
            // Status sintetico, criado na mesma transacao do teste.
            $this->db->execute("INSERT INTO status (id, estabelecimento_id, nome, ativar, cor, created, modified)
                VALUES (99511, 9111, 'HOM005 Protecao', true, '#123456', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            \App\Service\ContextoAuditoria::executar($this->db, 9102, fn () => $this->db->execute("INSERT INTO agendamentos (id, estabelecimento_id, cliente_id, statu_id, data_hora_inicio, data_hora_fim)
                VALUES (99511, 9111, 99511, 99511, '2026-12-08 09:00:00', '2026-12-08 10:00:00')"));
        } elseif ($tabela === 'financas') {
            $this->db->execute("INSERT INTO financas (id, estabelecimento_id, cliente_id, tipo, descricao, data_vencimento, valor)
                VALUES (99511, 9111, 99511, 1, 'Lancamento sintetico HOM005', '2026-12-08', 100.00)");
        } elseif ($tabela === 'orcamentos') {
            $usuario = $this->getTableLocator()->get('Usuarios')->find()
                ->select(['id'])->where(['email' => 'usuario-a1@example.invalid'])->firstOrFail();
            $this->db->execute("INSERT INTO orcamentos (id, estabelecimento_id, usuario_id, cliente_id, valor_total)
                VALUES (99511, 9111, :usuario, 99511, 100.00)", ['usuario' => $usuario->id]);
        } else {
            throw new \LogicException('Vinculo de teste desconhecido.');
        }
    }

    private function vinculo(string $tabela): array|false
    {
        // Apenas nomes fixos dos cenarios de teste, nunca entrada HTTP.
        self::assertContains($tabela, ['clientes_convenios', 'consultas', 'agendamentos', 'financas', 'orcamentos']);
        $row = $this->db->execute("SELECT * FROM {$tabela} WHERE cliente_id = :id", ['id' => self::LOCAL])->fetch('assoc');
        return is_array($row) ? $row : false;
    }

    private function assertViolacaoFk(?\Throwable $erro, string $constraint): void
    {
        self::assertNotNull($erro, 'O PostgreSQL deveria impedir a exclusao.');
        $sqlstate = false;
        $mensagens = '';
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $mensagens .= ' ' . $e->getMessage();
            $sqlstate = $sqlstate || (string)$e->getCode() === '23503' || str_contains($e->getMessage(), '23503');
            if ($e instanceof \PDOException) {
                $sqlstate = $sqlstate || ($e->errorInfo[0] ?? null) === '23503';
            }
        }
        self::assertTrue($sqlstate, $mensagens);
        self::assertStringContainsString($constraint, $mensagens);
    }

    #[DataProvider('vinculos')]
    public function testB02BancoImpedeExclusaoComVinculo(string $tabela, string $constraint): void
    {
        $this->criarVinculo($tabela);
        $antes = $this->paciente(self::LOCAL);
        $vinculo = $this->vinculo($tabela);
        self::assertIsArray($antes);
        self::assertIsArray($vinculo);
        $this->db->execute('SAVEPOINT hom005b_exclusao');
        $erro = null;
        try {
            $this->db->execute('DELETE FROM clientes WHERE id = :id', ['id' => self::LOCAL]);
        } catch (\Throwable $e) {
            $erro = $e;
        } finally {
            $this->db->execute('ROLLBACK TO SAVEPOINT hom005b_exclusao');
            $this->db->execute('RELEASE SAVEPOINT hom005b_exclusao');
        }
        $this->assertViolacaoFk($erro, $constraint);
        self::assertSame($antes, $this->paciente(self::LOCAL));
        self::assertSame($vinculo, $this->vinculo($tabela));
        self::assertTrue($this->db->inTransaction());
    }

    #[DataProvider('vinculos')]
    public function testB03HttpBloqueiaExclusaoSemDesvincular(string $tabela, string $constraint): void
    {
        $this->criarVinculo($tabela);
        $this->login();
        $antes = $this->paciente(self::LOCAL);
        $vinculo = $this->vinculo($tabela);
        $externo = $this->paciente(self::EXTERNO);
        self::assertIsArray($antes);
        self::assertIsArray($vinculo);
        self::assertIsArray($externo);
        $this->excluirAjax(self::LOCAL);
        $this->assertResponseCode(409);
        $json = $this->json();
        self::assertFalse($json['success'] ?? null);
        self::assertSame('Este paciente possui vínculos e não pode ser excluído.', $json['message'] ?? null);
        self::assertStringNotContainsString($constraint, (string)$this->_response->getBody());
        self::assertStringNotContainsString('SQLSTATE', (string)$this->_response->getBody());
        self::assertSame($antes, $this->paciente(self::LOCAL));
        self::assertSame($vinculo, $this->vinculo($tabela));
        self::assertSame($externo, $this->paciente(self::EXTERNO));
    }

    public function testB04HttpExcluiPacienteSemVinculos(): void
    {
        $this->login();
        $externo = $this->paciente(self::EXTERNO);
        $this->excluirAjax(self::LOCAL);
        $this->assertResponseCode(200);
        self::assertTrue($this->json()['success'] ?? null);
        self::assertFalse($this->paciente(self::LOCAL));
        self::assertSame($externo, $this->paciente(self::EXTERNO));
    }

    public function testB05HttpNaoExcluiPacienteExterno(): void
    {
        $this->login();
        $externo = $this->paciente(self::EXTERNO);
        $local = $this->paciente(self::LOCAL);
        $this->excluirAjax(self::EXTERNO);
        $this->assertResponseCode(404);
        self::assertSame($externo, $this->paciente(self::EXTERNO));
        self::assertSame($local, $this->paciente(self::LOCAL));
    }
}
