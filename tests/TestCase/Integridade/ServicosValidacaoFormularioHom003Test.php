<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
class ServicosValidacaoFormularioHom003Test extends Hom003Base
{
    use IntegrationTestTrait;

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
            if ($this->hostAnterior === null) { unset($_SERVER['HTTP_HOST']); }
            else { $_SERVER['HTTP_HOST'] = $this->hostAnterior; }
        }
    }

    private function entrar(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email'=>'multi-a@example.invalid', 'password'=>UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->_session = $_SESSION ?? [];
        $this->enableCsrfToken();
        $this->post('/estabelecimentos/selecionar', ['estabelecimento_id'=>self::A]);
        $this->_session = $_SESSION ?? [];
        $this->assertResponseCode(302);
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
    }

    private function verificarErros(string $duracao, bool $duplicado): void
    {
        $this->assertResponseCode(200);
        $servico = $this->viewVariable('servico');
        self::assertInstanceOf(\Cake\Datasource\EntityInterface::class, $servico);
        self::assertNotEmpty($servico->getError('duracao'));
        if ($duplicado) {
            self::assertContains('Já existe um serviço com este nome.', $servico->getError('nome'));
        }
        $this->assertResponseContains($duracao);
        if ($duplicado) {
            $this->assertResponseContains('Já existe um serviço com este nome.');
        }
    }

    public function testCadastroMostraErroDuracao(): void
    {
        $data = array_replace($this->dadosServico(), ['duracao' => '0']);
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/novo', $data);
        self::assertFalse($this->serv->exists(['nome' => $data['nome']]));
        $this->verificarErros('A duração deve ser maior que zero.', false);
    }

    public function testEdicaoMostraErroDuracao(): void
    {
        $original = $this->servico();
        $data = array_replace($this->dadosServico(), ['nome' => $original->nome, 'duracao' => '0']);
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/editar/' . $original->id, $data);
        self::assertSame(30, (int)$this->serv->get($original->id)->duracao);
        $this->verificarErros('A duração deve ser maior que zero.', false);
    }

    public function testCadastroMostraNomeDuplicadoEDuracaoZero(): void
    {
        $existente = $this->servico();
        $data = array_replace($this->dadosServico(), ['nome' => strtoupper($existente->nome), 'duracao' => '0']);
        $antes = $this->serv->find()->where(['estabelecimento_id' => self::A])->count();
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/novo', $data);
        self::assertSame($antes, $this->serv->find()->where(['estabelecimento_id' => self::A])->count());
        $this->verificarErros('A duração deve ser maior que zero.', true);
    }

    public function testEdicaoMostraNomeDuplicadoEDuracaoVazia(): void
    {
        $existente = $this->servico();
        $original = $this->servico();
        $data = array_replace($this->dadosServico(), ['nome' => ' ' . strtoupper($existente->nome) . ' ', 'duracao' => '']);
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/editar/' . $original->id, $data);
        $persistido = $this->serv->get($original->id);
        self::assertSame($original->nome, $persistido->nome);
        self::assertSame(30, (int)$persistido->duracao);
        $this->verificarErros('Informe a duração do serviço!', true);
    }
}
