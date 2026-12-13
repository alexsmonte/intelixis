<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006c')]
class RegistrosHttpHom006Test extends Hom003Base
{
    use IntegrationTestTrait;

    private const ATOR = 9102;
    private const CRIADOR = 9101;
    private const OUTRA_CONTA = 9108;
    private const CAMPOS = ['estabelecimento_id', 'cliente_id', 'servico_id', 'statu_id', 'profissional_id', 'local_id', 'convenio_id', 'data_hora_inicio', 'data_hora_fim', 'descricao', 'titulo'];
    private int $local;
    private int $externo;
    private ?string $hostAnterior = null;

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        try {
            parent::setUp();
            // Ator explicito apenas para os dados de preparacao. Nenhum
            // contexto de usuario e deixado para a requisicao HTTP.
            $this->local = $this->criarAgenda(self::A, self::CRIADOR);
            $this->externo = $this->criarAgenda(self::B, self::OUTRA_CONTA);
            $this->contexto('');
        } catch (\Throwable $e) {
            $this->restaurarHost();
            throw $e;
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->restaurarHost();
        }
    }

    private function restaurarHost(): void
    {
        if ($this->hostAnterior === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $this->hostAnterior;
        }
    }

    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->getTableLocator()->get('Agendamentos')->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function contexto(string $usuario): void
    {
        $this->banco()->execute("SELECT set_config('intelixis.usuario_id', :usuario, true)", ['usuario' => $usuario]);
    }

    private function contextoAtual(): string
    {
        $row = $this->banco()->execute("SELECT COALESCE(current_setting('intelixis.usuario_id', true), '') AS ator")->fetch('assoc');
        return (string)$row['ator'];
    }

    private function criarAgenda(int $est, int $ator): int
    {
        $this->contexto((string)$ator);
        $row = $this->banco()->execute("INSERT INTO public.agendamentos
            (estabelecimento_id, statu_id, titulo, descricao, data_hora_inicio, data_hora_fim, created, modified)
            VALUES (:est, 1, 'HOM006 Auditoria HTTP', 'Preparacao', '2030-06-10 09:00:00', '2030-06-10 09:30:00', '2020-01-01', '2020-01-01') RETURNING id", ['est' => $est])->fetch('assoc');
        self::assertIsArray($row);
        return (int)$row['id'];
    }

    private function autenticar(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
        self::assertSame('', $this->contextoAtual(), 'Login nao deve deixar ator de auditoria na conexao.');
    }

    private function dados(array $extra = []): array
    {
        return array_replace([
            'id' => '', 'cliente_id' => null, 'servico_id' => null, 'statu_id' => 1,
            'profissional_id' => null, 'local_id' => null, 'convenio_id' => null,
            'titulo' => 'HOM006 Auditoria HTTP', 'descricao' => 'Operacao autenticada',
            'data_inicio' => '2030-06-10', 'hora_inicio' => '09:00', 'hora_fim' => '09:30',
            'liberado' => '1',
            // Tentativa de forjar a identidade da auditoria.
            'usuario_id' => self::OUTRA_CONTA,
        ], $extra);
    }

    private function enviar(string $url, array $data): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->enableCsrfToken();
        $this->post($url, $data);
    }

    private function agenda(int $id): array|false
    {
        return $this->banco()->execute('SELECT * FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc');
    }

    private function agendas(): array
    {
        return array_column($this->banco()->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc'), null, 'id');
    }

    private function historico(?int $id = null): array
    {
        return $id === null
            ? $this->banco()->execute('SELECT * FROM public.registros ORDER BY id')->fetchAll('assoc')
            : $this->banco()->execute('SELECT * FROM public.registros WHERE agendamento_id = :id ORDER BY id', ['id' => $id])->fetchAll('assoc');
    }

    private function conferir(array $registro, array $snapshot, string $operacao): void
    {
        self::assertSame(self::ATOR, (int)$registro['usuario_id'], 'Ator deve vir da identidade autenticada.');
        self::assertSame($operacao, $registro['operacao']);
        self::assertSame((int)$snapshot['id'], (int)$registro['agendamento_id']);
        foreach (self::CAMPOS as $campo) {
            self::assertSame($snapshot[$campo], $registro[$campo], $campo);
        }
    }

    private function conferirInclusao(): void
    {
        $antes = $this->agendas();
        $historico = $this->historico();
        $this->enviar('/agendamentos/novo', $this->dados());
        $this->assertResponseCode(200);
        $depois = $this->agendas();
        self::assertSame($antes, array_intersect_key($depois, $antes));
        $novos = array_values(array_diff_key($depois, $antes));
        self::assertCount(1, $novos, 'A gravacao HTTP deve persistir o agendamento.');
        self::assertSame(self::A, (int)$novos[0]['estabelecimento_id']);
        $r = $this->historico((int)$novos[0]['id']);
        self::assertCount(1, $r);
        $this->conferir($r[0], $novos[0], 'INSERT');
        self::assertCount(count($historico) + 1, $this->historico());
    }

    public function testC17NovoIdentificaUsuarioAutenticadoIgnorandoFormulario(): void
    {
        $this->autenticar();
        $this->conferirInclusao();
        self::assertSame('', $this->contextoAtual(), 'Ator nao deve permanecer na conexao apos a requisicao.');
    }

    public static function rotasEdicao(): array
    {
        return ['novo' => ['novo'], 'novo2' => ['novo2'], 'edit legado' => ['edit']];
    }

    #[DataProvider('rotasEdicao')]
    public function testC18EdicaoRegistraUsuarioAutenticado(string $rota): void
    {
        $this->autenticar();
        $antes = $this->historico($this->local);
        $externo = $this->historico($this->externo);
        self::assertCount(1, $antes);
        if ($rota === 'edit') {
            $this->enableCsrfToken();
            $this->post('/agendamentos/edit/' . $this->local, ['descricao' => 'Operacao autenticada', 'usuario_id' => self::OUTRA_CONTA]);
            $this->assertResponseCode(302);
        } else {
            $this->enviar('/agendamentos/' . $rota, $this->dados(['id' => $this->local]));
            $this->assertResponseCode(200);
        }
        $snapshot = $this->agenda($this->local);
        self::assertIsArray($snapshot);
        self::assertSame('Operacao autenticada', $snapshot['descricao']);
        $r = $this->historico($this->local);
        self::assertCount(2, $r);
        self::assertSame($antes[0], $r[0]);
        $this->conferir($r[1], $snapshot, 'UPDATE');
        self::assertSame($externo, $this->historico($this->externo));
        self::assertSame('', $this->contextoAtual());
    }

    /** Dados ficticios dentro da transacao protegida de Hom003Base. */
    private function pacientesI52(): array
    {
        $db = $this->banco();
        $ids = [];
        foreach ([['Nome Civil Atual', 'Nome Social Atual', '92988881111'],
                  ['Outro Nome Civil', 'Outro Nome Social', '92977772222']] as [$nome, $social, $celular]) {
            $ids[] = (int)$db->execute(
                "INSERT INTO public.clientes (estabelecimento_id, nome, nome_social, celular, sexo, created, modified)
                 VALUES (:est, :nome, :social, :celular, 'I', '2020-01-01', '2020-01-01') RETURNING id",
                ['est' => self::A, 'nome' => $nome, 'social' => $social, 'celular' => $celular]
            )->fetch('assoc')['id'];
        }
        $this->contexto((string)self::CRIADOR);
        try {
            $db->execute('UPDATE public.agendamentos SET cliente_id = :cliente, titulo = :titulo WHERE id = :id', [
                'cliente' => $ids[0], 'titulo' => 'Nome Historico - 92999990000', 'id' => $this->local,
            ]);
        } finally {
            $this->contexto('');
        }
        return $ids;
    }

    public static function rotasTituloI52(): array
    {
        return [
            'novo / mesmo paciente' => ['novo', false],
            'novo2 / mesmo paciente e movimento' => ['novo2', false],
            'edit legado / mesmo paciente' => ['edit', false],
            'novo / troca paciente' => ['novo', true],
            'novo2 / troca paciente' => ['novo2', true],
            'edit legado / troca paciente' => ['edit', true],
        ];
    }

    #[Group('hom006i52titulo')]
    #[DataProvider('rotasTituloI52')]
    public function testI52TituloRespeitaIdentidadePersistida(string $rota, bool $trocar): void
    {
        $ids = $this->pacientesI52();
        $cliente = $ids[(int)$trocar];
        $antes = $this->historico($this->local);
        $this->autenticar();
        $extra = ['cliente_id' => $cliente, 'titulo' => 'Titulo enviado pelo navegador',
            'statu_id' => 2, 'descricao' => 'Edicao I52'];
        if ($rota === 'edit') {
            $this->enableCsrfToken();
            $this->post('/agendamentos/edit/' . $this->local, $extra);
            $this->assertResponseCode(302);
        } else {
            $dados = $this->dados($extra + ['id' => $this->local, 'liberado' => '0']);
            if ($rota === 'novo2') {
                $dados['hora_inicio'] = '10:00';
                $dados['hora_fim'] = '10:45';
            }
            $this->enviar('/agendamentos/' . $rota, $dados);
            $json = $this->respostaLote();
            self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
        }
        $snapshot = $this->agenda($this->local);
        self::assertSame($cliente, (int)$snapshot['cliente_id']);
        self::assertSame(2, (int)$snapshot['statu_id']);
        self::assertSame('Edicao I52', $snapshot['descricao']);
        if ($rota === 'novo2') {
            self::assertSame('2030-06-10 10:45:00', $snapshot['data_hora_fim']);
        }
        self::assertSame($trocar ? 'Outro Nome Social - 92977772222' : 'Nome Historico - 92999990000', $snapshot['titulo']);
        $depois = $this->historico($this->local);
        self::assertCount(count($antes) + 1, $depois);
        self::assertSame($antes, array_slice($depois, 0, count($antes)));
        $this->conferir($depois[array_key_last($depois)], $snapshot, 'UPDATE');
    }

    #[Group('hom006i52titulo')]
    public function testI52EdicaoComRetornoERecorrenciaGeraTitulosNovos(): void
    {
        [$cliente] = $this->pacientesI52();
        $antes = $this->historico($this->local);
        $this->autenticar();
        $this->enviar('/agendamentos/novo', $this->dados([
            'id' => $this->local, 'cliente_id' => $cliente, 'statu_id' => 2, 'liberado' => '0',
            'retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'],
            'agenda_recorrente' => [
                ['data_inicio' => '2030-06-12', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'],
            ],
        ]));
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
        self::assertCount(3, $json['data']);
        self::assertSame($this->local, (int)$json['data'][0]['agendamento_id']);
        self::assertSame('Nome Historico - 92999990000', $this->agenda($this->local)['titulo']);
        $depois = $this->historico($this->local);
        self::assertCount(count($antes) + 1, $depois);
        self::assertSame($antes, array_slice($depois, 0, count($antes)));
        $this->conferir($depois[array_key_last($depois)], $this->agenda($this->local), 'UPDATE');
        foreach (array_slice($json['data'], 1) as $item) {
            $id = (int)$item['agendamento_id'];
            self::assertNotSame($this->local, $id);
            $snapshot = $this->agenda($id);
            self::assertSame($cliente, (int)$snapshot['cliente_id']);
            self::assertSame('Nome Social Atual - 92988881111', $snapshot['titulo']);
            $r = $this->historico($id);
            self::assertCount(1, $r);
            $this->conferir($r[0], $snapshot, 'INSERT');
        }
    }

    #[Group('hom006i52titulo')]
    public function testI52NovoPacienteUsaDadosAtuais(): void
    {
        [$cliente] = $this->pacientesI52();
        $this->autenticar();
        $this->enviar('/agendamentos/novo', $this->dados([
            'cliente_id' => $cliente, 'statu_id' => 2, 'liberado' => '0', 'titulo' => 'Titulo forjado',
        ]));
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null);
        $id = (int)$json['data'][0]['agendamento_id'];
        $snapshot = $this->agenda($id);
        self::assertSame('Nome Social Atual - 92988881111', $snapshot['titulo']);
        $this->conferir($this->historico($id)[0], $snapshot, 'INSERT');
    }

    #[Group('hom006i52titulo')]
    public function testI52AvulsoContinuaAceitandoTituloManual(): void
    {
        $this->autenticar();
        $this->enviar('/agendamentos/novo', $this->dados([
            'id' => $this->local, 'statu_id' => 2, 'liberado' => '0', 'titulo' => 'Avulso corrigido',
        ]));
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null);
        $snapshot = $this->agenda($this->local);
        self::assertNull($snapshot['cliente_id']);
        self::assertSame('Avulso corrigido', $snapshot['titulo']);
        $r = $this->historico($this->local);
        $this->conferir($r[array_key_last($r)], $snapshot, 'UPDATE');
    }

    public function testC19ExclusaoRegistraUsuarioAutenticado(): void
    {
        $this->autenticar();
        $snapshot = $this->agenda($this->local);
        self::assertIsArray($snapshot);
        $antes = $this->historico($this->local);
        $this->enviar('/agendamentos/delete/' . $this->local, ['usuario_id' => self::OUTRA_CONTA]);
        self::assertContains($this->_response->getStatusCode(), [200, 302, 204]);
        self::assertFalse($this->agenda($this->local));
        $r = $this->historico($this->local);
        self::assertCount(2, $r);
        self::assertSame($antes[0], $r[0]);
        $this->conferir($r[1], $snapshot, 'DELETE');
        self::assertSame('', $this->contextoAtual());
    }

    public function testC20IdentidadeAutenticadaPrevaleceSobreContextoAnterior(): void
    {
        $this->autenticar();
        // Simula contexto valido, mas pertencente a outro ator, ja existente
        // na transacao externa de teste. Nao deve ser usado pela requisicao.
        $this->contexto((string)self::OUTRA_CONTA);
        try {
            $this->conferirInclusao();
        } finally {
            $this->contexto('');
        }
    }

    public static function operacoesNegadas(): array
    {
        return ['edicao externa' => ['externo', 404], 'exclusao externa' => ['delete', 404], 'fornecedor' => ['fornecedor', 422]];
    }

    #[DataProvider('operacoesNegadas')]
    public function testC21OperacaoNegadaNaoGeraHistorico(string $tipo, int $codigo): void
    {
        $this->autenticar();
        $antes = $this->agendas();
        $historico = $this->historico();
        if ($tipo === 'externo') {
            $this->enviar('/agendamentos/novo', $this->dados(['id' => $this->externo]));
        } elseif ($tipo === 'delete') {
            $this->enviar('/agendamentos/delete/' . $this->externo, ['usuario_id' => self::OUTRA_CONTA]);
        } else {
            $id = (int)$this->profissional(self::A, 2)->id;
            $this->enviar('/agendamentos/novo', $this->dados(['profissional_id' => $id]));
        }
        $this->assertResponseCode($codigo);
        self::assertSame($antes, $this->agendas());
        self::assertSame($historico, $this->historico());
        self::assertSame('', $this->contextoAtual());
    }

    public function testC22RequisicaoAnonimaNaoGeraHistorico(): void
    {
        $antes = $this->agendas();
        $historico = $this->historico();
        $this->enableCsrfToken();
        $this->post('/agendamentos/novo', $this->dados());
        self::assertContains($this->_response->getStatusCode(), [302, 401, 403]);
        self::assertSame($antes, $this->agendas());
        self::assertSame($historico, $this->historico());
        self::assertSame('', $this->contextoAtual());
    }

    private function conferirFlagLiberacao(int $id, array $esperados): void
    {
        $rows = $this->banco()->execute('SELECT liberado::int AS flag FROM public.registros WHERE agendamento_id = :id ORDER BY id',
            ['id' => $id])->fetchAll('assoc');
        self::assertSame($esperados, array_map('intval', array_column($rows, 'flag')));
    }

    public function testC26NovoComLiberacaoRegistraFlagEAtor(): void
    {
        $this->autenticar();
        $antes = $this->agendas();
        $this->conferirInclusao();
        $novos = array_values(array_diff_key($this->agendas(), $antes));
        self::assertCount(1, $novos);
        $this->conferirFlagLiberacao((int)$novos[0]['id'], [1]);
        self::assertSame('', $this->contextoAtual());
    }

    public static function rotasLiberacao(): array
    {
        return ['novo' => ['novo', 1], 'novo2' => ['novo2', 0], 'edit legado' => ['edit', 0]];
    }

    #[DataProvider('rotasLiberacao')]
    public function testC27EdicaoRegistraLiberacaoSomenteNaRotaAutorizada(string $rota, int $esperado): void
    {
        $this->autenticar();
        $antes = $this->historico($this->local);
        if ($rota === 'edit') {
            $this->enableCsrfToken();
            $this->post('/agendamentos/edit/' . $this->local, ['descricao' => 'Operacao autenticada', 'liberado' => '1']);
            $this->assertResponseCode(302);
        } else {
            $this->enviar('/agendamentos/' . $rota, $this->dados(['id' => $this->local, 'liberado' => '1']));
            $this->assertResponseCode(200);
        }
        $snapshot = $this->agenda($this->local);
        self::assertIsArray($snapshot);
        self::assertSame('Operacao autenticada', $snapshot['descricao']);
        $r = $this->historico($this->local);
        self::assertCount(2, $r);
        self::assertSame($antes[0], $r[0]);
        $this->conferir($r[1], $snapshot, 'UPDATE');
        $this->conferirFlagLiberacao($this->local, [0, $esperado]);
        self::assertSame('', $this->contextoAtual());
    }

    public function testC28ExclusaoIgnoraLiberacaoEnviadaNoFormulario(): void
    {
        $this->autenticar();
        $snapshot = $this->agenda($this->local);
        self::assertIsArray($snapshot);
        $antes = $this->historico($this->local);
        $this->enviar('/agendamentos/delete/' . $this->local, ['liberado' => '1']);
        self::assertContains($this->_response->getStatusCode(), [200, 302, 204]);
        self::assertFalse($this->agenda($this->local));
        $r = $this->historico($this->local);
        self::assertCount(2, $r);
        self::assertSame($antes[0], $r[0]);
        $this->conferir($r[1], $snapshot, 'DELETE');
        $this->conferirFlagLiberacao($this->local, [0, 0]);
    }

    private function dadosLote(bool $editar): array
    {
        return $this->dados([
            'id' => $editar ? $this->local : '',
            'retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'],
            'agenda_recorrente' => [
                ['data_inicio' => '2030-06-12', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'],
                ['data_inicio' => '2030-06-13', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'],
            ],
        ]);
    }

    private function respostaLote(): array
    {
        $this->assertResponseCode(200);
        self::assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        return $json;
    }

    private function provocarFalhaAuditoria(string $dia): void
    {
        // DDL exclusivamente no banco protegido por Hom003Base, dentro da
        // TransactionStrategy. A restricao desaparece no rollback do teste.
        // A falha ocorre na auditoria da etapa escolhida, nao na disponibilidade.
        self::assertContains($dia, ['2030-06-10', '2030-06-11', '2030-06-13']);
        $this->banco()->execute("ALTER TABLE public.registros ADD CONSTRAINT hom006_c7_falha
            CHECK (NOT (estabelecimento_id = 9111 AND data_hora_inicio = TIMESTAMP '{$dia} 09:00:00')) NOT VALID");
    }

    public static function falhasLote(): array
    {
        return [
            'inclusao / principal' => [false, '2030-06-10'],
            'inclusao / retorno' => [false, '2030-06-11'],
            'inclusao / segunda recorrencia' => [false, '2030-06-13'],
            'edicao / retorno' => [true, '2030-06-11'],
            'edicao / segunda recorrencia' => [true, '2030-06-13'],
        ];
    }

    #[DataProvider('falhasLote')]
    public function testC29FalhaNoLoteDesfazAgendaEHistorico(bool $editar, string $dia): void
    {
        $this->autenticar();
        $antes = ['agenda' => $this->agendas(), 'historico' => $this->historico()];
        $this->provocarFalhaAuditoria($dia);
        $this->enviar('/agendamentos/novo', $this->dadosLote($editar));
        $json = $this->respostaLote();
        self::assertFalse($json['success'] ?? null);
        self::assertSame(0, (int)($json['error_code'] ?? -1));
        self::assertSame('Não foi possível salvar o agendamento.', $json['message'] ?? null);
        self::assertSame('', $this->contextoAtual());
        self::assertTrue($this->banco()->inTransaction(), 'A transacao externa do teste deve permanecer utilizavel.');
        self::assertSame($antes, ['agenda' => $this->agendas(), 'historico' => $this->historico()],
            'O lote deve desfazer todas as gravacoes, inclusive a edicao do principal e seus registros de auditoria.');
    }

    public static function lotesValidos(): array
    {
        return ['inclusao' => [false], 'edicao' => [true]];
    }

    #[DataProvider('lotesValidos')]
    public function testC30LoteValidoGravaTodasAsEtapasEAuditoria(bool $editar): void
    {
        $this->autenticar();
        $antes = $this->agendas();
        $historico = $this->historico();
        $this->enviar('/agendamentos/novo', $this->dadosLote($editar));
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
        self::assertIsArray($json['data'] ?? null);
        self::assertCount(4, $json['data']);
        $depois = $this->agendas();
        $novos = array_diff_key($depois, $antes);
        self::assertCount($editar ? 3 : 4, $novos);
        $inalterados = $antes;
        if ($editar) {
            unset($inalterados[$this->local]);
        }
        self::assertSame($inalterados, array_intersect_key($depois, $inalterados));
        $etapas = $novos;
        if ($editar) {
            self::assertArrayHasKey($this->local, $depois);
            self::assertSame('Operacao autenticada', $depois[$this->local]['descricao']);
            $etapas[$this->local] = $depois[$this->local];
        }
        $r = $this->historico();
        self::assertCount(count($historico) + 4, $r);
        self::assertSame($historico, array_slice($r, 0, count($historico)));
        $novosRegistros = array_slice($r, count($historico));
        $datas = [];
        foreach ($novosRegistros as $i => $registro) {
            $id = (int)$registro['agendamento_id'];
            self::assertArrayHasKey($id, $etapas);
            $snapshot = $etapas[$id];
            unset($etapas[$id]);
            self::assertSame(self::A, (int)$snapshot['estabelecimento_id']);
            self::assertSame('Operacao autenticada', $snapshot['descricao']);
            $this->conferir($registro, $snapshot, $editar && $i === 0 ? 'UPDATE' : 'INSERT');
            $this->conferirFlagLiberacao($id, $editar && $i === 0 ? [0, 1] : [1]);
            $datas[] = substr((string)$snapshot['data_hora_inicio'], 0, 10);
        }
        self::assertSame([], $etapas);
        self::assertSame(['2030-06-10', '2030-06-11', '2030-06-12', '2030-06-13'], $datas);
        self::assertSame('', $this->contextoAtual());
    }

    /** Programacao sintetica, somente na transacao protegida de Hom003Base. */
    private function prepararDisponibilidadeC7(int $est = self::A, string $inicio = '09:00', string $fim = '11:00'): int
    {
        $db = $this->banco();
        $prof = (int)$this->profissional($est)->id;
        $db->execute('UPDATE public.estabelecimentos SET intervalo_atendimento = 30, habilitar_programacao = true WHERE id = :est', ['est' => $est]);
        // Programacao geral: segunda a quinta, dias 10 a 13/06/2030.
        foreach ([2, 3, 4, 5] as $dia) {
            $db->execute('INSERT INTO public.periodos (estabelecimento_id, cadeia_id, dia_semana, status, data_hora_inicio, data_hora_fim)
                VALUES (:est, 1, :dia, true, :inicio, :fim)', [
                'est' => $est, 'dia' => $dia,
                'inicio' => '2030-06-10 ' . $inicio . ':00',
                'fim' => '2030-06-10 ' . $fim . ':00',
            ]);
        }
        return $prof;
    }

    private function consultarDisponibilidadeC7(int $est, int $prof, string $dia = '2030-06-10'): array
    {
        $db = $this->banco();
        try {
            // Savepoint para uma falha do motor nao abortar a transacao da fixture.
            $rows = $db->transactional(fn () => $db->execute(
                'SELECT * FROM public.fn_horarios_disponiveis(CAST(:est AS integer), CAST(:prof AS integer), NULL::integer, NULL::integer, NULL::integer, CAST(:inicio AS date), CAST(:fim AS date)) ORDER BY horario_inicio',
                ['est' => $est, 'prof' => $prof, 'inicio' => $dia, 'fim' => $dia]
            )->fetchAll('assoc'));
        } catch (\Throwable $e) {
            self::fail('Consulta de disponibilidade deveria funcionar na mesma transacao: ' . $e->getMessage());
        }
        self::assertTrue($db->inTransaction());
        self::assertIsArray($rows);
        foreach ($rows as $row) {
            self::assertSame($dia, (string)$row['dia']);
        }
        return array_column($rows, 'horario_inicio');
    }

    /** E8: prepara uma agenda propria com profissional ativo, dentro da fixture. */
    private function prepararEdicaoE8Http(): int
    {
        $prof = $this->prepararDisponibilidadeC7();
        $db = $this->banco();
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        \App\Service\ContextoAuditoria::executar($db, self::CRIADOR, fn () => $db->execute(
            'UPDATE public.agendamentos SET profissional_id = :prof WHERE id = :id',
            ['prof' => $prof, 'id' => $this->local]
        ));
        return $prof;
    }

    private function statusE8Http(bool $ocupa): int
    {
        $row = $this->banco()->execute('INSERT INTO public.status (estabelecimento_id, nome, ativar, ocupa_horario)
            VALUES (:est, :nome, true, CAST(:ocupa AS boolean)) RETURNING id',
            ['est' => self::A, 'nome' => $this->nome(), 'ocupa' => $ocupa ? 'true' : 'false'])->fetch('assoc');
        self::assertGreaterThan(0, (int)$row['id']);
        return (int)$row['id'];
    }

    private function prepararStatusE8Http(int $status): void
    {
        $db = $this->banco();
        \App\Service\ContextoAuditoria::executar($db, self::CRIADOR, fn () => $db->execute(
            'UPDATE public.agendamentos SET statu_id = :status WHERE id = :id',
            ['status' => $status, 'id' => $this->local]
        ));
    }

    private function ocuparE8Http(int $prof): void
    {
        $db = $this->banco();
        \App\Service\ContextoAuditoria::executar($db, self::CRIADOR, fn () => $db->execute(
            "INSERT INTO public.agendamentos (estabelecimento_id, profissional_id, statu_id, titulo, data_hora_inicio, data_hora_fim)
             VALUES (:est, :prof, 1, 'HOM006 E8 ocupacao', '2030-06-10 09:00:00', '2030-06-10 09:30:00')",
            ['est' => self::A, 'prof' => $prof]
        ));
    }

    private function estadoE8Http(): array
    {
        return ['agenda' => $this->agendas(), 'historico' => $this->historico()];
    }

    /** As rotas JSON recebem o formulario completo; edit preserva os campos omitidos. */
    private function enviarEdicaoE8Http(string $rota, array $extra, bool $liberado = false, bool $fimCalculado = false): void
    {
        $anterior = $this->agenda($this->local);
        self::assertIsArray($anterior);
        if ($rota === 'edit') {
            $this->enableCsrfToken();
            $this->post('/agendamentos/edit/' . $this->local, $extra + ['liberado' => $liberado ? '1' : '0']);
            return;
        }
        $dados = $this->dados(array_intersect_key($anterior, array_flip(self::CAMPOS)));
        unset($dados['estabelecimento_id'], $dados['data_hora_inicio'], $dados['data_hora_fim']);
        $dados['id'] = $this->local;
        $dados['liberado'] = $liberado ? '1' : '0';
        foreach (['inicio', 'fim'] as $parte) {
            $campo = 'data_hora_' . $parte;
            $valor = $extra[$campo] ?? $anterior[$campo];
            $dados['data_' . $parte] = substr($valor, 0, 10);
            $dados['hora_' . $parte] = substr($valor, 11, 5);
            unset($extra[$campo]);
        }
        if ($fimCalculado) {
            unset($dados['data_fim'], $dados['hora_fim']);
        }
        $this->enviar('/agendamentos/' . $rota, array_replace($dados, $extra));
    }

    private function conferirNegadaE8Http(string $rota, array $antes, int $codigo): void
    {
        self::assertSame($antes, $this->estadoE8Http(), 'Operacao negada nao altera agenda nem auditoria.');
        if ($rota === 'edit') {
            self::assertContains($this->_response->getStatusCode(), [200, 422]);
        } elseif ($codigo === 2) {
            $json = $this->respostaLote();
            self::assertFalse($json['success'] ?? null);
            self::assertSame(2, (int)($json['error_code'] ?? -1));
        } else {
            self::assertContains($this->_response->getStatusCode(), [200, 422]);
            self::assertSame('application/json', $this->_response->getType());
            $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            self::assertFalse($json['success'] ?? null);
            if ($this->_response->getStatusCode() === 200) {
                self::assertSame(0, (int)($json['error_code'] ?? -1));
            }
        }
        self::assertSame('', $this->contextoAtual());
    }

    private function conferirEdicaoE8Http(string $rota, array $antes, array $campos, bool $liberado = false): void
    {
        if ($rota === 'edit') {
            $this->assertResponseCode(302);
        } else {
            $json = $this->respostaLote();
            self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
            self::assertCount(1, $json['data']);
            self::assertSame($this->local, (int)$json['data'][0]['agendamento_id']);
        }
        $depois = $this->estadoE8Http();
        $snapshot = $depois['agenda'][$this->local];
        $esperado = array_replace($antes['agenda'][$this->local], $campos);
        foreach (self::CAMPOS as $campo) {
            $valor = $esperado[$campo];
            self::assertSame($valor, is_int($valor) ? (int)$snapshot[$campo] : $snapshot[$campo], $campo);
        }
        unset($antes['agenda'][$this->local], $depois['agenda'][$this->local]);
        self::assertSame($antes['agenda'], $depois['agenda']);
        self::assertCount(count($antes['historico']) + 1, $depois['historico']);
        self::assertSame($antes['historico'], array_slice($depois['historico'], 0, count($antes['historico'])));
        $registro = $depois['historico'][array_key_last($depois['historico'])];
        $this->conferir($registro, $snapshot, 'UPDATE');
        self::assertSame($liberado, $registro['liberado']);
        self::assertSame('', $this->contextoAtual());
    }

    public static function rotasConflitoE8Http(): array
    {
        $casos = [];
        foreach (['novo', 'novo2', 'edit'] as $rota) {
            foreach ([false, true] as $liberado) {
                $casos[$rota . ' / ' . ($liberado ? 'liberado' : 'normal')] = [$rota, $liberado];
            }
        }
        return $casos;
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasConflitoE8Http')]
    public function testE8HttpTrocaProfissionalOcupado(string $rota, bool $liberado): void
    {
        $this->prepararEdicaoE8Http();
        $destino = (int)$this->profissional(self::A)->id;
        $this->ocuparE8Http($destino);
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $campos = ['profissional_id' => $destino];
        $this->enviarEdicaoE8Http($rota, $campos, $liberado);
        if ($rota === 'novo' && $liberado) {
            $this->conferirEdicaoE8Http($rota, $antes, $campos, true);
        } else {
            $this->conferirNegadaE8Http($rota, $antes, 2);
        }
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasEdicao')]
    public function testE8HttpTrocaServicoDesconsideraProprioId(string $rota): void
    {
        $this->prepararEdicaoE8Http();
        $servico = (int)$this->servico(self::A)->id;
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $campos = ['servico_id' => $servico];
        $this->enviarEdicaoE8Http($rota, $campos);
        $this->conferirEdicaoE8Http($rota, $antes, $campos);
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasEdicao')]
    public function testE8HttpRestauracaoComHorarioOcupado(string $rota): void
    {
        $prof = $this->prepararEdicaoE8Http();
        $this->prepararStatusE8Http($this->statusE8Http(false));
        $this->ocuparE8Http($prof);
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $this->enviarEdicaoE8Http($rota, ['statu_id' => 1]);
        $this->conferirNegadaE8Http($rota, $antes, 2);
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasEdicao')]
    public function testE8HttpCancelarMesmoComHorarioOcupado(string $rota): void
    {
        $prof = $this->prepararEdicaoE8Http();
        $this->ocuparE8Http($prof);
        $livre = $this->statusE8Http(false);
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $campos = ['statu_id' => $livre];
        $this->enviarEdicaoE8Http($rota, $campos);
        $this->conferirEdicaoE8Http($rota, $antes, $campos);
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasConflitoE8Http')]
    public function testE8HttpRestauracaoNaoReutilizaInativo(string $rota, bool $liberado): void
    {
        $prof = $this->prepararEdicaoE8Http();
        $this->prepararStatusE8Http($this->statusE8Http(false));
        $this->banco()->execute('UPDATE public.profissionais SET ativar = false WHERE id = :id', ['id' => $prof]);
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $this->enviarEdicaoE8Http($rota, ['statu_id' => 1], $liberado);
        $this->conferirNegadaE8Http($rota, $antes, 0);
    }

    public static function rotasJsonE8Http(): array
    {
        return ['novo' => ['novo'], 'novo2' => ['novo2']];
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasJsonE8Http')]
    public function testE8HttpFimCalculadoIgualPreservaHistorico(string $rota): void
    {
        $prof = $this->prepararEdicaoE8Http();
        $this->banco()->execute('UPDATE public.profissionais SET ativar = false WHERE id = :id', ['id' => $prof]);
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $campos = ['descricao' => 'Correcao historica E8'];
        $this->enviarEdicaoE8Http($rota, $campos, false, true);
        $this->conferirEdicaoE8Http($rota, $antes, $campos);
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasJsonE8Http')]
    public function testE8HttpNovoStatusLivreEmHorarioOcupado(string $rota): void
    {
        $prof = $this->prepararEdicaoE8Http();
        $livre = $this->statusE8Http(false);
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $this->enviar('/agendamentos/' . $rota, $this->dados([
            'profissional_id' => $prof, 'statu_id' => $livre, 'liberado' => '0',
        ]));
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
        self::assertCount(1, $json['data']);
        $depois = $this->estadoE8Http();
        self::assertSame($antes['agenda'], array_intersect_key($depois['agenda'], $antes['agenda']));
        $novos = array_values(array_diff_key($depois['agenda'], $antes['agenda']));
        self::assertCount(1, $novos);
        self::assertSame($prof, (int)$novos[0]['profissional_id']);
        self::assertSame($livre, (int)$novos[0]['statu_id']);
        self::assertSame((int)$novos[0]['id'], (int)$json['data'][0]['agendamento_id']);
        self::assertCount(count($antes['historico']) + 1, $depois['historico']);
        self::assertSame($antes['historico'], array_slice($depois['historico'], 0, count($antes['historico'])));
        $registro = $depois['historico'][array_key_last($depois['historico'])];
        $this->conferir($registro, $novos[0], 'INSERT');
        self::assertFalse($registro['liberado']);
        self::assertSame('', $this->contextoAtual());
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasEdicao')]
    public function testE8HttpStatusLivrePodeAlterarIntervalo(string $rota): void
    {
        $this->prepararEdicaoE8Http();
        $livre = $this->statusE8Http(false);
        $this->prepararStatusE8Http($livre);
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $campos = ['data_hora_inicio' => '2030-06-10 18:00:00', 'data_hora_fim' => '2030-06-10 18:30:00'];
        $this->enviarEdicaoE8Http($rota, $campos);
        $this->conferirEdicaoE8Http($rota, $antes, $campos);
    }

    #[Group('hom006e8')]
    #[Group('hom006e8http')]
    #[DataProvider('rotasEdicao')]
    public function testE8HttpCorrecaoAdministrativaPreservaConflitoExistente(string $rota): void
    {
        $prof = $this->prepararEdicaoE8Http();
        $this->ocuparE8Http($prof);
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $campos = ['descricao' => 'Correcao sem nova reserva E8'];
        $this->enviarEdicaoE8Http($rota, $campos);
        $this->conferirEdicaoE8Http($rota, $antes, $campos);
    }

    #[Group('hom006e91http')]
    #[DataProvider('rotasJsonE8Http')]
    public function testE91HttpInclusaoComInicioLivreETerminoSobreposto(string $rota): void
    {
        $prof = $this->prepararEdicaoE8Http();
        // O agendamento existente ocupa 09:00-09:30. Expandir a abertura
        // para testar inicio manual anterior, sem modificar a reserva existente.
        $db = $this->banco();
        $db->execute("UPDATE public.periodos SET data_hora_inicio = '2030-06-10 08:00:00'
            WHERE estabelecimento_id = :est AND cadeia_id = 1 AND dia_semana = 2
            AND num_nonnulls(profissional_id, servico_id, local_id, convenio_id) = 0", ['est' => self::A]);
        $serv = (int)$this->servico(self::A, ['duracao' => '60'])->id;
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $dados = $this->dados(['profissional_id' => $prof, 'servico_id' => $serv, 'hora_inicio' => '08:45', 'liberado' => '0']);
        unset($dados['hora_fim']);
        $this->enviar('/agendamentos/' . $rota, $dados);
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
        self::assertCount(1, $json['data']);
        $depois = $this->estadoE8Http();
        self::assertSame($antes['agenda'], array_intersect_key($depois['agenda'], $antes['agenda']));
        $novos = array_values(array_diff_key($depois['agenda'], $antes['agenda']));
        self::assertCount(1, $novos);
        $novo = $novos[0];
        self::assertSame((int)$novo['id'], (int)$json['data'][0]['agendamento_id']);
        self::assertSame(self::A, (int)$novo['estabelecimento_id']);
        self::assertSame($prof, (int)$novo['profissional_id']);
        self::assertSame($serv, (int)$novo['servico_id']);
        self::assertSame('2030-06-10 08:45:00', $novo['data_hora_inicio']);
        self::assertSame('2030-06-10 09:45:00', $novo['data_hora_fim']);
        self::assertCount(count($antes['historico']) + 1, $depois['historico']);
        self::assertSame($antes['historico'], array_slice($depois['historico'], 0, count($antes['historico'])));
        $registro = $depois['historico'][array_key_last($depois['historico'])];
        $this->conferir($registro, $novo, 'INSERT');
        self::assertFalse($registro['liberado']);
        self::assertSame('', $this->contextoAtual());
        // A ocupacao gravada impede novo inicio ate 09:45, mas nao muda a grade.
        self::assertSame(['08:00', '08:30', '10:00', '10:30'], $this->consultarDisponibilidadeC7(self::A, $prof));
        $this->enviar('/agendamentos/' . $rota, $this->dados(['profissional_id' => $prof, 'liberado' => '0']));
        $this->conferirNegadaE8Http($rota, $depois, 2);
    }

    #[Group('hom006e91http')]
    #[DataProvider('rotasEdicao')]
    public function testE91HttpEdicaoPodeTerminarAposExpediente(string $rota): void
    {
        $this->prepararEdicaoE8Http();
        $this->autenticar();
        $antes = $this->estadoE8Http();
        $campos = ['data_hora_inicio' => '2030-06-10 10:30:00', 'data_hora_fim' => '2030-06-10 11:30:00'];
        $this->enviarEdicaoE8Http($rota, $campos);
        $this->conferirEdicaoE8Http($rota, $antes, $campos);
    }

    public function testC31ConsultaInicialDisponibilidadeTemHorariosReais(): void
    {
        $prof = $this->prepararDisponibilidadeC7();
        self::assertSame(['09:00', '09:30', '10:00', '10:30'], $this->consultarDisponibilidadeC7(self::A, $prof));
    }

    public function testC32ConsultasSucessivasNaoReutilizamDadosDeOutroEstabelecimento(): void
    {
        $profA = $this->prepararDisponibilidadeC7();
        $profB = $this->prepararDisponibilidadeC7(self::B, '13:00', '14:00');
        self::assertSame(['09:00', '09:30', '10:00', '10:30'], $this->consultarDisponibilidadeC7(self::A, $profA));
        self::assertSame(['13:00', '13:30'], $this->consultarDisponibilidadeC7(self::B, $profB, '2030-06-11'));
        self::assertSame(['09:00', '09:30', '10:00', '10:30'], $this->consultarDisponibilidadeC7(self::A, $profA));
    }

    public function testC33NovaConsultaEnxergaGravacaoNaMesmaTransacao(): void
    {
        $prof = $this->prepararDisponibilidadeC7();
        self::assertSame(['09:00', '09:30', '10:00', '10:30'], $this->consultarDisponibilidadeC7(self::A, $prof));
        $db = $this->banco();
        $id = \App\Service\ContextoAuditoria::executar($db, self::ATOR, fn () => $db->execute(
            "INSERT INTO public.agendamentos (estabelecimento_id, profissional_id, statu_id, titulo, data_hora_inicio, data_hora_fim)
             VALUES (:est, :prof, 1, 'HOM006 C7 disponibilidade', '2030-06-10 09:00:00', '2030-06-10 09:30:00') RETURNING id",
            ['est' => self::A, 'prof' => $prof]
        )->fetch('assoc'));
        self::assertIsArray($id);
        self::assertCount(1, $this->historico((int)$id['id']));
        self::assertSame(['09:30', '10:00', '10:30'], $this->consultarDisponibilidadeC7(self::A, $prof));
    }

    public function testC34AgendamentoUnicoSemLiberacaoFunciona(): void
    {
        $prof = $this->prepararDisponibilidadeC7();
        $this->autenticar();
        $antes = $this->agendas();
        $historico = $this->historico();
        $this->enviar('/agendamentos/novo', $this->dados(['profissional_id' => $prof, 'liberado' => '0']));
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
        self::assertCount(1, $json['data']);
        $depois = $this->agendas();
        self::assertSame($antes, array_intersect_key($depois, $antes));
        $novos = array_values(array_diff_key($depois, $antes));
        self::assertCount(1, $novos);
        $r = $this->historico((int)$novos[0]['id']);
        self::assertCount(1, $r);
        $this->conferir($r[0], $novos[0], 'INSERT');
        $this->conferirFlagLiberacao((int)$novos[0]['id'], [0]);
        self::assertCount(count($historico) + 1, $this->historico());
        self::assertSame('', $this->contextoAtual());
    }

    #[Group('hom006g6lote')]
    #[DataProvider('quantidadesLoteG6')]
    public function testG6LimiteRecorrenciasNaGravacao(int $quantidade): void
    {
        $prof = $this->prepararDisponibilidadeC7();
        $this->autenticar();
        $antes = $this->agendas();
        $historico = $this->historico();
        $recorrencias = [];
        $ancora = new \DateTimeImmutable('2030-06-10');
        for ($i = 1; $i <= $quantidade; ++$i) {
            $recorrencias[] = [
                'data_inicio' => $ancora->modify('+' . $i . ' weeks')->format('Y-m-d'),
                'hora_inicio' => '09:00',
            ];
        }
        $this->enviar('/agendamentos/novo', $this->dados([
            'profissional_id' => $prof, 'liberado' => '0',
            'agenda_recorrente' => $recorrencias,
        ]));
        $json = $this->respostaLote();
        if ($quantidade > 52) {
            self::assertFalse($json['success'] ?? null);
            self::assertSame('Informe de 1 a 52 recorrências.', $json['errors']['agenda_recorrente']['limite'] ?? null);
            self::assertSame($antes, $this->agendas());
            self::assertSame($historico, $this->historico());
        } else {
            self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
            self::assertCount(53, $json['data']);
            $depois = $this->agendas();
            self::assertSame($antes, array_intersect_key($depois, $antes));
            $novos = array_diff_key($depois, $antes);
            self::assertCount(53, $novos);
            $registros = $this->historico();
            self::assertCount(count($historico) + 53, $registros);
            self::assertSame($historico, array_slice($registros, 0, count($historico)));
            foreach (array_slice($registros, count($historico)) as $registro) {
                $id = (int)$registro['agendamento_id'];
                self::assertArrayHasKey($id, $novos);
                $this->conferir($registro, $novos[$id], 'INSERT');
                $this->conferirFlagLiberacao($id, [0]);
                unset($novos[$id]);
            }
            self::assertSame([], $novos);
            $esperados = array_merge(['2030-06-10'], array_column($recorrencias, 'data_inicio'));
            self::assertSame($esperados, array_map(static fn ($item) => substr($item['inicio'], 0, 10), $json['data']));
        }
        self::assertSame('', $this->contextoAtual());
    }

    public static function quantidadesLoteG6(): array
    {
        return ['52 permitidas' => [52], '53 rejeitadas' => [53]];
    }

    #[Group('hom006g6lote')]
    public function testG6SugestoesSemFimAtravessamMeiaNoite(): void
    {
        $prof = $this->prepararDisponibilidadeC7(self::A, '23:00', '23:59');
        $this->autenticar();
        $antes = $this->agendas();
        $historico = $this->historico();
        $this->enviar('/agendamentos/novo', $this->dados([
            'profissional_id' => $prof, 'liberado' => '0',
            'hora_inicio' => '23:00', 'hora_fim' => '23:30',
            'retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '23:30'],
            'agenda_recorrente' => [
                ['data_inicio' => '2030-06-12', 'hora_inicio' => '23:30'],
            ],
        ]));
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
        self::assertCount(3, $json['data']);
        self::assertSame(['2030-06-10 23:30:00', '2030-06-12 00:00:00', '2030-06-13 00:00:00'], array_column($json['data'], 'fim'));
        $depois = $this->agendas();
        self::assertSame($antes, array_intersect_key($depois, $antes));
        $novos = array_diff_key($depois, $antes);
        self::assertCount(3, $novos);
        $registros = $this->historico();
        self::assertSame($historico, array_slice($registros, 0, count($historico)));
        self::assertCount(count($historico) + 3, $registros);
        foreach (array_slice($registros, count($historico)) as $i => $registro) {
            $id = (int)$registro['agendamento_id'];
            self::assertArrayHasKey($id, $novos);
            $this->conferir($registro, $novos[$id], 'INSERT');
            self::assertSame($json['data'][$i]['fim'], $novos[$id]['data_hora_fim']);
            $this->conferirFlagLiberacao($id, [0]);
            unset($novos[$id]);
        }
        self::assertSame([], $novos);
        self::assertSame('', $this->contextoAtual());
    }

    #[Group('hom006g6lote')]
    public function testG6UltimaSugestaoIndisponivelDesfazLoteSemFimExplicito(): void
    {
        $prof = $this->prepararDisponibilidadeC7();
        $this->autenticar();
        $antes = ['agenda' => $this->agendas(), 'historico' => $this->historico()];
        $dados = $this->dados([
            'profissional_id' => $prof, 'liberado' => '0',
            'retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '09:00'],
            'agenda_recorrente' => [
                ['data_inicio' => '2030-06-12', 'hora_inicio' => '09:00'],
                ['data_inicio' => '2030-06-13', 'hora_inicio' => '18:00'],
            ],
        ]);
        $this->enviar('/agendamentos/novo', $dados);
        $json = $this->respostaLote();
        self::assertFalse($json['success'] ?? null);
        self::assertSame(2, (int)($json['error_code'] ?? -1));
        self::assertSame($antes, ['agenda' => $this->agendas(), 'historico' => $this->historico()]);
        self::assertSame('', $this->contextoAtual());
        self::assertTrue($this->banco()->inTransaction());
    }

    public function testC35LoteCompletoSemLiberacaoFunciona(): void
    {
        $prof = $this->prepararDisponibilidadeC7();
        $this->autenticar();
        $antes = $this->agendas();
        $historico = $this->historico();
        $this->enviar('/agendamentos/novo', array_replace($this->dadosLote(false), ['profissional_id' => $prof, 'liberado' => '0']));
        $json = $this->respostaLote();
        self::assertTrue($json['success'] ?? null, json_encode($json, JSON_UNESCAPED_UNICODE));
        self::assertCount(4, $json['data']);
        $depois = $this->agendas();
        self::assertSame($antes, array_intersect_key($depois, $antes));
        $novos = array_diff_key($depois, $antes);
        self::assertCount(4, $novos);
        $r = $this->historico();
        self::assertCount(count($historico) + 4, $r);
        self::assertSame($historico, array_slice($r, 0, count($historico)));
        $datas = [];
        foreach (array_slice($r, count($historico)) as $registro) {
            $id = (int)$registro['agendamento_id'];
            self::assertArrayHasKey($id, $novos);
            $this->conferir($registro, $novos[$id], 'INSERT');
            self::assertSame($prof, (int)$novos[$id]['profissional_id']);
            $this->conferirFlagLiberacao($id, [0]);
            $datas[] = substr((string)$registro['data_hora_inicio'], 0, 10);
            unset($novos[$id]);
        }
        self::assertSame([], $novos);
        self::assertSame(['2030-06-10', '2030-06-11', '2030-06-12', '2030-06-13'], $datas);
        self::assertSame('', $this->contextoAtual());
    }

    public function testC36RetornoIndisponivelSemLiberacaoDesfazLoteEAuditoria(): void
    {
        $prof = $this->prepararDisponibilidadeC7();
        $this->autenticar();
        $antes = ['agenda' => $this->agendas(), 'historico' => $this->historico()];
        $dados = array_replace($this->dadosLote(false), [
            'profissional_id' => $prof, 'liberado' => '0',
            'retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '18:00', 'hora_fim' => '18:30'],
        ]);
        $this->enviar('/agendamentos/novo', $dados);
        $json = $this->respostaLote();
        self::assertFalse($json['success'] ?? null);
        self::assertSame(2, (int)($json['error_code'] ?? -1));
        self::assertSame('Horário indisponível para agendamento.', $json['message'] ?? null);
        self::assertSame($antes, ['agenda' => $this->agendas(), 'historico' => $this->historico()]);
        self::assertSame('', $this->contextoAtual());
        self::assertTrue($this->banco()->inTransaction());
    }
}
