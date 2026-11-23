<?php
declare(strict_types=1);

namespace App\Test\TestCase\Security;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('security')]
class SessionTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Security/Contas',
        'app.Security/Planos',
        'app.Security/Assinaturas',
        'app.Security/Estabelecimentos',
        'app.Security/Usuarios',
        'app.Security/UsuariosEstabelecimentos',
    ];

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    private ?string $hostAnterior = null;

    protected function setUp(): void
    {
        parent::setUp();
        // Application::bootstrap() usa HTTP_HOST para definir a URL absoluta.
        // A requisição de integração não passa por um servidor HTTP real.
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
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

    private function continuarSessao(): void
    {
        // CakePHP fecha a sessão ao terminar a requisição. Session::read()
        // após o fechamento reinicia e pode apagar $_SESSION no modo CLI.
        // Copia somente o estado efetivamente produzido pela requisição anterior,
        // como fazem as constraints de sessão do próprio CakePHP 5.2.9.
        $this->_session = $_SESSION ?? [];
    }

    private function autenticarEConfirmarAcesso(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid',
            'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/dashboard');
        $this->assertSession(9102, 'Auth.id');
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->continuarSessao();
        $this->get('/usuarios/search');
        $this->assertResponseCode(200, 'Pre-condicao: usuario ativo deve acessar o endpoint antes do logout ou da revogacao.');
        $this->assertResponseContains('usuario-a1@example.invalid');
        $this->continuarSessao();
    }

    #[Group('AUTH-006')]
    #[TestDox('AUTH-006 | Logout limpa identidade e bloqueia nova requisicao')]
    public function testAuth006Logout(): void
    {
        $this->autenticarEConfirmarAcesso();
        // GET é o contrato atual; a revisão de POST/CSRF do logout é posterior.
        $this->get('/usuarios/logout');
        $this->assertResponseCode(302);

        // A rota / também corresponde a Usuarios::login(). Aceita somente
        // destinos internos válidos, sem permitir https:/// ou host externo.
        $location = $this->_response->getHeaderLine('Location');
        $this->assertContains($location, [
            '/',
            '/usuarios/login',
            'https://intelixis.test/',
            'https://intelixis.test/usuarios/login',
        ], 'Logout deve redirecionar para uma rota de login valida.');
        $this->assertSessionNotHasKey('Auth');
        $this->assertSessionNotHasKey('Estabelecimento');
        $this->continuarSessao();
        $this->get('/usuarios/search');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/usuarios/login');
        $this->assertSessionNotHasKey('Auth');
    }

    #[Group('AUTH-008')]
    #[TestDox('AUTH-008 | Usuario desativado durante sessao perde acesso')]
    public function testAuth008RevogacaoDuranteSessao(): void
    {
        $this->autenticarEConfirmarAcesso();

        // A mesma conexão usada nas fixtures; o rollback restaura o estado.
        $connection = ConnectionManager::get('test');
        $info = $connection->execute('SELECT current_database() AS banco')->fetch('assoc');
        $this->assertSame('intelixis_test', $info['banco'] ?? null);
        $this->assertTrue($connection->inTransaction(), 'A alteracao exige transacao de fixture ativa.');
        $statement = $connection->execute(
            'UPDATE usuarios SET ativar = false WHERE id = :id',
            ['id' => 9102],
            ['id' => 'integer'],
        );
        $this->assertSame(1, $statement->rowCount());
        // Não realiza novo login: usa o estado autenticado anterior à revogação.
        $this->get('/usuarios/search');
        $this->assertResponseCode(302, 'Usuario desativado nao deve continuar acessando dados com sessao anterior.');
        $this->assertRedirectContains('/usuarios/login');
        $this->assertSessionNotHasKey('Auth');
    }
}
