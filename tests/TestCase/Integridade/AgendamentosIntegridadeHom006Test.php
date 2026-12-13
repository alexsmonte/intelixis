<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006b')]
class AgendamentosIntegridadeHom006Test extends Hom003Base
{
    private const LOCAL = 99621;
    private const EXTERNO = 99622;
    private Table $agenda;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agenda = $this->getTableLocator()->get('Agendamentos');
        $db = $this->bancoAgenda();
        // Ator explicito de fixture, restrito a transacao deste teste de banco/ORM.
        $db->execute("SELECT set_config('intelixis.usuario_id', :usuario, true)", ['usuario' => '9102']);
        $db->execute("INSERT INTO public.agendamentos
            (id, estabelecimento_id, statu_id, titulo, data_hora_inicio, data_hora_fim, created, modified)
            VALUES (99621, 9111, 1, 'HOM006 Integridade A', '2030-06-10 09:00:00', '2030-06-10 09:30:00', '2020-01-01', '2020-01-01'),
                   (99622, 9121, 1, 'HOM006 Integridade B', '2030-06-10 09:00:00', '2030-06-10 09:30:00', '2020-01-01', '2020-01-01')");
    }

    private function bancoAgenda(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->agenda->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function estadoAgenda(): array
    {
        return $this->bancoAgenda()->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc');
    }

    private function vinculoAgenda(string $campo, int $est): int
    {
        switch ($campo) {
            case 'servico_id': return (int)$this->servico($est)->id;
            case 'profissional_id': return (int)$this->profissional($est)->id;
            case 'convenio_id': return (int)$this->convenio($est)->id;
            case 'cliente_id':
                $sql = "INSERT INTO public.clientes (estabelecimento_id, nome) VALUES (:est, 'HOM006 Paciente ficticio') RETURNING id";
                break;
            case 'local_id':
                $sql = "INSERT INTO public.locais (estabelecimento_id, nome, endereco, ativar) VALUES (:est, 'HOM006 Local ficticio', 'Ficticio', true) RETURNING id";
                break;
            case 'statu_id':
                $sql = "INSERT INTO public.status (estabelecimento_id, nome, ativar, ocupa_horario) VALUES (:est, 'HOM006 Status ficticio', true, true) RETURNING id";
                break;
            default: throw new \LogicException('Campo nao previsto.');
        }
        $row = $this->bancoAgenda()->execute($sql, ['est' => $est])->fetch('assoc');
        self::assertNotEmpty($row['id']);
        return (int)$row['id'];
    }

    private function chamarFuncaoAgenda(array $extra = []): array
    {
        // Assinatura real da funcao. Casts explicitos evitam ambiguidades de overload.
        $d = array_replace([
            'id' => null, 'estabelecimento_id' => self::A, 'cliente_id' => null,
            'servico_id' => null, 'statu_id' => 1, 'profissional_id' => null,
            'local_id' => null, 'convenio_id' => null, 'inicio' => '2030-06-10 09:00:00',
            'fim' => '2030-06-10 09:30:00', 'descricao' => 'Ficticio',
            'titulo' => 'HOM006 Funcao teste', 'liberado' => 'true',
        ], $extra);
        $row = $this->bancoAgenda()->execute('SELECT * FROM public.fn_agendamento(
            CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint),
            CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS integer),
            CAST(? AS timestamp), CAST(? AS timestamp), CAST(? AS text), CAST(? AS varchar),
            CAST(? AS boolean))', array_values($d))->fetch('assoc');
        self::assertIsArray($row);
        self::assertArrayHasKey('code', $row);
        return $row;
    }

    private function rejeitarFuncaoAgenda(array $extra): void
    {
        $antes = $this->estadoAgenda();
        $r = $this->chamarFuncaoAgenda($extra);
        self::assertSame($antes, $this->estadoAgenda(), 'Funcao nao pode persistir alteracao indevida.');
        self::assertNotSame(1, (int)$r['code'], 'Funcao nao pode informar sucesso indevido.');
    }

    public static function modosEncaixe(): array
    {
        return ['encaixe' => ['true'], 'mesmo inicio sem encaixe' => ['false']];
    }

    #[DataProvider('modosEncaixe')]
    public function testB10FuncaoNaoTransfereAgendamentoExterno(string $liberado): void
    {
        $this->rejeitarFuncaoAgenda(['id' => self::EXTERNO, 'liberado' => $liberado]);
    }

    public function testB11FuncaoNaoInformaSucessoParaIdInexistente(): void
    {
        $this->rejeitarFuncaoAgenda(['id' => 9223372036854775807]);
    }

    public static function camposVinculoAgenda(): array
    {
        $campos = ['cliente_id', 'servico_id', 'profissional_id', 'local_id', 'convenio_id', 'statu_id'];
        return array_combine($campos, array_map(static fn(string $campo): array => [$campo], $campos));
    }

    #[DataProvider('camposVinculoAgenda')]
    public function testB12FuncaoNaoAceitaVinculoExternoMesmoLiberado(string $campo): void
    {
        $this->rejeitarFuncaoAgenda([$campo => $this->vinculoAgenda($campo, self::B)]);
    }

    public function testB13FuncaoPermiteCadastroComVinculosPropriosEStatusGlobal(): void
    {
        $extra = [];
        foreach (['cliente_id', 'servico_id', 'profissional_id', 'local_id', 'convenio_id'] as $campo) {
            $extra[$campo] = $this->vinculoAgenda($campo, self::A);
        }
        $antes = $this->estadoAgenda();
        $r = $this->chamarFuncaoAgenda($extra);
        self::assertSame(1, (int)$r['code']);
        $depois = $this->estadoAgenda();
        self::assertCount(count($antes) + 1, $depois);
        $novos = array_values(array_filter($depois, static fn(array $row): bool => !in_array($row['id'], array_column($antes, 'id'), true)));
        self::assertCount(1, $novos);
        self::assertSame(self::A, (int)$novos[0]['estabelecimento_id']);
        self::assertSame(1, (int)$novos[0]['statu_id']);
        foreach ($extra as $campo => $id) {
            self::assertSame($id, (int)$novos[0][$campo]);
        }
    }

    #[DataProvider('camposVinculoAgenda')]
    public function testB14OrmRejeitaVinculoExterno(string $campo): void
    {
        $id = $this->vinculoAgenda($campo, self::B);
        $antes = $this->estadoAgenda();
        $e = $this->agenda->get(self::LOCAL);
        $e->set($campo, $id);
        // Testa RulesChecker, nao o filtro de mass assignment do formulario.
        self::assertFalse($this->agenda->save($e, ['associated' => []]));
        self::assertNotEmpty($e->getError($campo));
        self::assertSame($antes, $this->estadoAgenda());
    }

    public function testB15OrmNaoTransfereTitularidade(): void
    {
        $antes = $this->estadoAgenda();
        $e = $this->agenda->get(self::LOCAL);
        $e->set('estabelecimento_id', self::B);
        self::assertFalse($this->agenda->save($e, ['associated' => []]));
        self::assertNotEmpty($e->getError('estabelecimento_id'));
        self::assertSame($antes, $this->estadoAgenda());
    }

    public function testB16MassAssignmentProtegeCamposInternos(): void
    {
        $e = $this->agenda->newEmptyEntity();
        foreach (['id', 'estabelecimento_id', 'created', 'modified', 'estabelecimento', 'cliente', 'servico', 'status', 'profissional', 'local', 'convenio'] as $campo) {
            self::assertFalse($e->isAccessible($campo), 'Campo protegido: ' . $campo);
        }
    }

    public function testB17OrmPermiteVinculosPropriosEStatusGlobal(): void
    {
        $e = $this->agenda->get(self::LOCAL);
        foreach (['cliente_id', 'servico_id', 'profissional_id', 'local_id', 'convenio_id'] as $campo) {
            $e->set($campo, $this->vinculoAgenda($campo, self::A));
        }
        self::assertNotFalse($this->agenda->save($e, ['associated' => []]), json_encode($e->getErrors(), JSON_UNESCAPED_UNICODE));
        $gravado = $this->agenda->get(self::LOCAL);
        self::assertSame(self::A, (int)$gravado->estabelecimento_id);
        self::assertSame(1, (int)$gravado->statu_id);
        foreach (['cliente_id', 'servico_id', 'profissional_id', 'local_id', 'convenio_id'] as $campo) {
            self::assertSame((int)$e->get($campo), (int)$gravado->get($campo));
        }
    }

    public static function cadastrosComAtivacao(): array
    {
        $campos = ['profissional_id', 'servico_id', 'convenio_id', 'local_id', 'statu_id'];
        return array_combine($campos, array_map(static fn ($campo) => [$campo], $campos));
    }

    private function desativarVinculo(string $campo, int $id): void
    {
        $tabela = ([
            'profissional_id' => ['profissionais', 'profissionais'],
            'servico_id' => ['servicos', 'servicos'],
            'convenio_id' => ['convenios', 'convenios'],
            'local_id' => ['locais', 'locais'],
            'statu_id' => ['status', 'status'],
        ])[$campo][0];
        $this->bancoAgenda()->execute("UPDATE public.{$tabela} SET ativar = false WHERE id = :id", ['id' => $id]);
    }

    private function vinculoInativo(string $campo, bool $historico = false): int
    {
        $id = $this->vinculoAgenda($campo, self::A);
        if ($historico) {
            $this->bancoAgenda()->execute("UPDATE public.agendamentos SET {$campo} = :id WHERE id = :agenda",
                ['id' => $id, 'agenda' => self::LOCAL]);
        }
        $this->desativarVinculo($campo, $id);
        return $id;
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB28FuncaoNaoCriaComInativo(string $campo): void
    {
        $this->rejeitarFuncaoAgenda([$campo => $this->vinculoInativo($campo)]);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB29FuncaoNaoTrocaVinculoParaInativo(string $campo): void
    {
        $this->rejeitarFuncaoAgenda(['id' => self::LOCAL, $campo => $this->vinculoInativo($campo)]);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB30FuncaoNaoReagendaComInativoMesmoInicio(string $campo): void
    {
        $id = $this->vinculoInativo($campo, true);
        $this->rejeitarFuncaoAgenda(['id' => self::LOCAL, $campo => $id, 'titulo' => 'HOM006 Integridade A',
            'descricao' => null, 'fim' => '2030-06-10 10:00:00']);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB31FuncaoPermiteCorrigirObservacaoHistorica(string $campo): void
    {
        $id = $this->vinculoInativo($campo, true);
        $antes = array_column($this->estadoAgenda(), null, 'id');
        $r = $this->chamarFuncaoAgenda(['id' => self::LOCAL, $campo => $id,
            'titulo' => 'HOM006 Integridade A', 'descricao' => 'Observacao corrigida']);
        self::assertSame(1, (int)$r['code']);
        $depois = array_column($this->estadoAgenda(), null, 'id');
        self::assertSame('Observacao corrigida', $depois[self::LOCAL]['descricao']);
        unset($antes[self::LOCAL]['descricao'], $antes[self::LOCAL]['modified'],
            $depois[self::LOCAL]['descricao'], $depois[self::LOCAL]['modified']);
        self::assertSame($antes, $depois);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB32OrmNaoTrocaVinculoParaInativo(string $campo): void
    {
        $id = $this->vinculoInativo($campo);
        $antes = $this->estadoAgenda();
        $e = $this->agenda->get(self::LOCAL);
        $e->set($campo, $id);
        self::assertFalse($this->agenda->save($e, ['associated' => []]));
        self::assertNotEmpty($e->getError($campo));
        self::assertSame($antes, $this->estadoAgenda());
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB33OrmNaoReagendaComInativoMesmoInicio(string $campo): void
    {
        $this->vinculoInativo($campo, true);
        $antes = $this->estadoAgenda();
        $e = $this->agenda->get(self::LOCAL);
        $e->set('data_hora_fim', new \Cake\I18n\DateTime('2030-06-10 10:00:00'));
        self::assertFalse($this->agenda->save($e, ['associated' => []]));
        self::assertNotEmpty($e->getError($campo));
        self::assertSame($antes, $this->estadoAgenda());
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB34OrmPermiteCorrigirObservacaoHistorica(string $campo): void
    {
        $this->vinculoInativo($campo, true);
        $antes = array_column($this->estadoAgenda(), null, 'id');
        $e = $this->agenda->get(self::LOCAL);
        $e->set('descricao', 'Observacao corrigida');
        self::assertNotFalse($this->agenda->save($e, ['associated' => []]), json_encode($e->getErrors()));
        $depois = array_column($this->estadoAgenda(), null, 'id');
        self::assertSame('Observacao corrigida', $depois[self::LOCAL]['descricao']);
        unset($antes[self::LOCAL]['descricao'], $antes[self::LOCAL]['modified'],
            $depois[self::LOCAL]['descricao'], $depois[self::LOCAL]['modified']);
        self::assertSame($antes, $depois);
    }

    private function reativarVinculo(string $campo, int $id): void
    {
        $tabela = ['profissional_id' => 'profissionais', 'servico_id' => 'servicos',
            'convenio_id' => 'convenios', 'local_id' => 'locais', 'statu_id' => 'status'][$campo];
        $this->bancoAgenda()->execute("UPDATE public.{$tabela} SET ativar = true WHERE id = :id", ['id' => $id]);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB41FuncaoPermiteCadastroReativado(string $campo): void
    {
        $id = $this->vinculoInativo($campo);
        $this->reativarVinculo($campo, $id);
        $antes = array_column($this->estadoAgenda(), null, 'id');
        $r = $this->chamarFuncaoAgenda([$campo => $id]);
        self::assertSame(1, (int)$r['code']);
        $depois = array_column($this->estadoAgenda(), null, 'id');
        self::assertSame($antes, array_intersect_key($depois, $antes));
        $novos = array_values(array_diff_key($depois, $antes));
        self::assertCount(1, $novos);
        self::assertSame(self::A, (int)$novos[0]['estabelecimento_id']);
        self::assertSame($id, (int)$novos[0][$campo]);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB42FuncaoSubstituiVinculoHistoricoPorAtivo(string $campo): void
    {
        $this->vinculoInativo($campo, true);
        $ativo = $this->vinculoAgenda($campo, self::A);
        $antes = array_column($this->estadoAgenda(), null, 'id');
        $r = $this->chamarFuncaoAgenda(['id' => self::LOCAL, $campo => $ativo,
            'titulo' => 'HOM006 Integridade A', 'descricao' => null]);
        self::assertSame(1, (int)$r['code']);
        $depois = array_column($this->estadoAgenda(), null, 'id');
        self::assertSame($ativo, (int)$depois[self::LOCAL][$campo]);
        foreach ([$campo, 'modified'] as $chave) {
            unset($antes[self::LOCAL][$chave], $depois[self::LOCAL][$chave]);
        }
        self::assertSame($antes, $depois);
    }

    private function novoAgendamentoOrm(string $campo, int $id): \Cake\Datasource\EntityInterface
    {
        $e = $this->agenda->newEmptyEntity();
        $e->patch([
            'statu_id' => 1,
            'titulo' => 'HOM006 novo ORM',
            'data_hora_inicio' => new \Cake\I18n\DateTime('2030-06-10 11:00:00'),
            'data_hora_fim' => new \Cake\I18n\DateTime('2030-06-10 11:30:00'),
        ]);
        $e->set('estabelecimento_id', self::A);
        $e->set($campo, $id);
        self::assertSame(self::A, $e->get('estabelecimento_id'));
        self::assertSame($id, $e->get($campo));
        self::assertFalse($e->hasErrors());
        return $e;
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB43OrmNaoCriaComInativo(string $campo): void
    {
        $id = $this->vinculoInativo($campo);
        $antes = $this->estadoAgenda();
        $e = $this->novoAgendamentoOrm($campo, $id);
        self::assertFalse($this->agenda->save($e, ['associated' => []]));
        self::assertSame([
            $campo => ['ativacao_' . $campo => 'Cadastro inativo ou inválido.'],
        ], $e->getErrors(), 'A rejeição deve decorrer somente da regra de ativação.');
        self::assertSame($antes, $this->estadoAgenda());
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB44OrmPermiteCadastroReativado(string $campo): void
    {
        $id = $this->vinculoInativo($campo);
        $this->reativarVinculo($campo, $id);
        $antes = array_column($this->estadoAgenda(), null, 'id');
        $e = $this->novoAgendamentoOrm($campo, $id);
        self::assertNotFalse($this->agenda->save($e, ['associated' => []]), json_encode($e->getErrors()));
        $depois = array_column($this->estadoAgenda(), null, 'id');
        self::assertSame($antes, array_intersect_key($depois, $antes));
        $novos = array_values(array_diff_key($depois, $antes));
        self::assertCount(1, $novos);
        self::assertSame(self::A, (int)$novos[0]['estabelecimento_id']);
        self::assertSame($id, (int)$novos[0][$campo]);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB45OrmSubstituiVinculoHistoricoPorAtivo(string $campo): void
    {
        $this->vinculoInativo($campo, true);
        $ativo = $this->vinculoAgenda($campo, self::A);
        $antes = array_column($this->estadoAgenda(), null, 'id');
        $e = $this->agenda->get(self::LOCAL);
        $e->set($campo, $ativo);
        self::assertNotFalse($this->agenda->save($e, ['associated' => []]), json_encode($e->getErrors()));
        $depois = array_column($this->estadoAgenda(), null, 'id');
        self::assertSame($ativo, (int)$depois[self::LOCAL][$campo]);
        foreach ([$campo, 'modified'] as $chave) {
            unset($antes[self::LOCAL][$chave], $depois[self::LOCAL][$chave]);
        }
        self::assertSame($antes, $depois);
    }

    public static function usosFornecedor(): array
    {
        return ['novo' => ['novo'], 'troca de vinculo' => ['troca'], 'reagendamento historico' => ['reagendamento']];
    }

    private function fornecedorAgenda(string $modo): int
    {
        $forn = $this->profissional(self::A, 2);
        self::assertTrue((bool)$forn->ativar);
        $id = (int)$forn->id;
        if ($modo === 'reagendamento') {
            $this->bancoAgenda()->execute('UPDATE public.agendamentos SET profissional_id = :prof WHERE id = :agenda',
                ['prof' => $id, 'agenda' => self::LOCAL]);
        }
        return $id;
    }

    #[DataProvider('usosFornecedor')]
    public function testB56FuncaoNaoPermiteNovaUtilizacaoFornecedor(string $modo): void
    {
        $id = $this->fornecedorAgenda($modo);
        $dados = ['profissional_id' => $id];
        if ($modo !== 'novo') {
            $dados += ['id' => self::LOCAL, 'titulo' => 'HOM006 Integridade A', 'descricao' => null];
        }
        if ($modo === 'reagendamento') {
            $dados['fim'] = '2030-06-10 10:00:00';
        }
        $this->rejeitarFuncaoAgenda($dados);
    }

    #[DataProvider('usosFornecedor')]
    public function testB57OrmNaoPermiteNovaUtilizacaoFornecedor(string $modo): void
    {
        $id = $this->fornecedorAgenda($modo);
        $antes = $this->estadoAgenda();
        $e = $modo === 'novo' ? $this->novoAgendamentoOrm('profissional_id', $id) : $this->agenda->get(self::LOCAL);
        if ($modo === 'troca') {
            $e->set('profissional_id', $id);
        } elseif ($modo === 'reagendamento') {
            $e->set('data_hora_fim', new \Cake\I18n\DateTime('2030-06-10 10:00:00'));
        }
        self::assertSame(self::A, (int)$e->get('estabelecimento_id'));
        self::assertSame($id, (int)$e->get('profissional_id'));
        self::assertFalse($e->hasErrors());
        self::assertFalse($this->agenda->save($e, ['associated' => []]));
        self::assertSame(['profissional_id'], array_keys($e->getErrors()));
        self::assertNotEmpty($e->getError('profissional_id'));
        self::assertSame($antes, $this->estadoAgenda());
    }

    public static function camadasFornecedorHistorico(): array
    {
        return ['PostgreSQL' => [true], 'ORM' => [false]];
    }

    #[DataProvider('camadasFornecedorHistorico')]
    public function testB64PermiteCorrigirObservacaoFornecedorHistorico(bool $banco): void
    {
        $id = $this->fornecedorAgenda('reagendamento');
        $antes = array_column($this->estadoAgenda(), null, 'id');
        if ($banco) {
            $r = $this->chamarFuncaoAgenda(['id' => self::LOCAL, 'profissional_id' => $id,
                'titulo' => 'HOM006 Integridade A', 'descricao' => 'Observacao corrigida']);
            self::assertSame(1, (int)$r['code']);
        } else {
            $e = $this->agenda->get(self::LOCAL);
            $e->set('descricao', 'Observacao corrigida');
            self::assertNotFalse($this->agenda->save($e, ['associated' => []]), json_encode($e->getErrors()));
        }
        $depois = array_column($this->estadoAgenda(), null, 'id');
        self::assertSame('Observacao corrigida', $depois[self::LOCAL]['descricao']);
        foreach (['descricao', 'modified'] as $campo) {
            unset($antes[self::LOCAL][$campo], $depois[self::LOCAL][$campo]);
        }
        self::assertSame($antes, $depois);
    }

    #[DataProvider('camadasFornecedorHistorico')]
    public function testB65SubstituiFornecedorHistoricoPorProfissionalAtivo(bool $banco): void
    {
        $this->fornecedorAgenda('reagendamento');
        $id = (int)$this->profissional(self::A, 1)->id;
        $antes = array_column($this->estadoAgenda(), null, 'id');
        if ($banco) {
            $r = $this->chamarFuncaoAgenda(['id' => self::LOCAL, 'profissional_id' => $id,
                'titulo' => 'HOM006 Integridade A', 'descricao' => null]);
            self::assertSame(1, (int)$r['code']);
        } else {
            $e = $this->agenda->get(self::LOCAL);
            $e->set('profissional_id', $id);
            self::assertNotFalse($this->agenda->save($e, ['associated' => []]), json_encode($e->getErrors()));
        }
        $depois = array_column($this->estadoAgenda(), null, 'id');
        self::assertSame($id, (int)$depois[self::LOCAL]['profissional_id']);
        foreach (['profissional_id', 'modified'] as $campo) {
            unset($antes[self::LOCAL][$campo], $depois[self::LOCAL][$campo]);
        }
        self::assertSame($antes, $depois);
    }
}
