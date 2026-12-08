<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\Datasource\EntityInterface;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

/** Diagnostico inicial: apenas fixtures e registros ficticios, com guard HOM003. */
#[Group('hom004')]
#[Group('hom004-a')]
class ConveniosHttpHom004Test extends Hom003Base
{
    use IntegrationTestTrait;

    private ?string $hostAnterior = null;

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        try {
            parent::setUp();
        } catch (\Throwable $e) {
            $this->restaurarHost();
            throw $e;
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->restaurarHost();
        }
    }

    private function restaurarHost(): void
    {
        if ($this->hostAnterior === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $this->hostAnterior;
        }
    }

    private function autenticar(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid',
            'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function ajaxHtml(): void
    {
        $this->configRequest(['headers' => [
            'Accept' => 'text/html',
            'X-Requested-With' => 'XMLHttpRequest',
        ]]);
    }

    private function buscarIds(string $url): array
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->get($url);
        $this->assertResponseCode(200);
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json['data'] ?? null);
        $ids = [];
        foreach ($json['data'] as $row) {
            self::assertArrayHasKey('id', $row);
            self::assertSame(self::A, (int)$row['estabelecimento_id'], 'Busca retornou outro estabelecimento.');
            $ids[] = (int)$row['id'];
        }
        return $ids;
    }

    private function enviar(string $url, array $data): void
    {
        $this->enableCsrfToken();
        $this->post($url, $data);
    }

    private function dadosCadastro(array $extra = []): array
    {
        return array_replace([
            'nome' => $this->nome(),
            'ativar' => '1',
            'habilitar_programacao' => '0',
        ], $extra);
    }

    private function assertNaoCriado(string $nome): void
    {
        self::assertFalse($this->conv->exists(['nome' => $nome]), 'Cadastro invalido foi persistido.');
    }

    #[Group('perf001')]
    public function testPerf001IndexIndependeDaPaginacaoDoBackend(): void
    {
        $this->autenticar();
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->get('/convenios?page=999999');
        $this->assertResponseCode(200);
        $this->assertResponseContains('id="app"');
    }

    #[Group('perf001')]
    public function testPerf001IndexCarregaDependenciasUmaVez(): void
    {
        $this->autenticar();
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->get('/convenios');
        $this->assertResponseCode(200);
        $html = (string)$this->_response->getBody();
        self::assertSame(1, substr_count($html, 'https://unpkg.com/vue@3/dist/vue.global.prod.js'));
        self::assertSame(1, substr_count($html, 'https://cdn.jsdelivr.net/npm/@iconify/iconify@3/dist/iconify.min.js'));
    }

    #[Group('perf001')]
    public function testPerf001SearchPaginaNoBackendComEscopo(): void
    {
        $prefixo = $this->nome();
        $registros = [];
        foreach ([[self::A, ' A'], [self::A, ' B'], [self::B, ' C']] as [$est, $sufixo]) {
            $registros[] = $this->gravar($this->conv, [
                'estabelecimento_id' => $est,
                'nome' => $prefixo . $sufixo,
                'ativar' => true,
                'habilitar_programacao' => false,
            ]);
        }
        $this->autenticar();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        foreach ([1, 2] as $pagina) {
            $this->get('/convenios/search?limit=1&page=' . $pagina . '&q=' . rawurlencode($prefixo)
                . '&estabelecimento_id=' . self::B);
            $this->assertResponseCode(200);
            $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            self::assertCount(1, $json['data']);
            self::assertSame((int)$registros[$pagina - 1]->id, (int)$json['data'][0]['id']);
            self::assertSame(self::A, (int)$json['data'][0]['estabelecimento_id']);
            self::assertSame($pagina, $json['paginator']['page']);
            self::assertSame(1, $json['paginator']['limit']);
            self::assertSame(1, $json['paginator']['count']);
            self::assertSame(2, $json['paginator']['total']);
            self::assertSame(2, $json['paginator']['pageCount']);
        }
    }

    public function testSearch2SemTermoIsolaClinica(): void
    {
        $a = $this->convenio(self::A);
        $b = $this->convenio(self::B);
        $this->autenticar();
        // A busca tem limite 50. Nao pressupor que a fixture apareca na primeira pagina.
        $ids = $this->buscarIds('/convenios/search2');
        self::assertNotContains((int)$b->id, $ids);
        $ids = $this->buscarIds('/convenios/search2?q=' . rawurlencode($a->nome));
        self::assertContains((int)$a->id, $ids);
    }

    public function testSearch2TermoExclusivoDaOutraClinica(): void
    {
        $b = $this->convenio(self::B);
        $this->autenticar();
        self::assertSame([], $this->buscarIds('/convenios/search2?q=' . rawurlencode($b->nome)));
    }

    public function testSearchIgnoraEstabelecimentoForjado(): void
    {
        $a = $this->convenio(self::A);
        $b = $this->convenio(self::B);
        $this->autenticar();
        self::assertContains((int)$a->id, $this->buscarIds('/convenios/search?estabelecimento_id=' . self::B . '&q=' . rawurlencode($a->nome)));
        self::assertSame([], $this->buscarIds('/convenios/search?estabelecimento_id=' . self::B . '&q=' . rawurlencode($b->nome)));
    }

    public function testVisualizacaoPropriaAjax(): void
    {
        $a = $this->convenio();
        $this->autenticar();
        $this->ajaxHtml();
        $this->get('/convenios/visualizar/' . $a->id);
        $this->assertResponseCode(200);
        $this->assertResponseContains($a->nome);
    }

    public function testVisualizacaoCruzada(): void
    {
        $b = $this->convenio(self::B);
        $this->autenticar();
        $this->ajaxHtml();
        $this->get('/convenios/visualizar/' . $b->id);
        $this->assertResponseCode(404);
    }

    public function testEdicaoCruzadaGet(): void
    {
        $b = $this->convenio(self::B);
        $this->autenticar();
        $this->get('/convenios/editar/' . $b->id);
        $this->assertResponseCode(404);
    }

    public function testEdicaoCruzadaPost(): void
    {
        $b = $this->convenio(self::B);
        $this->autenticar();
        $this->enviar('/convenios/editar/' . $b->id, $this->dadosCadastro());
        self::assertSame($b->nome, $this->conv->get($b->id)->nome);
        $this->assertResponseCode(404);
    }

    public function testExclusaoCruzada(): void
    {
        $b = $this->convenio(self::B);
        $this->autenticar();
        $this->enviar('/convenios/delete/' . $b->id, []);
        self::assertTrue($this->conv->exists(['id' => $b->id]), 'Convenio de outra clinica foi excluido.');
        $this->assertResponseCode(404);
    }

    public function testCadastroUsaEstabelecimentoDaSessao(): void
    {
        $data = $this->dadosCadastro(['estabelecimento_id' => self::B]);
        $this->autenticar();
        $this->enviar('/convenios/novo', $data);
        $this->assertResponseCode(302);
        $novo = $this->conv->find()->where(['nome' => $data['nome']])->firstOrFail();
        self::assertSame(self::A, (int)$novo->estabelecimento_id);
    }

    public function testEdicaoNaoTransfereConvenio(): void
    {
        $a = $this->convenio();
        $this->autenticar();
        $this->enviar('/convenios/editar/' . $a->id, $this->dadosCadastro(['estabelecimento_id' => self::B]));
        self::assertSame(self::A, (int)$this->conv->get($a->id)->estabelecimento_id);
    }

    public function testOrmNaoTransfereConvenio(): void
    {
        $a = $this->convenio();
        $a->set('estabelecimento_id', self::B);
        $resultado = $this->conv->save($a, ['associated' => []]);
        self::assertSame(self::A, (int)$this->conv->get($a->id)->estabelecimento_id);
        self::assertFalse($resultado);
    }

    public function testCadastroComVinculosProprios(): void
    {
        $p = $this->profissional();
        $s = $this->servico();
        $data = $this->dadosCadastro(['profissionais' => ['_ids' => [(string)$p->id]], 'servicos' => ['_ids' => [(string)$s->id]]]);
        $this->autenticar();
        $this->enviar('/convenios/novo', $data);
        $this->assertResponseCode(302);
        $novo = $this->conv->find()->where(['nome' => $data['nome']])->contain(['Profissionais', 'Servicos'])->firstOrFail();
        self::assertSame([(int)$p->id], array_map(static fn ($e) => (int)$e->id, $novo->profissionais));
        self::assertSame([(int)$s->id], array_map(static fn ($e) => (int)$e->id, $novo->servicos));
    }

    public function testCadastroRejeitaProfissionalCruzado(): void
    {
        $p = $this->profissional(self::B);
        $data = $this->dadosCadastro(['profissionais' => ['_ids' => [(string)$p->id]]]);
        $this->autenticar();
        $this->enviar('/convenios/novo', $data);
        $this->assertNaoCriado($data['nome']);
    }

    public function testCadastroRejeitaServicoCruzado(): void
    {
        $s = $this->servico(self::B);
        $data = $this->dadosCadastro(['servicos' => ['_ids' => [(string)$s->id]]]);
        $this->autenticar();
        $this->enviar('/convenios/novo', $data);
        $this->assertNaoCriado($data['nome']);
    }

    /** Cria colisao real de IDs entre entidades distintas, sem depender das sequencias. */
    private function colisao(): array
    {
        for ($i = 0; $i < 30; $i++) {
            $p = $this->profissional(self::B);
            if ((int)$p->id > 2147483647 || $this->conv->exists(['id' => $p->id])) {
                continue;
            }
            // ID explicito apenas no teste. Guard e TransactionStrategy ja ativos.
            $this->conv->insertQuery()->insert(['id', 'estabelecimento_id', 'nome', 'ativar', 'habilitar_programacao'])
                ->values(['id' => $p->id, 'estabelecimento_id' => self::A, 'nome' => $this->nome(), 'ativar' => true, 'habilitar_programacao' => false])
                ->execute();
            $c = $this->conv->get($p->id);
            $periodo = $this->periodo(self::B, ['profissional_id' => $p->id]);
            self::assertSame((int)$c->id, (int)$p->id);
            return [$c, $periodo];
        }
        self::fail('Nao foi possivel preparar colisao de IDs com as fixtures locais.');
    }

    private function assertPeriodoPreservado(EntityInterface $periodo): void
    {
        $atual = $this->per->find()->where(['id' => $periodo->id])->first();
        self::assertNotNull($atual, 'Programacao de outra clinica foi apagada ao editar convenio.');
        self::assertEquals($periodo->get('profissional_id'), $atual->get('profissional_id'));
        self::assertSame(self::B, (int)$atual->get('estabelecimento_id'));
    }

    public function testEdicaoValidaPreservaPeriodoDeOutroProfissional(): void
    {
        [$c, $periodo] = $this->colisao();
        $this->autenticar();
        $data = $this->dadosCadastro();
        $this->enviar('/convenios/editar/' . $c->id, $data);
        $this->assertPeriodoPreservado($periodo);
        $this->assertResponseCode(302);
        self::assertSame($data['nome'], $this->conv->get($c->id)->nome);
    }

    public function testEdicaoInvalidaPreservaPeriodoDeOutroProfissional(): void
    {
        [$c, $periodo] = $this->colisao();
        $this->autenticar();
        $this->enviar('/convenios/editar/' . $c->id, $this->dadosCadastro(['nome' => '']));
        $this->assertPeriodoPreservado($periodo);
        self::assertSame($c->nome, $this->conv->get($c->id)->nome);
    }
}
