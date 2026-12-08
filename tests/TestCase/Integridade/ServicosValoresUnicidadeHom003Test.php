<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Cake\Datasource\ConnectionManager;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
#[Group('hom003-bloco-c')]
class ServicosValoresUnicidadeHom003Test extends Hom003Base
{
    public static function precosValidos(): array
    {
        return [
            'nulo' => [null, null],
            'zero' => [0, 0.0],
            'numerico' => [123.45, 123.45],
            'formulario' => ['123,45', 123.45],
        ];
    }

    #[DataProvider('precosValidos')]
    public function testPrecoValido(mixed $entrada, ?float $esperado): void
    {
        $s = $this->servico(self::A, ['valor'=>$entrada]);
        $valor = $this->serv->get($s->id)->valor;
        if ($esperado === null) {
            self::assertNull($valor);
        } else {
            self::assertNotNull($valor);
            self::assertSame($esperado, (float)$valor);
        }
    }

    public function testPrecoNegativoNoCadastro(): void
    {
        $dados = array_replace($this->dadosServico(), ['valor'=>-10.25]);
        $e = $this->serv->newEntity($dados, ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'valor');
        self::assertFalse($this->serv->exists(['nome'=>$dados['nome'], 'estabelecimento_id'=>self::A]));
    }

    public function testPrecoNegativoNaEdicao(): void
    {
        $s = $this->servico(self::A, ['valor'=>125.50]);
        $e = $this->serv->patchEntity($s, ['valor'=>'-10,25'], ['associated'=>[]]);
        $this->rejeitar($this->serv, $e, 'valor');
        $valor = $this->serv->get($s->id)->valor;
        self::assertNotNull($valor);
        self::assertSame(125.50, (float)$valor);
    }

    public function testPrecoNegativoAtribuidoDiretamente(): void
    {
        $s = $this->servico(self::A, ['valor'=>125.50]);
        $s->set('valor', -10.25);
        $this->rejeitar($this->serv, $s, 'valor');
        self::assertSame(125.50, (float)$this->serv->get($s->id)->valor);
    }

    public static function nomesDuplicados(): array
    {
        return [
            'identico' => ['identico', true],
            'minusculas' => ['minusculas', true],
            'maiusculas' => ['maiusculas', true],
            'espacos externos' => ['espacos', true],
            'cadastro inativo' => ['identico', false],
        ];
    }

    #[DataProvider('nomesDuplicados')]
    public function testNomeDuplicadoMesmoEstabelecimento(string $variante, bool $ativo): void
    {
        $nome = 'Limpeza Dental ' . $this->nome();
        $this->servico(self::A, ['nome'=>$nome, 'ativar'=>$ativo]);
        $novo = match ($variante) {
            'minusculas' => strtolower($nome),
            'maiusculas' => strtoupper($nome),
            'espacos' => '  ' . $nome . '  ',
            default => $nome,
        };
        $dados = array_replace($this->dadosServico(), ['nome'=>$novo]);
        $e = $this->serv->newEntity($dados, ['associated'=>[]]);
        self::assertFalse($this->serv->save($e, ['associated'=>[]]));
        self::assertContains('Já existe um serviço com este nome.', $e->getError('nome'));
        self::assertSame(1, $this->serv->find()->where(['estabelecimento_id'=>self::A, 'nome'=>$nome])->count());
    }

    public function testMesmoNomeEmOutroEstabelecimento(): void
    {
        $nome = 'Limpeza Dental ' . $this->nome();
        $a = $this->servico(self::A, ['nome'=>$nome]);
        $b = $this->servico(self::B, ['nome'=>strtoupper($nome)]);
        self::assertNotSame($a->id, $b->id);
        self::assertSame(self::B, (int)$this->serv->get($b->id)->estabelecimento_id);
    }

    public function testEdicaoMantemProprioNome(): void
    {
        $s = $this->servico();
        $nome = $s->nome;
        $e = $this->serv->patchEntity($s, ['nome'=>$nome, 'duracao'=>'45'], ['associated'=>[]]);
        self::assertNotFalse($this->serv->save($e, ['associated'=>[]]));
        self::assertSame($nome, $this->serv->get($s->id)->nome);
        self::assertSame(45, (int)$this->serv->get($s->id)->duracao);
    }

    public function testEdicaoRejeitaNomeDeOutroServico(): void
    {
        $a = $this->servico();
        $b = $this->servico();
        $original = $b->nome;
        $e = $this->serv->patchEntity($b, ['nome'=>' ' . strtoupper($a->nome) . ' '], ['associated'=>[]]);
        self::assertFalse($this->serv->save($e, ['associated'=>[]]));
        self::assertContains('Já existe um serviço com este nome.', $e->getError('nome'));
        self::assertSame($original, $this->serv->get($b->id)->nome);
    }

    public function testVinculoProfissionalDuplicado(): void
    {
        $p = $this->profissional();
        $s = $this->servico();
        $dados = ['profissional_id'=>$p->id, 'servico_id'=>$s->id];
        $this->gravar($this->pj, $dados + ['tem_preco_personalizado'=>true]);
        $e = $this->pj->newEntity($dados + ['tem_preco_personalizado'=>false], ['associated'=>[]]);
        self::assertFalse($this->pj->save($e, ['associated'=>[]]));
        self::assertTrue($e->hasErrors());
        $rows = $this->pj->find()->where($dados)->all()->toArray();
        self::assertCount(1, $rows);
        self::assertTrue((bool)$rows[0]->tem_preco_personalizado);
    }

    public function testVinculosDistintosPermitidos(): void
    {
        $p1 = $this->profissional();
        $p2 = $this->profissional();
        $s1 = $this->servico();
        $s2 = $this->servico();
        $this->gravar($this->pj, ['profissional_id'=>$p1->id, 'servico_id'=>$s1->id]);
        $this->gravar($this->pj, ['profissional_id'=>$p1->id, 'servico_id'=>$s2->id]);
        $this->gravar($this->pj, ['profissional_id'=>$p2->id, 'servico_id'=>$s1->id]);
        self::assertSame(2, $this->pj->find()->where(['profissional_id'=>$p1->id])->count());
        self::assertSame(2, $this->pj->find()->where(['servico_id'=>$s1->id])->count());
    }

    private function sqlRejeitado(string $sql, array $parametros, string $esperado): void
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->serv->getConnection());
        self::assertTrue($db->inTransaction());
        $erro = null;
        try {
            $db->transactional(fn() => $db->execute($sql, $parametros));
        } catch (\Throwable $e) {
            $erro = $e;
        }
        self::assertNotNull($erro, 'O PostgreSQL deveria rejeitar a gravação direta.');
        $state = null;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            if ((string)$e->getCode() === $esperado || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === $esperado)) {
                $state = $esperado;
                break;
            }
        }
        self::assertSame($esperado, $state, $erro->getMessage());
        self::assertTrue($db->inTransaction());
    }

    public function testBancoTipoMonetario(): void
    {
        $r = ConnectionManager::get('test')->execute("SELECT data_type, numeric_precision, numeric_scale, is_nullable
            FROM information_schema.columns WHERE table_schema='public' AND table_name='servicos' AND column_name='valor'")->fetch('assoc');
        self::assertSame('numeric', $r['data_type']);
        self::assertSame(16, (int)$r['numeric_precision']);
        self::assertSame(2, (int)$r['numeric_scale']);
        self::assertSame('YES', $r['is_nullable']);
    }

    public function testBancoRejeitaPrecoNegativo(): void
    {
        $s = $this->servico(self::A, ['valor'=>125.50]);
        $this->sqlRejeitado('UPDATE public.servicos SET valor=-10.25 WHERE id=:id', ['id'=>$s->id], '23514');
        self::assertSame(125.50, (float)$this->serv->get($s->id)->valor);
    }

    public function testBancoRejeitaNomeDuplicado(): void
    {
        $a = $this->servico(self::A, ['ativar'=>false]);
        $b = $this->servico();
        $original = $b->nome;
        $this->sqlRejeitado('UPDATE public.servicos SET nome=:nome WHERE id=:id',
            ['nome'=>' ' . strtoupper($a->nome) . ' ', 'id'=>$b->id], '23505');
        self::assertSame($original, $this->serv->get($b->id)->nome);
    }

    public function testBancoRejeitaVinculoDuplicado(): void
    {
        $p = $this->profissional();
        $s = $this->servico();
        $dados = ['profissional_id'=>$p->id, 'servico_id'=>$s->id];
        $this->gravar($this->pj, $dados);
        $this->sqlRejeitado('INSERT INTO public.profissionais_servicos (profissional_id,servico_id) VALUES (:profissional_id,:servico_id)', $dados, '23505');
        self::assertSame(1, $this->pj->find()->where($dados)->count());
    }
}
