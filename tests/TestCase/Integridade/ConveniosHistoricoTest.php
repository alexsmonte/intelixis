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

#[Group('integridade-convenios')]
class ConveniosHistoricoTest extends TestCase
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
        $this->assertTrue($db->inTransaction(), 'Exige transacao ativa; nenhuma escrita fora dela.');
        return $db;
    }

    private function preparar(): void
    {
        $db = $this->banco();
        $db->execute("INSERT INTO clientes (id, estabelecimento_id, nome, documento, sexo) VALUES
            (95101, 9111, 'Paciente Ficticio Um', '00000095101', 'I'),
            (95102, 9111, 'Paciente Ficticio Dois', '00000095102', 'I')");
        $db->execute("INSERT INTO convenios (id, estabelecimento_id, nome, ativar) VALUES
            (95201, 9111, 'Convenio Ficticio A', true), (95202, 9121, 'Convenio Ficticio B', true)");
        $db->execute("INSERT INTO clientes_convenios (id, cliente_id, convenio_id, numero_carteirinha, nome_titular, cpf_titular, plano, status) VALUES
            (95301, 95101, 95201, 'OLD-001', 'Titular Ficticio Um', '00000095101', 'Original', 'ATIVO'),
            (95302, 95102, 95201, 'OTHER-001', 'Titular Ficticio Dois', '00000095102', 'Original', 'ATIVO')");
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function editar(?array $linhas): void
    {
        $data = ['nome' => 'Paciente Ficticio Atualizado', 'documento' => '00000095101', 'sexo' => 'I', 'data_nascimento' => ''];
        if ($linhas !== null) {
            $data['clientes_convenios'] = $linhas;
        }
        $this->enableCsrfToken();
        $this->post('/clientes/editar/95101', $data);
    }

    private function vinculo(int $id = 95301): array
    {
        $row = $this->banco()->execute('SELECT * FROM clientes_convenios WHERE id = :id', ['id' => $id], ['id' => 'integer'])->fetch('assoc');
        $this->assertIsArray($row, 'O vinculo original precisa continuar existindo.');
        return $row;
    }

    private function confirmarEdicao(): void
    {
        $this->assertResponseCode(302);
        $row = $this->banco()->execute('SELECT nome FROM clientes WHERE id = 95101')->fetch('assoc');
        $this->assertSame('Paciente Ficticio Atualizado', $row['nome']);
    }

    private function novoVinculo(int $convenio): array
    {
        return ['convenio_id' => $convenio, 'numero_carteirinha' => 'NEW-001',
            'nome_titular' => 'Titular Ficticio Um', 'cpf_titular' => '00000095101',
            'is_titular' => '1', 'status' => 'ATIVO'];
    }

    public function testOmissaoPreservaVinculo(): void
    {
        $this->preparar();
        $antes = $this->vinculo();
        $this->editar(null);
        $this->confirmarEdicao();
        $this->assertSame($antes, $this->vinculo());
    }

    public function testCancelamentoPreservaDados(): void
    {
        $this->preparar();
        $antes = $this->vinculo();
        $this->editar([['id' => 95301, 'status' => 'CANCELADO', 'numero_carteirinha' => 'ALTERADA', 'convenio_id' => 95202, 'cliente_id' => 95102, 'plano' => 'Alterado']]);
        $this->confirmarEdicao();
        $depois = $this->vinculo();
        $this->assertSame('CANCELADO', $depois['status']);
        unset($antes['status'], $antes['modified'], $depois['status'], $depois['modified']);
        $this->assertSame($antes, $depois);
    }

    public function testNovaCarteirinhaPreservaAnterior(): void
    {
        $this->preparar();
        $antes = $this->vinculo();
        $this->editar([$this->novoVinculo(95201)]);
        $this->confirmarEdicao();
        $this->assertSame($antes, $this->vinculo());
        $row = $this->banco()->execute("SELECT COUNT(*) AS total FROM clientes_convenios WHERE cliente_id = 95101 AND numero_carteirinha = 'NEW-001'")->fetch('assoc');
        $this->assertSame(1, (int)$row['total']);
    }

    public function testRejeitaCarteirinhaDeOutroPaciente(): void
    {
        $this->preparar();
        $antes = $this->vinculo(95302);
        $this->editar([['id' => 95302, 'status' => 'CANCELADO']]);
        $this->assertResponseCode(400);
        $this->assertSame($antes, $this->vinculo(95302));
    }

    public function testRejeitaConvenioDeOutraClinica(): void
    {
        $this->preparar();
        $this->editar([$this->novoVinculo(95202)]);
        $this->assertResponseCode(400);
        $row = $this->banco()->execute('SELECT COUNT(*) AS total FROM clientes_convenios WHERE cliente_id = 95101 AND convenio_id = 95202')->fetch('assoc');
        $this->assertSame(0, (int)$row['total']);
    }
}
