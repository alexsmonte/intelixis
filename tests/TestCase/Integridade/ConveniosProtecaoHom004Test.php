<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom004')]
#[Group('hom004-protecao')]
class ConveniosProtecaoHom004Test extends Hom003Base
{
    use IntegrationTestTrait;

    private ?string $hostAnterior = null;

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        try { parent::setUp(); } catch (\Throwable $e) { $this->restaurarHost(); throw $e; }
    }

    protected function tearDown(): void
    {
        try { parent::tearDown(); } finally { $this->restaurarHost(); }
    }

    private function restaurarHost(): void
    {
        if ($this->hostAnterior === null) { unset($_SERVER['HTTP_HOST']); }
        else { $_SERVER['HTTP_HOST'] = $this->hostAnterior; }
    }

    private function login(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', ['email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA]);
        $this->assertResponseCode(302);
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function ajaxPost(string $url): array
    {
        $this->enableCsrfToken();
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->post($url, []);
        return json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testCincoFksRestritivas(): void
    {
        $rows = $this->conv->getConnection()->execute("SELECT conname, confdeltype, convalidated::int AS validada FROM pg_constraint WHERE contype='f' AND confrelid='public.convenios'::regclass ORDER BY conname")->fetchAll('assoc');
        self::assertCount(5, $rows);
        $esperadas = ['fk_agendamentos_convenio', 'fk_cc_convenio', 'fk_conv_prof_convenio', 'fk_conv_serv_convenio', 'fk_periodos_convenio'];
        self::assertSame($esperadas, array_column($rows, 'conname'));
        foreach ($rows as $row) {
            self::assertSame('r', $row['confdeltype'], $row['conname']);
            self::assertSame(1, (int)$row['validada']);
        }
    }

    public function testExclusaoLivreAjax(): void
    {
        $c = $this->convenio();
        $this->login();
        $json = $this->ajaxPost('/convenios/delete/' . $c->id);
        self::assertFalse($this->conv->exists(['id' => $c->id]));
        $this->assertResponseCode(200);
        self::assertTrue($json['success']);
    }

    public function testExclusaoComVinculosPreservaTudo(): void
    {
        $c = $this->convenio(); $p = $this->profissional(); $s = $this->servico();
        $jp = $this->conv->Profissionais->junction();
        $this->gravar($jp, ['convenio_id' => $c->id, 'profissional_id' => $p->id]);
        $this->gravar($this->cj, ['convenio_id' => $c->id, 'servico_id' => $s->id]);
        $per = $this->periodo(self::A, ['convenio_id' => $c->id]);
        $this->login();
        $json = $this->ajaxPost('/convenios/delete/' . $c->id);
        $this->assertResponseCode(409);
        self::assertFalse($json['success']);
        self::assertTrue($this->conv->exists(['id' => $c->id]));
        self::assertTrue($jp->exists(['convenio_id' => $c->id, 'profissional_id' => $p->id]));
        self::assertTrue($this->cj->exists(['convenio_id' => $c->id, 'servico_id' => $s->id]));
        self::assertTrue($this->per->exists(['id' => $per->id, 'convenio_id' => $c->id]));
    }

    public function testDesabilitacaoImediataIsolada(): void
    {
        $c = $this->convenio(); $b = $this->convenio(self::B); $p = $this->profissional();
        $c->set('habilitar_programacao', true);
        self::assertNotFalse($this->conv->save($c, ['associated' => []]));
        $semanal = $this->periodo(self::A, ['convenio_id' => $c->id]);
        $personal = $this->periodo(self::A, ['convenio_id' => $c->id, 'cadeia_id' => 2, 'data_personalizada' => '07/12/2026 00:00:00']);
        $bloqueio = $this->periodo(self::A, ['convenio_id' => $c->id, 'cadeia_id' => 3, 'data_personalizada' => '07/12/2026 00:00:00']);
        $combinado = $this->periodo(self::A, ['convenio_id' => $c->id, 'profissional_id' => $p->id, 'cadeia_id' => 3]);
        // Simular dado anterior a DEC-006-81, somente na transacao do teste.
        $legado = $this->periodo(self::A, ['convenio_id' => $c->id]);
        self::assertSame(1, $this->per->updateAll(['profissional_id' => $p->id], ['id' => $legado->id, 'estabelecimento_id' => self::A]));
        $externo = $this->periodo(self::B, ['convenio_id' => $b->id]);
        $this->login();
        $json = $this->ajaxPost('/convenios/desabilitar-programacao/' . $c->id);
        $this->assertResponseCode(200);
        self::assertTrue($json['success']);
        self::assertFalse((bool)$this->conv->get($c->id)->habilitar_programacao);
        self::assertFalse($this->per->exists(['id' => $semanal->id]));
        foreach ([$personal, $bloqueio, $combinado, $externo, $legado] as $per) {
            self::assertTrue($this->per->exists(['id' => $per->id, 'convenio_id' => $per->convenio_id]));
        }
        self::assertTrue($this->per->exists(['id' => $legado->id, 'estabelecimento_id' => self::A, 'convenio_id' => $c->id, 'profissional_id' => $p->id, 'cadeia_id' => 1]));
    }

    public function testEdicaoConfiguraEndpointSemanal(): void
    {
        $c = $this->convenio();
        $this->login();
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->get('/convenios/editar/' . $c->id);
        $this->assertResponseCode(200);
        $this->assertResponseContains('data-vue="programacao-semanal"');
        $this->assertResponseContains('data-desabilitar-url="');
        $this->assertResponseContains('/convenios/desabilitar-programacao/' . $c->id . '"');
    }

    public function testDesabilitacaoCruzadaNaoAlteraProgramacao(): void
    {
        $c = $this->convenio(self::B);
        $c->set('habilitar_programacao', true);
        self::assertNotFalse($this->conv->save($c, ['associated' => []]));
        $p = $this->periodo(self::B, ['convenio_id' => $c->id]);
        $this->login();
        $this->enableCsrfToken();
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->post('/convenios/desabilitar-programacao/' . $c->id, []);
        $this->assertResponseCode(404);
        self::assertTrue((bool)$this->conv->get($c->id)->habilitar_programacao);
        self::assertTrue($this->per->exists(['id' => $p->id, 'convenio_id' => $c->id]));
    }

    public function testVisualizacaoSomenteLeitura(): void
    {
        $c = $this->convenio(); $p = $this->profissional(); $s = $this->servico();
        $this->gravar($this->conv->Profissionais->junction(), ['convenio_id' => $c->id, 'profissional_id' => $p->id]);
        $this->gravar($this->cj, ['convenio_id' => $c->id, 'servico_id' => $s->id]);
        $this->periodo(self::A, ['convenio_id' => $c->id]);
        $this->login();
        $this->configRequest(['headers' => ['Accept' => 'text/html', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->get('/convenios/visualizar/' . $c->id);
        $this->assertResponseCode(200);
        $this->assertResponseContains($c->nome);
        $this->assertResponseContains($p->nome);
        $this->assertResponseContains($s->nome);
        $this->assertResponseContains('Programação semanal');
        $this->assertResponseContains('Segunda-feira');
        $this->assertResponseNotContains('<form');
        $this->assertResponseNotContains('Excluir');
        $this->assertResponseNotContains('Editar');
    }

    public function testJunctionProfissionalRejeitaCruzadoEFornecedor(): void
    {
        $c = $this->convenio();
        $j = $this->conv->Profissionais->junction();
        foreach ([$this->profissional(self::B), $this->profissional(self::A, 2)] as $p) {
            $e = $j->newEntity(['convenio_id' => $c->id, 'profissional_id' => $p->id]);
            self::assertFalse($j->save($e, ['associated' => []]));
            self::assertFalse($j->exists(['convenio_id' => $c->id, 'profissional_id' => $p->id]));
        }
    }
}
