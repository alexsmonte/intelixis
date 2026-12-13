<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom003')]
#[Group('hom003-banco')]
class ServicosProtecaoBancoHom003Test extends Hom003Base
{
    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->serv->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    public function testSeteConstraintsProtegidas(): void
    {
        $rows = $this->banco()->execute("SELECT r.relname AS tabela, c.conname, c.confdeltype,
            c.convalidated::int AS validada, c.condeferrable::int AS adiavel,
            a.attname AS origem, b.attname AS destino
            FROM pg_constraint c JOIN pg_class r ON r.oid = c.conrelid
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND c.conkey = ARRAY[a.attnum]
            JOIN pg_attribute b ON b.attrelid = c.confrelid AND c.confkey = ARRAY[b.attnum]
            WHERE c.contype = 'f' AND c.confrelid = 'public.servicos'::regclass
            ORDER BY r.relname, c.conname")->fetchAll('assoc');
        $expected = [
            'agendamentos' => ['fk_age_servico', 'r'],
            'convenios_servicos' => ['fk_conv_serv_servico', 'r'],
            'materiais' => ['materiais_servico_id_fkey', 'a'],
            'orcamentos_servicos' => ['fk_orcamentos_servicos_servico', 'a'],
            'periodos' => ['fk_pt_servico', 'r'],
            'procedimentos' => ['fk_procedimentos_servicos1', 'a'],
            'profissionais_servicos' => ['fk_profissionais_has_servicos_servicos1', 'a'],
        ];
        self::assertCount(7, $rows);
        foreach ($rows as $row) {
            self::assertArrayHasKey($row['tabela'], $expected);
            self::assertSame($expected[$row['tabela']], [$row['conname'], $row['confdeltype']]);
            self::assertSame(1, (int)$row['validada']);
            self::assertSame(0, (int)$row['adiavel']);
            self::assertSame('servico_id', $row['origem']);
            self::assertSame('id', $row['destino']);
            unset($expected[$row['tabela']]);
        }
        self::assertSame([], $expected);
    }

    public function testBancoPermiteExcluirServicoSemVinculos(): void
    {
        $s = $this->servico();
        self::assertSame(1, $this->serv->deleteAll(['id'=>$s->id, 'estabelecimento_id'=>self::A]));
        self::assertFalse($this->serv->exists(['id'=>$s->id]));
    }

    public static function dependenciasConhecidas(): array
    {
        return [
            'bloqueio em periodos' => ['periodos', true],
            'programacao em periodos' => ['periodos', false],
            'convenios_servicos' => ['convenios_servicos'],
            'profissionais_servicos' => ['profissionais_servicos'],
            'orcamentos_servicos' => ['orcamentos_servicos'],
            'procedimentos' => ['procedimentos'],
            'agendamentos' => ['agendamentos'],
            'materiais' => ['materiais'],
        ];
    }

    /** Inserções pontuais isolam o teste das FKs das validações da aplicação. */
    private function inserir(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = 'INSERT INTO public.' . $table . ' (' . implode(', ', $cols) . ') VALUES ('
            . implode(', ', array_map(static fn($c) => ':' . $c, $cols)) . ') RETURNING id';
        $r = $this->banco()->execute($sql, $data)->fetch('assoc');
        self::assertNotEmpty($r['id']);
        return (int)$r['id'];
    }

    private function cliente(): int
    {
        return $this->inserir('clientes', ['estabelecimento_id'=>self::A, 'nome'=>$this->nome(),
            'documento'=>(string)random_int(10000000000, 99999999999)]);
    }

    private function vincular(string $tabela, int $sid, bool $bloqueio = false): void
    {
        switch ($tabela) {
            case 'agendamentos':
                $status = $this->inserir('status', ['estabelecimento_id'=>self::A,
                    'nome'=>$this->nome(),'ativar'=>'true']);
                \App\Service\ContextoAuditoria::executar($this->banco(), 9102, fn () => $this->inserir($tabela, ['estabelecimento_id'=>self::A,'servico_id'=>$sid,
                    'statu_id'=>$status,'cliente_id'=>$this->cliente(),
                    'profissional_id'=>$this->profissional()->id,
                    'data_hora_inicio'=>'2026-12-07 09:00:00','data_hora_fim'=>'2026-12-07 09:30:00']));
                break;
            case 'materiais':
                $produto = $this->inserir('produtos', ['estabelecimento_id'=>self::A,
                    'nome'=>$this->nome(),'unidade'=>'UN','valor_unitario'=>'10.00']);
                $this->inserir($tabela, ['servico_id'=>$sid,'produto_id'=>$produto,'quantidade'=>'1.000']);
                break;
            case 'periodos':
                if ($bloqueio) {
                    $this->inserir($tabela, ['estabelecimento_id'=>self::A,'servico_id'=>$sid,
                        'data_hora_inicio'=>'2030-06-10 08:00:00','data_hora_fim'=>'2030-06-10 12:00:00',
                        'dia_semana'=>2,'cadeia_id'=>3,'status'=>'true']);
                } else {
                    $this->periodo(self::A,['servico_id'=>$sid]);
                }
                break;
            case 'convenios_servicos':
                $this->gravar($this->cj,['convenio_id'=>$this->convenio()->id,'servico_id'=>$sid]);
                break;
            case 'profissionais_servicos':
                $this->gravar($this->pj,['profissional_id'=>$this->profissional()->id,'servico_id'=>$sid]);
                break;
            case 'orcamentos_servicos':
                $usuario = $this->banco()->execute('SELECT usuario_id FROM public.usuarios_estabelecimentos WHERE estabelecimento_id = :e ORDER BY usuario_id LIMIT 1',['e'=>self::A])->fetch('assoc');
                self::assertNotEmpty($usuario['usuario_id']);
                $o = $this->inserir('orcamentos',['estabelecimento_id'=>self::A,'usuario_id'=>$usuario['usuario_id'],
                    'cliente_id'=>$this->cliente(),'valor_total'=>'100.00']);
                $this->inserir($tabela,['orcamento_id'=>$o,'servico_id'=>$sid,'valor_unitario'=>'100.00','quantidade'=>1]);
                break;
            case 'procedimentos':
                $c = $this->inserir('consultas',['estabelecimento_id'=>self::A,'cliente_id'=>$this->cliente()]);
                $this->inserir($tabela,['consulta_id'=>$c,'servico_id'=>$sid,'profissional_id'=>$this->profissional()->id,
                    'valor_unitario'=>'100.00','quantidade'=>1]);
                break;
            default:
                self::fail('Dependência não prevista neste teste.');
        }
    }

    #[DataProvider('dependenciasConhecidas')]
    public function testBancoBloqueiaExclusaoComVinculo(string $tabela, bool $bloqueio = false): void
    {
        $s = $this->servico();
        $sid = (int)$s->id;
        $db = $this->banco();
        $this->vincular($tabela,$sid,$bloqueio);
        $antes = $db->execute('SELECT * FROM public.' . $tabela . ' WHERE servico_id = :s ORDER BY id',['s'=>$sid])->fetchAll('assoc');
        self::assertCount(1,$antes);
        if ($bloqueio) {
            self::assertSame(3, (int)$antes[0]['cadeia_id']);
        }
        $erro = null;
        try {
            $db->transactional(fn() => $this->serv->deleteAll(['id'=>$sid,'estabelecimento_id'=>self::A]));
        } catch (\Throwable $e) {
            $erro = $e;
        }
        self::assertNotNull($erro, 'O PostgreSQL deveria rejeitar a exclusão.');
        $state = null;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            if ((string)$e->getCode() === '23503' || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23503')) {
                $state = '23503';
                break;
            }
        }
        self::assertSame('23503',$state, $erro->getMessage());
        self::assertTrue($db->inTransaction());
        self::assertTrue($this->serv->exists(['id'=>$sid,'estabelecimento_id'=>self::A]));
        self::assertSame($antes,$db->execute('SELECT * FROM public.' . $tabela . ' WHERE servico_id = :s ORDER BY id',['s'=>$sid])->fetchAll('assoc'));
    }
}
