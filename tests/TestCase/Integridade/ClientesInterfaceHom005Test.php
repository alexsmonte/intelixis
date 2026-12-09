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
#[Group('hom005g1')]
class ClientesInterfaceHom005Test extends TestCase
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
    private const CPF_NOVO = '00000500321';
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

    private function total(): int
    {
        return $this->clientes->find()->count();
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

    public static function formularios(): array
    {
        return ['novo' => ['/clientes/novo'], 'editar' => ['/clientes/editar/' . self::ID_A]];
    }

    #[DataProvider('formularios')]
    public function testG01CpfPacienteUsaMascaraExclusivaEContinuaOpcional(string $url): void
    {
        $this->login();
        $this->get($url);
        $html = $this->html();
        $campo = $html->query('//form[@id="cliente-form"]//input[@name="documento"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $campo);
        self::assertFalse($campo->hasAttribute('required'));
        self::assertSame("'cpf'", $campo->getAttribute('v-mask'));
        self::assertSame('14', $campo->getAttribute('maxlength'));
    }

    #[DataProvider('formularios')]
    public function testG02CpfResponsavelUsaMascaraExclusiva(string $url): void
    {
        $this->login();
        $this->get($url);
        $html = $this->html();
        $campo = $html->query('//form[@id="cliente-form"]//input[@name="documento_responsavel"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $campo);
        self::assertSame("'cpf'", $campo->getAttribute('v-mask'));
        self::assertSame('14', $campo->getAttribute('maxlength'));
        self::assertFalse($campo->hasAttribute('required'), 'A exigencia e condicional, nao universal.');
    }

    #[DataProvider('formularios')]
    public function testG03SexoObrigatorioSomenteNoFormularioConvencional(string $url): void
    {
        $this->login();
        $this->get($url);
        $html = $this->html();
        $campo = $html->query('//form[@id="cliente-form"]//select[@name="sexo"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $campo);
        self::assertTrue($campo->hasAttribute('required'));
        foreach (['M', 'F', 'I'] as $sexo) {
            self::assertSame(1, $html->query('//form[@id="cliente-form"]//select[@name="sexo"]/option[@value="' . $sexo . '"]')->length);
        }
    }

    public function testG04CadastroInvalidoPreservaCarteiraEEnderecoDigitados(): void
    {
        $this->login();
        $total = $this->total();
        $totalCarteiras = $this->carteiras->find()->count();
        $this->enableCsrfToken();
        $this->post('/clientes/novo', $this->dados([
            'nome' => 'A', 'cep' => '69000000',
            'clientes_convenios' => [[
                'convenio_id' => 99511, 'numero_carteirinha' => 'HOM005-G-001',
                'nome_titular' => 'Titular Ficticio', 'cpf_titular' => self::CPF_NOVO,
                'is_titular' => '1', 'status' => 'ATIVO', 'plano' => 'Plano Ficticio',
                'data_inicio' => '2026-01-01', 'data_validade' => '2027-01-01',
            ]],
        ]));
        $html = $this->html();
        self::assertSame($total, $this->total());
        self::assertSame($totalCarteiras, $this->carteiras->find()->count());
        $componente = $html->query('//form[@id="cliente-form"]//*[@data-vue="convenios-cliente"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $componente);
        $linhas = json_decode($componente->getAttribute('data-convenios-iniciais'), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(1, $linhas);
        self::assertSame(99511, (int)$linhas[0]['convenio_id']);
        self::assertSame('HOM005-G-001', $linhas[0]['numero_carteirinha']);
        self::assertSame('Plano Ficticio', $linhas[0]['plano']);
        self::assertSame('2026-01-01', $linhas[0]['data_inicio']);
        self::assertSame('2027-01-01', $linhas[0]['data_validade']);
        $cep = $html->query('//form[@id="cliente-form"]//*[@data-vue="cep-autocomplete"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $cep);
        self::assertSame('69000000', $cep->getAttribute('data-cep'));
    }

    public static function camposAcimaDoLimite(): array
    {
        return [
            'cep com nove digitos' => ['cep', '690000000'],
            'uf com tres caracteres' => ['uf', 'AMA'],
            'nome do responsavel acima de 255' => ['nome_responsavel', str_repeat('A', 256)],
            'telefone do responsavel acima de 14' => ['telefone_responsavel', '123456789012345'],
            'email acima de 255' => ['email', str_repeat('a', 245) . '@example.invalid'],
        ];
    }

    #[DataProvider('camposAcimaDoLimite')]
    public function testG05CamposAcimaDoLimiteRetornamErroDeValidacao(string $campo, string $valor): void
    {
        $this->login();
        $total = $this->total();
        $this->enableCsrfToken();
        $this->configRequest(['headers' => [
            'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json',
        ]]);
        $this->post('/clientes/novo', $this->dados([$campo => $valor]));
        $this->assertResponseCode(422);
        self::assertSame('application/json', $this->_response->getType());
        $resposta = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($resposta['success']);
        self::assertNotEmpty($resposta['errors'][$campo] ?? [], 'Erro deve indicar o campo invalido.');
        self::assertSame($total, $this->total());
    }

    public static function cepsValidos(): array
    {
        return ['sem mascara' => ['69000000'], 'com mascara' => ['69000-000']];
    }

    #[DataProvider('cepsValidos')]
    public function testG06CepNormalizadoELimitesValidos(string $cep): void
    {
        $this->login();
        $total = $this->total();
        $this->enableCsrfToken();
        $this->configRequest(['headers' => [
            'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json',
        ]]);
        $nome = str_repeat('A', 250) . ' Lima';
        $this->post('/clientes/novo', $this->dados([
            'cep' => $cep, 'uf' => 'AM', 'nome_responsavel' => $nome,
            'telefone_responsavel' => '12345678901234',
        ]));
        $this->assertResponseCode(200);
        $resposta = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($resposta['success']);
        $cliente = $this->clientes->get($resposta['data']['id']);
        self::assertSame('69000000', $cliente->cep);
        self::assertSame('AM', $cliente->uf);
        self::assertSame($nome, $cliente->nome_responsavel);
        self::assertSame('12345678901234', $cliente->telefone_responsavel);
        self::assertSame($total + 1, $this->total());
    }

    public function testG07EdicaoInvalidaPreservaCarteiraNovaEHistorico(): void
    {
        $this->db->execute("INSERT INTO clientes_convenios
            (id, cliente_id, convenio_id, numero_carteirinha, nome_titular, cpf_titular, is_titular, status)
            VALUES (99521, 99501, 99512, 'HISTORICA-G-001', 'Titular Historico', '00000000000', true, 'ATIVO')");
        $this->login();
        $totalCarteiras = $this->carteiras->find()->count();
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, [
            'nome' => 'Paciente HOM005 Local', 'documento' => self::CPF_A, 'sexo' => 'I',
            'clientes_convenios' => [
                ['id' => 99521, 'status' => 'CANCELADO', 'numero_carteirinha' => 'FORJADA'],
                [
                    'convenio_id' => 99511, 'numero_carteirinha' => 'NOVA-G-002',
                    'nome_titular' => 'Titular Ficticio', 'cpf_titular' => '00000000000',
                    'is_titular' => '1', 'status' => 'ATIVO', 'plano' => 'Plano Ficticio',
                    'data_inicio' => '2026-01-01', 'data_validade' => '2027-01-01',
                ],
            ],
        ]);
        $html = $this->html();
        self::assertSame($totalCarteiras, $this->carteiras->find()->count());
        $historica = $this->carteiras->get(99521);
        self::assertSame('ATIVO', $historica->status);
        self::assertSame('HISTORICA-G-001', $historica->numero_carteirinha);
        $componente = $html->query('//form[@id="cliente-form"]//*[@data-vue="convenios-cliente"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $componente);
        $linhas = json_decode($componente->getAttribute('data-convenios-iniciais'), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(2, $linhas);
        $porNumero = array_column($linhas, null, 'numero_carteirinha');
        self::assertArrayHasKey('HISTORICA-G-001', $porNumero);
        self::assertSame(99521, (int)$porNumero['HISTORICA-G-001']['id']);
        self::assertSame('CANCELADO', $porNumero['HISTORICA-G-001']['status']);
        self::assertArrayHasKey('NOVA-G-002', $porNumero);
        self::assertEmpty($porNumero['NOVA-G-002']['id'] ?? null);
        self::assertSame('00000000000', $porNumero['NOVA-G-002']['cpf_titular']);
        self::assertSame('Plano Ficticio', $porNumero['NOVA-G-002']['plano']);
        self::assertSame('2026-01-01', $porNumero['NOVA-G-002']['data_inicio']);
        self::assertSame('2027-01-01', $porNumero['NOVA-G-002']['data_validade']);
    }

    #[DataProvider('formularios')]
    public function testG08FormulariosUsamComportamentoCompartilhadoDosSwitches(string $url): void
    {
        $this->login();
        $this->get($url);
        $html = $this->html();
        foreach (['toggleNomeSocial' => 'nomeSocialContainer', 'toggleResponsavel' => 'responsavelContainer'] as $id => $grupo) {
            $campo = $html->query('//form[@id="cliente-form"]//input[@id="' . $id . '"]')->item(0);
            self::assertInstanceOf(\DOMElement::class, $campo);
            self::assertSame($grupo, $campo->getAttribute('aria-controls'));
            self::assertFalse($campo->hasAttribute('onchange'));
        }
        self::assertSame(1, $html->query('//script[contains(@src, "/js/clientes-form.js")]')->length);
    }

    public function testG09EdicaoExibeResponsavelComDadosParciais(): void
    {
        $this->db->execute("UPDATE clientes SET documento_responsavel = :cpf WHERE id = 99501", ['cpf' => self::CPF_NOVO]);
        $this->login();
        $this->get('/clientes/editar/' . self::ID_A);
        $html = $this->html();
        $toggle = $html->query('//input[@id="toggleResponsavel"]')->item(0);
        $grupo = $html->query('//*[@id="responsavelContainer"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $toggle);
        self::assertInstanceOf(\DOMElement::class, $grupo);
        self::assertTrue($toggle->hasAttribute('checked'));
        self::assertNotContains('d-none', explode(' ', $grupo->getAttribute('class')));
    }

    public function testG10EdicaoComCamposVaziosRemoveNomeSocialEResponsavel(): void
    {
        $this->db->execute("UPDATE clientes SET nome_social = 'Nome Social Ficticio', nome_responsavel = 'Responsavel Ficticio', documento_responsavel = :cpf, telefone_responsavel = '92900000000', parentesco_responsavel = 'Mae' WHERE id = 99501", ['cpf' => self::CPF_NOVO]);
        $this->login();
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, [
            'nome' => 'Paciente HOM005 Local', 'documento' => self::CPF_A, 'sexo' => 'I',
            'nome_social' => '', 'nome_responsavel' => '', 'documento_responsavel' => '',
            'telefone_responsavel' => '', 'parentesco_responsavel' => '',
        ]);
        $this->assertResponseCode(302);
        $cliente = $this->clientes->get(self::ID_A);
        foreach (['nome_social', 'nome_responsavel', 'documento_responsavel', 'telefone_responsavel', 'parentesco_responsavel'] as $campo) {
            self::assertSame('', (string)$cliente->get($campo));
        }
        self::assertSame('Paciente HOM005 Local', $cliente->nome_exibicao);
        self::assertSame(self::CPF_A, $cliente->documento);
    }

    #[DataProvider('formularios')]
    public function testH02TelefoneResponsavelUsaMascaraCombinadaEPermiteCelularCompleto(string $url): void
    {
        $this->login();
        $this->get($url);
        $html = $this->html();
        $campo = $html->query('//form[@id="cliente-form"]//input[@name="telefone_responsavel"]')->item(0);
        self::assertInstanceOf(\DOMElement::class, $campo);
        self::assertSame("'telefone_celular'", $campo->getAttribute('v-mask'));
        self::assertSame('15', $campo->getAttribute('maxlength'));
        self::assertFalse($campo->hasAttribute('required'));
    }

    public static function telefonesResponsavel(): array
    {
        $casos = [];
        $numeros = [
            'fixo sem mascara' => ['9230000000', '9230000000'],
            'fixo com mascara' => ['(92) 3000-0000', '9230000000'],
            'celular sem mascara' => ['92900000000', '92900000000'],
            'celular com mascara' => ['(92) 90000-0000', '92900000000'],
        ];
        foreach (['novo', 'editar'] as $acao) {
            foreach ($numeros as $descricao => [$entrada, $esperado]) {
                $casos[$acao . ' - ' . $descricao] = [$acao, $entrada, $esperado];
            }
        }
        return $casos;
    }

    #[DataProvider('telefonesResponsavel')]
    public function testH01TelefoneResponsavelAceitaFixoECelular(string $acao, string $entrada, string $esperado): void
    {
        $this->login();
        $total = $this->total();
        $this->enableCsrfToken();
        if ($acao === 'novo') {
            $this->configRequest(['headers' => [
                'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json',
            ]]);
            $this->post('/clientes/novo', $this->dados(['telefone_responsavel' => $entrada]));
            $this->assertResponseCode(200);
            $resposta = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($resposta['success']);
            $cliente = $this->clientes->get($resposta['data']['id']);
            self::assertSame($total + 1, $this->total());
        } else {
            $this->post('/clientes/editar/' . self::ID_A, [
                'nome' => 'Paciente HOM005 Local', 'documento' => self::CPF_A,
                'sexo' => 'I', 'telefone_responsavel' => $entrada,
            ]);
            $this->assertResponseCode(302);
            $cliente = $this->clientes->get(self::ID_A);
            self::assertSame($total, $this->total());
        }
        self::assertSame($esperado, $cliente->telefone_responsavel);
        self::assertSame(self::A, (int)$cliente->estabelecimento_id);
    }
}
