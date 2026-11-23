<?php
declare(strict_types=1);

namespace App\Test\TestCase\Security;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;

#[Group('security')]
class EstablishmentContextTest extends TestCase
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

    private function login(string $email): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => $email,
            'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertSessionNotHasKey('Auth.Estabelecimento.id');
        $this->assertSessionNotHasKey('Estabelecimento.id');
    }

    private function confirmarBloqueioOperacional(): void
    {
        // Preserva o estado produzido pelo servidor, sem reiniciar a sessão CLI.
        $this->_session = $_SESSION ?? [];
        // O filtro explícito não pode substituir a seleção autorizada de contexto.
        $this->get('/clientes/search?estabelecimento_id=9111');
        $status = $this->_response->getStatusCode();
        $this->assertContains($status, [302, 303, 401, 403],
            'Sem estabelecimento selecionado, o acesso operacional deve ser negado. HTTP ' . $status);
        if (in_array($status, [302, 303], true)) {
            $location = $this->_response->getHeaderLine('Location');
            $this->assertMatchesRegularExpression(
                '~^(?:https://intelixis\\.test)?/(?!/)(?:usuarios/login|estabelecimentos/selecionar)?(?:\\?.*)?$~D',
                $location,
                'O redirecionamento deve levar a login ou selecao interna, nao ao endpoint operacional.'
            );
        }
    }

    #[Group('AUTH-009')]
    #[TestDox('AUTH-009 | Usuario comum sem vinculo nao acessa operacoes')]
    public function testAuth009SemEstabelecimento(): void
    {
        $this->login('sem-vinculo@example.invalid');
        // O fluxo explícito para zero vínculos será definido na F03.
        // Não exige que a identidade seja destruída nesta fase.
        $this->assertContains($this->_response->getStatusCode(), [200, 302, 303, 401, 403]);
        $this->confirmarBloqueioOperacional();
    }

    #[Group('AUTH-011')]
    #[TestDox('AUTH-011 | Multiplos vinculos exigem selecao antes do dashboard')]
    public function testAuth011RedirecionaParaSelecao(): void
    {
        $this->login('multi-a@example.invalid');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/estabelecimentos/selecionar');
        $this->assertSession(9106, 'Auth.id');
    }

    #[Group('AUTH-011')]
    #[TestDox('AUTH-011 | Multiplos vinculos nao permitem contornar selecao pela URL')]
    public function testAuth011BloqueiaAntesDaSelecao(): void
    {
        $this->login('multi-a@example.invalid');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/estabelecimentos/selecionar');
        $this->assertSession(9106, 'Auth.id');
        $this->confirmarBloqueioOperacional();
    }
}
