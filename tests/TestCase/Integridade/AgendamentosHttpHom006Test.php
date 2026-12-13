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
#[Group('hom006b')]
class AgendamentosHttpHom006Test extends Hom003Base
{
    use IntegrationTestTrait;

    private const LOCAL = 99611;
    private const EXTERNO = 99612;
    private const DIA = '2030-06-10';
    private ?string $hostAnterior = null;

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        try {
            parent::setUp();
            \App\Service\ContextoAuditoria::executar($this->bancoAgenda(), 9102, fn () => $this->bancoAgenda()->execute("INSERT INTO public.agendamentos
                (id, estabelecimento_id, statu_id, titulo, data_hora_inicio, data_hora_fim, created, modified)
                VALUES (99611, 9111, 1, 'HOM006 Agenda Local', '2030-06-10 09:00:00', '2030-06-10 09:30:00', '2020-01-01', '2020-01-01'),
                       (99612, 9121, 1, 'HOM006 Agenda Externa', '2030-06-10 09:00:00', '2030-06-10 09:30:00', '2020-01-01', '2020-01-01')"));
        } catch (\Throwable $e) {
            $this->restaurarHostAgenda();
            throw $e;
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->restaurarHostAgenda();
        }
    }

    private function restaurarHostAgenda(): void
    {
        if ($this->hostAnterior === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $this->hostAnterior;
        }
    }

    private function bancoAgenda(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame($db, $this->getTableLocator()->get('Agendamentos')->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function lerAgenda(int $id): array|false
    {
        return $this->bancoAgenda()->execute('SELECT * FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc');
    }

    private function todasAgendas(): array
    {
        return $this->bancoAgenda()->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc');
    }

    private function autenticarAgenda(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function dadosAgenda(array $extra = []): array
    {
        // Encaixe para isolar seguranca da programacao de horarios.
        return array_replace([
            'id' => '', 'cliente_id' => null, 'servico_id' => null, 'statu_id' => 1,
            'profissional_id' => null, 'local_id' => null, 'convenio_id' => null,
            'titulo' => 'HOM006 Agenda Nova', 'descricao' => 'Teste ficticio',
            'data_inicio' => self::DIA, 'hora_inicio' => '09:00', 'hora_fim' => '09:30',
            'liberado' => '1',
        ], $extra);
    }

    private function enviarAgenda(string $url, array $data): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->enableCsrfToken();
        $this->post($url, $data);
    }

    private function jsonAgenda(): array
    {
        self::assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        return $json;
    }

    public function testB01IndexNaoCarregaAgendamentosExternos(): void
    {
        $this->autenticarAgenda();
        $this->get('/agendamentos?estabelecimento_id=' . self::B);
        $this->assertResponseCode(200);
        // A lista PHP pode ser removida em favor do endpoint JSON do calendario.
        $rows = $this->viewVariable('agendamentos');
        if ($rows !== null) {
            foreach ($rows as $row) {
                self::assertSame(self::A, (int)$row->estabelecimento_id);
            }
        }
        $this->assertResponseNotContains('HOM006 Agenda Externa');
    }

    public function testB02CalendarioIgnoraEstabelecimentoForjado(): void
    {
        $this->autenticarAgenda();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->get('/agendamentos/view?start=2030-06-10&end=2030-06-11&estabelecimento_id=' . self::B);
        $this->assertResponseCode(200);
        $ids = array_map('intval', array_column($this->jsonAgenda(), 'id'));
        self::assertContains(self::LOCAL, $ids);
        self::assertNotContains(self::EXTERNO, $ids);
    }

    public static function intervalosCalendarioH32(): array
    {
        return [
            'iniciado no dia anterior' => ['2030-06-09 23:30:00', '2030-06-10 00:30:00', true],
            'termina na abertura' => ['2030-06-09 23:30:00', '2030-06-10 00:00:00', false],
            'inicia no fechamento' => ['2030-06-11 00:00:00', '2030-06-11 00:30:00', false],
            'atravessa toda a janela' => ['2030-06-09 09:00:00', '2030-06-12 09:00:00', true],
            'ultimo horario do dia' => ['2030-06-10 23:30:00', '2030-06-11 00:00:00', true],
            'primeiro horario do dia' => ['2030-06-10 00:00:00', '2030-06-10 00:30:00', true],
        ];
    }

    #[Group('hom006h32periodo')]
    #[DataProvider('intervalosCalendarioH32')]
    public function testH32CalendarioUsaIntersecaoCivil(string $inicio, string $fim, bool $visivel): void
    {
        \App\Service\ContextoAuditoria::executar($this->bancoAgenda(), 9102, fn () =>
            $this->bancoAgenda()->execute(
                'UPDATE public.agendamentos SET data_hora_inicio = :inicio, data_hora_fim = :fim WHERE id = :id',
                ['inicio' => $inicio, 'fim' => $fim, 'id' => self::LOCAL]
            ));
        $this->autenticarAgenda();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        // Offset positivo deliberado: nao deve deslocar a data civil no servidor.
        $this->get('/agendamentos/view?' . http_build_query([
            'start' => '2030-06-10T00:00:00+12:00', 'end' => '2030-06-11T00:00:00+12:00',
            'estabelecimento_id' => self::B,
        ]));
        $this->assertResponseCode(200);
        $ids = array_map('intval', array_column($this->jsonAgenda(), 'id'));
        self::assertSame($visivel, in_array(self::LOCAL, $ids, true));
        self::assertNotContains(self::EXTERNO, $ids);
    }

    public static function periodosInvalidosH32(): array
    {
        return [
            'inicio ausente' => [null, '2030-06-11'],
            'data impossivel' => ['2030-02-30', '2030-06-11'],
            'array' => [['2030-06-10'], '2030-06-11'],
            'hora impossivel' => ['2030-06-10T25:00:00-04:00', '2030-06-11'],
            'janela vazia' => ['2030-06-10', '2030-06-10'],
            'janela invertida' => ['2030-06-11', '2030-06-10'],
        ];
    }

    #[Group('hom006h32periodo')]
    #[DataProvider('periodosInvalidosH32')]
    public function testH32CalendarioRejeitaPeriodoInvalido(mixed $inicio, mixed $fim): void
    {
        $this->autenticarAgenda();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->get('/agendamentos/view?' . http_build_query(['start' => $inicio, 'end' => $fim]));
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success']);
    }

    public static function termosBuscaAgendaI2(): array
    {
        return [
            'titulo avulso' => ['HOM006 Agenda Local', false, true],
            'titulo avulso sem distinguir caixa' => ['hom006 agenda local', false, true],
            'titulo historico' => ['HOM006 Agenda Local', true, true],
            'nome civil atual' => ['Paciente Civil I2', true, true],
            'nome social atual' => ['paciente social i2', true, true],
            'CPF sem mascara' => ['00000097101', true, true],
            'CPF com mascara' => ['000.000.971-01', true, true],
            'celular com mascara' => ['(92) 98765-4321', true, true],
            'telefone fixo com mascara' => ['(92) 3234-5678', true, true],
            'titulo externo' => ['HOM006 Agenda Externa', false, false],
            'paciente externo' => ['Paciente Externo I2', true, false],
            'sem correspondencia' => ['Ausente I2', true, false],
        ];
    }

    #[Group('hom006i2busca')]
    #[DataProvider('termosBuscaAgendaI2')]
    public function testI2BuscaAgendaIncluiAvulsosEDadosAtuais(
        string $termo,
        bool $vinculado,
        bool $esperado
    ): void {
        if ($vinculado) {
            $db = $this->bancoAgenda();
            $local = $db->execute(
                "INSERT INTO public.clientes
                    (estabelecimento_id, nome, nome_social, documento, celular, telefone, sexo)
                 VALUES (9111, 'Paciente Civil I2', 'Paciente Social I2',
                    '00000097101', '92987654321', '9232345678', 'I') RETURNING id"
            )->fetch('assoc');
            $externo = $db->execute(
                "INSERT INTO public.clientes (estabelecimento_id, nome, nome_social, celular, sexo)
                 VALUES (9121, 'Paciente Externo I2', 'Paciente Social I2', '92987654321', 'I') RETURNING id"
            )->fetch('assoc');
            \App\Service\ContextoAuditoria::executar($db, 9102, function () use ($db, $local, $externo): void {
                $db->execute('UPDATE public.agendamentos SET cliente_id = :cliente WHERE id = :id',
                    ['cliente' => $local['id'], 'id' => self::LOCAL]);
                $db->execute('UPDATE public.agendamentos SET cliente_id = :cliente WHERE id = :id',
                    ['cliente' => $externo['id'], 'id' => self::EXTERNO]);
            });
        }

        $this->autenticarAgenda();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->get('/agendamentos/view?' . http_build_query([
            'start' => '2030-06-10', 'end' => '2030-06-11',
            'titulo' => $termo, 'estabelecimento_id' => self::B,
        ]));
        $this->assertResponseCode(200);
        $ids = array_map('intval', array_column($this->jsonAgenda(), 'id'));
        self::assertSame($esperado, in_array(self::LOCAL, $ids, true));
        self::assertNotContains(self::EXTERNO, $ids);
    }

    public static function aniversariosAgendaI53(): array
    {
        return [
            'aniversario hoje e atendimento hoje' => ['1988-06-10', '2030-06-10', '2030-06-10', true, true, 1],
            'aniversario hoje e atendimento amanha confirmado' => ['1988-06-10', '2030-06-10', '2030-06-11', true, true, 4],
            'aniversario hoje e atendimento futuro' => ['1988-06-10', '2030-06-10', '2030-07-20', true, true, 1],
            'aniversario hoje e atendimento passado' => ['1988-06-10', '2030-06-10', '2030-06-09', true, true, 1],
            'aniversario amanha e atendimento hoje' => ['1988-06-11', '2030-06-10', '2030-06-10', true, false, 1],
            'aniversario amanha e atendimento amanha' => ['1988-06-11', '2030-06-10', '2030-06-11', true, false, 1],
            'nascimento nao informado' => [null, '2030-06-10', '2030-06-10', true, false, 1],
            'agendamento avulso' => [null, '2030-06-10', '2030-06-10', false, false, 1],
            'aniversario hoje e atendimento em outro ano' => ['1988-06-10', '2030-06-10', '2031-07-10', true, true, 1],
            '29 de fevereiro em ano bissexto' => ['1988-02-29', '2032-02-29', '2032-03-01', true, true, 1],
            '29 de fevereiro nao antecipa para dia 28' => ['1988-02-29', '2030-02-28', '2030-02-28', true, false, 1],
            '29 de fevereiro nao transfere para marco' => ['1988-02-29', '2030-03-01', '2030-03-01', true, false, 1],
            'mes igual dia diferente' => ['1988-06-09', '2030-06-10', '2030-06-09', true, false, 1],
        ];
    }

    #[Group('hom006i53aniversario')]
    #[Group('hom006i55aniversario')]
    #[DataProvider('aniversariosAgendaI53')]
    public function testI55AniversarioUsaDiaAtual(
        ?string $nascimento,
        string $hoje,
        string $dia,
        bool $vinculado,
        bool $esperado,
        int $status
    ): void {
        $db = $this->bancoAgenda();
        $clienteId = null;
        if ($vinculado) {
            $cliente = $db->execute(
                "INSERT INTO public.clientes (estabelecimento_id, nome, sexo, data_nascimento)
                 VALUES (9111, 'Paciente Ficticio I53', 'I', :nascimento) RETURNING id",
                ['nascimento' => $nascimento]
            )->fetch('assoc');
            $clienteId = $cliente['id'];
        }
        // Um evento externo de aniversariante de hoje nao pode aparecer.
        $externo = $db->execute(
            "INSERT INTO public.clientes (estabelecimento_id, nome, sexo, data_nascimento)
             VALUES (9121, 'Paciente Externo I53', 'I', :nascimento) RETURNING id",
            ['nascimento' => '1988' . substr($hoje, 4)]
        )->fetch('assoc');
        \App\Service\ContextoAuditoria::executar($db, 9102, function () use ($db, $clienteId, $externo, $dia, $status): void {
            $db->execute('UPDATE public.agendamentos SET cliente_id = :cliente, statu_id = :status,
                data_hora_inicio = :inicio, data_hora_fim = :fim WHERE id = :id', [
                'cliente' => $clienteId, 'status' => $status, 'inicio' => $dia . ' 09:00:00',
                'fim' => $dia . ' 09:30:00', 'id' => self::LOCAL,
            ]);
            $db->execute('UPDATE public.agendamentos SET cliente_id = :cliente,
                data_hora_inicio = :inicio, data_hora_fim = :fim WHERE id = :id', [
                'cliente' => $externo['id'], 'inicio' => $dia . ' 09:00:00',
                'fim' => $dia . ' 09:30:00', 'id' => self::EXTERNO,
            ]);
        });
        $statusPersistido = $this->getTableLocator()->get('Status')->get($status);
        $this->autenticarAgenda();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $fim = (new \DateTimeImmutable($dia))->modify('+1 day')->format('Y-m-d');
        $relogioAnterior = \Cake\I18n\DateTime::getTestNow();
        \Cake\I18n\DateTime::setTestNow(new \Cake\I18n\DateTime($hoje . ' 12:00:00', new \DateTimeZone('America/Sao_Paulo')));
        try {
            $this->get('/agendamentos/view?' . http_build_query([
                'start' => $dia . 'T00:00:00+12:00', 'end' => $fim . 'T00:00:00+12:00',
                'estabelecimento_id' => self::B,
            ]));
        } finally {
            \Cake\I18n\DateTime::setTestNow($relogioAnterior);
        }
        $this->assertResponseCode(200);
        $eventos = array_column($this->jsonAgenda(), null, 'id');
        self::assertArrayHasKey(self::LOCAL, $eventos);
        self::assertArrayNotHasKey(self::EXTERNO, $eventos);
        $evento = $eventos[self::LOCAL];
        self::assertSame($status, (int)$evento['statu_id']);
        self::assertSame($statusPersistido->cor, $evento['color']);
        self::assertSame('HOM006 Agenda Local', $evento['title']);
        self::assertArrayHasKey('aniversario', $evento);
        self::assertSame($esperado, $evento['aniversario']);
    }

    public function testB03EdicaoLegadaExternaNaoAltera(): void
    {
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/edit/' . self::EXTERNO, ['titulo' => 'Alteracao indevida']);
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(404);
    }

    public function testB04ExclusaoExternaNaoAltera(): void
    {
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/delete/' . self::EXTERNO, []);
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(404);
    }

    public function testB05ExclusaoPropriaPermitida(): void
    {
        $this->autenticarAgenda();
        $externo = $this->lerAgenda(self::EXTERNO);
        $this->enviarAgenda('/agendamentos/delete/' . self::LOCAL, []);
        self::assertFalse($this->lerAgenda(self::LOCAL));
        self::assertSame($externo, $this->lerAgenda(self::EXTERNO));
        self::assertContains($this->_response->getStatusCode(), [200, 302, 204]);
    }

    public function testB06GetNaoExclui(): void
    {
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->get('/agendamentos/delete/' . self::LOCAL);
        $this->assertResponseCode(405);
        self::assertSame($antes, $this->todasAgendas());
    }

    public static function rotasDeGravacao(): array
    {
        return ['novo' => ['novo'], 'novo2' => ['novo2']];
    }

    #[DataProvider('rotasDeGravacao')]
    public function testB07GravacaoNaoTransfereAgendamentoExterno(string $acao): void
    {
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/' . $acao, $this->dadosAgenda(['id' => self::EXTERNO]));
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(404);
    }

    public static function vinculosExternos(): array
    {
        return array_combine(['cliente_id','servico_id','profissional_id','local_id','convenio_id','statu_id'],
            array_map(static fn($campo) => [$campo], ['cliente_id','servico_id','profissional_id','local_id','convenio_id','statu_id']));
    }

    private function criarVinculoExterno(string $campo): int
    {
        switch ($campo) {
            case 'servico_id': return (int)$this->servico(self::B)->id;
            case 'profissional_id': return (int)$this->profissional(self::B)->id;
            case 'convenio_id': return (int)$this->convenio(self::B)->id;
            case 'cliente_id':
                $sql = "INSERT INTO public.clientes (estabelecimento_id, nome) VALUES (9121, 'HOM006 Paciente Externo') RETURNING id";
                break;
            case 'local_id':
                $sql = "INSERT INTO public.locais (estabelecimento_id, nome, endereco, ativar) VALUES (9121, 'HOM006 Local Externo', 'Ficticio', true) RETURNING id";
                break;
            case 'statu_id':
                $sql = "INSERT INTO public.status (estabelecimento_id, nome, ativar, ocupa_horario) VALUES (9121, 'HOM006 Status Externo', true, true) RETURNING id";
                break;
            default: throw new \LogicException('Campo nao previsto.');
        }
        $row = $this->bancoAgenda()->execute($sql)->fetch('assoc');
        self::assertNotEmpty($row['id']);
        return (int)$row['id'];
    }

    #[DataProvider('vinculosExternos')]
    public function testB08EncaixeNaoPermiteVinculoExterno(string $campo): void
    {
        $id = $this->criarVinculoExterno($campo);
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/novo', $this->dadosAgenda([$campo => $id]));
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success'] ?? null);
    }

    public function testB09CadastroSimplificadoUsaEstabelecimentoDaSessao(): void
    {
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/novo', $this->dadosAgenda(['estabelecimento_id' => self::B]));
        $this->assertResponseCode(200);
        self::assertTrue($this->jsonAgenda()['success'] ?? null);
        $depois = $this->todasAgendas();
        self::assertCount(count($antes) + 1, $depois);
        $novos = array_values(array_filter($depois, static fn($row) => !in_array($row['id'], array_column($antes, 'id'), true)));
        self::assertCount(1, $novos);
        self::assertSame(self::A, (int)$novos[0]['estabelecimento_id']);
        foreach (['cliente_id','servico_id','profissional_id','local_id','convenio_id'] as $campo) {
            self::assertNull($novos[0][$campo]);
        }
        self::assertSame(1, (int)$novos[0]['statu_id']);
        self::assertSame('HOM006 Agenda Nova', trim($novos[0]['titulo']));
        foreach ($antes as $row) {
            self::assertSame($row, $this->lerAgenda((int)$row['id']));
        }
    }

    public static function cadastrosComAtivacao(): array
    {
        $campos = ['profissional_id', 'servico_id', 'convenio_id', 'local_id', 'statu_id'];
        return array_combine($campos, array_map(static fn ($campo) => [$campo], $campos));
    }

    private function criarCadastroAtivavel(string $campo): int
    {
        switch ($campo) {
            case 'profissional_id': return (int)$this->profissional(self::A)->id;
            case 'servico_id': return (int)$this->servico(self::A)->id;
            case 'convenio_id': return (int)$this->convenio(self::A)->id;
            case 'local_id':
                $sql = "INSERT INTO public.locais (estabelecimento_id, nome, endereco, ativar)
                    VALUES (9111, :nome, 'Ficticio', true) RETURNING id";
                break;
            case 'statu_id':
                $sql = "INSERT INTO public.status (estabelecimento_id, nome, ativar, ocupa_horario)
                    VALUES (9111, :nome, true, true) RETURNING id";
                break;
            default: throw new \LogicException('Campo nao previsto.');
        }
        $row = $this->bancoAgenda()->execute($sql, ['nome' => $this->nome()])->fetch('assoc');
        self::assertNotEmpty($row['id']);
        return (int)$row['id'];
    }

    private function tabelaCadastro(string $campo): string
    {
        return ([
            'profissional_id' => ['profissionais', 'profissionais'],
            'servico_id' => ['servicos', 'servicos'],
            'convenio_id' => ['convenios', 'convenios'],
            'local_id' => ['locais', 'locais'],
            'statu_id' => ['status', 'status'],
        ])[$campo][0];
    }

    private function desativarCadastro(string $campo, int $id): void
    {
        $tabela = $this->tabelaCadastro($campo);
        $this->bancoAgenda()->execute("UPDATE public.{$tabela} SET ativar = false WHERE id = :id", ['id' => $id]);
    }

    private function cadastroHistorico(string $campo): int
    {
        $id = $this->criarCadastroAtivavel($campo);
        \App\Service\ContextoAuditoria::executar($this->bancoAgenda(), 9102, fn () => $this->bancoAgenda()->execute("UPDATE public.agendamentos SET {$campo} = :id WHERE id = :agenda",
            ['id' => $id, 'agenda' => self::LOCAL]));
        $this->desativarCadastro($campo, $id);
        return $id;
    }

    private function dadosEdicaoHistorica(string $campo, int $id, array $extra = []): array
    {
        return $this->dadosAgenda(array_replace([
            'id' => self::LOCAL, 'titulo' => 'HOM006 Agenda Local', $campo => $id,
            'descricao' => 'Observacao corrigida',
        ], $extra));
    }

    public static function listasAtivaveis(): array
    {
        $casos = [];
        foreach (['/agendamentos', '/agendamentos/edit/' . self::LOCAL] as $url) {
            foreach (self::cadastrosComAtivacao() as [$campo]) {
                $casos[$url . ' / ' . $campo] = [$url, $campo];
            }
        }
        return $casos;
    }

    #[DataProvider('listasAtivaveis')]
    public function testB23ListasExcluemInativosEIncluemAtivos(string $url, string $campo): void
    {
        $ativo = $this->criarCadastroAtivavel($campo);
        $inativo = $this->criarCadastroAtivavel($campo);
        $this->desativarCadastro($campo, $inativo);
        $this->autenticarAgenda();
        $this->get($url);
        $this->assertResponseCode(200);
        $lista = $this->viewVariable($this->tabelaCadastro($campo));
        self::assertIsIterable($lista);
        $ids = [];
        foreach ($lista as $chave => $valor) {
            $ids[] = is_object($valor) ? (int)$valor->id : (int)$chave;
        }
        self::assertContains($ativo, $ids, 'Lista deve incluir cadastro ativo.');
        self::assertNotContains($inativo, $ids, 'Lista nao deve incluir cadastro inativo.');
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB24EncaixeNaoCriaComInativo(string $campo): void
    {
        $id = $this->criarCadastroAtivavel($campo);
        $this->desativarCadastro($campo, $id);
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/novo', $this->dadosAgenda([$campo => $id]));
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success'] ?? null);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB25CalendarioPreservaHistoricoInativo(string $campo): void
    {
        $id = $this->cadastroHistorico($campo);
        $this->autenticarAgenda();
        $this->get('/agendamentos/view?start=2030-06-10&end=2030-06-11');
        $this->assertResponseCode(200);
        $eventos = array_column($this->jsonAgenda(), null, 'id');
        self::assertArrayHasKey(self::LOCAL, $eventos);
        self::assertSame($id, (int)$eventos[self::LOCAL][$campo]);
        $historico = $eventos[self::LOCAL]['vinculos_historicos'][$campo];
        self::assertSame($id, (int)$historico['id']);
        self::assertNotEmpty($historico['nome']);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB26PermiteCorrigirObservacaoHistorica(string $campo): void
    {
        $id = $this->cadastroHistorico($campo);
        $this->autenticarAgenda();
        $antes = $this->lerAgenda(self::LOCAL);
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica($campo, $id));
        $this->assertResponseCode(200);
        self::assertTrue($this->jsonAgenda()['success'] ?? null);
        $depois = $this->lerAgenda(self::LOCAL);
        self::assertSame('Observacao corrigida', $depois['descricao']);
        unset($antes['descricao'], $antes['modified'], $depois['descricao'], $depois['modified']);
        self::assertSame($antes, $depois);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB27NaoReagendaComInativoMesmoInicio(string $campo): void
    {
        $id = $this->cadastroHistorico($campo);
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica($campo, $id, ['hora_fim' => '10:00']));
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success'] ?? null);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB38CadastroReativadoPermiteNovoAgendamento(string $campo): void
    {
        $id = $this->criarCadastroAtivavel($campo);
        $this->desativarCadastro($campo, $id);
        $tabela = $this->tabelaCadastro($campo);
        $this->bancoAgenda()->execute("UPDATE public.{$tabela} SET ativar = true WHERE id = :id", ['id' => $id]);
        $this->autenticarAgenda();
        $antes = array_column($this->todasAgendas(), null, 'id');
        $this->enviarAgenda('/agendamentos/novo', $this->dadosAgenda([$campo => $id]));
        $this->assertResponseCode(200);
        self::assertTrue($this->jsonAgenda()['success'] ?? null);
        $depois = array_column($this->todasAgendas(), null, 'id');
        self::assertSame($antes, array_intersect_key($depois, $antes));
        $novos = array_values(array_diff_key($depois, $antes));
        self::assertCount(1, $novos);
        self::assertSame(self::A, (int)$novos[0]['estabelecimento_id']);
        self::assertSame($id, (int)$novos[0][$campo]);
    }

    #[DataProvider('cadastrosComAtivacao')]
    public function testB39SubstituiVinculoHistoricoPorAtivo(string $campo): void
    {
        $this->cadastroHistorico($campo);
        $ativo = $this->criarCadastroAtivavel($campo);
        $this->autenticarAgenda();
        $antes = array_column($this->todasAgendas(), null, 'id');
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica($campo, $ativo));
        $this->assertResponseCode(200);
        self::assertTrue($this->jsonAgenda()['success'] ?? null);
        $depois = array_column($this->todasAgendas(), null, 'id');
        self::assertSame($ativo, (int)$depois[self::LOCAL][$campo]);
        self::assertSame('Observacao corrigida', $depois[self::LOCAL]['descricao']);
        foreach ([$campo, 'descricao', 'modified'] as $chave) {
            unset($antes[self::LOCAL][$chave], $depois[self::LOCAL][$chave]);
        }
        self::assertSame($antes, $depois);
    }

    public static function novasUtilizacoesHistoricas(): array
    {
        $casos = [];
        foreach (self::cadastrosComAtivacao() as [$campo]) {
            foreach (['retorno', 'agenda_recorrente'] as $tipo) {
                $casos[$tipo . ' / ' . $campo] = [$campo, $tipo];
            }
        }
        return $casos;
    }

    #[DataProvider('novasUtilizacoesHistoricas')]
    public function testB40InativoNaoGeraRetornoOuRecorrenciaNemGravacaoParcial(string $campo, string $tipo): void
    {
        $id = $this->cadastroHistorico($campo);
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $horario = ['data_inicio' => '2030-06-17', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'];
        $extra = [$tipo => $tipo === 'retorno' ? $horario : [$horario]];
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica($campo, $id, $extra));
        self::assertSame($antes, $this->todasAgendas(), 'Nem a observacao principal pode ser gravada parcialmente.');
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success'] ?? null);
    }

    public static function listasProfissionaisAgenda(): array
    {
        return ['agenda' => ['/agendamentos'], 'edicao legada' => ['/agendamentos/edit/' . self::LOCAL]];
    }

    #[DataProvider('listasProfissionaisAgenda')]
    public function testB48ListasAgendaNaoExibemFornecedorAtivo(string $url): void
    {
        $prof = $this->profissional(self::A, 1);
        $forn = $this->profissional(self::A, 2);
        self::assertTrue((bool)$forn->ativar);
        $this->autenticarAgenda();
        $this->get($url);
        $this->assertResponseCode(200);
        $lista = $this->viewVariable('profissionais');
        self::assertIsIterable($lista);
        $ids = [];
        foreach ($lista as $chave => $valor) {
            $ids[] = is_object($valor) ? (int)$valor->id : (int)$chave;
        }
        self::assertContains((int)$prof->id, $ids);
        self::assertNotContains((int)$forn->id, $ids);
    }

    #[DataProvider('rotasDeGravacao')]
    public function testB49EncaixeNaoCriaComFornecedorAtivo(string $acao): void
    {
        $id = (int)$this->profissional(self::A, 2)->id;
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/' . $acao, $this->dadosAgenda(['profissional_id' => $id]));
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success'] ?? null);
    }

    public function testB50NaoTrocaProfissionalPorFornecedor(): void
    {
        $id = (int)$this->profissional(self::A, 2)->id;
        $prof = (int)$this->profissional(self::A, 1)->id;
        \App\Service\ContextoAuditoria::executar($this->bancoAgenda(), 9102, fn () => $this->bancoAgenda()->execute('UPDATE public.agendamentos SET profissional_id = :prof WHERE id = :agenda',
            ['prof' => $prof, 'agenda' => self::LOCAL]));
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica('profissional_id', $id));
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success'] ?? null);
    }

    public function testB51EdicaoLegadaNaoVinculaFornecedor(): void
    {
        $id = (int)$this->profissional(self::A, 2)->id;
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enableCsrfToken();
        $this->post('/agendamentos/edit/' . self::LOCAL, ['profissional_id' => $id]);
        self::assertSame($antes, $this->todasAgendas());
        self::assertContains($this->_response->getStatusCode(), [200, 422]);
        $agendamento = $this->viewVariable('agendamento');
        self::assertNotNull($agendamento);
        self::assertNotEmpty($agendamento->getError('profissional_id'));
    }

    private function fornecedorHistoricoAgenda(): int
    {
        // Simula vinculo legado. Nao e um novo agendamento pela aplicacao.
        $id = (int)$this->profissional(self::A, 2)->id;
        \App\Service\ContextoAuditoria::executar($this->bancoAgenda(), 9102, fn () => $this->bancoAgenda()->execute('UPDATE public.agendamentos SET profissional_id = :prof WHERE id = :agenda',
            ['prof' => $id, 'agenda' => self::LOCAL]));
        return $id;
    }

    public function testB52CalendarioPreservaRegistroHistoricoFornecedor(): void
    {
        $id = $this->fornecedorHistoricoAgenda();
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->get('/agendamentos/view?start=2030-06-10&end=2030-06-11');
        $this->assertResponseCode(200);
        $eventos = array_column($this->jsonAgenda(), null, 'id');
        self::assertArrayHasKey(self::LOCAL, $eventos);
        self::assertSame($id, (int)$eventos[self::LOCAL]['profissional_id']);
        $historico = $eventos[self::LOCAL]['vinculos_historicos']['profissional_id'];
        self::assertSame($id, (int)$historico['id']);
        self::assertNotEmpty($historico['nome']);
        self::assertSame($antes, $this->todasAgendas());
    }

    public function testB53PermiteCorrigirObservacaoHistoricaFornecedor(): void
    {
        $id = $this->fornecedorHistoricoAgenda();
        $this->autenticarAgenda();
        $antes = $this->lerAgenda(self::LOCAL);
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica('profissional_id', $id));
        $this->assertResponseCode(200);
        self::assertTrue($this->jsonAgenda()['success'] ?? null);
        $depois = $this->lerAgenda(self::LOCAL);
        self::assertSame('Observacao corrigida', $depois['descricao']);
        unset($antes['descricao'], $antes['modified'], $depois['descricao'], $depois['modified']);
        self::assertSame($antes, $depois);
    }

    public function testB54NaoReagendaFornecedorHistorico(): void
    {
        $id = $this->fornecedorHistoricoAgenda();
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica('profissional_id', $id, ['hora_fim' => '10:00']));
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success'] ?? null);
    }

    public static function novasUtilizacoesFornecedor(): array
    {
        return ['retorno' => ['retorno'], 'recorrencia' => ['agenda_recorrente']];
    }

    #[DataProvider('novasUtilizacoesFornecedor')]
    public function testB55FornecedorNaoGeraRetornoOuRecorrenciaNemGravacaoParcial(string $tipo): void
    {
        $id = $this->fornecedorHistoricoAgenda();
        $this->autenticarAgenda();
        $antes = $this->todasAgendas();
        $horario = ['data_inicio' => '2030-06-17', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'];
        $extra = [$tipo => $tipo === 'retorno' ? $horario : [$horario]];
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica('profissional_id', $id, $extra));
        self::assertSame($antes, $this->todasAgendas());
        $this->assertResponseCode(422);
        self::assertFalse($this->jsonAgenda()['success'] ?? null);
    }

    public function testB61NovoAgendamentoAceitaProfissionalAtivo(): void
    {
        $id = (int)$this->profissional(self::A, 1)->id;
        $this->autenticarAgenda();
        $antes = array_column($this->todasAgendas(), null, 'id');
        $this->enviarAgenda('/agendamentos/novo', $this->dadosAgenda(['profissional_id' => $id]));
        $this->assertResponseCode(200);
        self::assertTrue($this->jsonAgenda()['success'] ?? null);
        $depois = array_column($this->todasAgendas(), null, 'id');
        self::assertSame($antes, array_intersect_key($depois, $antes));
        $novos = array_values(array_diff_key($depois, $antes));
        self::assertCount(1, $novos);
        self::assertSame(self::A, (int)$novos[0]['estabelecimento_id']);
        self::assertSame($id, (int)$novos[0]['profissional_id']);
    }

    public function testB62SubstituiFornecedorHistoricoPorProfissionalAtivo(): void
    {
        $this->fornecedorHistoricoAgenda();
        $id = (int)$this->profissional(self::A, 1)->id;
        $this->autenticarAgenda();
        $antes = array_column($this->todasAgendas(), null, 'id');
        $this->enviarAgenda('/agendamentos/novo', $this->dadosEdicaoHistorica('profissional_id', $id));
        $this->assertResponseCode(200);
        self::assertTrue($this->jsonAgenda()['success'] ?? null);
        $depois = array_column($this->todasAgendas(), null, 'id');
        self::assertSame($id, (int)$depois[self::LOCAL]['profissional_id']);
        self::assertSame('Observacao corrigida', $depois[self::LOCAL]['descricao']);
        foreach (['profissional_id', 'descricao', 'modified'] as $campo) {
            unset($antes[self::LOCAL][$campo], $depois[self::LOCAL][$campo]);
        }
        self::assertSame($antes, $depois);
    }

    public function testB63ModuloFornecedorPreservaListagemPropria(): void
    {
        $forn = $this->profissional(self::A, 2);
        $prof = $this->profissional(self::A, 1);
        $externo = $this->profissional(self::B, 2);
        $this->autenticarAgenda();
        $this->get('/fornecedor');
        $this->assertResponseCode(200);
        $lista = $this->viewVariable('profissionais');
        self::assertIsIterable($lista);
        $ids = [];
        foreach ($lista as $registro) {
            self::assertSame(2, (int)$registro->tipo);
            self::assertSame(self::A, (int)$registro->estabelecimento_id);
            $ids[] = (int)$registro->id;
        }
        self::assertContains((int)$forn->id, $ids);
        self::assertNotContains((int)$prof->id, $ids);
        self::assertNotContains((int)$externo->id, $ids);
    }

    public function testB66Novo2PermiteEditarProfissionalAtivoSemAlterarHorario(): void
    {
        $id = (int)$this->profissional(self::A, 1)->id;
        \App\Service\ContextoAuditoria::executar($this->bancoAgenda(), 9102, fn () => $this->bancoAgenda()->execute('UPDATE public.agendamentos SET profissional_id = :prof WHERE id = :agenda',
            ['prof' => $id, 'agenda' => self::LOCAL]));
        $this->autenticarAgenda();
        $antes = array_column($this->todasAgendas(), null, 'id');
        $this->enviarAgenda('/agendamentos/novo2', $this->dadosEdicaoHistorica('profissional_id', $id));
        $this->assertResponseCode(200);
        self::assertTrue($this->jsonAgenda()['success'] ?? null);
        $depois = array_column($this->todasAgendas(), null, 'id');
        self::assertSame('Observacao corrigida', $depois[self::LOCAL]['descricao']);
        foreach (['descricao', 'modified'] as $campo) {
            unset($antes[self::LOCAL][$campo], $depois[self::LOCAL][$campo]);
        }
        self::assertSame($antes, $depois);
    }
}
