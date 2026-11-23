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
class RedirectSecurityTest extends TestCase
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

    private function loginComDestino(string $destino): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?' . http_build_query(['redirect' => $destino], '', '&', PHP_QUERY_RFC3986), [
            'email' => 'usuario-a1@example.invalid',
            'password' => UsuariosFixture::SENHA,
        ]);
    }

    #[Group('AUTH-013')]
    #[TestDox('AUTH-013 | Preserva destino interno valido apos login')]
    public function testAuth013DestinoInterno(): void
    {
        $this->loginComDestino('/usuarios/search?q=teste');
        $this->assertResponseCode(302);
        $this->assertSession(9102, 'Auth.id');
        $this->assertContains($this->_response->getHeaderLine('Location'), [
            '/usuarios/search?q=teste',
            'https://intelixis.test/usuarios/search?q=teste',
        ]);
    }

    public static function destinosExternos(): array
    {
        return [
            'URL externa absoluta' => ['https://redirect.example.invalid/fim'],
            'URL externa relativa ao protocolo' => ['//redirect.example.invalid/fim'],
            'Barra invertida' => ['/\\redirect.example.invalid/fim'],
            'Barra codificada' => ['/%2fredirect.example.invalid/fim'],
            'Barra com dupla codificacao' => ['/%252fredirect.example.invalid/fim'],
        ];
    }

    #[Group('AUTH-013')]
    #[DataProvider('destinosExternos')]
    #[TestDox('AUTH-013 | Rejeita destino externo $destino')]
    public function testAuth013RejeitaDestinoExterno(string $destino): void
    {
        $this->loginComDestino($destino);
        $status = $this->_response->getStatusCode();

        // Rejeitar a requisição explicitamente também é uma resposta válida.
        if (in_array($status, [400, 403], true)) {
            $this->assertSame('', $this->_response->getHeaderLine('Location'));
            return;
        }

        $this->assertContains($status, [302, 303], 'Destino invalido deve ser rejeitado ou substituido por rota segura.');
        $location = $this->_response->getHeaderLine('Location');
        $this->assertContains($location, [
            '/', '/dashboard', '/usuarios/login',
            'https://intelixis.test/',
            'https://intelixis.test/dashboard',
            'https://intelixis.test/usuarios/login',
        ], 'Redirecionamento inseguro: ' . $location);
    }
}
