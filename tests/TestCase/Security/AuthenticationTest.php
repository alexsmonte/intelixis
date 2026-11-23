<?php
declare(strict_types=1);

namespace App\Test\TestCase\Security;

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('security')]
#[Group('AUTH-001')]
class AuthenticationTest extends TestCase
{
    use IntegrationTestTrait;

    public static function rotasProtegidas(): array
    {
        return [
            'Dashboard' => ['/dashboard'],
            'Usuarios' => ['/usuarios'],
            'Clientes' => ['/clientes'],
            'Profissionais' => ['/profissionais'],
            'Estabelecimentos' => ['/estabelecimentos'],
            'Configuracoes' => ['/estabelecimentos/configuracoes'],
            'Agendamentos' => ['/agendamentos'],
            'Consultas' => ['/consultas'],
            'Financeiro' => ['/financas/lancamentos'],
            'Documentos' => ['/documentos'],
            'Contas' => ['/contas'],
            'Meu perfil' => ['/meu-perfil'],
            'Busca de usuarios' => ['/usuarios/search'],
        ];
    }

    #[DataProvider('rotasProtegidas')]
    #[TestDox('AUTH-001 | Bloqueia acesso anonimo a $rota')]
    public function testAuth001AcessoSemAutenticacao(string $rota): void
    {
        $this->get($rota);
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/usuarios/login');
    }

    #[TestDox('AUTH-001 | Pagina inicial publica')]
    public function testAuth001PaginaInicial(): void
    {
        $this->get('/');
        $this->assertResponseOk();
    }

    #[TestDox('AUTH-001 | Pagina de login publica')]
    public function testAuth001PaginaLogin(): void
    {
        $this->get('/usuarios/login');
        $this->assertResponseOk();
    }

    #[TestDox('AUTH-001 | Preserva destino apos redirecionamento')]
    public function testAuth001PreservaDestinoAposRedirecionamento(): void
    {
        $this->get('/dashboard');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('redirect=%2Fdashboard');
    }
}
