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

#[Group('hom002-profissionais-http')]
class ProfissionaisHttpHom002Test extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios',
        'app.Security/UsuariosEstabelecimentos',
    ];
    private ?string $hostAnterior = null;
    private const A1 = 9111;
    private const A2 = 9112;
    private const B1 = 9121;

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

    private function entrar(): void
    {
        $this->banco();
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'multi-a@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->_session = $_SESSION ?? [];
        $this->escolher(self::A1);
    }

    private function escolher(int $id): void
    {
        $this->enableCsrfToken();
        $this->post('/estabelecimentos/selecionar', ['estabelecimento_id' => $id]);
        $this->_session = $_SESSION ?? [];
        $this->assertResponseCode(302);
        $this->assertSession($id, 'Auth.Estabelecimento.id');
    }

    private function ajax(): void
    {
        $this->configRequest(['headers' => [
            'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest',
        ]]);
    }

    private function enviar(string $url, array $dados = []): void
    {
        $this->enableCsrfToken();
        $this->post($url, $dados);
    }

    private function json(): array
    {
        $dados = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($dados);
        return $dados;
    }

    private function dados(string $doc = '00000876001', string $nome = 'Pessoa Ficticia HTTP'): array
    {
        return ['nome' => $nome, 'documento' => $doc, 'data_nascimento' => null, 'ativar' => '1'];
    }

    private function cadastro(int $clinica, int $tipo, string $doc, string $nome, bool $ativo = true): int
    {
        $this->banco();
        $table = $this->getTableLocator()->get('Profissionais');
        $p = $table->newEntity(array_replace($this->dados($doc, $nome), [
            'estabelecimento_id' => $clinica, 'tipo' => $tipo, 'ativar' => $ativo,
        ]));
        self::assertNotFalse($table->save($p), json_encode($p->getErrors()));
        return (int)$p->id;
    }

    private function cenario(): array
    {
        return [
            'a1' => $this->cadastro(self::A1, 1, '00000876001', 'HOMHTTP Profissional Alfa'),
            'a2' => $this->cadastro(self::A2, 1, '00000876001', 'HOMHTTP Profissional Beta'),
            'b1' => $this->cadastro(self::B1, 1, '00000876001', 'HOMHTTP Profissional Gama'),
            'fornecedor' => $this->cadastro(self::A1, 2, '00000876002', 'HOMHTTP Fornecedor Alfa'),
            'fornecedorB' => $this->cadastro(self::B1, 2, '00000876002', 'HOMHTTP Fornecedor Gama'),
            'inativo' => $this->cadastro(self::A1, 1, '00000876003', 'HOMHTTP Profissional Inativo', false),
        ];
    }

    private function ids(array $rows): array
    {
        $ids = array_map('intval', array_column($rows, 'id'));
        sort($ids);
        return $ids;
    }

    private function assertIds(array $esperados, array $rows): void
    {
        sort($esperados);
        self::assertSame($esperados, $this->ids($rows));
    }

    public function testBuscaProfissionaisIsolaClinicasEContas(): void
    {
        $p = $this->cenario();
        $this->entrar();
        $this->get('/profissionais/search?tipo=1&q=HOMHTTP&limit=100');
        $this->assertResponseCode(200);
        $dados = $this->json();
        $this->assertIds([$p['a1'], $p['inativo']], $dados['data']);
        self::assertSame(2, (int)$dados['paginator']['total']);
    }

    public function testBuscaIgnoraEstabelecimentoForjado(): void
    {
        $p = $this->cenario();
        $this->entrar();
        foreach ([self::A2, self::B1] as $id) {
            $this->get('/profissionais/search?tipo=1&q=HOMHTTP&estabelecimento_id=' . $id);
            $this->assertResponseCode(200);
            $dados = $this->json();
            $this->assertIds([$p['a1'], $p['inativo']], $dados['data']);
            self::assertSame(2, (int)$dados['paginator']['total']);
        }
    }

    public function testTrocaClinicaMudaEscopoDaBusca(): void
    {
        $p = $this->cenario();
        $this->entrar();
        $this->escolher(self::A2);
        $this->get('/profissionais/search?tipo=1&q=HOMHTTP');
        $this->assertResponseCode(200);
        $this->assertIds([$p['a2']], $this->json()['data']);
    }

    public function testBuscaFornecedorESituacao(): void
    {
        $p = $this->cenario();
        $this->entrar();
        $this->get('/profissionais/search?tipo=2&q=HOMHTTP');
        $this->assertResponseCode(200);
        $this->assertIds([$p['fornecedor']], $this->json()['data']);
        $this->get('/profissionais/search?tipo=1&ativar=0&q=HOMHTTP');
        $this->assertResponseCode(200);
        $this->assertIds([$p['inativo']], $this->json()['data']);
        $this->get('/profissionais/search?tipo=1&ativar=1&q=HOMHTTP');
        $this->assertResponseCode(200);
        $this->assertIds([$p['a1']], $this->json()['data']);
    }

    public function testLocalizarFinanceiroMantemAmbosTiposSemVazamento(): void
    {
        $p = $this->cenario();
        $this->entrar();
        $this->get('/profissionais/localizar?termo=HOMHTTP');
        $this->assertResponseCode(200);
        $this->assertIds([$p['a1'], $p['fornecedor'], $p['inativo']], $this->json());
        $this->get('/profissionais/localizar?termo=Gama');
        $this->assertResponseCode(200);
        self::assertSame([], $this->json());
        // A busca financeira sem termo pode listar registros locais, nunca externos.
        $this->get('/profissionais/localizar?termo=');
        $this->assertResponseCode(200);
        $rows = $this->json();
        $this->assertIds([$p['a1'], $p['fornecedor'], $p['inativo']], $rows);
        foreach ($rows as $row) {
            self::assertTrue($this->getTableLocator()->get('Profissionais')->exists([
                'id' => $row['id'], 'estabelecimento_id' => self::A1,
            ]));
        }
    }

    public function testVisualizacaoDiretaRespeitaEscopo(): void
    {
        $p = $this->cenario();
        $this->entrar();
        $this->configRequest(['headers' => [
            'Accept' => 'text/html',
            'X-Requested-With' => 'XMLHttpRequest',
        ]]);
        $this->get('/profissionais/visualizar/' . $p['a1']);
        $this->assertResponseCode(200);
        $this->assertResponseContains('HOMHTTP Profissional Alfa');
        $this->configRequest(['headers' => [
            'Accept' => 'text/html',
            'X-Requested-With' => 'XMLHttpRequest',
        ]]);
        $this->get('/profissionais/visualizar/' . $p['fornecedor']);
        $this->assertResponseCode(200);
        $this->assertResponseContains('HOMHTTP Fornecedor Alfa');
        foreach (['a2', 'b1', 'fornecedorB'] as $chave) {
            $this->configRequest(['headers' => [
            'Accept' => 'text/html',
            'X-Requested-With' => 'XMLHttpRequest',
        ]]);
            $this->get('/profissionais/visualizar/' . $p[$chave]);
            $this->assertResponseCode(404);
        }
    }

    public function testEdicaoDiretaNaoPermiteOutraClinicaOuTipo(): void
    {
        $p = $this->cenario();
        $this->entrar();
        foreach (['a2', 'b1', 'fornecedor'] as $chave) {
            $this->get('/profissionais/editar/' . $p[$chave]);
            $this->assertResponseCode(404);
            $this->enviar('/profissionais/editar/' . $p[$chave], ['nome' => 'Nome Alterado Indevido']);
            $this->assertResponseCode(404);
        }
        foreach (['fornecedorB', 'a1'] as $chave) {
            $this->enviar('/profissionais/fornecedor-editar/' . $p[$chave], ['nome' => 'Nome Alterado Indevido']);
            $this->assertResponseCode(404);
        }
        self::assertFalse($this->getTableLocator()->get('Profissionais')->exists(['nome' => 'Nome Alterado Indevido']));
    }

    public function testExclusaoDiretaNaoPermiteOutraClinicaOuTipo(): void
    {
        $p = $this->cenario();
        $this->entrar();
        $this->ajax();
        foreach (['a2', 'b1', 'fornecedor'] as $chave) {
            $this->ajax();
            $this->enviar('/profissionais/delete/' . $p[$chave]);
            $this->assertResponseCode(404);
        }
        foreach (['fornecedorB', 'a1'] as $chave) {
            $this->ajax();
            $this->enviar('/profissionais/fornecedor-delete/' . $p[$chave]);
            $this->assertResponseCode(404);
        }
        foreach ($p as $id) self::assertTrue($this->getTableLocator()->get('Profissionais')->exists(['id' => $id]));
    }

    public function testCadastroProfissionalEFornecedorIgnoraTitularidadeETipoEnviados(): void
    {
        $this->entrar();
        $table = $this->getTableLocator()->get('Profissionais');
        foreach ([1 => 'novo', 2 => 'fornecedor-novo'] as $tipo => $action) {
            $doc = '0000087600' . $tipo;
            $dados = $this->dados($doc) + ['estabelecimento_id' => self::B1, 'tipo' => 3 - $tipo];
            $this->enviar('/profissionais/' . $action, $dados);
            $this->assertResponseCode(302);
            self::assertTrue($table->exists(['documento' => $doc, 'estabelecimento_id' => self::A1, 'tipo' => $tipo]));
            self::assertFalse($table->exists(['documento' => $doc, 'estabelecimento_id' => self::B1]));
        }
    }

    public function testEdicaoPropriaNaoTransfereCadastroNemAlteraTipo(): void
    {
        $p = $this->cenario();
        $this->entrar();
        $table = $this->getTableLocator()->get('Profissionais');
        foreach (['a1' => 'editar', 'fornecedor' => 'fornecedor-editar'] as $chave => $action) {
            $tipo = $chave === 'a1' ? 1 : 2;
            $this->enviar('/profissionais/' . $action . '/' . $p[$chave], [
                'nome' => 'Cadastro Atualizado HTTP', 'estabelecimento_id' => self::B1,
                'tipo' => 3 - $tipo, 'ativar' => '0',
            ]);
            $this->assertResponseCode(302);
            $registro = $table->get($p[$chave]);
            self::assertSame(self::A1, (int)$registro->estabelecimento_id);
            self::assertSame($tipo, (int)$registro->tipo);
            self::assertSame('Cadastro Atualizado HTTP', $registro->nome);
            self::assertFalse((bool)$registro->ativar);
        }
    }

    public function testAssociacoesExternasSaoRejeitadasEInternasPermitidas(): void
    {
        $db = $this->banco();
        $this->entrar();
        $table = $this->getTableLocator()->get('Profissionais');
        $ids = [];
        foreach ([self::A1, self::A2, self::B1] as $e) {
            $ids[$e]['servicos'] = (int)$db->execute("INSERT INTO servicos (estabelecimento_id, nome, duracao, ativar) VALUES (:e, 'Servico Ficticio HTTP', 30, true) RETURNING id", ['e' => $e])->fetch('num')[0];
            $ids[$e]['convenios'] = (int)$db->execute("INSERT INTO convenios (estabelecimento_id, nome, ativar) VALUES (:e, 'Convenio Ficticio HTTP', true) RETURNING id", ['e' => $e])->fetch('num')[0];
        }
        $doc = '00000876009';
        foreach ([self::A2, self::B1] as $e) {
            foreach (['servicos', 'convenios'] as $campo) {
                $this->enviar('/profissionais/novo', $this->dados($doc) + [$campo => ['_ids' => [$ids[$e][$campo]]]]);
                $this->assertResponseCode(400);
                self::assertFalse($table->exists(['documento' => $doc]));
            }
        }
        $this->enviar('/profissionais/novo', $this->dados($doc) + [
            'servicos' => ['_ids' => [$ids[self::A1]['servicos']]],
            'convenios' => ['_ids' => [$ids[self::A1]['convenios']]],
        ]);
        $this->assertResponseCode(302);
        $p = $table->find()->where(['documento' => $doc, 'estabelecimento_id' => self::A1])->contain(['Servicos', 'Convenios'])->firstOrFail();
        self::assertSame([$ids[self::A1]['servicos']], array_map('intval', array_column($p->servicos, 'id')));
        self::assertSame([$ids[self::A1]['convenios']], array_map('intval', array_column($p->convenios, 'id')));
        foreach (['servicos', 'convenios'] as $campo) {
            $this->enviar('/profissionais/editar/' . $p->id, [$campo => ['_ids' => [$ids[self::B1][$campo]]]]);
            $this->assertResponseCode(400);
        }
        $p = $table->get($p->id, contain: ['Servicos', 'Convenios']);
        self::assertSame([$ids[self::A1]['servicos']], array_map('intval', array_column($p->servicos, 'id')));
        self::assertSame([$ids[self::A1]['convenios']], array_map('intval', array_column($p->convenios, 'id')));
    }

    public function testPeriodoDeOutroProfissionalNaoPodeSerAlterado(): void
    {
        $p = $this->cenario();
        $db = $this->banco();
        $id = $db->execute("INSERT INTO periodos (estabelecimento_id, profissional_id, data_hora_inicio, data_hora_fim, dia_semana, cadeia_id, status) VALUES (:e, :p, '2099-01-01 08:00:00', '2099-01-01 12:00:00', 2, 1, true) RETURNING id", ['e' => self::A2, 'p' => $p['a2']])->fetch('num')[0];
        $this->entrar();
        $this->enviar('/profissionais/editar/' . $p['a1'], [
            'habilitar_programacao' => '1', 'periodos' => [['id' => $id, 'estabelecimento_id' => self::A1]],
        ]);
        $this->assertResponseCode(400);
        $registro = $this->getTableLocator()->get('Periodos')->get($id);
        self::assertSame(self::A2, (int)$registro->estabelecimento_id);
        self::assertSame($p['a2'], (int)$registro->profissional_id);
    }

    public function testExclusaoHttpSemVinculoEComVinculo(): void
    {
        $p = $this->cenario();
        $db = $this->banco();
        $db->execute("INSERT INTO financas (estabelecimento_id, profissional_id, tipo, descricao, data_vencimento, valor) VALUES (:e, :p, 2, 'HOMHTTP ficticio', '2099-01-01', 1)", ['e' => self::A1, 'p' => $p['fornecedor']]);
        $this->entrar();
        $this->ajax();
        $this->enviar('/profissionais/delete/' . $p['a1']);
        $this->assertResponseCode(200);
        self::assertTrue($this->json()['success']);
        // Uma violacao FK aborta a transacao PostgreSQL de fixtures. O savepoint
        // e apenas do teste, para poder verificar os registros depois do erro.
        $db->execute('SAVEPOINT hom002_http_fk');
        try {
            $this->ajax();
            $this->enviar('/profissionais/fornecedor-delete/' . $p['fornecedor']);
            $this->assertResponseCode(409);
            $json = $this->json();
            self::assertFalse($json['success']);
            self::assertStringContainsString('possui vínculos', $json['message']);
            self::assertStringNotContainsString('SQLSTATE', $json['message']);
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom002_http_fk');
            $db->execute('RELEASE SAVEPOINT hom002_http_fk');
        }
        $table = $this->getTableLocator()->get('Profissionais');
        self::assertFalse($table->exists(['id' => $p['a1']]));
        self::assertTrue($table->exists(['id' => $p['fornecedor']]));
        self::assertTrue($this->getTableLocator()->get('Financas')->exists(['profissional_id' => $p['fornecedor']]));
    }

    public function testFiltrosInvalidosNaoGeramErroInterno(): void
    {
        $this->entrar();
        foreach (['search?q%5B%5D=x', 'search?tipo=99', 'search?ativar=9', 'localizar?termo%5B%5D=x'] as $url) {
            $this->get('/profissionais/' . $url);
            $this->assertResponseCode(400);
        }
    }
}
