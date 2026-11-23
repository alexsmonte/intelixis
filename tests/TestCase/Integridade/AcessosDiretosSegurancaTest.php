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
use PHPUnit\Framework\Attributes\Group;

#[Group('integridade-acessos-diretos')]
class AcessosDiretosSegurancaTest extends TestCase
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
            if ($this->hostAnterior === null) unset($_SERVER['HTTP_HOST']);
            else $_SERVER['HTTP_HOST'] = $this->hostAnterior;
        }
    }

    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertSame($db, ConnectionManager::get('default'));
        self::assertTrue($db->inTransaction(), 'Exige transacao ativa de testes.');
        return $db;
    }

    private function preparar(): void
    {
        $db = $this->banco();
        $db->execute("INSERT INTO clientes (id, estabelecimento_id, nome, documento, sexo) VALUES
            (98101, 9111, 'Paciente Segurança Autorizado', '00000098101', 'I'),
            (98102, 9121, 'Paciente Segurança Externo', '00000098102', 'I')");
        $db->execute("INSERT INTO consultas (id, estabelecimento_id, cliente_id)
            OVERRIDING SYSTEM VALUE VALUES (98401, 9111, 98101), (98402, 9121, 98102)");
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function contar(string $tabela, string $where): int
    {
        // Valores fixos no codigo, nao derivados de entrada do usuario.
        self::assertContains($tabela, ['clientes', 'consultas']);
        return (int)$this->banco()->execute("SELECT COUNT(*) AS n FROM {$tabela} WHERE {$where}")->fetch('assoc')['n'];
    }

    public function testIdor001VisualizarPacienteOutraClinicaRetorna404(): void
    {
        $this->preparar();
        $this->get('/clientes/visualizar/98102');
        $this->assertResponseCode(404);
        self::assertSame(1, $this->contar('clientes', 'id = 98102'));
    }

    public function testIdor002VisualizarPacienteProprioContinuaAcessivel(): void
    {
        $this->preparar();
        $this->get('/clientes/visualizar/98101');
        $this->assertResponseCode(200);
        $this->assertResponseContains('Paciente Segurança Autorizado');
    }

    public function testIdor003ExcluirPacienteOutraClinicaRetorna404(): void
    {
        $this->preparar();
        $this->enableCsrfToken();
        $this->post('/clientes/delete/98102');
        $this->assertResponseCode(404);
        self::assertSame(1, $this->contar('clientes', 'id = 98102'));
    }

    public function testIdor004SearchIgnoraTentativaDeTrocarEstabelecimento(): void
    {
        $this->preparar();
        $this->get('/clientes/search?q=Paciente&estabelecimento_id=9121');
        $this->assertResponseCode(200);
        $resposta = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($resposta['data'] ?? null);
        $ids = array_map(static fn($v) => (int)$v['id'], $resposta['data']);
        self::assertContains(98101, $ids);
        self::assertNotContains(98102, $ids);
    }

    public function testIdor005SearchVazioListaApenasClinicaAtiva(): void
    {
        $this->preparar();
        $this->get('/clientes/search');
        $this->assertResponseCode(200);
        $resposta = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $ids = array_map(static fn($v) => (int)$v['id'], $resposta['data'] ?? []);
        self::assertContains(98101, $ids);
        self::assertNotContains(98102, $ids);
    }

    public function testIdor006VisualizarConsultaOutraClinicaRetorna404(): void
    {
        $this->preparar();
        $this->get('/consultas/view/98402');
        $this->assertResponseCode(404);
    }

    public function testIdor007EditarConsultaOutraClinicaRetorna404(): void
    {
        $this->preparar();
        $this->get('/consultas/editar/98402');
        $this->assertResponseCode(404);
    }

    public function testIdor008PostEditarConsultaOutraClinicaNaoAltera(): void
    {
        $this->preparar();
        $this->enableCsrfToken();
        $this->post('/consultas/editar/98402', ['cliente_id' => 98101]);
        $this->assertResponseCode(404);
        self::assertSame(1, $this->contar('consultas', 'id = 98402 AND cliente_id = 98102'));
    }

    public function testIdor009ExcluirConsultaOutraClinicaNaoAltera(): void
    {
        $this->preparar();
        $this->enableCsrfToken();
        $this->post('/consultas/delete/98402');
        $this->assertResponseCode(200);
        $resposta = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($resposta['success'] ?? null);
        self::assertSame(1, $this->contar('consultas', 'id = 98402'));
    }

    public function testIdor010CriarConsultaComPacienteDeOutraClinicaRetorna404(): void
    {
        $this->preparar();
        $this->enableCsrfToken();
        $this->post('/consultas/novo', ['cliente_id' => 98102, 'estabelecimento_id' => 9121]);
        $this->assertResponseCode(404);
        self::assertSame(0, $this->contar('consultas', 'id NOT IN (98401,98402) AND cliente_id = 98102'));
    }

    public function testIdor011CriarConsultaComPacienteDaClinicaContinuaPermitido(): void
    {
        $this->preparar();
        $this->enableCsrfToken();
        $this->post('/consultas/novo', ['cliente_id' => 98101, 'estabelecimento_id' => 9121]);
        $this->assertResponseCode(302);
        self::assertSame(2, $this->contar('consultas', 'cliente_id = 98101 AND estabelecimento_id = 9111'));
    }

    public function testIdor012ImpressaoConsultaOutraClinicaRetorna404(): void
    {
        $this->preparar();
        $this->get('/consultas/imprimir/98402');
        $this->assertResponseCode(404);
    }

    public function testIdor013EditarPacienteOutraClinicaRetorna404(): void
    {
        $this->preparar();
        $this->get('/clientes/editar/98102');
        $this->assertResponseCode(404);
    }
}
