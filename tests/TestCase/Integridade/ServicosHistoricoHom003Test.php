<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
#[Group('hom003-historico')]
class ServicosHistoricoHom003Test extends Hom003Base
{
    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->serv->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    /** Prepara registros históricos isolados; não testa sua emissão financeira. */
    private function inserir(string $tabela, array $dados): int
    {
        $colunas = array_keys($dados);
        $sql = 'INSERT INTO public.' . $tabela . ' (' . implode(', ', $colunas) . ') VALUES ('
            . implode(', ', array_map(static fn(string $c): string => ':' . $c, $colunas)) . ') RETURNING id';
        $row = $this->banco()->execute($sql, $dados)->fetch('assoc');
        self::assertNotEmpty($row['id']);
        return (int)$row['id'];
    }

    private function cliente(): int
    {
        return $this->inserir('clientes', [
            'estabelecimento_id' => self::A, 'nome' => $this->nome(),
            'documento' => (string)random_int(10000000000, 99999999999),
        ]);
    }

    private function orcamento(EntityInterface $s): array
    {
        $usuario = $this->banco()->execute('SELECT usuario_id FROM public.usuarios_estabelecimentos
            WHERE estabelecimento_id = :e ORDER BY usuario_id LIMIT 1', ['e'=>self::A])->fetch('assoc');
        self::assertNotEmpty($usuario['usuario_id']);
        $o = $this->inserir('orcamentos', [
            'estabelecimento_id'=>self::A, 'usuario_id'=>$usuario['usuario_id'],
            'cliente_id'=>$this->cliente(), 'valor_total'=>'450.00', 'desconto'=>'50.00',
        ]);
        $item = $this->inserir('orcamentos_servicos', [
            'orcamento_id'=>$o, 'servico_id'=>$s->id, 'quantidade'=>1,
            'valor_unitario'=>'500.00', 'desconto'=>'50.00',
        ]);
        return ['orcamentos'=>$o, 'orcamentos_servicos'=>$item];
    }

    private function procedimento(EntityInterface $s): array
    {
        $cliente = $this->cliente();
        $consulta = $this->inserir('consultas', ['estabelecimento_id'=>self::A, 'cliente_id'=>$cliente]);
        $prof = $this->profissional();
        $p = $this->inserir('procedimentos', [
            'consulta_id'=>$consulta, 'servico_id'=>$s->id, 'profissional_id'=>$prof->id,
            'quantidade'=>1, 'valor_unitario'=>'500.00', 'desconto'=>'50.00',
        ]);
        return ['consultas'=>$consulta, 'procedimentos'=>$p];
    }

    private function financeiro(EntityInterface $s, bool $pago): array
    {
        $ids = $this->procedimento($s);
        $dados = [
            'estabelecimento_id'=>self::A, 'procedimento_id'=>$ids['procedimentos'],
            'tipo'=>1, 'descricao'=>$this->nome(), 'data_vencimento'=>'2026-12-07',
            'valor'=>'500.00', 'desconto'=>'50.00',
        ];
        if ($pago) {
            $dados['data_baixa'] = '2026-12-07';
            $dados['valor_recebido'] = '450.00';
        }
        $ids['financas'] = $this->inserir('financas', $dados);
        if ($pago) {
            $forma = $this->inserir('forma_pagamentos', [
                'estabelecimento_id'=>self::A, 'nome'=>$this->nome(), 'ativar'=>'true',
            ]);
            $ids['forma_pagamentos'] = $forma;
            $ids['pagamentos'] = $this->inserir('pagamentos', [
                'financa_id'=>$ids['financas'], 'forma_pagamento_id'=>$forma,
                'valor'=>'450.00', 'taxa'=>'0.00', 'parcelas'=>1,
            ]);
        }
        return $ids;
    }

    private function fotografia(array $ids): array
    {
        $rows = [];
        foreach ($ids as $tabela => $id) {
            $row = $this->banco()->execute('SELECT * FROM public.' . $tabela . ' WHERE id = :id', ['id'=>$id])->fetch('assoc');
            self::assertIsArray($row, 'Registro histórico ausente: ' . $tabela);
            $rows[$tabela] = $row;
        }
        if (isset($ids['procedimentos'])) {
            $rows['financas_do_procedimento'] = $this->banco()->execute('SELECT * FROM public.financas
                WHERE procedimento_id = :p ORDER BY id', ['p'=>$ids['procedimentos']])->fetchAll('assoc');
        }
        if (isset($ids['financas'])) {
            $rows['pagamentos_da_financa'] = $this->banco()->execute('SELECT * FROM public.pagamentos
                WHERE financa_id = :f ORDER BY id', ['f'=>$ids['financas']])->fetchAll('assoc');
        }
        return $rows;
    }

    private function alterar(EntityInterface $s, array $dados): EntityInterface
    {
        $e = $this->serv->patchEntity($this->serv->get($s->id), $dados, ['associated'=>[]]);
        self::assertFalse($e->hasErrors(), json_encode($e->getErrors(), JSON_UNESCAPED_UNICODE));
        self::assertNotFalse($this->serv->save($e, ['associated'=>[]]), json_encode($e->getErrors(), JSON_UNESCAPED_UNICODE));
        return $this->serv->get($s->id);
    }

    private function servicoComPreco(): EntityInterface
    {
        $s = $this->servico(self::A, ['valor'=>500.0]);
        $gravado = $this->serv->get($s->id);
        self::assertNotNull($gravado->valor);
        self::assertSame(500.0, (float)$gravado->valor);
        return $gravado;
    }

    public function testPrecoNoFormatoDoFormulario(): void
    {
        $s = $this->servicoComPreco();
        $e = $this->alterar($s, ['valor'=>'800,00']);
        self::assertNotNull($e->valor, 'O valor informado no formato do formulário não pode virar NULL.');
        self::assertSame(800.0, (float)$e->valor);
    }

    private function novoPreco(EntityInterface $s): void
    {
        $novoNome = $this->nome();
        $e = $this->alterar($s, ['nome'=>$novoNome, 'valor'=>800.0]);
        self::assertNotNull($e->valor);
        self::assertSame($novoNome, $e->nome);
        self::assertSame(800.0, (float)$e->valor);
    }

    public function testAlterarNomeEPrecoPreservaOrcamento(): void
    {
        $s = $this->servicoComPreco();
        $ids = $this->orcamento($s);
        $antes = $this->fotografia($ids);
        $this->novoPreco($s);
        self::assertSame($antes, $this->fotografia($ids));
    }

    public function testAlterarPrecoPreservaProcedimento(): void
    {
        $s = $this->servicoComPreco();
        $ids = $this->procedimento($s);
        $antes = $this->fotografia($ids);
        $this->novoPreco($s);
        self::assertSame($antes, $this->fotografia($ids));
    }

    public function testAlterarPrecoPreservaFinanceiroEPagamento(): void
    {
        $s = $this->servicoComPreco();
        $ids = $this->financeiro($s, true);
        $antes = $this->fotografia($ids);
        self::assertSame(450.0, (float)$antes['financas']['valor_recebido']);
        self::assertSame(450.0, (float)$antes['pagamentos']['valor']);
        $this->novoPreco($s);
        self::assertSame($antes, $this->fotografia($ids));
    }

    public function testDesativarEReativarPreservaHistorico(): void
    {
        $s = $this->servicoComPreco();
        $ids = $this->orcamento($s) + $this->financeiro($s, true);
        $antes = $this->fotografia($ids);
        self::assertFalse((bool)$this->alterar($s, ['ativar'=>false])->ativar);
        self::assertSame($antes, $this->fotografia($ids));
        self::assertTrue((bool)$this->alterar($s, ['ativar'=>true])->ativar);
        self::assertSame($antes, $this->fotografia($ids));
    }

    private function verificarExclusaoBloqueada(bool $pago): void
    {
        $s = $this->servicoComPreco();
        $ids = $this->financeiro($s, $pago);
        $antes = $this->fotografia($ids);
        $erro = null;
        try {
            $this->serv->excluirCadastro($s);
        } catch (\Throwable $e) {
            $erro = $e;
        }
        self::assertNotNull($erro, 'A exclusão deveria violar a FK do procedimento.');
        $state = null;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            if ((string)$e->getCode() === '23503' || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23503')) {
                $state = '23503';
                break;
            }
        }
        self::assertSame('23503', $state, $erro->getMessage());
        self::assertTrue($this->serv->exists(['id'=>$s->id, 'estabelecimento_id'=>self::A]));
        self::assertSame($antes, $this->fotografia($ids));
    }

    public function testExclusaoBloqueadaComLancamentoFinanceiro(): void
    {
        $this->verificarExclusaoBloqueada(false);
    }

    public function testExclusaoBloqueadaComPagamento(): void
    {
        $this->verificarExclusaoBloqueada(true);
    }
}
