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

#[Group('integridade-clientes-localizar')]
class ClientesLocalizarSegurancaTest extends TestCase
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
        $this->assertTrue($db->inTransaction(), 'Transacao obrigatoria para escrita de fixtures locais.');
        return $db;
    }

    private function preparar(): void
    {
        $db = $this->banco();
        $db->execute("INSERT INTO clientes (id, estabelecimento_id, nome, documento, sexo) VALUES
            (97101, 9111, 'Paciente Seguranca Local <img src=x onerror=alert(1)>', '00000097101', 'I'),
            (97102, 9121, 'Paciente Seguranca Externo', '00000097102', 'I')");

        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    /** @return list<array<string, mixed>> */
    private function buscar(string $termo): array
    {
        $this->get('/clientes/localizar?termo=' . rawurlencode($termo));
        $this->assertResponseCode(200);
        $this->assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        return $json;
    }

    public function testBuscaVaziaNaoEnumeraPacientes(): void
    {
        $this->preparar();
        $this->assertSame([], $this->buscar(''));
    }

    public function testBuscaSoComEspacosNaoEnumeraPacientes(): void
    {
        $this->preparar();
        $this->assertSame([], $this->buscar('   '));
    }

    public function testBuscaComTermoRetornaSomentePacienteDaClinica(): void
    {
        $this->preparar();
        $resultados = $this->buscar('Paciente Seguranca');
        $this->assertCount(1, $resultados);
        $this->assertSame(97101, (int)$resultados[0]['id']);
        $this->assertSame('Paciente Seguranca Local <img src=x onerror=alert(1)>', $resultados[0]['label']);
    }

    public function testBuscaPorPacienteExclusivoDaOutraClinicaNaoRetorna(): void
    {
        $this->preparar();
        $this->assertSame([], $this->buscar('Paciente Seguranca Externo'));
    }
}
