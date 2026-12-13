<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
class ServicosProgramacaoHom003Test extends Hom003Base
{
    public function testDesabilitacaoIsoladaEReabilitacao(): void
    {
        $s = $this->servico(self::A, ['habilitar_programacao'=>'1']);
        $other = $this->servico();
        $foreign = $this->servico(self::B);
        $p = $this->profissional();
        $weekly = $this->periodo(self::A, ['servico_id'=>$s->id]);
        // Simular dado anterior a DEC-006-81, somente na transacao do teste.
        $legado = $this->periodo(self::A, ['servico_id'=>$s->id]);
        self::assertSame(1, $this->per->updateAll(['profissional_id'=>$p->id], ['id'=>$legado->id,'estabelecimento_id'=>self::A]));
        $preserved = [
            $this->periodo(self::A, ['servico_id'=>$s->id,'cadeia_id'=>2]),
            $this->periodo(self::A, ['servico_id'=>$s->id,'cadeia_id'=>3]),
            $this->periodo(self::A, ['servico_id'=>$other->id]),
            $this->periodo(self::B, ['servico_id'=>$foreign->id]),
            $this->periodo(self::A, ['profissional_id'=>$p->id]),
            $this->periodo(self::A, ['servico_id'=>$s->id,'profissional_id'=>$p->id,'cadeia_id'=>3]),
            $legado,
        ];
        self::assertTrue((bool)$this->serv->get($s->id)->habilitar_programacao);
        self::assertFalse($this->serv->desabilitarProgramacaoServico((int)$s->id, self::B));
        self::assertTrue($this->per->exists(['id'=>$weekly->id]));
        self::assertTrue((bool)$this->serv->get($s->id)->habilitar_programacao);
        self::assertTrue($this->serv->desabilitarProgramacaoServico((int)$s->id, self::A));
        self::assertFalse((bool)$this->serv->get($s->id)->habilitar_programacao);
        self::assertFalse($this->per->exists(['id'=>$weekly->id]));
        foreach ($preserved as $period) { self::assertTrue($this->per->exists(['id'=>$period->id]), 'Periodo preservado: '. $period->id); }
        self::assertTrue($this->serv->desabilitarProgramacaoServico((int)$s->id, self::A));
        self::assertFalse($this->per->exists(['id'=>$weekly->id]));
        $re = $this->serv->patchEntity($this->serv->get($s->id), ['habilitar_programacao'=>'1'], ['associated'=>[]]);
        self::assertNotFalse($this->serv->save($re, ['associated'=>[]]));
        self::assertTrue((bool)$this->serv->get($s->id)->habilitar_programacao);
        self::assertFalse($this->per->exists(['id'=>$weekly->id]));
        self::assertTrue($this->per->exists(['id'=>$legado->id,'estabelecimento_id'=>self::A,'servico_id'=>$s->id,'profissional_id'=>$p->id,'cadeia_id'=>1]));
        foreach ($preserved as $period) { self::assertTrue($this->per->exists(['id'=>$period->id])); }
    }

}
