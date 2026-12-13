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
class AgendamentosDisponibilidadeHom006Test extends Hom003Base
{
    use IntegrationTestTrait;

    private ?string $hostAnterior = null;

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        try {
            parent::setUp();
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

    /** Dados sinteticos, sempre na transacao das fixtures. */
    private function prepararRetornoHttpE72(?int $prazoA, ?int $prazoB): void
    {
        $db = $this->bancoAgenda();
        self::assertSame('intelixis_test', $db->execute('SELECT current_database() AS banco')->fetch('assoc')['banco']);
        $db->execute(
            'UPDATE public.estabelecimentos SET retorno_atendimento = :prazo,
                intervalo_atendimento = 30, habilitar_programacao = true WHERE id = :est',
            ['prazo' => $prazoA, 'est' => self::A]
        );
        $db->execute(
            'UPDATE public.estabelecimentos SET retorno_atendimento = :prazo WHERE id = :est',
            ['prazo' => $prazoB, 'est' => self::B]
        );
        $db->execute(
            'INSERT INTO public.periodos (estabelecimento_id, cadeia_id, dia_semana, status,
                data_hora_inicio, data_hora_fim) VALUES (:est, 1, 2, true, :inicio, :fim)',
            ['est' => self::A, 'inicio' => '2030-06-10 08:00:00', 'fim' => '2030-06-10 12:00:00']
        );
    }

    private function consultarSugestaoHttpE72(string $tipo): array
    {
        $this->autenticarAgenda();
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $dados = [
            'p_data_agendamento' => '2030-06-03', 'p_hora_agendamento' => '09:00',
            'p_tipo' => $tipo, 'p_estabelecimento_id' => self::B,
        ];
        if ($tipo === 'recorrencia') {
            $dados['p_periodo'] = 'semanal';
            $dados['p_qtd_recorrencia'] = 1;
        }
        $this->get('/agendamentos/sugestoes?' . http_build_query($dados));
        return $this->jsonDisponibilidade();
    }

    private function conferirSugestaoHttpE72(array $json): void
    {
        $this->assertResponseCode(200);
        self::assertTrue($json['success'] ?? null);
        self::assertIsArray($json['horarios'] ?? null);
        self::assertCount(1, $json['horarios']);
        $row = $json['horarios'][0];
        self::assertSame('2030-06-10', $row['dia']);
        self::assertSame(2, (int)$row['dia_semana_num']);
        self::assertSame('09:00', $row['horario_inicio']);
        self::assertSame('09:30', $row['horario_fim']);
        self::assertSame('Segunda-feira', $row['dia_semana_nome']);
    }

    #[Group('hom006e72')]
    #[Group('hom006e72http')]
    public function testE72HttpRetornoSemPrazoInformaConfiguracao(): void
    {
        // A tem disponibilidade, mas nao tem prazo. B tem prazo e nao pode suprir A.
        $this->prepararRetornoHttpE72(null, 7);
        $json = $this->consultarSugestaoHttpE72('retorno');
        $this->assertResponseCode(422);
        self::assertFalse($json['success'] ?? null);
        self::assertSame([], $json['horarios'] ?? null);
        self::assertSame('Configure o prazo de retorno nas configurações do estabelecimento.', $json['error'] ?? null);
    }

    #[Group('hom006e72')]
    #[Group('hom006e72http')]
    public function testE72HttpRetornoComPrazoDaSessaoMantemContrato(): void
    {
        // B sem prazo nao pode impedir o retorno da clinica A autenticada.
        $this->prepararRetornoHttpE72(7, null);
        $this->conferirSugestaoHttpE72($this->consultarSugestaoHttpE72('retorno'));
    }

    #[Group('hom006e72')]
    #[Group('hom006e72http')]
    public function testE72HttpRecorrenciaIndependeDoPrazoDeRetorno(): void
    {
        $this->prepararRetornoHttpE72(null, 7);
        $this->conferirSugestaoHttpE72($this->consultarSugestaoHttpE72('recorrencia'));
    }

    #[Group('hom006e72')]
    #[Group('hom006e72http')]
    public function testE72HttpRetornoConfiguradoSemDisponibilidadeMantemContrato(): void
    {
        $this->prepararRetornoHttpE72(7, null);
        // Bloquear todo o horizonte legado de retorno, sem remover programacao.
        $this->bancoAgenda()->execute(
            'INSERT INTO public.periodos (estabelecimento_id, cadeia_id, dia_semana, status,
                data_hora_inicio, data_hora_fim) VALUES (:est, 3, 2, true, :inicio, :fim)',
            ['est' => self::A, 'inicio' => '2030-06-10 00:00:00', 'fim' => '2031-06-11 00:00:00']
        );
        $json = $this->consultarSugestaoHttpE72('retorno');
        $this->assertResponseCode(200);
        self::assertTrue($json['success'] ?? null);
        self::assertSame([], $json['horarios'] ?? null);
    }

    /** E9.1: a grade e da clinica; a duracao nao elimina inicios livres. */
    private function prepararGradeHttpE91(?int $passo = 30): array
    {
        $this->prepararRetornoHttpE72(7, 7);
        $db = $this->bancoAgenda();
        $db->execute('UPDATE public.estabelecimentos SET intervalo_atendimento = :passo WHERE id = :est',
            ['passo' => $passo, 'est' => self::A]);
        $db->execute('UPDATE public.estabelecimentos SET intervalo_atendimento = 30 WHERE id = :est', ['est' => self::B]);
        $db->execute("UPDATE public.periodos SET data_hora_inicio = '2030-06-10 08:10:00',
            data_hora_fim = '2030-06-10 10:00:00' WHERE estabelecimento_id = :est AND cadeia_id = 1
            AND dia_semana = 2 AND num_nonnulls(profissional_id, servico_id, local_id, convenio_id) = 0", ['est' => self::A]);
        $prof = (int)$this->profissional(self::A)->id;
        $serv = (int)$this->servico(self::A, ['duracao' => '60'])->id;
        \App\Service\ContextoAuditoria::executar($db, 9102, fn () => $db->execute(
            "INSERT INTO public.agendamentos (estabelecimento_id, profissional_id, statu_id, titulo, data_hora_inicio, data_hora_fim)
             VALUES (:est, :prof, 1, 'HOM006 E91 HTTP', '2030-06-10 09:00:00', '2030-06-10 09:30:00')",
            ['est' => self::A, 'prof' => $prof]
        ));
        return ['profissional_id' => $prof, 'servico_id' => $serv];
    }

    public static function consultasE91Http(): array
    {
        return [
            'agenda' => ['/agendamentos/get-disponiveis', null],
            'horarios' => ['/horarios/get-disponiveis', null],
            'retorno' => ['/agendamentos/sugestoes', 'retorno'],
            'recorrencia' => ['/agendamentos/sugestoes', 'recorrencia'],
        ];
    }

    private function consultarE91Http(string $url, ?string $tipo, array $vinculos): array
    {
        $this->autenticarAgenda();
        if ($tipo === null) {
            $this->consultar($url, false, $vinculos);
        } else {
            $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
            $dados = ['p_data_agendamento' => '2030-06-03', 'p_hora_agendamento' => '08:40',
                'p_tipo' => $tipo, 'p_estabelecimento_id' => self::B];
            if ($tipo === 'recorrencia') {
                $dados += ['p_periodo' => 'semanal', 'p_qtd_recorrencia' => 1];
            }
            foreach ($vinculos as $campo => $valor) {
                $dados['p_' . $campo] = $valor;
            }
            $this->get($url . '?' . http_build_query($dados));
        }
        return $this->jsonDisponibilidade();
    }

    #[Group('hom006e91http')]
    #[DataProvider('consultasE91Http')]
    public function testE91HttpGradeEInicioMantemContrato(string $url, ?string $tipo): void
    {
        $vinculos = $this->prepararGradeHttpE91();
        $db = $this->bancoAgenda();
        $agenda = $db->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc');
        $historico = $db->execute('SELECT * FROM public.registros ORDER BY id')->fetchAll('assoc');
        $json = $this->consultarE91Http($url, $tipo, $vinculos);
        $this->assertResponseCode(200);
        self::assertTrue($json['success'] ?? null);
        self::assertIsArray($json['horarios'] ?? null);
        $slots = [];
        foreach ($json['horarios'] as $row) {
            self::assertSame('2030-06-10', $row['dia']);
            $slots[] = $row['horario_inicio'] . '-' . $row['horario_fim'];
        }
        self::assertSame($tipo === null ? ['08:10-09:10', '08:40-09:40', '09:40-10:40'] : ['08:40-09:40'], $slots);
        self::assertSame($agenda, $db->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc'));
        self::assertSame($historico, $db->execute('SELECT * FROM public.registros ORDER BY id')->fetchAll('assoc'));
    }

    public static function consultasGradeInvalidaE91Http(): array
    {
        $casos = [];
        foreach (self::consultasE91Http() as $nome => [$url, $tipo]) {
            foreach (['nulo' => null, 'zero' => 0, 'negativo' => -5] as $valor => $passo) {
                $casos[$nome . ' / ' . $valor] = [$url, $tipo, $passo];
            }
        }
        return $casos;
    }

    #[Group('hom006e91http')]
    #[DataProvider('consultasGradeInvalidaE91Http')]
    public function testE91HttpGradeInvalidaOrientaConfiguracao(string $url, ?string $tipo, ?int $passo): void
    {
        $vinculos = $this->prepararGradeHttpE91($passo);
        $json = $this->consultarE91Http($url, $tipo, $vinculos);
        $this->assertResponseCode(422);
        self::assertFalse($json['success'] ?? null);
        self::assertSame([], $json['horarios'] ?? null);
        self::assertSame('Configure o intervalo de atendimento nas configurações do estabelecimento.',
            $json['error'] ?? $json['message'] ?? null);
    }

    public static function consultasPeriodoCivilE97(): array
    {
        $casos = [];
        foreach (['agenda' => '/agendamentos/get-disponiveis', 'horarios' => '/horarios/get-disponiveis'] as $nome => $url) {
            foreach (['passado integral', 'passado e futuro', 'hoje'] as $tipo) {
                $casos[$nome . ' / ' . $tipo] = [$url, $tipo];
            }
        }
        return $casos;
    }

    #[Group('hom006e97periodo')]
    #[DataProvider('consultasPeriodoCivilE97')]
    public function testE97ConsultaCalendarioNaoOferecePassado(string $url, string $tipo): void
    {
        $vinculos = $this->prepararGradeHttpE91();
        $db = $this->bancoAgenda();
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertSame($db, \Cake\Datasource\ConnectionManager::get('test'));
        $agora = new \DateTimeImmutable((string)$db->execute(
            "SELECT to_char(CURRENT_TIMESTAMP AT TIME ZONE 'America/Sao_Paulo', 'YYYY-MM-DD HH24:MI:SS.US')"
        )->fetch('num')[0], new \DateTimeZone('America/Sao_Paulo'));
        $ontem = $agora->modify('-1 day')->format('Y-m-d');
        $hoje = $agora->format('Y-m-d');
        $amanha = $agora->modify('+1 day')->format('Y-m-d');
        // Excecoes separadas e explicitas: testar o recorte de consulta, nao jornadas noturnas.
        foreach ([$ontem, $hoje, $amanha] as $dia) {
            $db->execute('INSERT INTO public.periodos (estabelecimento_id, cadeia_id, status, dia_semana,
                data_personalizada, data_hora_inicio, data_hora_fim)
                VALUES (:est, 2, true, :semana, :personalizada, :inicio, :fim)', [
                'est' => self::A, 'semana' => (int)(new \DateTimeImmutable($dia))->format('w') + 1,
                'personalizada' => $dia . ' 00:00:00', 'inicio' => $dia . ' 08:10:00', 'fim' => $dia . ' 10:00:00',
            ]);
        }
        $inicio = $tipo === 'hoje' ? $hoje : $ontem;
        $fim = match ($tipo) {
            'passado integral' => $ontem,
            'passado e futuro' => $amanha,
            default => $hoje,
        };
        $esperados = [];
        foreach ([$hoje, $amanha] as $dia) {
            if ($dia < $inicio || $dia > $fim) {
                continue;
            }
            foreach (['08:10', '08:40', '09:10', '09:40'] as $hora) {
                if (new \DateTimeImmutable($dia . ' ' . $hora, $agora->getTimezone()) >= $agora) {
                    $esperados[] = $dia . ' ' . $hora;
                }
            }
        }
        $this->autenticarAgenda();
        $this->consultar($url, false, $vinculos + ['data_inicio' => $inicio, 'data_fim' => $fim]);
        $this->assertResponseCode(200);
        $json = $this->jsonDisponibilidade();
        self::assertTrue($json['success'] ?? null);
        self::assertIsArray($json['horarios'] ?? null);
        self::assertSame($esperados, array_map(static fn (array $slot): string =>
            $slot['dia'] . ' ' . $slot['horario_inicio'], $json['horarios']));
    }

    public static function consultasLimiteE98(): array
    {
        $casos = [];
        foreach (['agenda' => '/agendamentos/get-disponiveis', 'horarios' => '/horarios/get-disponiveis'] as $nome => $url) {
            foreach ([
                '365 dias' => [1, 365, 200],
                '366 dias' => [1, 366, 200],
                '367 dias' => [1, 367, 422],
                'recorte para 366 dias' => [-400, 365, 200],
                'recorte para 367 dias' => [-400, 366, 422],
                'passado integral longo' => [-800, -1, 200],
                'um dia em futuro distante' => [800, 800, 200],
            ] as $tipo => [$inicio, $fim, $status]) {
                $casos[$nome . ' / ' . $tipo] = [$url, $inicio, $fim, $status];
            }
        }
        return $casos;
    }

    #[Group('hom006e98limite')]
    #[DataProvider('consultasLimiteE98')]
    public function testE98LimiteCivilInclusivo(string $url, int $deslocamentoInicio, int $deslocamentoFim, int $status): void
    {
        $vinculos = $this->prepararGradeHttpE91();
        $db = $this->bancoAgenda();
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertSame($db, \Cake\Datasource\ConnectionManager::get('test'));
        self::assertTrue($db->inTransaction());
        $hoje = new \DateTimeImmutable((string)$db->execute(
            "SELECT (CURRENT_TIMESTAMP AT TIME ZONE 'America/Sao_Paulo')::date::text"
        )->fetch('num')[0], new \DateTimeZone('America/Sao_Paulo'));
        $inicio = $hoje->modify(sprintf('%+d days', $deslocamentoInicio))->format('Y-m-d');
        $fim = $hoje->modify(sprintf('%+d days', $deslocamentoFim))->format('Y-m-d');

        // Garantir uma vaga no ultimo dia para detectar truncamento silencioso ou teto absoluto.
        if ($status === 200 && $deslocamentoFim > 0) {
            $db->execute('INSERT INTO public.periodos (estabelecimento_id, cadeia_id, status, dia_semana,
                data_personalizada, data_hora_inicio, data_hora_fim)
                VALUES (:est, 2, true, :semana, :personalizada, :inicio, :fim)', [
                'est' => self::A, 'semana' => (int)(new \DateTimeImmutable($fim))->format('w') + 1,
                'personalizada' => $fim . ' 00:00:00', 'inicio' => $fim . ' 08:10:00', 'fim' => $fim . ' 10:00:00',
            ]);
        }

        $this->autenticarAgenda();
        // A excecao esperada do PostgreSQL aborta apenas este savepoint, nao a transacao da fixture.
        $db->execute('SAVEPOINT hom006e98_http');
        try {
            $this->consultar($url, false, $vinculos + ['data_inicio' => $inicio, 'data_fim' => $fim]);
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006e98_http');
            $db->execute('RELEASE SAVEPOINT hom006e98_http');
        }
        $this->assertResponseCode($status);
        $json = $this->jsonDisponibilidade();
        self::assertSame($status === 200, $json['success'] ?? null);
        self::assertIsArray($json['horarios'] ?? null);
        if ($status === 422) {
            self::assertSame('Selecione um período de até 366 dias.', $json['error'] ?? null);
            self::assertSame([], $json['horarios']);
        } elseif ($deslocamentoFim < 0) {
            self::assertSame([], $json['horarios']);
        } else {
            $slots = array_map(static fn (array $slot): string =>
                $slot['dia'] . ' ' . $slot['horario_inicio'], $json['horarios']);
            self::assertContains($fim . ' 08:10', $slots);
            foreach ($json['horarios'] as $slot) {
                self::assertGreaterThanOrEqual(max($inicio, $hoje->format('Y-m-d')), $slot['dia']);
                self::assertLessThanOrEqual($fim, $slot['dia']);
            }
        }
    }

    #[Group('hom006e98limite')]
    public function testE98MotorRejeita367DiasSemController(): void
    {
        $vinculos = $this->prepararGradeHttpE91();
        $db = $this->bancoAgenda();
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertTrue($db->inTransaction());
        $estados = [];
        $db->execute('SAVEPOINT hom006e98_sql');
        try {
            $db->execute("SELECT * FROM public.fn_horarios_disponiveis(
                CAST(? AS integer), CAST(? AS integer), CAST(? AS integer), NULL::integer, NULL::integer,
                (CURRENT_TIMESTAMP AT TIME ZONE 'America/Sao_Paulo')::date + 1,
                (CURRENT_TIMESTAMP AT TIME ZONE 'America/Sao_Paulo')::date + 367
            )", [self::A, $vinculos['profissional_id'], $vinculos['servico_id']])->fetchAll('assoc');
        } catch (\Throwable $e) {
            for ($erro = $e; $erro !== null; $erro = $erro->getPrevious()) {
                $estados[] = $erro->getCode();
                if ($erro instanceof \PDOException) {
                    $estados[] = $erro->errorInfo[0] ?? null;
                }
            }
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006e98_sql');
            $db->execute('RELEASE SAVEPOINT hom006e98_sql');
        }
        self::assertContains('P0366', $estados, 'O limite deve ser aplicado no proprio motor.');
    }

    /** G4: parâmetros inválidos não chegam ao motor nem retornam erro interno. */
    private function consultarSugestoesG4(array $alteracoes): array
    {
        $this->autenticarAgenda();
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $dados = array_replace([
            'p_data_agendamento' => '2030-06-03',
            'p_hora_agendamento' => '09:00',
            'p_tipo' => 'recorrencia',
            'p_periodo' => 'semanal',
            'p_qtd_recorrencia' => 1,
            'p_estabelecimento_id' => self::B,
        ], $alteracoes);
        $this->get('/agendamentos/sugestoes?' . http_build_query($dados));
        return $this->jsonDisponibilidade();
    }

    public static function parametrosInvalidosG4(): array
    {
        $tipo = 'Tipo de sugestão inválido.';
        $data = 'Informe uma data válida.';
        $hora = 'Informe uma hora válida.';
        $periodo = 'Selecione uma periodicidade válida.';
        $quantidade = 'Informe de 1 a 52 recorrências.';
        return [
            'tipo desconhecido' => [['p_tipo' => 'outro'], $tipo],
            'tipo ausente' => [['p_tipo' => null], $tipo],
            'data inexistente' => [['p_data_agendamento' => '2030-02-30'], $data],
            'data ausente' => [['p_data_agendamento' => null], $data],
            'data infinita' => [['p_data_agendamento' => 'infinity'], $data],
            'hora inválida' => [['p_hora_agendamento' => '25:00'], $hora],
            'periodicidade desconhecida' => [['p_periodo' => 'diario'], $periodo],
            'periodicidade ausente' => [['p_periodo' => null], $periodo],
            'quantidade ausente' => [['p_qtd_recorrencia' => null], $quantidade],
            'quantidade zero' => [['p_qtd_recorrencia' => '0'], $quantidade],
            'quantidade negativa' => [['p_qtd_recorrencia' => '-1'], $quantidade],
            'quantidade decimal' => [['p_qtd_recorrencia' => '1.5'], $quantidade],
            'quantidade textual' => [['p_qtd_recorrencia' => '2abc'], $quantidade],
            'quantidade acima de 52' => [['p_qtd_recorrencia' => '53'], $quantidade],
            'quantidade em array' => [['p_qtd_recorrencia' => ['1']], $quantidade],
        ];
    }

    #[Group('hom006g4http')]
    #[DataProvider('parametrosInvalidosG4')]
    public function testG4HttpRejeitaParametrosInvalidos(array $alteracoes, string $mensagem): void
    {
        $this->prepararRetornoHttpE72(7, 7);
        $json = $this->consultarSugestoesG4($alteracoes);
        $this->assertResponseCode(422);
        self::assertFalse($json['success'] ?? null);
        self::assertSame([], $json['horarios'] ?? null);
        self::assertSame($mensagem, $json['error'] ?? null);
    }

    public static function prazosInvalidosG4(): array
    {
        return ['nulo' => [null], 'zero' => [0], 'negativo' => [-7]];
    }

    #[Group('hom006g4http')]
    #[DataProvider('prazosInvalidosG4')]
    public function testG4HttpPrazoDeRetornoDeveSerPositivo(?int $prazo): void
    {
        $this->prepararRetornoHttpE72($prazo, 7);
        $json = $this->consultarSugestaoHttpE72('retorno');
        $this->assertResponseCode(422);
        self::assertFalse($json['success'] ?? null);
        self::assertSame([], $json['horarios'] ?? null);
        self::assertSame('Configure o prazo de retorno nas configurações do estabelecimento.', $json['error'] ?? null);
    }

    #[Group('hom006g4http')]
    public function testG4HttpRecorrenciaIndependeDePrazoNegativo(): void
    {
        $this->prepararRetornoHttpE72(-7, 7);
        $this->conferirSugestaoHttpE72($this->consultarSugestoesG4([]));
    }

    #[Group('hom006g4http')]
    public function testG4HttpRecorrenciaAceitaLimiteDe52(): void
    {
        $this->prepararRetornoHttpE72(7, 7);
        $json = $this->consultarSugestoesG4(['p_qtd_recorrencia' => '52']);
        $this->assertResponseCode(200);
        self::assertTrue($json['success'] ?? null);
        self::assertCount(52, $json['horarios'] ?? []);
        self::assertSame('2030-06-10', $json['horarios'][0]['dia']);
        self::assertSame('2031-06-02', $json['horarios'][51]['dia']);
    }

    #[Group('hom006g4http')]
    public function testG4HttpHoraOmitidaPreservaPrimeiroHorario(): void
    {
        // O contrato SQL permite hora nula: selecionar o primeiro slot do dia.
        $this->prepararRetornoHttpE72(7, 7);
        $json = $this->consultarSugestoesG4(['p_hora_agendamento' => null]);
        $this->assertResponseCode(200);
        self::assertTrue($json['success'] ?? null);
        self::assertCount(1, $json['horarios'] ?? []);
        self::assertSame('2030-06-10', $json['horarios'][0]['dia']);
        self::assertSame('08:00', $json['horarios'][0]['horario_inicio']);
    }

    #[Group('hom006h22http')]
    public function testH22DisponibilidadeInformaDataFinalEVinculos(): void
    {
        $vinculos = $this->prepararGradeHttpE91();
        $json = $this->consultarE91Http('/agendamentos/get-disponiveis', null, $vinculos);
        $this->assertResponseCode(200);
        self::assertTrue($json['success'] ?? null);
        self::assertSame($vinculos['profissional_id'], $json['vinculos']['profissional_id']);
        self::assertSame($vinculos['servico_id'], $json['vinculos']['servico_id']);
        self::assertNull($json['vinculos']['local_id']);
        self::assertNull($json['vinculos']['convenio_id']);
        self::assertCount(3, $json['horarios']);
        foreach ($json['horarios'] as $horario) {
            self::assertSame('2030-06-10', $horario['data_fim']);
        }
    }

    #[Group('hom006h22http')]
    public function testH22DisponibilidadePreservaViradaDeDia(): void
    {
        $vinculos = $this->prepararGradeHttpE91();
        $db = $this->bancoAgenda();
        $db->execute("UPDATE public.periodos SET data_hora_inicio = '2030-06-10 23:00:00',
            data_hora_fim = '2030-06-10 23:59:00' WHERE estabelecimento_id = :est AND cadeia_id = 1
            AND dia_semana = 2 AND num_nonnulls(profissional_id, servico_id, local_id, convenio_id) = 0", ['est' => self::A]);
        $json = $this->consultarE91Http('/agendamentos/get-disponiveis', null, $vinculos);
        $this->assertResponseCode(200);
        self::assertTrue($json['success'] ?? null);
        self::assertCount(2, $json['horarios']);
        self::assertSame('23:00', $json['horarios'][0]['horario_inicio']);
        self::assertSame('00:00', $json['horarios'][0]['horario_fim']);
        self::assertSame('2030-06-11', $json['horarios'][0]['data_fim']);
        self::assertSame('23:30', $json['horarios'][1]['horario_inicio']);
        self::assertSame('00:30', $json['horarios'][1]['horario_fim']);
        self::assertSame('2030-06-11', $json['horarios'][1]['data_fim']);
    }

    public static function endpoints(): array
    {
        return [
            'agenda disponibilidade' => ['/agendamentos/get-disponiveis', false],
            'horarios disponibilidade' => ['/horarios/get-disponiveis', false],
            'agenda sugestoes' => ['/agendamentos/sugestoes', true],
        ];
    }

    public static function vinculosExternos(): array
    {
        $casos = [];
        foreach (self::endpoints() as $nome => [$url, $get]) {
            foreach (['profissional_id', 'servico_id', 'local_id', 'convenio_id'] as $campo) {
                $casos[$nome . ' / ' . $campo] = [$url, $get, $campo];
            }
        }
        return $casos;
    }

    private function criarVinculo(string $campo, int $estabelecimento): int
    {
        switch ($campo) {
            case 'servico_id': return (int)$this->servico($estabelecimento)->id;
            case 'profissional_id': return (int)$this->profissional($estabelecimento)->id;
            case 'convenio_id': return (int)$this->convenio($estabelecimento)->id;
            case 'local_id':
                $row = $this->bancoAgenda()->execute(
                    "INSERT INTO public.locais (estabelecimento_id, nome, endereco, ativar)
                     VALUES (:estabelecimento, 'HOM006 Local Disponibilidade', 'Ficticio', true) RETURNING id",
                    ['estabelecimento' => $estabelecimento]
                )->fetch('assoc');
                self::assertNotEmpty($row['id']);
                return (int)$row['id'];
            default: throw new \LogicException('Campo nao previsto.');
        }
    }

    private function consultar(string $url, bool $get, array $vinculos): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->enableCsrfToken();
        if ($get) {
            $dados = [
                'p_data_agendamento' => '2030-06-10', 'p_hora_agendamento' => '09:00',
                'p_tipo' => 'retorno', 'p_estabelecimento_id' => self::B,
            ];
            foreach ($vinculos as $campo => $valor) {
                $dados['p_' . $campo] = $valor;
            }
            $this->get($url . '?' . http_build_query($dados));
        } else {
            $this->post($url, array_replace([
                'data_inicio' => '2030-06-10', 'data_fim' => '2030-06-10',
                'estabelecimento_id' => self::B,
            ], $vinculos));
        }
    }

    private function jsonDisponibilidade(): array
    {
        self::assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        return $json;
    }

    private function assertConsultaRejeitada(): void
    {
        $this->assertResponseCode(422);
        $json = $this->jsonDisponibilidade();
        self::assertFalse($json['success'] ?? null);
        self::assertEmpty($json['horarios'] ?? []);
        $mensagem = (string)($json['message'] ?? $json['error'] ?? '');
        self::assertNotSame('', $mensagem);
        self::assertStringNotContainsString('SQLSTATE', $mensagem);
    }

    #[DataProvider('vinculosExternos')]
    public function testB18NaoConsultaVinculoExterno(string $url, bool $get, string $campo): void
    {
        $id = $this->criarVinculo($campo, self::B);
        $this->autenticarAgenda();
        $this->consultar($url, $get, [$campo => $id]);
        $this->assertConsultaRejeitada();
    }

    #[DataProvider('endpoints')]
    public function testB19RejeitaIdentificadorNaoEscalar(string $url, bool $get): void
    {
        $id = $this->criarVinculo('profissional_id', self::A);
        $this->autenticarAgenda();
        $this->consultar($url, $get, ['profissional_id' => [$id]]);
        $this->assertConsultaRejeitada();
    }

    #[DataProvider('endpoints')]
    public function testB20ConsultaLegitimaMantemContrato(string $url, bool $get): void
    {
        $vinculos = [];
        foreach (['profissional_id', 'servico_id', 'local_id', 'convenio_id'] as $campo) {
            $vinculos[$campo] = $this->criarVinculo($campo, self::A);
        }
        $this->autenticarAgenda();
        $this->consultar($url, $get, $vinculos);
        $this->assertResponseCode(200);
        $json = $this->jsonDisponibilidade();
        self::assertTrue($json['success'] ?? null);
        // Ausencia de horarios e um resultado valido: motor sera testado no bloco E.
        self::assertIsArray($json['horarios'] ?? null);
    }

    public static function funcoesDisponibilidade(): array
    {
        return [
            'horarios' => ['horarios'],
            'sugestoes' => ['sugestoes'],
        ];
    }

    public static function vinculosExternosBanco(): array
    {
        $casos = [];
        foreach (self::funcoesDisponibilidade() as $nome => [$funcao]) {
            foreach (['mesma conta' => 9112, 'outra conta' => self::B] as $escopo => $est) {
                foreach (['profissional_id', 'servico_id', 'local_id', 'convenio_id'] as $campo) {
                    $casos[$nome . ' / ' . $escopo . ' / ' . $campo] = [$funcao, $est, $campo];
                }
            }
        }
        return $casos;
    }

    private function consultarFuncaoBanco(string $funcao, array $vinculos): array
    {
        $d = array_replace([
            'profissional_id' => null, 'servico_id' => null,
            'local_id' => null, 'convenio_id' => null,
        ], $vinculos);
        $params = [self::A, $d['profissional_id'], $d['servico_id'], $d['local_id'], $d['convenio_id']];
        $db = $this->bancoAgenda();
        if ($funcao === 'horarios') {
            return $db->execute('SELECT * FROM public.fn_horarios_disponiveis(
                CAST(? AS integer), CAST(? AS integer), CAST(? AS integer),
                CAST(? AS integer), CAST(? AS integer), CAST(? AS date), CAST(? AS date))',
                [...$params, '2030-06-10', '2030-06-10'])->fetchAll('assoc');
        }
        if ($funcao === 'sugestoes') {
            return $db->execute('SELECT * FROM public.fn_sugestoes_agendamento(
                CAST(? AS date), CAST(? AS time), CAST(? AS text), CAST(? AS text),
                CAST(? AS integer), CAST(? AS integer), CAST(? AS integer), CAST(? AS integer),
                CAST(? AS integer), CAST(? AS integer))',
                ['2030-06-10', '09:00', 'retorno', null, null, ...$params])->fetchAll('assoc');
        }
        throw new \LogicException('Funcao nao prevista.');
    }

    #[DataProvider('vinculosExternosBanco')]
    public function testB21FuncaoRejeitaVinculoExterno(string $funcao, int $est, string $campo): void
    {
        $id = $this->criarVinculo($campo, $est);
        $db = $this->bancoAgenda();
        $erro = null;
        $db->execute('SAVEPOINT hom006_disponibilidade');
        try {
            $this->consultarFuncaoBanco($funcao, [$campo => $id]);
        } catch (\Throwable $e) {
            $erro = $e;
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_disponibilidade');
            $db->execute('RELEASE SAVEPOINT hom006_disponibilidade');
        }
        self::assertNotNull($erro, 'A funcao deve rejeitar explicitamente vinculo externo, mesmo que nao existam horarios.');
        $negado = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $negado = $negado || (string)$e->getCode() === '42501'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '42501');
        }
        self::assertTrue($negado, 'Esperada rejeicao de acesso SQLSTATE 42501; recebido: ' . $erro->getMessage());
        self::assertTrue($db->inTransaction());
    }

    #[DataProvider('funcoesDisponibilidade')]
    public function testB22FuncaoAceitaVinculosProprios(string $funcao): void
    {
        $vinculos = [];
        foreach (['profissional_id', 'servico_id', 'local_id', 'convenio_id'] as $campo) {
            $vinculos[$campo] = $this->criarVinculo($campo, self::A);
        }
        $db = $this->bancoAgenda();
        $db->execute('SAVEPOINT hom006_disponibilidade');
        try {
            $resultado = $this->consultarFuncaoBanco($funcao, $vinculos);
            self::assertIsArray($resultado);
            foreach ($resultado as $horario) {
                self::assertArrayHasKey('dia', $horario);
                self::assertArrayHasKey('horario_inicio', $horario);
                self::assertArrayHasKey('horario_fim', $horario);
            }
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_disponibilidade');
            $db->execute('RELEASE SAVEPOINT hom006_disponibilidade');
        }
        self::assertTrue($db->inTransaction());
    }

    private function desativarVinculoLocal(string $campo, int $id): void
    {
        $tabela = ['profissional_id' => 'profissionais', 'servico_id' => 'servicos',
            'convenio_id' => 'convenios', 'local_id' => 'locais'][$campo];
        $this->bancoAgenda()->execute("UPDATE public.{$tabela} SET ativar = false WHERE id = :id", ['id' => $id]);
    }

    #[DataProvider('vinculosExternos')]
    public function testB35NaoConsultaInativo(string $url, bool $get, string $campo): void
    {
        $id = $this->criarVinculo($campo, self::A);
        $this->desativarVinculoLocal($campo, $id);
        $this->autenticarAgenda();
        $this->consultar($url, $get, [$campo => $id]);
        $this->assertConsultaRejeitada();
    }

    public static function inativosBanco(): array
    {
        $casos = [];
        foreach (self::funcoesDisponibilidade() as [$funcao]) {
            foreach (['profissional_id', 'servico_id', 'local_id', 'convenio_id'] as $campo) {
                $casos[$funcao . ' / ' . $campo] = [$funcao, $campo];
            }
        }
        return $casos;
    }

    #[DataProvider('inativosBanco')]
    public function testB36FuncaoNaoConsultaInativo(string $funcao, string $campo): void
    {
        $id = $this->criarVinculo($campo, self::A);
        $this->desativarVinculoLocal($campo, $id);
        $db = $this->bancoAgenda();
        $erro = null;
        $db->execute('SAVEPOINT hom006_inativos');
        try {
            $this->consultarFuncaoBanco($funcao, [$campo => $id]);
        } catch (\Throwable $e) {
            $erro = $e;
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_inativos');
            $db->execute('RELEASE SAVEPOINT hom006_inativos');
        }
        self::assertNotNull($erro, 'Cadastro inativo deve ser rejeitado explicitamente.');
        $negado = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $negado = $negado || (string)$e->getCode() === '42501'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '42501');
        }
        self::assertTrue($negado, 'Esperada rejeicao SQLSTATE 42501; recebido: ' . $erro->getMessage());
        self::assertTrue($db->inTransaction());
    }

    public static function listasHorarios(): array
    {
        $campos = ['profissional_id', 'servico_id', 'local_id', 'convenio_id'];
        return array_combine($campos, array_map(static fn ($campo) => [$campo], $campos));
    }

    #[DataProvider('listasHorarios')]
    public function testB37HorariosListaSomenteAtivos(string $campo): void
    {
        $ativo = $this->criarVinculo($campo, self::A);
        $inativo = $this->criarVinculo($campo, self::A);
        $this->desativarVinculoLocal($campo, $inativo);
        $this->autenticarAgenda();
        $this->get('/horarios/agendamentos');
        $this->assertResponseCode(200);
        $variavel = ['profissional_id' => 'profissionais', 'servico_id' => 'servicos',
            'convenio_id' => 'convenios', 'local_id' => 'locais'][$campo];
        $lista = $this->viewVariable($variavel);
        self::assertIsIterable($lista);
        $ids = [];
        foreach ($lista as $chave => $valor) {
            $ids[] = (int)$chave;
        }
        self::assertContains($ativo, $ids);
        self::assertNotContains($inativo, $ids);
    }

    private function reativarVinculoLocal(string $campo, int $id): void
    {
        $tabela = ['profissional_id' => 'profissionais', 'servico_id' => 'servicos',
            'convenio_id' => 'convenios', 'local_id' => 'locais'][$campo];
        $this->bancoAgenda()->execute("UPDATE public.{$tabela} SET ativar = true WHERE id = :id", ['id' => $id]);
    }

    #[DataProvider('vinculosExternos')]
    public function testB46ConsultaHttpAceitaCadastroReativado(string $url, bool $get, string $campo): void
    {
        $id = $this->criarVinculo($campo, self::A);
        $this->desativarVinculoLocal($campo, $id);
        $this->reativarVinculoLocal($campo, $id);
        $this->autenticarAgenda();
        $this->consultar($url, $get, [$campo => $id]);
        $this->assertResponseCode(200);
        $json = $this->jsonDisponibilidade();
        self::assertTrue($json['success'] ?? null);
        self::assertIsArray($json['horarios'] ?? null);
    }

    #[DataProvider('inativosBanco')]
    public function testB47ConsultaBancoAceitaCadastroReativado(string $funcao, string $campo): void
    {
        $id = $this->criarVinculo($campo, self::A);
        $this->desativarVinculoLocal($campo, $id);
        $this->reativarVinculoLocal($campo, $id);
        $db = $this->bancoAgenda();
        $db->execute('SAVEPOINT hom006_reativado');
        try {
            $resultado = $this->consultarFuncaoBanco($funcao, [$campo => $id]);
            self::assertIsArray($resultado);
            foreach ($resultado as $horario) {
                self::assertArrayHasKey('dia', $horario);
                self::assertArrayHasKey('horario_inicio', $horario);
                self::assertArrayHasKey('horario_fim', $horario);
            }
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_reativado');
            $db->execute('RELEASE SAVEPOINT hom006_reativado');
        }
        self::assertTrue($db->inTransaction());
    }

    #[DataProvider('endpoints')]
    public function testB58ConsultaHttpNaoAceitaFornecedorAtivo(string $url, bool $get): void
    {
        $forn = $this->profissional(self::A, 2);
        self::assertTrue((bool)$forn->ativar);
        $this->autenticarAgenda();
        $this->consultar($url, $get, ['profissional_id' => (int)$forn->id]);
        $this->assertConsultaRejeitada();
    }

    #[DataProvider('funcoesDisponibilidade')]
    public function testB59ConsultaBancoNaoAceitaFornecedorAtivo(string $funcao): void
    {
        $forn = $this->profissional(self::A, 2);
        self::assertTrue((bool)$forn->ativar);
        $db = $this->bancoAgenda();
        $erro = null;
        $db->execute('SAVEPOINT hom006_fornecedor');
        try {
            $this->consultarFuncaoBanco($funcao, ['profissional_id' => (int)$forn->id]);
        } catch (\Throwable $e) {
            $erro = $e;
        } finally {
            $db->execute('ROLLBACK TO SAVEPOINT hom006_fornecedor');
            $db->execute('RELEASE SAVEPOINT hom006_fornecedor');
        }
        self::assertNotNull($erro, 'Fornecedor ativo deve ser rejeitado explicitamente.');
        $negado = false;
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            $negado = $negado || (string)$e->getCode() === '42501'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '42501');
        }
        self::assertTrue($negado, 'Esperado SQLSTATE 42501; recebido: ' . $erro->getMessage());
        self::assertTrue($db->inTransaction());
    }

    public function testB60HorariosNaoListaFornecedorAtivo(): void
    {
        $prof = $this->profissional(self::A, 1);
        $forn = $this->profissional(self::A, 2);
        self::assertTrue((bool)$forn->ativar);
        $this->autenticarAgenda();
        $this->get('/horarios/agendamentos');
        $this->assertResponseCode(200);
        $lista = $this->viewVariable('profissionais');
        self::assertIsIterable($lista);
        $ids = [];
        foreach ($lista as $chave => $valor) {
            $ids[] = (int)$chave;
        }
        self::assertContains((int)$prof->id, $ids);
        self::assertNotContains((int)$forn->id, $ids);
    }
}
