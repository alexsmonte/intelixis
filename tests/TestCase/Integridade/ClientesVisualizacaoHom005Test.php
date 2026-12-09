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
#[Group('hom005g')]
#[Group('hom005g2')]
class ClientesVisualizacaoHom005Test extends TestCase
{
    use IntegrationTestTrait;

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
    private ?string $hostAnterior = null;
    private Table $clientes;
    private Connection $db;
    private Table $carteiras;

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
        $this->carteiras = $this->getTableLocator()->get('ClientesConvenios');
        self::assertSame($this->db, $this->carteiras->getConnection());
        $this->db->execute("INSERT INTO convenios (id, estabelecimento_id, nome, ativar) VALUES
            (99511, 9111, 'Convenio Local Ativo', true),
            (99512, 9111, 'Convenio Local Inativo', false),
            (99513, 9121, 'Convenio Externo Ativo', true)");
        $this->db->execute("UPDATE clientes SET nome_social = 'Nome Social G2', logradouro = 'Rua Ficticia G2',
            numero = '123', complemento = 'Sala Ficticia G2', bairro = 'Bairro Ficticio G2', cidade = 'Manaus',
            uf = 'AM', cep = '69000000', nome_responsavel = 'Responsavel Ficticio G2'
            WHERE id = 99501");
        $this->db->execute("INSERT INTO clientes_convenios
            (id, cliente_id, convenio_id, numero_carteirinha, nome_titular, cpf_titular, is_titular, status)
            VALUES (99521, 99501, 99511, 'ATIVA-G2-001', 'Titular Ficticio', '00000500160', true, 'ATIVO'),
                   (99522, 99501, 99512, 'HISTORICA-G2-002', 'Titular Historico', '00000000000', true, 'CANCELADO'),
                   (99523, 99502, 99513, 'EXTERNA-G2-003', 'Titular Externo', '00000500240', true, 'ATIVO')");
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

    private function html(): \DOMXPath
    {
        $this->assertResponseCode(200);
        $documento = new \DOMDocument();
        // O parser HTML4 nao reconhece todas as tags HTML5/Vue dos templates.
        self::assertTrue($documento->loadHTML(
            (string)$this->_response->getBody(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        ));
        return new \DOMXPath($documento);
    }

    public static function formatos(): array
    {
        return ['pagina' => [false], 'modal' => [true]];
    }

    private function visualizar(int $id, bool $ajax): void
    {
        if ($ajax) {
            $this->configRequest(['headers' => [
                'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html',
            ]]);
        }
        $this->get('/clientes/visualizar/' . $id);
    }

    #[DataProvider('formatos')]
    public function testG11ResumoApresentaDadosECarteirasHistoricas(bool $ajax): void
    {
        $this->login();
        $this->visualizar(self::ID_A, $ajax);
        $html = $this->html();
        $body = (string)$html->evaluate('string(//body)');
        foreach ([
            'Nome Social G2', 'Paciente HOM005 Local', 'Rua Ficticia G2',
            'Sala Ficticia G2', 'Bairro Ficticio G2', 'Responsavel Ficticio G2',
            'Convenio Local Ativo', 'ATIVA-G2-001',
            'Convenio Local Inativo', 'HISTORICA-G2-002',
        ] as $valor) {
            self::assertStringContainsString($valor, $body);
        }
        self::assertStringNotContainsString('EXTERNA-G2-003', $body);
        self::assertStringNotContainsString('Paciente HOM005 Externo', $body);
    }

    public function testG12ModalSomenteLeituraSemAcoesDeMutacao(): void
    {
        $this->login();
        $this->visualizar(self::ID_A, true);
        $html = $this->html();
        self::assertSame(0, $html->query('//form | //input | //select | //textarea')->length);
        self::assertSame(0, $html->query('//a[contains(@href,"/editar") or contains(@href,"/delete")]')->length);
    }

    #[DataProvider('formatos')]
    public function testG13VisualizacaoExternaContinuaBloqueada(bool $ajax): void
    {
        $this->login();
        $this->visualizar(self::ID_B, $ajax);
        $this->assertResponseCode(404);
        $this->assertResponseNotContains('EXTERNA-G2-003');
        $this->assertResponseNotContains('Paciente HOM005 Externo');
    }

    public function testG14PaginaPossuiLinkDeEdicaoReal(): void
    {
        $this->login();
        $this->visualizar(self::ID_A, false);
        $html = $this->html();
        self::assertGreaterThanOrEqual(1, $html->query('//a[contains(@href,"/clientes/editar/' . self::ID_A . '")]')->length);
        self::assertSame(0, $html->query('//a[contains(@href,"/clientes/edit/' . self::ID_A . '")]')->length);
    }

    #[DataProvider('formatos')]
    public function testG15DadosDoPacienteSaoEscapados(bool $ajax): void
    {
        $valor = '<script>HOM005G2_XSS</script>';
        $this->db->execute('UPDATE clientes SET logradouro = :valor WHERE id = :id', [
            'valor' => $valor, 'id' => self::ID_A,
        ]);
        $this->login();
        $this->visualizar(self::ID_A, $ajax);
        $html = $this->html();
        self::assertSame(0, $html->query('//script[contains(text(),"HOM005G2_XSS")]')->length);
        self::assertStringContainsString($valor, (string)$html->evaluate('string(//body)'));
    }
}
