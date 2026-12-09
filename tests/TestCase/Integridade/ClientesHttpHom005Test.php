<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('hom005')]
#[Group('hom005a')]
class ClientesHttpHom005Test extends TestCase
{
    use IntegrationTestTrait;
    use StorageFotosIsoladoTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios', 'app.Security/UsuariosEstabelecimentos',
    ];

    private const A = 9111;
    private const B = 9121;
    private const ID_A = 99501;
    private const ID_B = 99502;
    // Documentos sinteticos com digitos verificadores validos, sem dados reais.
    private const CPF_A = '00000500160';
    private const CPF_B = '00000500240';
    private const CPF_NOVO = '00000500321';
    private const DATA_FORJADA = '2001-01-01 00:00:00';
    private ?string $hostAnterior = null;
    private Table $clientes;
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
        $this->clientes = $this->getTableLocator()->get('Clientes');
        self::assertSame($this->db, $this->clientes->getConnection());
        $estabelecimentos = $this->getTableLocator()->get('Estabelecimentos');
        self::assertSame($this->db, $estabelecimentos->getConnection());
        self::assertNotSame((int)$estabelecimentos->get(self::A)->conta_id, (int)$estabelecimentos->get(self::B)->conta_id);

        // Registros de preparacao independentes das regras que serao homologadas.
        $this->db->execute(
            "INSERT INTO clientes (id, estabelecimento_id, nome, documento, sexo, created, modified)
             VALUES (99501, 9111, 'Paciente HOM005 Local', :cpf_a, 'I', '2020-01-01', '2020-01-01'),
                    (99502, 9121, 'Paciente HOM005 Externo', :cpf_b, 'I', '2020-01-01', '2020-01-01')",
            ['cpf_a' => self::CPF_A, 'cpf_b' => self::CPF_B]
        );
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
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function dados(array $extra = []): array
    {
        return array_replace([
            'nome' => 'Paciente HOM005 Novo', 'documento' => self::CPF_NOVO,
            'sexo' => 'I', 'data_nascimento' => '',
        ], $extra);
    }

    private function estado(int $id): array
    {
        return $this->clientes->find()->where(['Clientes.id' => $id])
            ->disableHydration()->firstOrFail();
    }

    private function novoRegistro(): array
    {
        $rows = $this->clientes->find()->where(['Clientes.documento' => self::CPF_NOVO])
            ->disableHydration()->all()->toList();
        self::assertCount(1, $rows);
        return $rows[0];
    }

    private function total(): int
    {
        return $this->clientes->find()->count();
    }

    private function ajax(): void
    {
        $this->configRequest(['headers' => [
            'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json',
        ]]);
    }

    private function json(): array
    {
        self::assertSame('application/json', $this->_response->getType());
        $data = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }

    public function testA01CadastroUsaSessaoIgnoraIdEEstabelecimentoEnviados(): void
    {
        $this->login();
        $externo = $this->estado(self::ID_B);
        $total = $this->total();
        $this->enableCsrfToken();
        $this->post('/clientes/novo', $this->dados([
            'id' => self::ID_B, 'estabelecimento_id' => self::B,
            'estabelecimento' => ['id' => self::B], 'foto' => '1',
        ]));
        $this->assertResponseCode(302);
        $novo = $this->novoRegistro();
        self::assertSame(self::A, (int)$novo['estabelecimento_id']);
        self::assertNotSame(self::ID_B, (int)$novo['id']);
        self::assertFalse((bool)$novo['foto']);
        self::assertSame($total + 1, $this->total());
        self::assertEquals($externo, $this->estado(self::ID_B));
    }

    public function testA02EdicaoPreservaIdEstabelecimentoERegistroExterno(): void
    {
        $this->login();
        $externo = $this->estado(self::ID_B);
        $total = $this->total();
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, $this->dados([
            'nome' => 'Paciente HOM005 Atualizado', 'documento' => self::CPF_A,
            'id' => self::ID_B, 'estabelecimento_id' => self::B,
            'estabelecimento' => ['id' => self::B], 'foto' => '1',
        ]));
        $this->assertResponseCode(302);
        $local = $this->estado(self::ID_A);
        self::assertSame('Paciente HOM005 Atualizado', $local['nome']);
        self::assertSame(self::A, (int)$local['estabelecimento_id']);
        self::assertFalse((bool)$local['foto']);
        self::assertEquals($externo, $this->estado(self::ID_B));
        self::assertSame($total, $this->total());
    }

    public function testA03PostEdicaoExternaRetorna404SemAlterar(): void
    {
        $this->login();
        $externo = $this->estado(self::ID_B);
        $local = $this->estado(self::ID_A);
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_B, $this->dados(['estabelecimento_id' => self::A]));
        $this->assertResponseCode(404);
        self::assertEquals($externo, $this->estado(self::ID_B));
        self::assertEquals($local, $this->estado(self::ID_A));
    }

    public function testA04GetExclusaoNaoRemovePaciente(): void
    {
        $this->login();
        $local = $this->estado(self::ID_A);
        $this->get('/clientes/delete/' . self::ID_A);
        $this->assertResponseCode(405);
        self::assertEquals($local, $this->estado(self::ID_A));
    }

    public function testA05ExclusaoDePacienteSemVinculos(): void
    {
        $this->login();
        $externo = $this->estado(self::ID_B);
        $total = $this->total();
        $this->enableCsrfToken();
        $this->post('/clientes/delete/' . self::ID_A);
        $this->assertResponseCode(302);
        self::assertFalse($this->clientes->exists(['id' => self::ID_A]));
        self::assertSame($total - 1, $this->total());
        self::assertEquals($externo, $this->estado(self::ID_B));
    }

    public function testA06CadastroAjaxRetornaPacientePersistido(): void
    {
        $this->login();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados(['estabelecimento_id' => self::B]));
        $this->assertResponseCode(200);
        $json = $this->json();
        self::assertTrue($json['success'] ?? false);
        $novo = $this->novoRegistro();
        self::assertSame((int)$novo['id'], (int)($json['data']['id'] ?? 0));
        self::assertSame($novo['nome'], $json['data']['nome'] ?? null);
        self::assertSame(self::A, (int)$novo['estabelecimento_id']);
    }

    public function testA07CadastroAjaxInvalidoRetornaErroJsonSemGravar(): void
    {
        $this->login();
        $total = $this->total();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados(['nome' => 'A']));
        self::assertSame($total, $this->total());
        self::assertContains($this->_response->getStatusCode(), [200, 400, 422]);
        $json = $this->json();
        self::assertFalse($json['success'] ?? null);
    }

    public function testA08EdicaoInvalidaPreservaCadastro(): void
    {
        $this->login();
        $local = $this->estado(self::ID_A);
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, $this->dados(['nome' => 'A', 'documento' => self::CPF_A]));
        self::assertContains($this->_response->getStatusCode(), [200, 400, 422]);
        self::assertEquals($local, $this->estado(self::ID_A));
    }

    public function testA09CadastroNaoAceitaTimestampsForjados(): void
    {
        $this->login();
        $this->enableCsrfToken();
        $this->post('/clientes/novo', $this->dados(['created' => self::DATA_FORJADA, 'modified' => self::DATA_FORJADA]));
        $this->assertResponseCode(302);
        $novo = $this->novoRegistro();
        self::assertNotNull($novo['created']);
        self::assertNotNull($novo['modified']);
        self::assertNotSame(self::DATA_FORJADA, $novo['created']->format('Y-m-d H:i:s'));
        self::assertNotSame(self::DATA_FORJADA, $novo['modified']->format('Y-m-d H:i:s'));
    }

    public function testA10EdicaoNaoAceitaTimestampsForjados(): void
    {
        $this->login();
        $antes = $this->estado(self::ID_A);
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, $this->dados([
            'nome' => 'Paciente HOM005 Atualizado', 'documento' => self::CPF_A,
            'created' => self::DATA_FORJADA, 'modified' => self::DATA_FORJADA,
        ]));
        $this->assertResponseCode(302);
        $depois = $this->estado(self::ID_A);
        self::assertSame('Paciente HOM005 Atualizado', $depois['nome']);
        self::assertEquals($antes['created'], $depois['created']);
        self::assertNotNull($depois['modified']);
        self::assertNotSame(self::DATA_FORJADA, $depois['modified']->format('Y-m-d H:i:s'));
    }

    public static function entradasMalformadas(): array
    {
        return [
            'data como array' => [['data_nascimento' => ['invalida']]],
            'data invalida' => [['data_nascimento' => 'data-invalida']],
            'documento como array' => [['documento' => ['invalido']]],
        ];
    }

    #[DataProvider('entradasMalformadas')]
    public function testA11RejeitaEntradaMalformadaSemErro500(array $extra): void
    {
        $this->login();
        $total = $this->total();
        $this->enableCsrfToken();
        $this->post('/clientes/novo', $this->dados($extra));
        self::assertSame($total, $this->total());
        self::assertContains($this->_response->getStatusCode(), [200, 400, 422]);
    }

    public function testA12SemAutenticacaoNaoExpoeBusca(): void
    {
        $this->get('/clientes/search?q=Paciente%20HOM005');
        self::assertContains($this->_response->getStatusCode(), [302, 401, 403]);
        $this->assertResponseNotContains('Paciente HOM005 Local');
        $this->assertResponseNotContains('Paciente HOM005 Externo');
    }

    public static function datasValidas(): array
    {
        return [
            'ISO bissexto' => ['2000-02-29', '2000-02-29'],
            'brasileiro bissexto' => ['29/02/2000', '2000-02-29'],
        ];
    }

    #[DataProvider('datasValidas')]
    public function testA13CadastroPersisteDataValida(string $entrada, string $esperada): void
    {
        $this->login();
        $this->enableCsrfToken();
        $this->post('/clientes/novo', $this->dados(['data_nascimento' => $entrada]));
        $this->assertResponseCode(302);
        $novo = $this->novoRegistro();
        self::assertNotNull($novo['data_nascimento']);
        self::assertSame($esperada, $novo['data_nascimento']->format('Y-m-d'));
    }

    public static function datasInvalidasEdicao(): array
    {
        return [
            'array' => [['invalida']],
            'dia inexistente' => ['2023-02-29'],
            'texto relativo' => ['tomorrow'],
        ];
    }

    #[DataProvider('datasInvalidasEdicao')]
    public function testA14EdicaoRejeitaDataInvalidaSemAlterarCadastro(mixed $entrada): void
    {
        $this->login();
        $this->db->execute("UPDATE clientes SET data_nascimento = DATE '2000-02-29' WHERE id = 99501");
        $antes = $this->estado(self::ID_A);
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, $this->dados([
            'nome' => 'Paciente HOM005 Alteracao Indevida', 'documento' => self::CPF_A,
            'data_nascimento' => $entrada,
        ]));
        $this->assertResponseCode(400);
        self::assertEquals($antes, $this->estado(self::ID_A));
    }

    public static function datasEdicao(): array
    {
        return [
            'omissao preserva' => [false, '', '2000-02-29'],
            'vazio remove' => [true, '', null],
            'data valida substitui' => [true, '01/03/2000', '2000-03-01'],
        ];
    }

    #[DataProvider('datasEdicao')]
    public function testA15EdicaoTrataDataOpcional(bool $enviar, string $entrada, ?string $esperada): void
    {
        $this->login();
        $this->db->execute("UPDATE clientes SET data_nascimento = DATE '2000-02-29' WHERE id = 99501");
        $dados = $this->dados([
            'nome' => 'Paciente HOM005 Data Editada', 'documento' => self::CPF_A,
            'data_nascimento' => $entrada,
        ]);
        if (!$enviar) {
            unset($dados['data_nascimento']);
        }
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, $dados);
        $this->assertResponseCode(302);
        $depois = $this->estado(self::ID_A);
        self::assertSame('Paciente HOM005 Data Editada', $depois['nome']);
        self::assertSame($esperada, $depois['data_nascimento']?->format('Y-m-d'));
    }
}
