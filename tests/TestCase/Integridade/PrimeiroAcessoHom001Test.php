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

#[Group('hom001-primeiro-acesso')]
class PrimeiroAcessoHom001Test extends TestCase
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
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function criarContaSemClinica(bool $master = true): void
    {
        $db = $this->banco();
        $db->execute("INSERT INTO contas (id, cpf_cnpj, nome, email, ativar)
            VALUES (9301, '00000000009301', 'Conta Nova HOM001', 'hom001-conta@example.invalid', true)");
        $db->execute("INSERT INTO usuarios (id, conta_id, nome, email, password, ativar, tipo)
            VALUES (:id, 9301, 'Usuario Novo HOM001', 'hom001-master@example.invalid', :hash, true, :tipo)", [
                'id' => 9301,
                'hash' => (new \Authentication\PasswordHasher\DefaultPasswordHasher())->hash(UsuariosFixture::SENHA),
                'tipo' => $master ? 'master' : 'usuario',
            ]);
    }

    private function entrar(string $email = 'hom001-master@example.invalid'): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => $email, 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->_session = $_SESSION ?? [];
    }

    private function selecionarPlano(array $dados = []): void
    {
        $this->enableCsrfToken();
        $this->post('/assinaturas/contratar-inicio', ['plano_id' => 9101] + $dados);
        $this->_session = $_SESSION ?? [];
    }

    private function cadastrarClinica(array $dados = []): void
    {
        $this->enableCsrfToken();
        $this->post('/estabelecimentos/primeiro-cadastro', [
            'razao_social' => 'Clinica HOM001',
            'nome_fantasia' => 'Clinica Nova HOM001',
            'cpf_cnpj' => '00000000009302',
            'email' => 'hom001-clinica@example.invalid',
        ] + $dados);
        $this->_session = $_SESSION ?? [];
    }

    public function testHOM00101MasterSemClinicaRecebeTelaDePlanos(): void
    {
        $this->criarContaSemClinica();
        $this->entrar();
        $this->get('/estabelecimentos/selecionar');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/planos/escolher-plano');
        $this->get('/planos/escolher-plano');
        $this->assertResponseCode(200);
        $this->assertResponseContains('Escolher plano');
    }

    public function testHOM00102FuncionarioSemClinicaPermaneceBloqueado(): void
    {
        $this->criarContaSemClinica(false);
        $this->entrar();
        $this->get('/planos/escolher-plano');
        $this->assertResponseCode(403);
        $this->get('/estabelecimentos/selecionar');
        $this->assertResponseCode(200);
        $this->assertResponseContains('Nenhum estabelecimento ativo');
    }

    public function testHOM00103PlanoEClinicaCriadosComVinculoESessao(): void
    {
        $this->criarContaSemClinica();
        $this->entrar();
        $this->selecionarPlano(['conta_id' => 9102, 'status' => 'ativa']);
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/estabelecimentos/primeiro-cadastro');
        $assinatura = $this->banco()->execute('SELECT * FROM assinaturas WHERE conta_id = 9301')->fetch('assoc');
        self::assertIsArray($assinatura);
        self::assertSame(9101, (int)$assinatura['plano_id']);
        self::assertSame('pendente', $assinatura['status']);
        self::assertSame(0, (int)$this->banco()->execute('SELECT COUNT(*) FROM assinaturas WHERE conta_id = 9102 AND id <> 9202')->fetch('num')[0]);

        $this->cadastrarClinica(['conta_id' => 9102, 'assinatura_id' => 9202,
            'usuarios' => ['_ids' => [9107]], 'ativar' => false]);
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/dashboard');
        $novo = $this->banco()->execute('SELECT * FROM estabelecimentos WHERE conta_id = 9301')->fetch('assoc');
        self::assertIsArray($novo);
        self::assertSame((int)$assinatura['id'], (int)$novo['assinatura_id']);
        self::assertContains($novo['ativar'], [true, 't', '1', 1]);
        $vinculo = $this->banco()->execute(
            'SELECT * FROM usuarios_estabelecimentos WHERE estabelecimento_id = :e',
            ['e' => $novo['id']],
        )->fetch('assoc');
        self::assertSame(9301, (int)$vinculo['usuario_id']);
        $this->assertSession((int)$novo['id'], 'Auth.Estabelecimento.id');
        $this->assertSession((int)$assinatura['id'], 'Auth.Assinatura.id');
        $this->get('/dashboard');
        $this->assertResponseCode(200);
    }

    public function testHOM00104PlanoInvalidoNaoCriaAssinatura(): void
    {
        $this->criarContaSemClinica();
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/assinaturas/contratar-inicio', ['plano_id' => 9121]);
        $this->assertResponseCode(400);
        self::assertSame('0', (string)$this->banco()->execute('SELECT COUNT(*) FROM assinaturas WHERE conta_id = 9301')->fetch('num')[0]);
    }

    public function testHOM00105MasterDeContaComClinicaNaoPodeReabrirOnboarding(): void
    {
        $this->entrar('master-a@example.invalid');
        $this->get('/estabelecimentos/primeiro-cadastro');
        $this->assertResponseCode(403);
    }

    public function testHOM00106RetomaComAssinaturaExistenteSemDuplicar(): void
    {
        $this->criarContaSemClinica();
        $this->banco()->execute("INSERT INTO assinaturas (id, conta_id, plano_id, data_vencimento, status)
            VALUES (9301, 9301, 9101, '2099-12-31', 'pendente')");
        $this->entrar();
        $this->get('/planos/escolher-plano');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/estabelecimentos/primeiro-cadastro');
        $this->get('/estabelecimentos/primeiro-cadastro');
        $this->assertResponseCode(200);
        $this->assertResponseContains('Cadastre sua primeira clínica');
        $count = $this->banco()->execute('SELECT COUNT(*) FROM assinaturas WHERE conta_id = 9301')->fetch('num')[0];
        self::assertSame(1, (int)$count);
    }

    public function testHOM00107UsuarioRevogadoNaoPodeCompletarCadastro(): void
    {
        $this->criarContaSemClinica();
        $this->entrar();
        $this->banco()->execute('UPDATE usuarios SET ativar = false WHERE id = 9301');
        $this->get('/planos/escolher-plano');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/usuarios/login');
    }
    /** Gera IDs pela sequence real; evita IDs manuais acima do contador do PostgreSQL. */
    private function criarAssinaturaDeTeste(string $status): int
    {
        return (int)$this->banco()->execute(
            "INSERT INTO assinaturas (conta_id, plano_id, data_vencimento, status)
             VALUES (9301, 9101, '2099-12-31', :status) RETURNING id",
            ['status' => $status]
        )->fetch('num')[0];
    }

    public function testHOM00108CanceladaNaoPermiteRetomada(): void
    {
        $this->criarContaSemClinica();
        $db = $this->banco();
        $idCancelada = $this->criarAssinaturaDeTeste('cancelada');
        $this->entrar();

        $this->get('/estabelecimentos/primeiro-cadastro');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/planos/escolher-plano');

        $this->get('/planos/escolher-plano');
        $this->assertResponseCode(200);

        $this->selecionarPlano();
        $this->assertResponseCode(302);
        $nova = $db->execute('SELECT id, status FROM assinaturas WHERE conta_id = 9301 ORDER BY id DESC LIMIT 1')
            ->fetch('assoc');
        self::assertIsArray($nova);
        self::assertNotSame($idCancelada, (int)$nova['id']);
        self::assertSame('pendente', $nova['status']);
        self::assertSame(2, (int)$db->execute('SELECT COUNT(*) FROM assinaturas WHERE conta_id = 9301')
            ->fetch('num')[0]);

        $this->cadastrarClinica();
        $this->assertResponseCode(302);
        $assinaturaDaClinica = $db->execute('SELECT assinatura_id FROM estabelecimentos WHERE conta_id = 9301')
            ->fetch('num')[0];
        self::assertSame((int)$nova['id'], (int)$assinaturaDaClinica);
    }

    public function testHOM00109TentativasRepetidasNaoDuplicamClinicaOuAssinatura(): void
    {
        $this->criarContaSemClinica();
        $this->entrar();
        $this->selecionarPlano();
        $this->assertResponseCode(302);
        $this->selecionarPlano();
        $this->assertResponseCode(302);
        self::assertSame(1, (int)$this->banco()->execute(
            'SELECT COUNT(*) FROM assinaturas WHERE conta_id = 9301'
        )->fetch('num')[0]);

        $this->cadastrarClinica();
        $this->assertResponseCode(302);
        $this->cadastrarClinica();
        $this->assertResponseCode(403);
        self::assertSame(1, (int)$this->banco()->execute(
            'SELECT COUNT(*) FROM estabelecimentos WHERE conta_id = 9301'
        )->fetch('num')[0]);
        self::assertSame(1, (int)$this->banco()->execute(
            'SELECT COUNT(*) FROM usuarios_estabelecimentos WHERE usuario_id = 9301'
        )->fetch('num')[0]);
    }

    public function testHOM00110FalhaNoVinculoDesfazCriacaoDaClinica(): void
    {
        $this->criarContaSemClinica();
        $this->entrar();
        $this->selecionarPlano();
        $this->assertResponseCode(302);

        $vinculos = \Cake\ORM\TableRegistry::getTableLocator()->get('UsuariosEstabelecimentos');
        $bloquear = static function (\Cake\Event\EventInterface $event): void {
            // Emula falha de persistencia no segundo INSERT da transacao.
            $event->stopPropagation();
            $event->setResult(false);
        };
        $vinculos->getEventManager()->on('Model.beforeSave', $bloquear);
        try {
            $this->cadastrarClinica();
            $this->assertResponseCode(200);
            self::assertSame(0, (int)$this->banco()->execute(
                'SELECT COUNT(*) FROM estabelecimentos WHERE conta_id = 9301'
            )->fetch('num')[0], 'A clinica deve ser revertida quando o vinculo falha.');
            self::assertSame(0, (int)$this->banco()->execute(
                'SELECT COUNT(*) FROM usuarios_estabelecimentos WHERE usuario_id = 9301'
            )->fetch('num')[0]);
        } finally {
            $vinculos->getEventManager()->off('Model.beforeSave', $bloquear);
        }
    }

    public function testHOM00111CancelamentoRecenteNaoResgataPendenteAntiga(): void
    {
        $this->criarContaSemClinica();
        $db = $this->banco();
        $this->criarAssinaturaDeTeste('pendente');
        $this->criarAssinaturaDeTeste('cancelada');

        $this->entrar();
        $this->get('/planos/escolher-plano');
        $this->assertResponseCode(200);
        $this->selecionarPlano();
        $this->assertResponseCode(302);
        self::assertSame(3, (int)$db->execute(
            'SELECT COUNT(*) FROM assinaturas WHERE conta_id = 9301'
        )->fetch('num')[0]);
        $ultima = $db->execute('SELECT status FROM assinaturas WHERE conta_id = 9301 ORDER BY id DESC LIMIT 1')
            ->fetch('num')[0];
        self::assertSame('pendente', $ultima);
    }
}
