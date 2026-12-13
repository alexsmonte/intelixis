<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006c')]
class RegistrosEstruturaHom006Test extends Hom003Base
{
    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->getTableLocator()->get('Agendamentos')->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function exigirTabela(): void
    {
        $r = $this->banco()->execute("SELECT c.relkind FROM pg_catalog.pg_class c
            JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
            WHERE n.nspname = 'public' AND c.relname = 'registros'")->fetch('assoc');
        self::assertIsArray($r, 'Tabela public.registros ainda nao instalada.');
        self::assertSame('r', $r['relkind'], 'O historico deve ser uma tabela persistente.');
    }

    private function colunas(string $tabela): array
    {
        $rows = $this->banco()->execute('SELECT a.attname AS nome,
            pg_catalog.format_type(a.atttypid, a.atttypmod) AS tipo,
            a.attnotnull::int AS obrigatorio
            FROM pg_catalog.pg_attribute a
            WHERE a.attrelid = pg_catalog.to_regclass(:tabela)
              AND a.attnum > 0 AND NOT a.attisdropped
            ORDER BY a.attnum', ['tabela' => 'public.' . $tabela])->fetchAll('assoc');
        $colunas = [];
        foreach ($rows as $r) {
            $colunas[$r['nome']] = ['tipo' => $r['tipo'], 'obrigatorio' => (int)$r['obrigatorio']];
        }
        return $colunas;
    }

    public function testC01TabelaRegistrosExiste(): void
    {
        $this->exigirTabela();
    }

    public function testC02EstruturaContemSomenteOsDezoitoCamposAprovados(): void
    {
        $this->exigirTabela();
        $esperados = ['id', 'agendamento_id', 'estabelecimento_id', 'cliente_id', 'servico_id',
            'statu_id', 'profissional_id', 'local_id', 'convenio_id', 'data_hora_inicio',
            'data_hora_fim', 'descricao', 'titulo', 'usuario_id', 'operacao', 'liberado',
            'created', 'modified'];
        $atuais = array_keys($this->colunas('registros'));
        sort($esperados);
        sort($atuais);
        self::assertSame($esperados, $atuais);
    }

    public function testC03SnapshotPreservaTiposEObrigatoriedadeDaAgenda(): void
    {
        $this->exigirTabela();
        $origem = $this->colunas('agendamentos');
        $destino = $this->colunas('registros');
        $mapa = ['agendamento_id' => 'id', 'estabelecimento_id' => 'estabelecimento_id',
            'cliente_id' => 'cliente_id', 'servico_id' => 'servico_id', 'statu_id' => 'statu_id',
            'profissional_id' => 'profissional_id', 'local_id' => 'local_id',
            'convenio_id' => 'convenio_id', 'data_hora_inicio' => 'data_hora_inicio',
            'data_hora_fim' => 'data_hora_fim', 'descricao' => 'descricao', 'titulo' => 'titulo'];
        foreach ($mapa as $campo => $original) {
            self::assertArrayHasKey($original, $origem);
            self::assertArrayHasKey($campo, $destino);
            self::assertSame($origem[$original], $destino[$campo], $campo);
        }
    }

    public function testC04MetadadosDaAuditoriaSaoObrigatorios(): void
    {
        $this->exigirTabela();
        $usuarios = $this->colunas('usuarios');
        self::assertArrayHasKey('id', $usuarios);
        $registros = $this->colunas('registros');
        $esperados = [
            'id' => 'bigint',
            'usuario_id' => $usuarios['id']['tipo'],
            'operacao' => 'character varying(10)',
            'liberado' => 'boolean',
            'created' => 'timestamp without time zone',
            'modified' => 'timestamp without time zone',
        ];
        foreach ($esperados as $campo => $tipo) {
            self::assertArrayHasKey($campo, $registros);
            self::assertSame(['tipo' => $tipo, 'obrigatorio' => 1], $registros[$campo], $campo);
        }
    }

    public function testC05ChavePrimariaPropriaGeradaAutomaticamente(): void
    {
        $this->exigirTabela();
        $rows = $this->banco()->execute("SELECT pg_catalog.pg_get_constraintdef(oid) AS definicao
            FROM pg_catalog.pg_constraint
            WHERE conrelid = 'public.registros'::regclass AND contype = 'p'")->fetchAll('assoc');
        self::assertCount(1, $rows);
        self::assertSame('PRIMARY KEY (id)', $rows[0]['definicao']);
        $r = $this->banco()->execute("SELECT pg_catalog.pg_get_serial_sequence('public.registros', 'id') AS sequencia")->fetch('assoc');
        self::assertIsArray($r);
        self::assertNotEmpty($r['sequencia'], 'Cada evento precisa de um id proprio automatico.');
    }

    public function testC06UsuarioTemFkObrigatoriaValidadaERestritiva(): void
    {
        $this->exigirTabela();
        $rows = $this->banco()->execute("SELECT c.confdeltype, c.convalidated::int AS validada
            FROM pg_catalog.pg_constraint c
            JOIN pg_catalog.pg_attribute origem ON origem.attrelid = c.conrelid
                AND origem.attname = 'usuario_id'
            JOIN pg_catalog.pg_attribute destino ON destino.attrelid = c.confrelid
                AND destino.attname = 'id'
            WHERE c.contype = 'f'
              AND c.conrelid = 'public.registros'::regclass
              AND c.confrelid = 'public.usuarios'::regclass
              AND c.conkey = ARRAY[origem.attnum]
              AND c.confkey = ARRAY[destino.attnum]")->fetchAll('assoc');
        self::assertCount(1, $rows, 'FK exclusiva de usuario_id para usuarios.id obrigatoria.');
        self::assertSame('r', $rows[0]['confdeltype'], 'ON DELETE RESTRICT obrigatorio.');
        self::assertSame(1, (int)$rows[0]['validada']);
        self::assertSame(1, $this->colunas('registros')['usuario_id']['obrigatorio']);
    }

    public function testC07HistoricoNaoDependeDaExistenciaDoAgendamentoOriginal(): void
    {
        $this->exigirTabela();
        $rows = $this->banco()->execute("SELECT conname FROM pg_catalog.pg_constraint
            WHERE contype = 'f' AND conrelid = 'public.registros'::regclass
              AND confrelid = 'public.agendamentos'::regclass")->fetchAll('assoc');
        self::assertSame([], $rows, 'O agendamento pode ser excluido sem perder o historico.');
    }
}
