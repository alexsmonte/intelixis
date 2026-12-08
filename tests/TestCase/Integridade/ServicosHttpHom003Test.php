<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
class ServicosHttpHom003Test extends Hom003Base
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

    private function ajax(string $accept = 'application/json'): void
    {
        $this->configRequest(['headers'=>['Accept'=>$accept,'X-Requested-With'=>'XMLHttpRequest']]);
    }

    private function json(): array
    {
        $data = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }

    public function testAcessoSemLogin(): void
    {
        $this->get('/servicos/index');
        $this->assertResponseCode(302);
    }

    public function testVisualizacaoPropriaAjax(): void
    {
        $s=$this->servico();
        $this->entrar();
        $this->ajax('text/html');
        $this->get('/servicos/visualizar/'.$s->id);
        $this->assertResponseOk();
        $this->assertResponseContains($s->nome);
    }

    public function testVisualizacaoCruzada(): void
    {
        $s=$this->servico(self::B);
        $this->entrar();
        $this->ajax('text/html');
        $this->get('/servicos/visualizar/'.$s->id);
        $this->assertResponseCode(404);
    }

    public function testEdicaoCruzada(): void
    {
        $s=$this->servico(self::B);
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/editar/'.$s->id,['nome'=>'Alteracao proibida','duracao'=>'30']);
        $this->assertResponseCode(404);
        self::assertSame($s->nome,$this->serv->get($s->id)->nome);
    }

    public function testExclusaoCruzada(): void
    {
        $s=$this->servico(self::B);
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/delete/'.$s->id);
        $this->assertResponseCode(404);
        self::assertTrue($this->serv->exists(['id'=>$s->id]));
    }

    public function testBuscaNaoAceitaEstabelecimentoDoCliente(): void
    {
        $name=$this->nome();
        $a=$this->servico(self::A,['nome'=>$name]);
        $b=$this->servico(self::B,['nome'=>$name]);
        $this->entrar();
        $this->ajax();
        $this->get('/servicos/search?'.http_build_query(['q'=>$name,'estabelecimento_id'=>self::B]));
        $this->assertResponseOk();
        $data=$this->json();
        self::assertArrayHasKey('data',$data);
        $ids=array_map('intval',array_column($data['data'],'id'));
        self::assertContains((int)$a->id,$ids);
        self::assertNotContains((int)$b->id,$ids);
        foreach ($data['data'] as $row) { self::assertSame(self::A,(int)$row['estabelecimento_id']); }
    }

    public function testCadastroUsaEstabelecimentoDaSessao(): void
    {
        $data=$this->dadosServico(self::B);
        $data['habilitar_programacao']='1';
        $data['periodos']=[$this->dadosPeriodo(self::B)];
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/novo',$data);
        $this->assertResponseCode(302);
        $s=$this->serv->find()->where(['nome'=>$data['nome']])->firstOrFail();
        self::assertSame(self::A,(int)$s->estabelecimento_id);
        $periodos=$this->per->find()->where(['servico_id'=>$s->id])->all()->toArray();
        self::assertCount(1,$periodos);
        self::assertSame(self::A,(int)$periodos[0]->estabelecimento_id);
    }

    public function testEdicaoNaoTransfereServico(): void
    {
        $s=$this->servico();
        $data=$this->dadosServico(self::B);
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/editar/'.$s->id,$data);
        $this->assertResponseCode(302);
        $row=$this->serv->get($s->id);
        self::assertSame(self::A,(int)$row->estabelecimento_id);
        self::assertSame($data['nome'],$row->nome);
    }

    public function testCadastroRejeitaFornecedor(): void
    {
        $p=$this->profissional(self::A,2);
        $data=$this->dadosServico()+['profissionais'=>['_ids'=>[$p->id]]];
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/novo',$data);
        $this->assertResponseCode(400);
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testCadastroRejeitaConvenioCruzado(): void
    {
        $c=$this->convenio(self::B);
        $data=$this->dadosServico()+['convenios'=>['_ids'=>[$c->id]]];
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/servicos/novo',$data);
        $this->assertResponseCode(400);
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testDesabilitarProgramacaoPropria(): void
    {
        $s=$this->servico(self::A,['habilitar_programacao'=>'1']);
        $weekly=$this->periodo(self::A,['servico_id'=>$s->id]);
        $personal=$this->periodo(self::A,['servico_id'=>$s->id,'cadeia_id'=>2]);
        $this->entrar();
        $this->ajax();
        $this->enableCsrfToken();
        $this->post('/servicos/desabilitar-programacao/'.$s->id,[]);
        $this->assertResponseOk();
        self::assertTrue($this->json()['success']);
        self::assertFalse((bool)$this->serv->get($s->id)->habilitar_programacao);
        self::assertFalse($this->per->exists(['id'=>$weekly->id]));
        self::assertTrue($this->per->exists(['id'=>$personal->id]));
    }

    public function testDesabilitarProgramacaoCruzada(): void
    {
        $s=$this->servico(self::B,['habilitar_programacao'=>'1']);
        $weekly=$this->periodo(self::B,['servico_id'=>$s->id]);
        $this->entrar();
        $this->ajax();
        $this->enableCsrfToken();
        $this->post('/servicos/desabilitar-programacao/'.$s->id,[]);
        $this->assertResponseCode(404);
        self::assertFalse($this->json()['success']);
        self::assertTrue((bool)$this->serv->get($s->id)->habilitar_programacao);
        self::assertTrue($this->per->exists(['id'=>$weekly->id]));
    }

    public function testExcluirPeriodoProprioAjax(): void
    {
        $p=$this->periodo();
        $this->entrar();
        $this->ajax();
        $this->enableCsrfToken();
        $this->post('/periodos/delete/'.$p->id,[]);
        $this->assertResponseOk();
        self::assertTrue($this->json()['success']);
        self::assertFalse($this->per->exists(['id'=>$p->id]));
    }

    public function testExcluirPeriodoCruzadoAjax(): void
    {
        $p=$this->periodo(self::B);
        $this->entrar();
        $this->ajax();
        $this->enableCsrfToken();
        $this->post('/periodos/delete/'.$p->id,[]);
        $this->assertResponseCode(404);
        self::assertFalse($this->json()['success']);
        self::assertTrue($this->per->exists(['id'=>$p->id]));
    }

    public function testEditarPeriodoCruzado(): void
    {
        $p=$this->periodo(self::B);
        $this->entrar();
        $this->enableCsrfToken();
        $this->post('/periodos/edit/'.$p->id,['dia_semana'=>3]);
        $this->assertResponseCode(404);
        self::assertSame(2,(int)$this->per->get($p->id)->dia_semana);
    }

    public function testExclusaoSemVinculosAjax(): void
    {
        $s = $this->servico();
        $this->entrar();
        $this->ajax();
        $this->enableCsrfToken();
        $this->post('/servicos/delete/'.$s->id, ['_method'=>'DELETE']);
        self::assertFalse($this->serv->exists(['id'=>$s->id]));
        $this->assertResponseCode(200);
        self::assertTrue($this->json()['success']);
    }

    private function excluirVinculadoAjax(string $tipo): void
    {
        $s = $this->servico();
        $id = (int)$s->id;
        $tabelas = [];
        if (in_array($tipo, ['profissional', 'todos'], true)) {
            $this->gravar($this->pj, ['profissional_id'=>$this->profissional()->id, 'servico_id'=>$id]);
            $tabelas[] = $this->pj;
        }
        if (in_array($tipo, ['convenio', 'todos'], true)) {
            $this->gravar($this->cj, ['convenio_id'=>$this->convenio()->id, 'servico_id'=>$id]);
            $tabelas[] = $this->cj;
        }
        if (in_array($tipo, ['periodo', 'todos'], true)) {
            $this->periodo(self::A, ['servico_id'=>$id]);
            $tabelas[] = $this->per;
        }
        $antes = [];
        foreach ($tabelas as $tabela) {
            $rows = $tabela->find()->where(['servico_id'=>$id])->orderBy(['id'=>'ASC'])->enableHydration(false)->toArray();
            $rows = json_decode(json_encode($rows, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            self::assertCount(1, $rows);
            $antes[$tabela->getTable()] = $rows;
        }
        $this->entrar();
        $this->ajax();
        $this->enableCsrfToken();
        $this->post('/servicos/delete/'.$id, ['_method'=>'DELETE']);
        self::assertTrue($this->serv->exists(['id'=>$id, 'estabelecimento_id'=>self::A]),
            'O cadastro vinculado não pode ser excluído.');
        foreach ($tabelas as $tabela) {
            $rows = $tabela->find()->where(['servico_id'=>$id])->orderBy(['id'=>'ASC'])->enableHydration(false)->toArray();
            $rows = json_decode(json_encode($rows, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame($antes[$tabela->getTable()], $rows, 'Vínculos devem permanecer intactos.');
        }
        $this->assertResponseCode(409);
        $data = $this->json();
        self::assertFalse($data['success']);
        self::assertSame('Este serviço possui vínculos e não pode ser excluído. Você pode desativá-lo.', $data['message']);
    }

    public function testExclusaoComProfissionalAjax(): void
    {
        $this->excluirVinculadoAjax('profissional');
    }

    public function testExclusaoComConvenioAjax(): void
    {
        $this->excluirVinculadoAjax('convenio');
    }

    public function testExclusaoComPeriodoAjax(): void
    {
        $this->excluirVinculadoAjax('periodo');
    }

    public function testExclusaoPreservaTodosOsVinculosAjax(): void
    {
        $this->excluirVinculadoAjax('todos');
    }
}
