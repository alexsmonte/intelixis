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
#[Group('hom005d')]
class ClientesNomeSocialHom005Test extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios', 'app.Security/UsuariosEstabelecimentos',
    ];

    private const A = 9111;
    private const B = 9121;
    private const ID_A = 99601;
    private const ID_B = 99602;
    // Documentos sinteticos com digitos verificadores validos, sem dados reais.
    private const CPF_A = '00000500160';
    private const CPF_B = '00000500240';
    private const CPF_NOVO = '00000500321';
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
            "INSERT INTO clientes (id, estabelecimento_id, nome, nome_social, documento, sexo, created, modified)
             VALUES (99601, 9111, 'Nome Civil Local', 'Nome Social Local', :cpf_a, 'I', '2020-01-01', '2020-01-01'),
                    (99602, 9121, 'Nome Civil Externo', 'Nome Social Externo', :cpf_b, 'I', '2020-01-01', '2020-01-01')",
            ['cpf_a' => self::CPF_A, 'cpf_b' => self::CPF_B]
        );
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

    public static function nomesSociais(): array
    {
        return [
            'preenchido' => ['Nome Social Ficticio', 'Nome Social Ficticio'],
            'nulo' => [null, 'Nome Civil Ficticio'],
            'vazio' => ['', 'Nome Civil Ficticio'],
            'somente espacos' => ['   ', 'Nome Civil Ficticio'],
        ];
    }

    #[DataProvider('nomesSociais')]
    public function testD01NomeExibicaoDaEntity(?string $social, string $esperado): void
    {
        // Instancia diretamente para verificar inclusive dados legados vazios.
        $cliente = new \App\Model\Entity\Cliente([
            'nome' => 'Nome Civil Ficticio', 'nome_social' => $social,
        ]);
        self::assertSame($esperado, $cliente->nome_exibicao);
        self::assertSame($esperado, $cliente->toArray()['nome_exibicao'] ?? null);
        self::assertSame('Nome Civil Ficticio', $cliente->nome);
        self::assertSame($social, $cliente->nome_social);
    }

    public static function termosLocais(): array
    {
        return ['nome civil' => ['Nome Civil Local'], 'nome social' => ['Nome Social Local']];
    }

    private function pesquisar(string $termo): array
    {
        $this->get('/clientes/search?q=' . rawurlencode($termo) . '&estabelecimento_id=' . self::B);
        $this->assertResponseCode(200);
        $json = $this->json();
        self::assertIsArray($json['data'] ?? null);
        return $json['data'];
    }

    #[DataProvider('termosLocais')]
    public function testD02SearchEncontraPelosDoisNomes(string $termo): void
    {
        $this->login();
        $rows = $this->pesquisar($termo);
        self::assertCount(1, $rows);
        self::assertSame(self::ID_A, (int)$rows[0]['id']);
        self::assertSame('Nome Civil Local', $rows[0]['nome']);
        self::assertSame('Nome Social Local', $rows[0]['nome_social']);
        self::assertSame('Nome Social Local', $rows[0]['nome_exibicao'] ?? null);
    }

    private function localizar(string $termo): array
    {
        $this->get('/clientes/localizar?termo=' . rawurlencode($termo));
        $this->assertResponseCode(200);
        return $this->json();
    }

    #[DataProvider('termosLocais')]
    public function testD03LocalizarRetornaNomeSocial(string $termo): void
    {
        $this->login();
        $rows = $this->localizar($termo);
        self::assertCount(1, $rows);
        self::assertSame(self::ID_A, (int)$rows[0]['id']);
        self::assertSame('Nome Social Local', $rows[0]['label']);
        self::assertArrayHasKey('aniversario', $rows[0]);
    }

    public function testD04SearchNomeSocialNaoExpoeOutraClinica(): void
    {
        $this->login();
        self::assertSame([], $this->pesquisar('Nome Social Externo'));
    }

    public function testD05LocalizarNomeSocialNaoExpoeOutraClinica(): void
    {
        $this->login();
        self::assertSame([], $this->localizar('Nome Social Externo'));
    }

    public function testD06CadastroAjaxPreservaNomeCivilERetornaNomeExibicao(): void
    {
        $this->login();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados(['nome_social' => 'Nome Social Novo']));
        $this->assertResponseCode(200);
        $json = $this->json();
        self::assertTrue($json['success'] ?? false);
        self::assertSame('Paciente HOM005 Novo', $json['data']['nome']);
        self::assertSame('Nome Social Novo', $json['data']['nome_exibicao'] ?? null);
        $row = $this->estado((int)$json['data']['id']);
        self::assertSame('Paciente HOM005 Novo', $row['nome']);
        self::assertSame('Nome Social Novo', $row['nome_social']);
    }

    public static function formatosVisualizacao(): array
    {
        return ['pagina' => [false], 'modal' => [true]];
    }

    #[DataProvider('formatosVisualizacao')]
    public function testD07VisualizacaoApresentaOsDoisNomes(bool $ajax): void
    {
        $this->login();
        if ($ajax) {
            $this->configRequest(['headers' => ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html']]);
        }
        $this->get('/clientes/visualizar/' . self::ID_A);
        $this->assertResponseCode(200);
        $this->assertResponseContains('Nome Social Local');
        $this->assertResponseContains('Nome Civil Local');
    }

    public function testD08RemoverNomeSocialRetornaAoNomeCivil(): void
    {
        $this->login();
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, ['nome' => 'Nome Civil Local', 'documento' => self::CPF_A, 'sexo' => 'I', 'nome_social' => '']);
        $this->assertResponseCode(302);
        $row = $this->estado(self::ID_A);
        self::assertSame('Nome Civil Local', $row['nome']);
        self::assertSame('', trim((string)$row['nome_social']));
        $rows = $this->localizar('Nome Civil Local');
        self::assertCount(1, $rows);
        self::assertSame(self::ID_A, (int)$rows[0]['id']);
        self::assertSame('Nome Civil Local', $rows[0]['label']);
    }
}
