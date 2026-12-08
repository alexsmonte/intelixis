<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
class ServicosVinculosHom003Test extends Hom003Base
{
    public function testJunctionsCompartilhadas(): void
    {
        self::assertInstanceOf(\App\Model\Table\ProfissionaisServicosTable::class,$this->pj);
        self::assertInstanceOf(\App\Model\Table\ConveniosServicosTable::class,$this->cj);
        self::assertSame($this->pj,$this->prof->Servicos->junction());
        self::assertSame($this->cj,$this->conv->Servicos->junction());
    }

    public function testNormalizadorLegitimo(): void
    {
        $p = (int)$this->profissional()->id; $c = (int)$this->convenio()->id;
        self::assertSame([$p],$this->serv->normalizarVinculosFormulario(['profissionais'=>['_ids'=>[(string)$p,$p]]],self::A)['profissionais']['_ids']);
        self::assertSame([$c],$this->serv->normalizarVinculosFormulario(['convenios'=>['_ids'=>[$c]]],self::A)['convenios']['_ids']);
        self::assertSame(['profissionais'=>['_ids'=>[]],'convenios'=>['_ids'=>[]]],$this->serv->normalizarVinculosFormulario(['profissionais'=>['_ids'=>''],'convenios'=>['_ids'=>[]]],self::A));
    }

    public function testNormalizadorProfissionalCruzado(): void
    {
        $p=$this->profissional(self::B);
        $this->expectException(\InvalidArgumentException::class);
        $this->serv->normalizarVinculosFormulario(['profissionais'=>['_ids'=>[$p->id]]],self::A);
    }

    public function testNormalizadorFornecedor(): void
    {
        $p=$this->profissional(self::A,2);
        $this->expectException(\InvalidArgumentException::class);
        $this->serv->normalizarVinculosFormulario(['profissionais'=>['_ids'=>[$p->id]]],self::A);
    }

    public function testNormalizadorAninhado(): void
    {
        $p=$this->profissional();
        $this->expectException(\InvalidArgumentException::class);
        $this->serv->normalizarVinculosFormulario(['profissionais'=>[['id'=>$p->id,'nome'=>'invalido']]],self::A);
    }

    public function testNormalizadorIdInvalido(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->serv->normalizarVinculosFormulario(['convenios'=>['_ids'=>['abc']]],self::A);
    }

    public function testNormalizadorConvenioCruzado(): void
    {
        $c=$this->convenio(self::B);
        $this->expectException(\InvalidArgumentException::class);
        $this->serv->normalizarVinculosFormulario(['convenios'=>['_ids'=>[$c->id]]],self::A);
    }

    public function testNormalizadorConveniosMistos(): void
    {
        $c=$this->convenio(); $d=$this->convenio(self::B);
        $this->expectException(\InvalidArgumentException::class);
        $this->serv->normalizarVinculosFormulario(['convenios'=>['_ids'=>[$c->id,$d->id]]],self::A);
    }

    public function testServicoRejeitaProfissionalCruzado(): void
    {
        $linked = $this->profissional(self::B);
        $data = $this->dadosServico();
        $e = $this->serv->newEntity($data,['associated'=>[]]);
        $e->set('profissionais',[$linked]);
        $this->rejeitar($this->serv,$e,'profissionais',['Profissionais']);
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testServicoRejeitaFornecedor(): void
    {
        $linked = $this->profissional(self::A,2);
        $data = $this->dadosServico();
        $e = $this->serv->newEntity($data,['associated'=>[]]);
        $e->set('profissionais',[$linked]);
        $this->rejeitar($this->serv,$e,'profissionais',['Profissionais']);
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testServicoRejeitaConvenioCruzado(): void
    {
        $linked = $this->convenio(self::B);
        $data = $this->dadosServico();
        $e = $this->serv->newEntity($data,['associated'=>[]]);
        $e->set('convenios',[$linked]);
        $this->rejeitar($this->serv,$e,'convenios',['Convenios']);
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testServicoRejeitaConveniosMistos(): void
    {
        $linked = $this->convenio(self::B);
        $data = $this->dadosServico();
        $e = $this->serv->newEntity($data,['associated'=>[]]);
        $e->set('convenios',[$this->convenio(),$linked]);
        $this->rejeitar($this->serv,$e,'convenios',['Convenios']);
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testServicoGravaELeVinculosProprios(): void
    {
        $p=$this->profissional(); $c=$this->convenio();
        $e=$this->serv->newEntity($this->dadosServico()+['profissionais'=>['_ids'=>[$p->id]],'convenios'=>['_ids'=>[$c->id]]],['associated'=>['Profissionais','Convenios']]);
        self::assertNotFalse($this->serv->save($e,['associated'=>['Profissionais','Convenios']]),json_encode($e->getErrors()));
        self::assertTrue($this->pj->exists(['profissional_id'=>$p->id,'servico_id'=>$e->id]));
        self::assertTrue($this->cj->exists(['convenio_id'=>$c->id,'servico_id'=>$e->id]));
        $row=$this->serv->get($e->id, contain: ['Profissionais', 'Convenios']);
        self::assertCount(1,$row->profissionais); self::assertCount(1,$row->convenios);
        self::assertSame((int)$p->id,(int)$row->profissionais[0]->id);
        self::assertSame((int)$c->id,(int)$row->convenios[0]->id);
    }

    public function testDiretoProfissionalProprio(): void
    {
        $p=$this->profissional(); $s=$this->servico();
        $data=['profissional_id'=>$p->id,'servico_id'=>$s->id];
        $e=$this->pj->newEntity($data,['associated'=>[]]);
        self::assertNotFalse($this->pj->save($e,['associated'=>[]]));
        self::assertTrue($this->pj->exists($data));
    }

    public function testDiretoProfissionalCruzado(): void
    {
        $p=$this->profissional(self::B); $s=$this->servico();
        $data=['profissional_id'=>$p->id,'servico_id'=>$s->id];
        $e=$this->pj->newEntity($data,['associated'=>[]]);
        $this->rejeitar($this->pj,$e,'profissional_id');
        self::assertFalse($this->pj->exists($data));
    }

    public function testDiretoFornecedor(): void
    {
        $p=$this->profissional(self::A,2); $s=$this->servico();
        $data=['profissional_id'=>$p->id,'servico_id'=>$s->id];
        $e=$this->pj->newEntity($data,['associated'=>[]]);
        $this->rejeitar($this->pj,$e,'profissional_id');
        self::assertFalse($this->pj->exists($data));
    }

    public function testDiretoConvenioProprio(): void
    {
        $p=$this->convenio(); $s=$this->servico();
        $data=['convenio_id'=>$p->id,'servico_id'=>$s->id];
        $e=$this->cj->newEntity($data,['associated'=>[]]);
        self::assertNotFalse($this->cj->save($e,['associated'=>[]]));
        self::assertTrue($this->cj->exists($data));
    }

    public function testDiretoConvenioCruzado(): void
    {
        $p=$this->convenio(self::B); $s=$this->servico();
        $data=['convenio_id'=>$p->id,'servico_id'=>$s->id];
        $e=$this->cj->newEntity($data,['associated'=>[]]);
        $this->rejeitar($this->cj,$e,'convenio_id');
        self::assertFalse($this->cj->exists($data));
    }

    public function testDiretoServicoInexistente(): void
    {
        $p=$this->profissional();
        $this->servico();
        $missing=(int)$this->serv->find()->select(['id'])->orderByDesc('id')->firstOrFail()->id+1;
        $e=$this->pj->newEntity(['profissional_id'=>$p->id,'servico_id'=>$missing],['associated'=>[]]);
        $this->rejeitar($this->pj,$e,'servico_id');
    }

    public function testLinkProfissionalProprio(): void
    {
        $p=$this->profissional(); $s=$this->servico(self::A);
        $source=$this->prof->get($p->id); $target=$this->serv->get($s->id);
        $where=['profissional_id'=>$p->id,'servico_id'=>$s->id];
        self::assertFalse($this->pj->exists($where));
        $result=$this->prof->Servicos->link($source,[$target],['atomic'=>true]);
        self::assertSame(true,$result);
        self::assertSame(1,$this->pj->find()->where($where)->count());
    }

    public function testLinkProfissionalCruzado(): void
    {
        $p=$this->profissional(); $s=$this->servico(self::B);
        $source=$this->prof->get($p->id); $target=$this->serv->get($s->id);
        $where=['profissional_id'=>$p->id,'servico_id'=>$s->id];
        self::assertFalse($this->pj->exists($where));
        $result=$this->prof->Servicos->link($source,[$target],['atomic'=>true]);
        self::assertSame(false,$result);
        self::assertSame(0,$this->pj->find()->where($where)->count());
    }

    public function testLinkFornecedor(): void
    {
        $p=$this->profissional(self::A,2); $s=$this->servico(self::A);
        $source=$this->prof->get($p->id); $target=$this->serv->get($s->id);
        $where=['profissional_id'=>$p->id,'servico_id'=>$s->id];
        self::assertFalse($this->pj->exists($where));
        $result=$this->prof->Servicos->link($source,[$target],['atomic'=>true]);
        self::assertSame(false,$result);
        self::assertSame(0,$this->pj->find()->where($where)->count());
    }

    public function testLinkConvenioProprio(): void
    {
        $p=$this->convenio(); $s=$this->servico(self::A);
        $source=$this->conv->get($p->id); $target=$this->serv->get($s->id);
        $where=['convenio_id'=>$p->id,'servico_id'=>$s->id];
        self::assertFalse($this->cj->exists($where));
        $result=$this->conv->Servicos->link($source,[$target],['atomic'=>true]);
        self::assertSame(true,$result);
        self::assertSame(1,$this->cj->find()->where($where)->count());
    }

    public function testLinkConvenioCruzado(): void
    {
        $p=$this->convenio(); $s=$this->servico(self::B);
        $source=$this->conv->get($p->id); $target=$this->serv->get($s->id);
        $where=['convenio_id'=>$p->id,'servico_id'=>$s->id];
        self::assertFalse($this->cj->exists($where));
        $result=$this->conv->Servicos->link($source,[$target],['atomic'=>true]);
        self::assertSame(false,$result);
        self::assertSame(0,$this->cj->find()->where($where)->count());
    }

    public function testLinkPadraoProfissionalCruzado(): void
    {
        $p=$this->profissional(); $s=$this->servico(self::B);
        $source=$this->prof->get($p->id); $target=$this->serv->get($s->id);
        $where=['profissional_id'=>$p->id,'servico_id'=>$s->id];
        self::assertFalse($this->pj->exists($where));
        $result=$this->prof->Servicos->link($source,[$target],[]);
        // O retorno padrao nao garante persistencia no CakePHP 5.2.9.
        self::assertSame(0,$this->pj->find()->where($where)->count());
    }

    public function testLinkPadraoFornecedor(): void
    {
        $p=$this->profissional(self::A,2); $s=$this->servico(self::A);
        $source=$this->prof->get($p->id); $target=$this->serv->get($s->id);
        $where=['profissional_id'=>$p->id,'servico_id'=>$s->id];
        self::assertFalse($this->pj->exists($where));
        $result=$this->prof->Servicos->link($source,[$target],[]);
        // O retorno padrao nao garante persistencia no CakePHP 5.2.9.
        self::assertSame(0,$this->pj->find()->where($where)->count());
    }

    public function testLinkPadraoConvenioCruzado(): void
    {
        $p=$this->convenio(); $s=$this->servico(self::B);
        $source=$this->conv->get($p->id); $target=$this->serv->get($s->id);
        $where=['convenio_id'=>$p->id,'servico_id'=>$s->id];
        self::assertFalse($this->cj->exists($where));
        $result=$this->conv->Servicos->link($source,[$target],[]);
        // O retorno padrao nao garante persistencia no CakePHP 5.2.9.
        self::assertSame(0,$this->cj->find()->where($where)->count());
    }

    public function testListaMistaInversaPreservaProfissional(): void
    {
        $p=$this->profissional(); $s=$this->servico(); $valid=$this->servico(); $foreign=$this->servico(self::B);
        $this->gravar($this->pj,['profissional_id'=>$p->id,'servico_id'=>$s->id]);
        $source=$this->prof->get($p->id, contain: ['Servicos']);
        $source->set('servicos',[$this->serv->get($valid->id),$this->serv->get($foreign->id)]);
        $source->setDirty('servicos',true);
        self::assertFalse($this->prof->save($source,['associated'=>['Servicos'],'atomic'=>true]));
        $ids=$this->pj->find()->select(['servico_id'])->where(['profissional_id'=>$p->id])->all()->extract('servico_id')->toList();
        self::assertSame([(int)$s->id],array_map('intval',$ids));
    }

    public function testListaMistaInversaPreservaConvenio(): void
    {
        $p=$this->convenio(); $s=$this->servico(); $valid=$this->servico(); $foreign=$this->servico(self::B);
        $this->gravar($this->cj,['convenio_id'=>$p->id,'servico_id'=>$s->id]);
        $source=$this->conv->get($p->id, contain: ['Servicos']);
        $source->set('servicos',[$this->serv->get($valid->id),$this->serv->get($foreign->id)]);
        $source->setDirty('servicos',true);
        self::assertFalse($this->conv->save($source,['associated'=>['Servicos'],'atomic'=>true]));
        $ids=$this->cj->find()->select(['servico_id'])->where(['convenio_id'=>$p->id])->all()->extract('servico_id')->toList();
        self::assertSame([(int)$s->id],array_map('intval',$ids));
    }

}
