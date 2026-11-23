<?php
declare(strict_types=1);

namespace App\Test\TestCase\Security;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('security')]
class LoginTest extends TestCase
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
        // Não trunca tabelas: a carga e as mudanças são revertidas ao final.
        return new TransactionStrategy();
    }

    private function enviarLogin(string $email, string $senha): void
    {
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => $email,
            'password' => $senha,
        ]);
    }

    public static function usuariosAtivos(): array
    {
        return [
            'Comum conta A' => ['usuario-a1@example.invalid', 9102, 9101, 'usuario'],
            'Master conta B' => ['master-b@example.invalid', 9107, 9102, 'master'],
        ];
    }

    #[Group('AUTH-002')]
    #[DataProvider('usuariosAtivos')]
    #[TestDox('AUTH-002 | Login valido: $email')]
    public function testAuth002LoginValido(string $email, int $id, int $conta, string $tipo): void
    {
        $this->enviarLogin($email, UsuariosFixture::SENHA);
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/dashboard');
        $this->assertSession($id, 'Auth.id');
        $this->assertSession($conta, 'Auth.conta_id');
        $this->assertSession($tipo, 'Auth.tipo');
    }

    #[Group('AUTH-003')]
    #[TestDox('AUTH-003 | Usuario ativo com senha incorreta e rejeitado')]
    public function testAuth003SenhaIncorreta(): void
    {
        $this->enviarLogin('usuario-a1@example.invalid', 'SenhaErrada!456');
        $this->assertResponseCode(200);
        $this->assertFlashMessage('Login ou senha inválidos');
        $this->assertSessionNotHasKey('Auth');
    }

    #[Group('AUTH-005')]
    #[TestDox('AUTH-005 | Usuario desativado com senha correta e rejeitado')]
    public function testAuth005UsuarioDesativado(): void
    {
        $this->enviarLogin('inativo-a@example.invalid', UsuariosFixture::SENHA);
        $this->assertResponseCode(200);
        $this->assertFlashMessage('Login ou senha inválidos');
        $this->assertSessionNotHasKey('Auth');
    }

    public static function usuariosComUmVinculo(): array
    {
        return [
            'A1' => ['usuario-a1@example.invalid', 9101, 9111, 9201, 'Clinica A1'],
            'A2' => ['usuario-a2@example.invalid', 9101, 9112, 9201, 'Clinica A2'],
            'B1' => ['usuario-b1@example.invalid', 9102, 9121, 9202, 'Clinica B1'],
        ];
    }

    #[Group('AUTH-010')]
    #[DataProvider('usuariosComUmVinculo')]
    #[TestDox('AUTH-010 | Contexto correto para $email')]
    public function testAuth010UmEstabelecimento(string $email, int $conta, int $estabelecimento, int $assinatura, string $nome): void
    {
        $this->enviarLogin($email, UsuariosFixture::SENHA);
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/dashboard');
        $this->assertSession($conta, 'Auth.conta_id');
        $this->assertSession($estabelecimento, 'Auth.Estabelecimento.id');
        $this->assertSession($nome, 'Auth.Estabelecimento.nome_fantasia');
        $this->assertSession($assinatura, 'Auth.Assinatura.id');
    }

    #[Group('AUTH-014')]
    #[TestDox('AUTH-014 | Login sem token CSRF e bloqueado')]
    public function testAuth014SemToken(): void
    {
        // Credenciais corretas, mas sem enableCsrfToken().
        $this->post('/usuarios/login', [
            'email' => 'usuario-a1@example.invalid',
            'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(403);
        $this->assertSessionNotHasKey('Auth');
    }

    #[Group('AUTH-014')]
    #[TestDox('AUTH-014 | Login com cookie e token CSRF invalidos e bloqueado')]
    public function testAuth014TokenInvalido(): void
    {
        $this->cookie('csrfToken', 'cookie-invalido');
        $this->post('/usuarios/login', [
            'email' => 'usuario-a1@example.invalid',
            'password' => UsuariosFixture::SENHA,
            '_csrfToken' => 'token-invalido',
        ]);
        $this->assertResponseCode(403);
        $this->assertSessionNotHasKey('Auth');
    }
}
