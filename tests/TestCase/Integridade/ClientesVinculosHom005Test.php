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
#[Group('hom005e')]
class ClientesVinculosHom005Test extends TestCase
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

    private function estado(int $id): array
    {
        return $this->clientes->find()->where(['Clientes.id' => $id])
            ->disableHydration()->firstOrFail();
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

    private function novoAjax(array $extra): array
    {
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados($extra));
        $this->assertResponseCode(200);
        $json = $this->json();
        self::assertTrue($json['success'] ?? false);
        return $this->estado((int)$json['data']['id']);
    }

    private function carteira(array $extra = []): array
    {
        return array_replace([
            'convenio_id' => 99511, 'numero_carteirinha' => 'HOM005-E-001',
            'nome_titular' => 'Titular Ficticio', 'cpf_titular' => self::CPF_NOVO,
            'is_titular' => '1', 'status' => 'ATIVO',
        ], $extra);
    }

    private function linhas(int $id): array
    {
        return $this->carteiras->find()->where(['cliente_id' => $id])
            ->orderBy(['id' => 'ASC'])->disableHydration()->all()->toArray();
    }

    private function semGravacaoAjax(array $extra): array
    {
        $total = $this->total();
        $vinculos = $this->carteiras->find()->count();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados($extra));
        $this->assertResponseCode(422);
        $json = $this->json();
        self::assertFalse($json['success'] ?? true);
        self::assertSame($total, $this->total());
        self::assertSame($vinculos, $this->carteiras->find()->count());
        return $json;
    }

    public function testE01CpfResponsavelNormalizado(): void
    {
        $this->login();
        $row = $this->novoAjax(['documento' => '', 'nome_responsavel' => 'Responsavel Ficticio',
            'documento_responsavel' => ' 000.005.001-60 ']);
        self::assertNull($row['documento']);
        self::assertSame(self::CPF_A, $row['documento_responsavel']);
    }

    public static function cpfsInvalidos(): array
    {
        return [
            'dv incorreto' => ['00000500322'],
            'repetido' => ['11111111111'],
            'cnpj' => ['11222333000181'],
            'array' => [[self::CPF_A]],
        ];
    }

    #[DataProvider('cpfsInvalidos')]
    public function testE02CpfResponsavelInvalido(mixed $cpf): void
    {
        $this->login();
        $json = $this->semGravacaoAjax(['nome_responsavel' => 'Responsavel Ficticio',
            'documento_responsavel' => $cpf]);
        self::assertNotEmpty($json['errors']['documento_responsavel'] ?? []);
    }

    public function testE03MesmoResponsavelPodeTerDoisDependentes(): void
    {
        $this->login();
        $responsavel = ['documento' => '', 'nome_responsavel' => 'Responsavel Ficticio',
            'documento_responsavel' => self::CPF_A];
        $primeiro = $this->novoAjax($responsavel + ['nome' => 'Dependente Ficticio Um']);
        $segundo = $this->novoAjax($responsavel + ['nome' => 'Dependente Ficticio Dois']);
        self::assertNotSame($primeiro['id'], $segundo['id']);
        self::assertSame(self::CPF_A, $primeiro['documento_responsavel']);
        self::assertSame(self::CPF_A, $segundo['documento_responsavel']);
    }

    public function testE04CpfResponsavelOpcional(): void
    {
        $this->login();
        $row = $this->novoAjax(['nome_responsavel' => 'Responsavel Ficticio', 'documento_responsavel' => '   ']);
        self::assertNull($row['documento_responsavel']);
    }

    public function testE05CarteiraValidaComCpfNormalizado(): void
    {
        $this->login();
        $row = $this->novoAjax(['clientes_convenios' => [$this->carteira([
            'cpf_titular' => '000.005.003-21', 'data_inicio' => '2026-01-01', 'data_validade' => '2027-01-01',
        ])]]);
        $linhas = $this->linhas((int)$row['id']);
        self::assertCount(1, $linhas);
        self::assertSame(self::CPF_NOVO, $linhas[0]['cpf_titular']);
        self::assertSame('ATIVO', $linhas[0]['status']);
        self::assertSame('2026-01-01', $linhas[0]['data_inicio']->format('Y-m-d'));
        self::assertSame('2027-01-01', $linhas[0]['data_validade']->format('Y-m-d'));
    }

    #[DataProvider('cpfsInvalidos')]
    public function testE06CpfTitularInvalido(mixed $cpf): void
    {
        $this->login();
        $json = $this->semGravacaoAjax(['clientes_convenios' => [$this->carteira(['cpf_titular' => $cpf])]]);
        self::assertNotEmpty($json['errors']['clientes_convenios'] ?? []);
    }

    public function testE07CarteiraValidadeAnteriorAoInicio(): void
    {
        $this->login();
        $this->semGravacaoAjax(['clientes_convenios' => [$this->carteira([
            'data_inicio' => '2026-06-01', 'data_validade' => '2026-05-31',
        ])]]);
    }

    public function testE08DuplicidadeNoMesmoCadastro(): void
    {
        $this->login();
        $json = $this->semGravacaoAjax(['clientes_convenios' => [$this->carteira(), $this->carteira()]]);
        self::assertStringContainsString('carteirinha', mb_strtolower(json_encode($json, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
    }

    private function historico(string $status = 'ATIVO', int $convenio = 99512): array
    {
        // CPF legado deliberadamente invalido: preservar o historico ao alterar somente status.
        $this->db->execute("INSERT INTO clientes_convenios
            (id, cliente_id, convenio_id, numero_carteirinha, nome_titular, cpf_titular, status, plano)
            VALUES (99521, 99501, :convenio, 'HIST-001', 'Titular Legado', '00000000000', :status, 'Plano Original')",
            ['convenio' => $convenio, 'status' => $status]);
        return $this->linhas(self::ID_A)[0];
    }

    private function editarCarteiras(array $linhas): void
    {
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, $this->dados([
            'nome' => 'Paciente Ficticio Atualizado', 'documento' => self::CPF_A,
            'clientes_convenios' => $linhas,
        ]));
    }

    public function testE09DuplicidadeComCarteiraExistente(): void
    {
        $antes = $this->historico('ATIVO', 99511);
        $paciente = $this->estado(self::ID_A);
        $this->login();
        $this->editarCarteiras([$this->carteira(['numero_carteirinha' => 'HIST-001'])]);
        $this->assertResponseCode(200);
        self::assertEquals($paciente, $this->estado(self::ID_A));
        self::assertEquals([$antes], $this->linhas(self::ID_A));
    }

    public static function conveniosIndisponiveis(): array
    {
        return ['inativo' => [99512], 'externo' => [99513]];
    }

    #[DataProvider('conveniosIndisponiveis')]
    public function testE10NovaCarteiraComConvenioIndisponivel(int $convenio): void
    {
        $this->login();
        $total = $this->total();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados(['clientes_convenios' => [$this->carteira(['convenio_id' => $convenio])]]));
        $this->assertResponseCode(400);
        self::assertSame($total, $this->total());
        self::assertSame(0, $this->carteiras->find()->count());
    }

    public function testE11ConvenioInativoPreservaHistoricoAoCancelar(): void
    {
        $antes = $this->historico();
        $this->login();
        $this->editarCarteiras([['id' => 99521, 'status' => 'CANCELADO', 'cpf_titular' => self::CPF_A,
            'numero_carteirinha' => 'FORJADA', 'convenio_id' => 99513]]);
        $this->assertResponseCode(302);
        $depois = $this->linhas(self::ID_A)[0];
        self::assertSame('CANCELADO', $depois['status']);
        unset($antes['status'], $antes['modified'], $depois['status'], $depois['modified']);
        self::assertEquals($antes, $depois);
    }

    public function testE12ConvenioInativoNaoReativaCarteira(): void
    {
        $antes = $this->historico('SUSPENSO');
        $this->login();
        $this->editarCarteiras([['id' => 99521, 'status' => 'ATIVO']]);
        $this->assertResponseCode(400);
        self::assertEquals([$antes], $this->linhas(self::ID_A));
    }

    #[DataProvider('conveniosIndisponiveis')]
    public function testE13OrmProtegeNovaCarteiraIndisponivel(int $convenio): void
    {
        $entidade = $this->carteiras->newEntity($this->carteira([
            'cliente_id' => self::ID_A, 'convenio_id' => $convenio,
        ]));
        self::assertSame([], $entidade->getErrors());
        self::assertFalse($this->carteiras->save($entidade));
        self::assertNotEmpty($entidade->getErrors());
        self::assertSame([], $this->linhas(self::ID_A));
    }
}
