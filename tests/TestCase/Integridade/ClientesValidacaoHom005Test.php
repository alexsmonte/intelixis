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
#[Group('hom005c')]
class ClientesValidacaoHom005Test extends TestCase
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

    public static function cpfsValidos(): array
    {
        return [
            'sem mascara' => [self::CPF_NOVO],
            'com mascara' => ['000.005.003-21'],
            'espacos externos' => [' 000.005.003-21 '],
        ];
    }

    #[DataProvider('cpfsValidos')]
    public function testC01CadastroCpfValidoNormalizado(string $cpf): void
    {
        $this->login();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados(['documento' => $cpf]));
        $this->assertResponseCode(200);
        $json = $this->json();
        self::assertTrue($json['success'] ?? false);
        self::assertSame(self::CPF_NOVO, $this->estado((int)$json['data']['id'])['documento']);
    }

    public static function cpfsInvalidos(): array
    {
        return [
            'digito incorreto' => ['00000500322'],
            'zeros' => ['00000000000'],
            'repetidos' => ['11111111111'],
            'cnpj numerico' => ['11222333000181'],
            'cnpj alfanumerico' => ['AB123456000199'],
            'letras' => ['0000050032A'],
            'comprimento curto' => ['1234567890'],
            'array' => [['00000500321']],
        ];
    }

    #[DataProvider('cpfsInvalidos')]
    public function testC02CadastroCpfInvalidoNaoGrava(mixed $cpf): void
    {
        $this->login();
        $total = $this->total();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados(['documento' => $cpf]));
        $this->assertResponseCode(422);
        $json = $this->json();
        self::assertFalse($json['success'] ?? null);
        self::assertNotEmpty($json['errors']['documento'] ?? []);
        self::assertSame($total, $this->total());
    }

    public static function documentosAusentes(): array
    {
        return [
            'omitido' => [[], true],
            'vazio' => [['documento' => ''], false],
            'espacos' => [['documento' => '   '], false],
        ];
    }

    #[DataProvider('documentosAusentes')]
    public function testC03CadastroSemCpfPersisteNull(array $extra, bool $omitir): void
    {
        $this->login();
        $data = $this->dados($extra);
        if ($omitir) {
            unset($data['documento']);
        }
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $data);
        $this->assertResponseCode(200);
        $json = $this->json();
        self::assertTrue($json['success'] ?? false);
        self::assertNull($this->estado((int)$json['data']['id'])['documento']);
    }

    public function testC04CadastroSimplificadoSomenteNome(): void
    {
        $this->login();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', ['nome' => 'Paciente Cadastro Simplificado']);
        $this->assertResponseCode(200);
        $json = $this->json();
        self::assertTrue($json['success'] ?? false);
        $row = $this->estado((int)$json['data']['id']);
        self::assertSame(self::A, (int)$row['estabelecimento_id']);
        self::assertNull($row['documento']);
        self::assertNull($row['sexo']);
        self::assertNull($row['data_nascimento']);
    }

    public function testC05CpfDuplicadoNaClinicaRetornaErroAmigavel(): void
    {
        $this->login();
        $total = $this->total();
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados(['documento' => '000.005.001-60']));
        $this->assertResponseCode(422);
        $json = $this->json();
        self::assertFalse($json['success'] ?? null);
        self::assertContains('Já existe um cadastro com este documento.', array_values($json['errors']['documento'] ?? []));
        self::assertSame($total, $this->total());
    }

    public function testC06MesmoCpfDeOutraClinicaPermitido(): void
    {
        $this->login();
        $externo = $this->estado(self::ID_B);
        $this->enableCsrfToken();
        $this->ajax();
        $this->post('/clientes/novo', $this->dados(['documento' => self::CPF_B]));
        $this->assertResponseCode(200);
        $json = $this->json();
        self::assertTrue($json['success'] ?? false);
        $row = $this->estado((int)$json['data']['id']);
        self::assertSame(self::A, (int)$row['estabelecimento_id']);
        self::assertSame(self::CPF_B, $row['documento']);
        self::assertEquals($externo, $this->estado(self::ID_B));
    }

    public static function edicoes(): array
    {
        return [
            'omissao' => [[], self::CPF_A],
            'limpeza' => [['documento' => ''], null],
            'mesmo cpf' => [['documento' => self::CPF_A], self::CPF_A],
            'cpf novo' => [['documento' => '000.005.003-21'], self::CPF_NOVO],
        ];
    }

    #[DataProvider('edicoes')]
    public function testC07EdicaoDocumentoOpcional(array $extra, ?string $esperado): void
    {
        $this->login();
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, array_replace([
            'nome' => 'Paciente HOM005 Atualizado', 'sexo' => 'I',
        ], $extra));
        $this->assertResponseCode(302);
        $row = $this->estado(self::ID_A);
        self::assertSame($esperado, $row['documento']);
        self::assertSame('Paciente HOM005 Atualizado', $row['nome']);
    }

    public function testC08EdicaoCpfDuplicadoPreservaCadastro(): void
    {
        $this->db->execute('INSERT INTO clientes (estabelecimento_id, nome, documento) VALUES (9111, :nome, :cpf)',
            ['nome' => 'Paciente HOM005 Outro Local', 'cpf' => self::CPF_NOVO]);
        $this->login();
        $antes = $this->estado(self::ID_A);
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . self::ID_A, $this->dados(['documento' => self::CPF_NOVO]));
        $this->assertResponseCode(200);
        self::assertEquals($antes, $this->estado(self::ID_A));
    }

    public function testC09BancoRejeitaDuplicidadeMesmoEstabelecimento(): void
    {
        $this->db->execute('SAVEPOINT hom005c_unique');
        $erro = null;
        try {
            $this->db->execute('INSERT INTO clientes (estabelecimento_id, nome, documento) VALUES (9111, :nome, :cpf)',
                ['nome' => 'Paciente HOM005 Duplicado', 'cpf' => self::CPF_A]);
        } catch (\Throwable $e) {
            $erro = $e;
        } finally {
            $this->db->execute('ROLLBACK TO SAVEPOINT hom005c_unique');
            $this->db->execute('RELEASE SAVEPOINT hom005c_unique');
        }
        self::assertNotNull($erro, 'O banco precisa proteger contra duplicidade.');
        $violacao = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $violacao = $violacao || (string)$e->getCode() === '23505'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23505');
        }
        self::assertTrue($violacao, 'Esperado SQLSTATE 23505.');
        self::assertTrue($this->db->inTransaction());
    }

    public function testC10BancoPermiteDoisPacientesSemCpf(): void
    {
        $coluna = $this->db->execute("SELECT is_nullable FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'clientes' AND column_name = 'documento'")->fetch('assoc');
        self::assertSame('YES', $coluna['is_nullable'] ?? null);
        $antes = $this->clientes->find()->where(['estabelecimento_id' => self::A, 'documento IS' => null])->count();
        $this->db->execute("INSERT INTO clientes (estabelecimento_id, nome, documento) VALUES (9111, 'Paciente HOM005 Sem CPF Um', NULL), (9111, 'Paciente HOM005 Sem CPF Dois', NULL)");
        self::assertSame($antes + 2, $this->clientes->find()->where(['estabelecimento_id' => self::A, 'documento IS' => null])->count());
    }

    public function testC11CpfInvalidoNoOrmSemHttp(): void
    {
        $entity = $this->clientes->newEntity(array_replace($this->dados(['documento' => '11111111111']), ['estabelecimento_id' => self::A]), ['associated' => []]);
        self::assertNotEmpty($entity->getError('documento'));
        self::assertFalse($this->clientes->save($entity, ['associated' => []]));
    }
}
