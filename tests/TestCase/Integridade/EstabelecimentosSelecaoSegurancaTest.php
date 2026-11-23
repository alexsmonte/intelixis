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

#[Group('integridade-selecao-estabelecimentos')]
class EstabelecimentosSelecaoSegurancaTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios',
        'app.Security/UsuariosEstabelecimentos',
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
        self::assertTrue($db->inTransaction(), 'Fixtures devem ficar na transacao do banco de teste.');
        return $db;
    }

    private function entrar(string $email = 'multi-a@example.invalid'): void
    {
        $this->banco();
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => $email, 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->_session = $_SESSION ?? [];
    }

    private function escolher(int|string $id): void
    {
        $this->enableCsrfToken();
        $this->post('/estabelecimentos/selecionar', ['estabelecimento_id' => $id]);
        $this->_session = $_SESSION ?? [];
    }

    public function testF03001ListaSomenteClinicasVinculadasAtivasDaConta(): void
    {
        $this->entrar();
        $this->get('/estabelecimentos/selecionar');
        $this->assertResponseCode(200);
        $this->assertResponseContains('Clinica A1');
        $this->assertResponseContains('Clinica A2');
        self::assertStringNotContainsString('Clinica B1', (string)$this->_response->getBody());
        $this->assertSessionNotHasKey('Auth.Estabelecimento.id');
    }

    public function testF03002SemVinculoMostraOrientacaoSemExporClinicas(): void
    {
        $this->entrar('sem-vinculo@example.invalid');
        $this->get('/estabelecimentos/selecionar');
        $this->assertResponseCode(200);
        $this->assertResponseContains('Nenhum estabelecimento ativo');
        self::assertStringNotContainsString('Clinica A1', (string)$this->_response->getBody());
        $this->assertSessionNotHasKey('Auth.Estabelecimento.id');
    }

    public function testF03003SelecaoValidaDefineContextoEPermiteOperacao(): void
    {
        $this->entrar();
        $this->escolher(9111);
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/dashboard');
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->assertSession('Clinica A1', 'Auth.Estabelecimento.nome_fantasia');
        $this->assertSession(9201, 'Auth.Assinatura.id');
        $this->get('/clientes/search');
        $this->assertResponseCode(200);
    }

    public function testF03004NaoPermiteClinicaDeOutraConta(): void
    {
        $this->entrar();
        $this->escolher(9121);
        $this->assertResponseCode(403);
        $this->assertSessionNotHasKey('Auth.Estabelecimento.id');
    }

    public function testF03005NaoPermiteIdInvalido(): void
    {
        $this->entrar();
        $this->escolher('999999');
        $this->assertResponseCode(403);
        $this->assertSessionNotHasKey('Auth.Estabelecimento.id');
    }

    public function testF03006NaoPermiteEstabelecimentoDesativado(): void
    {
        $this->entrar();
        $this->banco()->execute('UPDATE estabelecimentos SET ativar = false WHERE id = 9112');
        $this->get('/estabelecimentos/selecionar');
        $this->assertResponseCode(200);
        self::assertStringNotContainsString('Clinica A2', (string)$this->_response->getBody());
        $this->escolher(9112);
        $this->assertResponseCode(403);
    }

    public function testF03007SemVinculoNaoPodeEscolherOutraClinica(): void
    {
        $this->entrar('sem-vinculo@example.invalid');
        $this->escolher(9111);
        $this->assertResponseCode(403);
        $this->assertSessionNotHasKey('Auth.Estabelecimento.id');
    }

    public function testF03008PodeTrocarEntreClinicasAutorizadas(): void
    {
        $this->entrar();
        $this->escolher(9111);
        $this->assertResponseCode(302);
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->get('/estabelecimentos/selecionar');
        $this->assertResponseCode(200);
        $this->escolher(9112);
        $this->assertResponseCode(302);
        $this->assertSession(9112, 'Auth.Estabelecimento.id');
        $this->assertSession('Clinica A2', 'Auth.Estabelecimento.nome_fantasia');
    }

    public function testF03009VinculoRevogadoRemoveContextoNaProximaRequisicao(): void
    {
        $this->entrar();
        $this->escolher(9112);
        $this->assertResponseCode(302);
        $this->banco()->execute('DELETE FROM usuarios_estabelecimentos WHERE usuario_id = 9106 AND estabelecimento_id = 9112');
        $this->get('/clientes/search');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/estabelecimentos/selecionar');
        $this->assertSessionNotHasKey('Auth.Estabelecimento.id');
    }

    public function testF03010UmVinculoPermiteTrocaManualSemVazarOutrasClinicas(): void
    {
        $this->entrar('usuario-a1@example.invalid');
        $this->get('/estabelecimentos/selecionar');
        $this->assertResponseCode(200);
        $this->assertResponseContains('Clinica A1');
        self::assertStringNotContainsString('Clinica A2', (string)$this->_response->getBody());
    }
}
