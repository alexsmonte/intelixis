<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
class PeriodosSegurancaHom003Test extends Hom003Base
{
    public function testConsultasEdicaoEExclusaoIsoladas(): void
    {
        $s = $this->servico(); $p = $this->profissional(); $c = $this->convenio();
        $semanal = $this->periodo(self::A,['servico_id'=>$s->id]);
        $bloqueio = $this->periodo(self::A,['cadeia_id'=>3,'servico_id'=>$s->id,'profissional_id'=>$p->id,'convenio_id'=>$c->id]);
        $foreign = $this->periodo(self::B,['servico_id'=>$this->servico(self::B)->id]);
        self::assertTrue($this->per->exists(['id'=>$semanal->id,'servico_id'=>$s->id,'cadeia_id'=>1]));
        self::assertTrue($this->per->exists(['id'=>$bloqueio->id,'servico_id'=>$s->id,'profissional_id'=>$p->id,'convenio_id'=>$c->id,'cadeia_id'=>3]));
        foreach ([$semanal, $bloqueio] as $own) {
            self::assertNotNull($this->per->consultaDoEstabelecimento(self::A)->where(['Periodos.id'=>$own->id])->first());
            self::assertNull($this->per->consultaDoEstabelecimento(self::A)->where(['Periodos.id'=>$foreign->id])->first());
            self::assertNull($this->per->consultaDoEstabelecimento(self::B)->where(['Periodos.id'=>$own->id])->first());
            $edit = $this->per->get($own->id); $edit->set('dia_semana',3);
            self::assertNotFalse($this->per->save($edit,['associated'=>[]]));
            self::assertSame(3,(int)$this->per->get($own->id)->dia_semana);
            self::assertTrue($this->per->delete($edit));
            self::assertFalse($this->per->exists(['id'=>$own->id]));
            self::assertTrue($this->per->exists(['id'=>$foreign->id]));
        }
    }

    public function testServicoCruzado(): void
    {
        $linked = $this->servico(self::B);
        $e = $this->per->newEntity($this->dadosPeriodo(self::A,['servico_id'=>$linked->id]), ['associated'=>[]]);
        self::assertFalse($e->hasErrors());
        $this->rejeitar($this->per,$e,'estabelecimento_id');
    }

    public function testProfissionalCruzado(): void
    {
        $linked = $this->profissional(self::B);
        $e = $this->per->newEntity($this->dadosPeriodo(self::A,['profissional_id'=>$linked->id]), ['associated'=>[]]);
        self::assertFalse($e->hasErrors());
        $this->rejeitar($this->per,$e,'profissional_id');
    }

    public function testConvenioCruzado(): void
    {
        $linked = $this->convenio(self::B);
        $e = $this->per->newEntity($this->dadosPeriodo(self::A,['convenio_id'=>$linked->id]), ['associated'=>[]]);
        self::assertFalse($e->hasErrors());
        $this->rejeitar($this->per,$e,'convenio_id');
    }

    public function testFornecedor(): void
    {
        $linked = $this->profissional(self::A,2);
        $e = $this->per->newEntity($this->dadosPeriodo(self::A,['profissional_id'=>$linked->id]), ['associated'=>[]]);
        self::assertFalse($e->hasErrors());
        $this->rejeitar($this->per,$e,'profissional_id');
    }

    public function testTransferencia(): void
    {
        $p = $this->periodo();
        $p->set('estabelecimento_id',self::B);
        $this->rejeitar($this->per,$p,'estabelecimento_id');
        self::assertSame(self::A,(int)$this->per->get($p->id)->estabelecimento_id);
    }

    public function testLocais(): void
    {
        $local = $this->gravar($this->getTableLocator()->get('Locais'), ['estabelecimento_id'=>self::A,'nome'=>$this->nome(),'endereco'=>'Endereco ficticio HOM-003, 100','ativar'=>true,'habilitar_programacao'=>false]);
        $ok = $this->periodo(self::A,['local_id'=>$local->id]);
        self::assertTrue($this->per->exists(['id'=>$ok->id,'local_id'=>$local->id]));
        $bad = $this->per->newEntity($this->dadosPeriodo(self::B,['local_id'=>$local->id]), ['associated'=>[]]);
        $this->rejeitar($this->per,$bad,'local_id');
    }

}
