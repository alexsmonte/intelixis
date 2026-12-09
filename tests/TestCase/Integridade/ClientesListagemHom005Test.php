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
#[Group('hom005g')]
#[Group('hom005g3')]
class ClientesListagemHom005Test extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios', 'app.Security/UsuariosEstabelecimentos',
    ];

    private const A = 9111;
    private const B = 9121;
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
        self::assertSame($this->db, $this->getTableLocator()->get('Clientes')->getConnection());
        $estabelecimentos = $this->getTableLocator()->get('Estabelecimentos');
        self::assertSame($this->db, $estabelecimentos->getConnection());
        self::assertNotSame((int)$estabelecimentos->get(self::A)->conta_id, (int)$estabelecimentos->get(self::B)->conta_id);

        // Nomes civis em ordem diferente da exibicao, incluindo empate e legado vazio.
        $this->db->execute("INSERT INTO clientes
            (id, estabelecimento_id, nome, nome_social, documento, sexo, created, modified)
            VALUES (99401, 9111, 'Alfa G3 Civil', 'Zeta G3 Social', NULL, 'I', '2020-01-01', '2020-01-01'),
                   (99402, 9111, 'Beta G3 Civil', NULL, NULL, 'I', '2020-01-01', '2020-01-01'),
                   (99403, 9111, 'Gama G3 Civil', '   ', NULL, 'I', '2020-01-01', '2020-01-01'),
                   (99404, 9111, 'Omega G3 Civil', 'Beta G3 Civil', NULL, 'I', '2020-01-01', '2020-01-01'),
                   (99405, 9121, 'Aaa G3 Externo', NULL, NULL, 'I', '2020-01-01', '2020-01-01')");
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

    public static function paginasIndex(): array
    {
        return ['normal' => [''], 'pagina extrema' => ['?page=99999']];
    }

    #[DataProvider('paginasIndex')]
    public function testG16IndexIndependeDaPaginacaoPhp(string $sufixo): void
    {
        $this->login();
        $this->get('/clientes/index' . $sufixo);
        $html = $this->html();
        self::assertSame(1, $html->query("//div[@id='app']")->length);
        self::assertSame(1, $html->query("//div[@id='clienteResumoModal']")->length);
    }

    public static function dependencias(): array
    {
        return ['Vue' => ['vue.global'], 'Iconify classico' => ['/iconify.min.js']];
    }

    #[DataProvider('dependencias')]
    public function testG17DependenciasCarregadasUmaVez(string $arquivo): void
    {
        $this->login();
        $this->get('/clientes/index');
        $html = $this->html();
        self::assertSame(1, $html->query("//script[contains(@src, '$arquivo')]")->length);
    }

    private function pesquisar(array $filtros = []): array
    {
        $parametros = array_replace(['q' => 'G3', 'estabelecimento_id' => self::B], $filtros);
        $this->get('/clientes/search?' . http_build_query($parametros));
        $this->assertResponseCode(200);
        self::assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['paginator'] ?? null);
        foreach ($json['data'] as $item) {
            self::assertSame(self::A, (int)$item['estabelecimento_id']);
            self::assertArrayHasKey('nome_exibicao', $item);
        }
        return $json;
    }

    private function ids(array $json): array
    {
        return array_map('intval', array_column($json['data'], 'id'));
    }

    public static function ordenacoes(): array
    {
        $asc = [99402, 99404, 99403, 99401];
        return [
            'padrao' => [[], $asc],
            'nome ASC' => [['sort' => 'nome', 'direction' => 'ASC'], $asc],
            'nome DESC' => [['sort' => 'nome', 'direction' => 'DESC'], [99401, 99403, 99402, 99404]],
        ];
    }

    #[DataProvider('ordenacoes')]
    public function testG18OrdenaNomeExibicaoComDesempatePorId(array $filtros, array $esperado): void
    {
        $this->login();
        $json = $this->pesquisar($filtros);
        self::assertSame($esperado, $this->ids($json));
        self::assertSame(4, $json['paginator']['total']);
        self::assertSame(4, $json['paginator']['count']);
    }

    public function testG19PaginacaoEstavelSemRepetirOuExporPacientes(): void
    {
        $this->login();
        $primeira = $this->pesquisar(['page' => 1, 'limit' => 2]);
        $segunda = $this->pesquisar(['page' => 2, 'limit' => 2]);
        self::assertSame([99402, 99404], $this->ids($primeira));
        self::assertSame([99403, 99401], $this->ids($segunda));
        foreach ([1 => $primeira, 2 => $segunda] as $pagina => $json) {
            self::assertSame($pagina, $json['paginator']['page']);
            self::assertSame(2, $json['paginator']['limit']);
            self::assertSame(2, $json['paginator']['count']);
            self::assertSame(4, $json['paginator']['total']);
            self::assertSame(2, $json['paginator']['pageCount']);
        }
    }

    public static function filtrosNome(): array
    {
        return ['civil' => ['Alfa G3 Civil'], 'social' => ['Zeta G3 Social']];
    }

    #[DataProvider('filtrosNome')]
    public function testG20FiltroNomeEncontraNomeCivilOuSocial(string $nome): void
    {
        $this->login();
        $json = $this->pesquisar(['q' => '', 'nome' => $nome]);
        self::assertSame([99401], $this->ids($json));
        self::assertSame(1, $json['paginator']['total']);
        self::assertSame('Alfa G3 Civil', $json['data'][0]['nome']);
        self::assertSame('Zeta G3 Social', $json['data'][0]['nome_exibicao']);
    }

    public static function filtrosMalformados(): array
    {
        return array_map(static fn (string $campo): array => [$campo], array_combine(
            ['q', 'nome', 'documento', 'email', 'sort', 'direction', 'page', 'limit'],
            ['q', 'nome', 'documento', 'email', 'sort', 'direction', 'page', 'limit']
        ));
    }

    #[DataProvider('filtrosMalformados')]
    public function testG21FiltroNaoEscalarRetornaErroJson(string $campo): void
    {
        $this->login();
        $this->get('/clientes/search?' . http_build_query([$campo => ['invalido']]));
        $this->assertResponseCode(400);
        self::assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Filtro inválido.', $json['error'] ?? null);
        self::assertArrayNotHasKey('data', $json);
    }

    public function testG22PaginaForaDoIntervaloPreservaMetadados(): void
    {
        $this->login();
        $json = $this->pesquisar(['page' => PHP_INT_MAX, 'limit' => 2]);
        self::assertSame([], $json['data']);
        self::assertSame(PHP_INT_MAX, $json['paginator']['page']);
        self::assertSame(2, $json['paginator']['limit']);
        self::assertSame(0, $json['paginator']['count']);
        self::assertSame(4, $json['paginator']['total']);
        self::assertSame(2, $json['paginator']['pageCount']);
    }

    public function testG23BuscaSemResultadosPreservaContrato(): void
    {
        $this->login();
        $json = $this->pesquisar(['q' => 'Aaa G3 Externo']);
        self::assertSame([], $json['data']);
        self::assertSame(0, $json['paginator']['total']);
        self::assertSame(0, $json['paginator']['count']);
        self::assertSame(1, $json['paginator']['pageCount']);
    }

    public function testG24OrdenacaoInvalidaUsaPadraoSeguro(): void
    {
        $this->login();
        $json = $this->pesquisar(['sort' => 'campo_inexistente', 'direction' => 'DESC']);
        self::assertSame([99402, 99404, 99403, 99401], $this->ids($json));
        self::assertSame(4, $json['paginator']['total']);
    }

    public function testG25FiltrosCombinadosRespeitamIntersecao(): void
    {
        $this->login();
        $json = $this->pesquisar(['q' => 'G3', 'nome' => 'Beta G3 Civil']);
        self::assertSame([99402, 99404], $this->ids($json));
        self::assertSame(2, $json['paginator']['total']);
        $vazio = $this->pesquisar(['q' => 'G3', 'nome' => 'Beta G3 Civil', 'email' => 'ausente@example.invalid']);
        self::assertSame([], $vazio['data']);
        self::assertSame(0, $vazio['paginator']['total']);
    }
}
