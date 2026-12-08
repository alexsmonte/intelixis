<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
class ServicosHom003Test extends Hom003Base
{
    public function testDuracaoPositiva(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = '30';
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        self::assertNotFalse($this->serv->save($e, ['associated'=>[]]));
        self::assertSame((int)'30', (int)$this->serv->get($e->id)->duracao);
    }

    public function testDuracaoZero(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = '0';
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'duracao');
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testDuracaoNegativa(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = '-30';
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'duracao');
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testDuracaoTexto(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = 'abc';
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'duracao');
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testDuracaoFracionaria(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = '1.5';
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'duracao');
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testDuracaoAcimaLimite(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = '32768';
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'duracao');
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testDuracaoLimite(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = '32767';
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        self::assertNotFalse($this->serv->save($e, ['associated'=>[]]));
        self::assertSame((int)'32767', (int)$this->serv->get($e->id)->duracao);
    }

    public function testDuracaoVazia(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = '';
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'duracao');
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testDuracaoNula(): void
    {
        $data = $this->dadosServico();
        $data['duracao'] = null;
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'duracao');
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testDuracaoAusente(): void
    {
        $data = $this->dadosServico();
        unset($data['duracao']);
        $e = $this->serv->newEntity($data, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'duracao');
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testPeriodoProprio(): void
    {
        $data = $this->dadosServico();
        $periodo = $this->dadosPeriodo();

        $data['periodos'] = $this->serv->normalizarEstabelecimentoPeriodos([$periodo], self::A);
        $data['habilitar_programacao'] = '1';
        $e = $this->serv->newEntity($data, ['associated'=>['Periodos']]);
        $saved = $this->serv->save($e, ['associated'=>['Periodos']]);
        self::assertNotFalse($saved, json_encode($e->getErrors()));
        $rows = $this->per->find()->where(['servico_id'=>$e->id])->all()->toArray();
        self::assertCount(1, $rows);
        self::assertSame(self::A, (int)$rows[0]->estabelecimento_id);
    }

    public function testPeriodoCruzado(): void
    {
        $data = $this->dadosServico();
        $periodo = $this->dadosPeriodo();
        $periodo['estabelecimento_id'] = self::B;
        $data['periodos'] = [$periodo];
        $data['habilitar_programacao'] = '1';
        $e = $this->serv->newEntity($data, ['associated'=>['Periodos']]);
        $saved = $this->serv->save($e, ['associated'=>['Periodos']]);
        self::assertFalse($saved);
        self::assertNotEmpty($e->periodos[0]->getError('estabelecimento_id'));
        self::assertFalse($this->serv->exists(['nome'=>$data['nome']]));
    }

    public function testNormalizaPeriodoCruzado(): void
    {
        $data = $this->dadosServico();
        $periodo = $this->dadosPeriodo();
        $periodo['estabelecimento_id'] = self::B;
        $data['periodos'] = $this->serv->normalizarEstabelecimentoPeriodos([$periodo], self::A);
        $data['habilitar_programacao'] = '1';
        $e = $this->serv->newEntity($data, ['associated'=>['Periodos']]);
        $saved = $this->serv->save($e, ['associated'=>['Periodos']]);
        self::assertNotFalse($saved, json_encode($e->getErrors()));
        $rows = $this->per->find()->where(['servico_id'=>$e->id])->all()->toArray();
        self::assertCount(1, $rows);
        self::assertSame(self::A, (int)$rows[0]->estabelecimento_id);
    }

    public function testNormalizaPeriodoNulo(): void
    {
        $data = $this->dadosServico();
        $periodo = $this->dadosPeriodo();
        $periodo['estabelecimento_id'] = null;
        $data['periodos'] = $this->serv->normalizarEstabelecimentoPeriodos([$periodo], self::A);
        $data['habilitar_programacao'] = '1';
        $e = $this->serv->newEntity($data, ['associated'=>['Periodos']]);
        $saved = $this->serv->save($e, ['associated'=>['Periodos']]);
        self::assertNotFalse($saved, json_encode($e->getErrors()));
        $rows = $this->per->find()->where(['servico_id'=>$e->id])->all()->toArray();
        self::assertCount(1, $rows);
        self::assertSame(self::A, (int)$rows[0]->estabelecimento_id);
    }

    public function testNormalizaPeriodoSemEstabelecimento(): void
    {
        $data = $this->dadosServico();
        $periodo = $this->dadosPeriodo();
        unset($periodo['estabelecimento_id']);
        $data['periodos'] = $this->serv->normalizarEstabelecimentoPeriodos([$periodo], self::A);
        $data['habilitar_programacao'] = '1';
        $e = $this->serv->newEntity($data, ['associated'=>['Periodos']]);
        $saved = $this->serv->save($e, ['associated'=>['Periodos']]);
        self::assertNotFalse($saved, json_encode($e->getErrors()));
        $rows = $this->per->find()->where(['servico_id'=>$e->id])->all()->toArray();
        self::assertCount(1, $rows);
        self::assertSame(self::A, (int)$rows[0]->estabelecimento_id);
    }

    public function testTransferenciaBloqueada(): void
    {
        $s = $this->servico();
        $s->set('estabelecimento_id', self::B);
        $this->rejeitar($this->serv, $s, 'estabelecimento_id');
        self::assertSame(self::A, (int)$this->serv->get($s->id)->estabelecimento_id);
    }

    public function testEdicaoLegitima(): void
    {
        $s = $this->servico();
        $s->set('descricao', 'Descricao de teste');
        self::assertNotFalse($this->serv->save($s, ['associated'=>[]]));
        self::assertSame('Descricao de teste', $this->serv->get($s->id)->descricao);
    }

}
