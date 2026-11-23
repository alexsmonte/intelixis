<?php
declare(strict_types=1);

namespace App\Test\TestCase\Security;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('security')]
class LoginRejectionTest extends TestCase
{
    use IntegrationTestTrait;

    #[Group('AUTH-004')]
    #[TestDox('AUTH-004 | Usuario inexistente nao consegue entrar')]
    public function testAuth004UsuarioInexistente(): void
    {
        $email = 'inexistente-' . bin2hex(random_bytes(12)) . '@example.invalid';
        $count = ConnectionManager::get('test')->execute(
            'SELECT COUNT(*) AS total FROM usuarios WHERE email = :email',
            ['email' => $email],
        )->fetch('assoc');
        $this->assertSame(0, (int)$count['total'], 'Pre-condicao: e-mail inexistente.');

        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->post('/usuarios/login', [
            'email' => $email,
            'password' => 'SenhaFicticiaTeste!123',
        ]);

        $this->assertResponseCode(200);
        $this->assertFlashMessage('Login ou senha inválidos');
        $this->assertSessionNotHasKey('Auth');
    }
}
