<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006e')]
class AgendamentosProgramacaoSemanalHom006Test extends Hom003Base
{
    private const SEGUNDA = '2030-06-10';
    private const TERCA = '2030-06-11';

    private function bancoProgramacao(): Connection
    {
        $db = $this->getTableLocator()->get('Agendamentos')->getConnection();
        self::assertTrue($db->inTransaction(), 'A fixture deve estar em transacao protegida.');
        return $db;
    }

    private function habilitar(string $entidade, int $id, bool $habilitada): void
    {
        $tabela = match ($entidade) {
            'profissional' => 'profissionais',
            'servico' => 'servicos',
            'convenio' => 'convenios',
            'local' => 'locais',
            default => throw new \LogicException('Entidade nao prevista'),
        };
        $this->bancoProgramacao()->execute(
            "UPDATE public.$tabela SET habilitar_programacao = CAST(:habilitada AS boolean)
             WHERE id = :id AND estabelecimento_id = :est",
            ['habilitada' => $habilitada ? 'true' : 'false', 'id' => $id, 'est' => self::A]
        );
    }

    private function criarEntidade(string $entidade, bool $habilitada): int
    {
        $id = match ($entidade) {
            'profissional' => (int)$this->profissional(self::A)->id,
            'servico' => (int)$this->servico(self::A, ['duracao' => '30'])->id,
            'convenio' => (int)$this->convenio(self::A)->id,
            'local' => (int)$this->bancoProgramacao()->execute(
                "INSERT INTO public.locais (estabelecimento_id, nome, endereco, ativar)
                 VALUES (:est, 'HOM006 E Programacao', 'Ficticio', true) RETURNING id",
                ['est' => self::A]
            )->fetch('assoc')['id'],
            default => throw new \LogicException('Entidade nao prevista'),
        };
        self::assertGreaterThan(0, $id);
        $this->habilitar($entidade, $id, $habilitada);
        return $id;
    }

    /** Cadeia 1: domingo=1, segunda=2, terca=3. Somente dados sinteticos. */
    private function semanal(int $dia, string $inicio, string $fim, array $vinculos = []): void
    {
        $ids = array_replace(['profissional' => null, 'servico' => null, 'convenio' => null, 'local' => null], $vinculos);
        $this->bancoProgramacao()->execute(
            'INSERT INTO public.periodos (estabelecimento_id, profissional_id, servico_id, convenio_id, local_id,
                cadeia_id, dia_semana, status, data_hora_inicio, data_hora_fim)
             VALUES (:est, :profissional, :servico, :convenio, :local, 1, :dia, true, :inicio, :fim)',
            ['est' => self::A, ...$ids, 'dia' => $dia,
                'inicio' => self::SEGUNDA . ' ' . $inicio . ':00', 'fim' => self::SEGUNDA . ' ' . $fim . ':00']
        );
    }

    private function prepararClinica(string $fim = '12:00'): void
    {
        $this->bancoProgramacao()->execute(
            'UPDATE public.estabelecimentos SET intervalo_atendimento = 30, habilitar_programacao = true WHERE id = :est',
            ['est' => self::A]
        );
        $this->semanal(2, '08:00', $fim);
        $this->semanal(3, '08:00', $fim);
    }

    /** Preserva contrato publico, incluindo fim, ordenacao e ausencia de duplicatas. */
    private function consultarProgramacao(array $vinculos = [], string $dia = self::SEGUNDA): array
    {
        $ids = array_replace(['profissional' => null, 'servico' => null, 'local' => null, 'convenio' => null], $vinculos);
        $db = $this->bancoProgramacao();
        $rows = $db->transactional(fn () => $db->execute(
            'SELECT * FROM public.fn_horarios_disponiveis(CAST(? AS integer), CAST(? AS integer), CAST(? AS integer),
                CAST(? AS integer), CAST(? AS integer), CAST(? AS date), CAST(? AS date)) ORDER BY horario_inicio, horario_fim',
            [self::A, $ids['profissional'], $ids['servico'], $ids['local'], $ids['convenio'], $dia, $dia]
        )->fetchAll('assoc'));
        $horarios = [];
        foreach ($rows as $row) {
            self::assertSame($dia, (string)$row['dia']);
            $horarios[] = $row['horario_inicio'] . '-' . $row['horario_fim'];
        }
        self::assertTrue($db->inTransaction());
        return $horarios;
    }

    private function manha(): array
    {
        return ['08:00-08:30', '08:30-09:00', '09:00-09:30', '09:30-10:00',
            '10:00-10:30', '10:30-11:00', '11:00-11:30', '11:30-12:00'];
    }

    /** Programacao com datas completas: nao inferir virada de dia pela hora. */
    private function periodoE92(int $cadeia, string $inicio, string $fim, array $vinculos = []): void
    {
        $ids = array_replace(['profissional' => null, 'servico' => null, 'convenio' => null, 'local' => null], $vinculos);
        $data = new \DateTimeImmutable($inicio);
        $this->bancoProgramacao()->execute(
            'INSERT INTO public.periodos (estabelecimento_id, profissional_id, servico_id, convenio_id, local_id,
                cadeia_id, dia_semana, status, data_personalizada, data_hora_inicio, data_hora_fim)
             VALUES (:est, :profissional, :servico, :convenio, :local, :cadeia, :dia, true, :personalizada, :inicio, :fim)',
            ['est' => self::A, ...$ids, 'cadeia' => $cadeia, 'dia' => (int)$data->format('w') + 1,
                'personalizada' => $cadeia === 2 ? $data->format('Y-m-d') . ' 00:00:00' : null,
                'inicio' => $inicio, 'fim' => $fim]
        );
    }

    private function jornadaNoturnaE92(): void
    {
        $this->configurarGradeE91();
        $this->periodoE92(1, self::SEGUNDA . ' 22:10:00', self::TERCA . ' 02:00:00');
    }

    public static function noitesSemanaisE92(): array
    {
        return [
            'segunda para terca' => [self::SEGUNDA, self::TERCA, '2030-06-12'],
            'sabado para domingo' => ['2030-06-15', '2030-06-16', '2030-06-17'],
        ];
    }

    #[Group('hom006e92')]
    #[DataProvider('noitesSemanaisE92')]
    public function testE92GradeNoturnaContinuaNaDataCivilSeguinte(string $dia, string $seguinte, string $fechado): void
    {
        $this->configurarGradeE91();
        $this->periodoE92(1, $dia . ' 22:10:00', $seguinte . ' 02:00:00');
        self::assertSame(['22:10', '22:40', '23:10', '23:40'], $this->iniciosE91([], $dia));
        self::assertSame(['00:10', '00:40', '01:10', '01:40'], $this->iniciosE91([], $seguinte));
        self::assertSame([], $this->consultarProgramacao([], $fechado));
        // Consulta isolada de outra semana deve reproduzir a jornada, sem depender de consulta anterior.
        $proxima = (new \DateTimeImmutable($seguinte))->modify('+7 days')->format('Y-m-d');
        self::assertSame(['00:10', '00:40', '01:10', '01:40'], $this->iniciosE91([], $proxima));
    }

    #[Group('hom006e92')]
    public function testE92ExcecaoNoturnaMantemAberturaNosDoisDias(): void
    {
        $this->prepararClinica();
        $this->periodoE92(2, self::SEGUNDA . ' 22:10:00', self::TERCA . ' 02:00:00');
        self::assertSame(['22:10', '22:40', '23:10', '23:40'], $this->iniciosE91());
        self::assertSame(['00:10', '00:40', '01:10', '01:40'], $this->iniciosE91([], self::TERCA));
        self::assertSame($this->manha(), $this->consultarProgramacao([], '2030-06-17'));
        self::assertSame($this->manha(), $this->consultarProgramacao([], '2030-06-18'));
    }

    #[Group('hom006e92')]
    #[DataProvider('entidadesProgramaveis')]
    public function testE92RestricaoNoturnaNaoReiniciaGrade(string $entidade): void
    {
        $this->jornadaNoturnaE92();
        $vinculos = [$entidade => $this->criarEntidade($entidade, true)];
        $this->periodoE92(1, self::SEGUNDA . ' 23:15:00', self::TERCA . ' 01:15:00', $vinculos);
        self::assertSame(['23:40'], $this->iniciosE91($vinculos));
        self::assertSame(['00:10', '00:40', '01:10'], $this->iniciosE91($vinculos, self::TERCA));
    }

    public static function impedimentosNoturnosE92(): array
    {
        return ['bloqueio' => ['bloqueio'], 'atendimento existente' => ['ocupacao']];
    }

    #[Group('hom006e92')]
    #[DataProvider('impedimentosNoturnosE92')]
    public function testE92BloqueioOuOcupacaoNaoReiniciaGradeNaVirada(string $tipo): void
    {
        $this->jornadaNoturnaE92();
        $prof = $this->criarEntidade('profissional', false);
        $inicio = self::SEGUNDA . ' 23:45:00';
        $fim = self::TERCA . ' 00:25:00';
        if ($tipo === 'bloqueio') {
            $this->bloquearPeriodo($inicio, $fim, ['profissional' => $prof]);
        } else {
            $this->criarOcupacao($prof, 1, $inicio, $fim);
        }
        $antes = $this->estadoDuracao();
        self::assertSame(['22:10', '22:40', '23:10', '23:40'], $this->iniciosE91(['profissional' => $prof]));
        self::assertSame(['00:40', '01:10', '01:40'], $this->iniciosE91(['profissional' => $prof], self::TERCA));
        $this->conferirNegado($antes, $this->gravarE8(['profissional' => $prof,
            'inicio' => self::TERCA . ' 00:10:00', 'fim' => self::TERCA . ' 00:40:00']));
    }

    public static function iniciosManuaisNoturnosE92(): array
    {
        return [
            'inicio antes da meia noite' => [self::SEGUNDA . ' 23:40:00', 60, self::TERCA . ' 00:40:00', ['00:40', '01:10', '01:40']],
            'inicio na data civil escolhida' => [self::TERCA . ' 00:20:00', 30, self::TERCA . ' 00:50:00', ['00:10', '01:10', '01:40']],
        ];
    }

    #[Group('hom006e92')]
    #[DataProvider('iniciosManuaisNoturnosE92')]
    public function testE92GravacaoManualPreservaDataInicialETerminoCalculado(string $inicio, int $minutos, string $fim, array $livres): void
    {
        $this->jornadaNoturnaE92();
        $prof = $this->criarEntidade('profissional', false);
        $servico = (int)$this->servico(self::A, ['duracao' => (string)$minutos])->id;
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(['profissional' => $prof, 'servico' => $servico, 'inicio' => $inicio, 'fim' => null]);
        $this->conferirGravado($antes, $ret, $fim, $inicio);
        self::assertSame($livres, $this->iniciosE91(['profissional' => $prof], self::TERCA));
        $antes = $this->estadoDuracao();
        $this->conferirNegado($antes, $this->gravarE8(['profissional' => $prof,
            'inicio' => self::TERCA . ' 02:00:00', 'fim' => self::TERCA . ' 02:30:00']));
    }

    public static function jornadasAdjacentesNoturnasE92(): array
    {
        return [
            'divisao exatamente a meia noite' => [self::SEGUNDA . ' 22:10:00', self::TERCA . ' 00:00:00', ['22:10', '22:40', '23:10', '23:40']],
            'primeiro registro termina antes da meia noite' => [self::SEGUNDA . ' 20:10:00', self::SEGUNDA . ' 22:00:00',
                ['20:10', '20:40', '21:10', '21:40', '22:10', '22:40', '23:10', '23:40']],
        ];
    }

    // PEND-AGENDA-006: continuidade entre registros de dias diferentes adiada por decisao de negocio.
    #[Group('hom006pendnoturno')]
    #[Group('hom006e92')]
    #[DataProvider('jornadasAdjacentesNoturnasE92')]
    public function testE92JornadaContinuaEmRegistrosAdjacentesPreservaOrigem(string $inicio, string $divisao, array $primeiroDia): void
    {
        $this->configurarGradeE91();
        $this->periodoE92(1, $inicio, $divisao);
        $this->periodoE92(1, $divisao, self::TERCA . ' 02:00:00');
        self::assertSame($primeiroDia, $this->iniciosE91());
        self::assertSame(['00:10', '00:40', '01:10', '01:40'], $this->iniciosE91([], self::TERCA));
    }

    #[Group('hom006e92')]
    public function testE92IntervaloRealReiniciaGradeDeNovaJornada(): void
    {
        $this->jornadaNoturnaE92();
        $this->periodoE92(1, self::TERCA . ' 03:25:00', self::TERCA . ' 04:30:00');
        self::assertSame(['00:10', '00:40', '01:10', '01:40', '03:25', '03:55', '04:25'], $this->iniciosE91([], self::TERCA));
    }

    #[Group('hom006e92')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE92SugestaoDeMadrugadaRespeitaDataCivilEGrade(string $tipo): void
    {
        $this->configurarGradeE91();
        $this->bancoProgramacao()->execute('UPDATE public.estabelecimentos SET retorno_atendimento = 7 WHERE id = :est', ['est' => self::A]);
        $this->periodoE92(1, '2030-06-09 22:10:00', self::SEGUNDA . ' 02:00:00');
        $this->conferirSugestaoE72($tipo, '00:10', '00:10-00:40');
    }

    /** DEC-006-69/70: a grade usa a abertura da clinica, nao a meia-noite. */
    private function configurarGradeE91(): void
    {
        $db = $this->bancoProgramacao();
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertSame($db, \Cake\Datasource\ConnectionManager::get('test'));
        $db->execute('UPDATE public.estabelecimentos SET intervalo_atendimento = 30, habilitar_programacao = true WHERE id = :est',
            ['est' => self::A]);
    }

    private function iniciosE91(array $vinculos = [], string $dia = self::SEGUNDA): array
    {
        return array_map(static fn (string $slot): string => substr($slot, 0, 5), $this->consultarProgramacao($vinculos, $dia));
    }

    #[Group('hom006e91')]
    public function testE91GradeComecaNaAberturaDeCadaDia(): void
    {
        $this->configurarGradeE91();
        $this->semanal(2, '08:10', '10:00');
        $this->semanal(3, '14:20', '16:00');
        self::assertSame(['08:10-08:40', '08:40-09:10', '09:10-09:40', '09:40-10:10'], $this->consultarProgramacao());
        self::assertSame(['14:20-14:50', '14:50-15:20', '15:20-15:50', '15:50-16:20'], $this->consultarProgramacao([], self::TERCA));
    }

    public static function periodosContinuosE91(): array
    {
        return ['adjacentes' => ['09:00'], 'sobrepostos' => ['08:50']];
    }

    #[Group('hom006e91')]
    #[DataProvider('periodosContinuosE91')]
    public function testE91PeriodosContinuosNaoReiniciamGrade(string $segundaAbertura): void
    {
        $this->configurarGradeE91();
        $this->semanal(2, '08:10', '09:00');
        $this->semanal(2, $segundaAbertura, '11:00');
        self::assertSame(['08:10', '08:40', '09:10', '09:40', '10:10', '10:40'], $this->iniciosE91());
    }

    #[Group('hom006e91')]
    public function testE91PreservaJornadasSeparadasJaCadastradas(): void
    {
        // Compatibilidade com programacoes existentes; nao cria conceito de turno.
        $this->configurarGradeE91();
        $this->semanal(2, '08:10', '09:20');
        $this->semanal(2, '13:45', '15:00');
        self::assertSame(['08:10', '08:40', '09:10', '13:45', '14:15', '14:45'], $this->iniciosE91());
    }

    #[Group('hom006e91')]
    #[DataProvider('entidadesProgramaveis')]
    public function testE91ProgramacaoEspecificaNaoMudaOrigemDaGrade(string $entidade): void
    {
        $this->configurarGradeE91();
        $this->semanal(2, '08:10', '12:00');
        $id = $this->criarEntidade($entidade, true);
        $this->semanal(2, '08:25', '11:15', [$entidade => $id]);
        self::assertSame(['08:40', '09:10', '09:40', '10:10', '10:40', '11:10'], $this->iniciosE91([$entidade => $id]));
    }

    #[Group('hom006e91')]
    public function testE91BloqueioNaoReiniciaGrade(): void
    {
        $this->configurarGradeE91();
        $this->semanal(2, '08:10', '12:00');
        $this->bloquearPeriodo(self::SEGUNDA . ' 08:35:00', self::SEGUNDA . ' 09:05:00');
        self::assertSame(['08:10', '09:10', '09:40', '10:10', '10:40', '11:10', '11:40'], $this->iniciosE91());
    }

    #[Group('hom006e91')]
    public function testE91ExcecaoDaClinicaDefineAberturaReal(): void
    {
        $this->configurarGradeE91();
        $this->semanal(2, '08:00', '12:00');
        $this->personalizada(self::SEGUNDA, '14:20', '16:00');
        self::assertSame(['14:20', '14:50', '15:20', '15:50'], $this->iniciosE91());
    }

    public static function duracoesGradeE91(): array
    {
        return ['15 minutos' => [15], '30 minutos' => [30], '45 minutos' => [45], '60 minutos' => [60], '90 minutos' => [90]];
    }

    #[Group('hom006e91')]
    #[DataProvider('duracoesGradeE91')]
    public function testE91DuracaoNaoMudaIniciosOferecidos(int $minutos): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $serv = (int)$this->servico(self::A, ['duracao' => (string)$minutos])->id;
        $this->criarE8(['profissional' => $prof, 'fim' => self::SEGUNDA . ' 08:45:00']);
        $esperado = [];
        foreach (['09:00', '09:30', '10:00', '10:30', '11:00', '11:30'] as $inicio) {
            $fim = (new \DateTimeImmutable(self::SEGUNDA . ' ' . $inicio))->modify('+' . $minutos . ' minutes')->format('H:i');
            $esperado[] = $inicio . '-' . $fim;
        }
        self::assertSame($esperado, $this->consultarProgramacao(['profissional' => $prof, 'servico' => $serv]));
    }

    public static function limitesInicioE91(): array
    {
        return [
            'outro atendimento' => ['ocupacao', '09:45', '10:45'],
            'bloqueio' => ['bloqueio', '09:30', '10:30'],
            'fechamento da clinica' => ['clinica', '11:30', '12:30'],
            'fim da jornada profissional' => ['profissional', '11:00', '12:00'],
        ];
    }

    #[Group('hom006e91')]
    #[DataProvider('limitesInicioE91')]
    public function testE91InicioLivrePermiteTerminoAlemDaRestricao(string $restricao, string $inicio, string $fim): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', $restricao === 'profissional');
        $serv = (int)$this->servico(self::A, ['duracao' => '60'])->id;
        if ($restricao === 'ocupacao') {
            $this->criarE8(['profissional' => $prof, 'inicio' => self::SEGUNDA . ' 10:00:00', 'fim' => self::SEGUNDA . ' 10:30:00']);
        } elseif ($restricao === 'bloqueio') {
            $this->bloquearPeriodo(self::SEGUNDA . ' 10:00:00', self::SEGUNDA . ' 11:00:00', ['profissional' => $prof]);
        } elseif ($restricao === 'profissional') {
            $this->semanal(2, '08:00', '11:30', ['profissional' => $prof]);
        }
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(['profissional' => $prof, 'servico' => $serv,
            'inicio' => self::SEGUNDA . ' ' . $inicio . ':00', 'fim' => null]);
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' ' . $fim . ':00', self::SEGUNDA . ' ' . $inicio . ':00');
        self::assertSame(self::SEGUNDA . ' ' . $inicio . ':00', $ret['data_hora_inicio']);
    }

    #[Group('hom006e91')]
    public function testE91OcupacaoRealImpedeInicioInternoMasPermiteExtremidade(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $this->criarE8(['profissional' => $prof, 'inicio' => self::SEGUNDA . ' 09:45:00', 'fim' => self::SEGUNDA . ' 10:30:00']);
        self::assertSame(['08:00', '08:30', '09:00', '09:30', '10:30', '11:00', '11:30'], $this->iniciosE91(['profissional' => $prof]));
        $antes = $this->estadoDuracao();
        $this->conferirNegado($antes, $this->gravarE8(['profissional' => $prof, 'inicio' => self::SEGUNDA . ' 10:00:00', 'fim' => self::SEGUNDA . ' 10:30:00']));
        $this->criarE8(['profissional' => $prof, 'inicio' => self::SEGUNDA . ' 10:30:00', 'fim' => self::SEGUNDA . ' 11:00:00']);
        self::assertSame(['08:00', '08:30', '09:00', '09:30', '11:00', '11:30'], $this->iniciosE91(['profissional' => $prof]));
    }

    #[Group('hom006e91')]
    public function testE91InicioManualForaDaGradeNaoExigeLiberacao(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $this->criarE8(['profissional' => $prof, 'fim' => self::SEGUNDA . ' 08:45:00']);
        self::assertNotContains('08:45', $this->iniciosE91(['profissional' => $prof]));
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(['profissional' => $prof, 'inicio' => self::SEGUNDA . ' 08:45:00', 'fim' => self::SEGUNDA . ' 09:15:00']);
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' 09:15:00', self::SEGUNDA . ' 08:45:00');
        self::assertSame(self::SEGUNDA . ' 08:45:00', $ret['data_hora_inicio']);
        self::assertSame(['09:30', '10:00', '10:30', '11:00', '11:30'], $this->iniciosE91(['profissional' => $prof]));
    }

    #[Group('hom006e91')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE91SugestaoMantemInicioLivreApesarDoTermino(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $prof = $this->criarEntidade('profissional', false);
        $serv = (int)$this->servico(self::A, ['duracao' => '60'])->id;
        $this->criarE8(['profissional' => $prof, 'inicio' => self::SEGUNDA . ' 10:00:00', 'fim' => self::SEGUNDA . ' 10:30:00']);
        $this->conferirSugestaoE72($tipo, '09:30', '09:30-10:30', ['profissional' => $prof, 'servico' => $serv]);
        $this->conferirSugestaoE72($tipo, '11:30', '11:30-12:30', ['profissional' => $prof, 'servico' => $serv]);
    }

    /** E7.2: mesma data-alvo para retorno e recorrencia semanal, sem antecipar G. */
    public static function tiposSugestaoE72(): array
    {
        return ['retorno' => ['retorno'], 'recorrencia semanal' => ['recorrencia']];
    }

    private function prepararSugestaoE72(string $fim = '12:00'): void
    {
        $this->prepararClinica($fim);
        $this->bancoProgramacao()->execute(
            'UPDATE public.estabelecimentos SET retorno_atendimento = 7 WHERE id = :est',
            ['est' => self::A]
        );
    }

    private function consultarSugestaoE72(string $tipo, string $hora, array $vinculos = []): array
    {
        $ids = array_replace(['profissional' => null, 'servico' => null, 'local' => null, 'convenio' => null], $vinculos);
        $db = $this->bancoProgramacao();
        $rows = $db->transactional(fn () => $db->execute(
            'SELECT * FROM public.fn_sugestoes_agendamento(CAST(? AS date), CAST(? AS time), CAST(? AS text),
                CAST(? AS text), CAST(? AS integer), CAST(? AS integer), CAST(? AS integer),
                CAST(? AS integer), CAST(? AS integer), CAST(? AS integer))',
            ['2030-06-03', $hora, $tipo, $tipo === 'recorrencia' ? 'semanal' : null,
                $tipo === 'recorrencia' ? 1 : null, self::A, $ids['profissional'], $ids['servico'],
                $ids['local'], $ids['convenio']]
        )->fetchAll('assoc'));
        self::assertTrue($db->inTransaction());
        return $rows;
    }

    /** Nao aceitar resposta vazia ou horario fora da consulta publica como falso positivo. */
    private function conferirSugestaoE72(string $tipo, string $hora, string $esperado,
        array $vinculos = [], string $dia = self::SEGUNDA): array
    {
        $rows = $this->consultarSugestaoE72($tipo, $hora, $vinculos);
        self::assertCount(1, $rows, 'Deve existir exatamente uma sugestao nesta fixture.');
        $row = $rows[0];
        self::assertSame(['dia', 'dia_semana_num', 'horario_inicio', 'horario_fim', 'dia_semana_nome'], array_keys($row));
        self::assertSame($dia, (string)$row['dia']);
        self::assertSame((int)(new \DateTimeImmutable($dia))->format('w') + 1, (int)$row['dia_semana_num']);
        self::assertSame($dia === self::SEGUNDA ? 'Segunda-feira' : 'Terça-feira', $row['dia_semana_nome']);
        $slot = $row['horario_inicio'] . '-' . $row['horario_fim'];
        self::assertSame($esperado, $slot);
        self::assertContains($slot, $this->consultarProgramacao($vinculos, $dia), 'Sugestao diverge da consulta publica.');
        return $row;
    }

    /** G: clínica com funcionamento diário para isolar a política de calendário. */
    private function prepararCalendarioG(int $prazo = 7): void
    {
        $this->configurarGradeE91();
        foreach (range(1, 7) as $dia) {
            $this->semanal($dia, '08:00', '12:00');
        }
        $this->bancoProgramacao()->execute(
            'UPDATE public.estabelecimentos SET retorno_atendimento = :prazo WHERE id = :est',
            ['prazo' => $prazo, 'est' => self::A]
        );
    }

    private function sugestoesG(string $base, string $tipo, ?string $periodo, ?int $quantidade): array
    {
        $db = $this->bancoProgramacao();
        $rows = $db->transactional(fn () => $db->execute(
            'SELECT * FROM public.fn_sugestoes_agendamento(CAST(? AS date), CAST(? AS time), CAST(? AS text),
                CAST(? AS text), CAST(? AS integer), CAST(? AS integer), CAST(? AS integer),
                CAST(? AS integer), CAST(? AS integer), CAST(? AS integer))',
            [$base, '09:00', $tipo, $periodo, $quantidade, self::A, null, null, null, null]
        )->fetchAll('assoc'));
        self::assertTrue($db->inTransaction());
        foreach ($rows as $row) {
            self::assertSame(['dia', 'dia_semana_num', 'horario_inicio', 'horario_fim', 'dia_semana_nome'], array_keys($row));
            self::assertSame('09:00', $row['horario_inicio']);
            self::assertSame('09:30', $row['horario_fim']);
        }
        return array_map(static fn (array $row): string => (string)$row['dia'], $rows);
    }

    public static function calendariosG(): array
    {
        return [
            'semanal' => ['2030-06-03', 'semanal', ['2030-06-10', '2030-06-17', '2030-06-24']],
            'quinzenal' => ['2030-06-03', 'quinzenal', ['2030-06-18', '2030-07-03', '2030-07-18']],
            'mensal dia 31' => ['2030-01-31', 'mensal', ['2030-02-28', '2030-03-31', '2030-04-30']],
            'trimestral' => ['2030-01-31', 'trimestral', ['2030-04-30', '2030-07-31', '2030-10-31']],
            'semestral' => ['2030-08-31', 'semestral', ['2031-02-28', '2031-08-31', '2032-02-29']],
            'anual bissexto' => ['2032-02-29', 'anual', ['2033-02-28', '2034-02-28', '2035-02-28', '2036-02-29']],
        ];
    }

    #[Group('hom006gcalendario')]
    #[DataProvider('calendariosG')]
    public function testGCalendarioAncorado(string $base, string $periodo, array $esperados): void
    {
        $this->prepararCalendarioG();
        self::assertSame($esperados, $this->sugestoesG($base, 'recorrencia', $periodo, count($esperados)));
    }

    #[Group('hom006gcalendario')]
    public function testGDeslocamentoPontualNaoAlteraAncora(): void
    {
        $this->prepararCalendarioG();
        $this->bloquearPeriodo('2030-06-10 00:00:00', '2030-06-11 00:00:00');
        self::assertSame(['2030-06-11', '2030-06-17', '2030-06-24'],
            $this->sugestoesG('2030-06-03', 'recorrencia', 'semanal', 3));
    }

    #[Group('hom006gcalendario')]
    public function testGRecorrenciaParcialNaoInvadeProximaJanela(): void
    {
        $this->prepararCalendarioG();
        // A terceira ocorrência (24/06) não tem vaga antes da quarta (01/07).
        $this->bloquearPeriodo('2030-06-24 00:00:00', '2030-07-01 00:00:00');
        self::assertNotEmpty($this->consultarProgramacao([], '2030-07-01'));
        self::assertSame(['2030-06-10', '2030-06-17'],
            $this->sugestoesG('2030-06-03', 'recorrencia', 'semanal', 4));
    }

    public static function limitesRetornoG(): array
    {
        return [
            'ultimo dia permitido' => ['2030-07-09', ['2030-07-09']],
            'primeiro dia fora do limite' => ['2030-07-10', []],
        ];
    }

    #[Group('hom006gcalendario')]
    #[DataProvider('limitesRetornoG')]
    public function testGRetornoJanelaDeTrintaDatas(string $reabertura, array $esperados): void
    {
        $this->prepararCalendarioG();
        $this->bloquearPeriodo('2030-06-10 00:00:00', $reabertura . ' 00:00:00');
        self::assertNotEmpty($this->consultarProgramacao([], $reabertura));
        self::assertSame($esperados, $this->sugestoesG('2030-06-03', 'retorno', null, null));
    }

    public static function prazosInvalidosG(): array
    {
        return ['zero' => [0], 'negativo' => [-1]];
    }

    #[Group('hom006gcalendario')]
    #[DataProvider('prazosInvalidosG')]
    public function testGRetornoNaoSugerePrazoNaoPositivo(int $prazo): void
    {
        $this->prepararCalendarioG($prazo);
        self::assertNotEmpty($this->consultarProgramacao([], '2030-06-03'));
        self::assertSame([], $this->sugestoesG('2030-06-03', 'retorno', null, null));
    }

    #[Group('hom006gcalendario')]
    public function testGRecorrenciaTrimestralLimitaBuscaIndividual(): void
    {
        $this->prepararCalendarioG();
        $this->bloquearPeriodo('2030-04-30 00:00:00', '2030-05-30 00:00:00');
        self::assertNotEmpty($this->consultarProgramacao([], '2030-05-30'));
        self::assertSame([], $this->sugestoesG('2030-01-31', 'recorrencia', 'trimestral', 2));
    }

    #[Group('hom006gcalendario')]
    public function testGQuantidadeDeCinquentaEDuasRecorrencias(): void
    {
        $this->prepararCalendarioG();
        $esperados = [];
        $base = new \DateTimeImmutable('2030-06-03');
        for ($i = 1; $i <= 52; $i++) {
            $esperados[] = $base->modify('+' . ($i * 7) . ' days')->format('Y-m-d');
        }
        self::assertSame($esperados, $this->sugestoesG('2030-06-03', 'recorrencia', 'semanal', 52));
    }

    #[Group('hom006gcalendario')]
    public function testGQuantidadeAcimaDoLimiteNaoTruncaSilenciosamente(): void
    {
        $this->prepararCalendarioG();
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('52');
        $this->sugestoesG('2030-06-03', 'recorrencia', 'semanal', 53);
    }

    #[Group('hom006e72')]
    public function testE72RetornoSemPrazoNaoSugereHorario(): void
    {
        $this->prepararSugestaoE72();
        $this->bancoProgramacao()->execute(
            'UPDATE public.estabelecimentos SET retorno_atendimento = NULL WHERE id = :est',
            ['est' => self::A]
        );
        self::assertNotEmpty($this->consultarProgramacao(), 'A fixture precisa ter disponibilidade real.');
        self::assertSame([], $this->consultarSugestaoE72('retorno', '09:00'));
    }

    #[Group('hom006e72')]
    public function testE72RecorrenciaSemPrazoDeRetornoMantemDisponibilidade(): void
    {
        $this->prepararSugestaoE72();
        $this->bancoProgramacao()->execute(
            'UPDATE public.estabelecimentos SET retorno_atendimento = NULL WHERE id = :est',
            ['est' => self::A]
        );
        $this->conferirSugestaoE72('recorrencia', '09:00', '09:00-09:30');
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoPriorizaHoraOriginal(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $this->conferirSugestaoE72($tipo, '09:00', '09:00-09:30');
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoUsaProximoHorarioPosterior(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $this->bloquearPeriodo(self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00');
        $this->conferirSugestaoE72($tipo, '09:00', '10:00-10:30');
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoPrefereAnteriorNaMesmaData(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $this->bloquearPeriodo(self::SEGUNDA . ' 10:00:00', self::SEGUNDA . ' 12:00:00');
        $this->conferirSugestaoE72($tipo, '10:00', '09:30-10:00');
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoAvancaSomenteQuandoDiaIndisponivel(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $this->bloquearPeriodo(self::SEGUNDA . ' 00:00:00', self::SEGUNDA . ' 23:59:59');
        $this->conferirSugestaoE72($tipo, '09:00', '09:00-09:30', [], self::TERCA);
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoNaoAmpliaClinica(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '07:00', '14:00', ['profissional' => $prof]);
        $this->conferirSugestaoE72($tipo, '07:00', '08:00-08:30', ['profissional' => $prof]);
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoProfissionalSemSemanaHerdaClinica(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $prof = $this->criarEntidade('profissional', true);
        $this->conferirSugestaoE72($tipo, '09:00', '09:00-09:30', ['profissional' => $prof]);
    }

    public static function tiposEntidadesSugestaoE72(): array
    {
        $casos = [];
        foreach (['retorno', 'recorrencia'] as $tipo) {
            foreach (['servico', 'convenio', 'local'] as $entidade) {
                $casos[$tipo . ' ' . $entidade] = [$tipo, $entidade];
            }
        }
        return $casos;
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposEntidadesSugestaoE72')]
    public function testE72SugestaoEntidadeSemDiaProprioNaoRestringe(string $tipo, string $entidade): void
    {
        $this->prepararSugestaoE72();
        $id = $this->criarEntidade($entidade, true);
        $this->semanal(3, '08:00', '09:00', [$entidade => $id]);
        $this->conferirSugestaoE72($tipo, '09:00', '09:00-09:30', [$entidade => $id]);
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposEntidadesSugestaoE72')]
    public function testE72SugestaoRespeitaIntersecaoComEntidade(string $tipo, string $entidade): void
    {
        $this->prepararSugestaoE72();
        $prof = $this->criarEntidade('profissional', true);
        $id = $this->criarEntidade($entidade, true);
        $this->semanal(2, '09:00', '11:00', ['profissional' => $prof]);
        $this->semanal(2, '10:00', '13:00', [$entidade => $id]);
        $this->conferirSugestaoE72($tipo, '09:00', '10:00-10:30', ['profissional' => $prof, $entidade => $id]);
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoPreservaJornadasSeparadas(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $this->semanal(2, '14:00', '18:00');
        $this->conferirSugestaoE72($tipo, '13:00', '14:00-14:30');
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoUsaProgramacaoPersonalizada(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $this->personalizada(self::SEGUNDA, '14:00', '15:00');
        $this->conferirSugestaoE72($tipo, '09:00', '14:00-14:30');
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoIgnoraProgramacaoDesabilitada(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $prof = $this->criarEntidade('profissional', true);
        $conv = $this->criarEntidade('convenio', false);
        $this->semanal(2, '09:00', '11:00', ['profissional' => $prof]);
        $this->semanal(2, '08:00', '08:30', ['convenio' => $conv]);
        $this->conferirSugestaoE72($tipo, '09:00', '09:00-09:30', ['profissional' => $prof, 'convenio' => $conv]);
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoUsaDuracaoRealEPermiteGravacao(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $prof = $this->criarEntidade('profissional', false);
        $serv = (int)$this->servico(self::A, ['duracao' => '60'])->id;
        $row = $this->conferirSugestaoE72($tipo, '09:00', '09:00-10:00', ['profissional' => $prof, 'servico' => $serv]);
        $antes = $this->estadoDuracao();
        $fim = $row['dia'] . ' ' . $row['horario_fim'] . ':00';
        $ret = $this->gravarDuracao($prof, $serv, $row['dia'] . ' ' . $row['horario_inicio'] . ':00', $fim);
        $this->conferirGravado($antes, $ret, $fim, self::SEGUNDA . ' 09:00:00');
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    #[Group('hom006e91b')]
    public function testE72SugestaoPreservaInicioAntesDoFimExpediente(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $serv = (int)$this->servico(self::A, ['duracao' => '60'])->id;
        $this->conferirSugestaoE72($tipo, '11:30', '11:30-12:30', ['servico' => $serv]);
    }

    private function statusGlobalSugestaoE72(bool $ocupa): int
    {
        $row = $this->bancoProgramacao()->execute(
            'SELECT id FROM public.status WHERE estabelecimento_id IS NULL AND ocupa_horario = CAST(:ocupa AS boolean)
                AND id NOT IN (2, 3) ORDER BY id LIMIT 1',
            ['ocupa' => $ocupa ? 'true' : 'false']
        )->fetch('assoc');
        self::assertIsArray($row, 'A fixture deve conter um status global adequado ao teste.');
        return (int)$row['id'];
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoRespeitaStatusQueNaoOcupa(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $prof = $this->criarEntidade('profissional', false);
        $this->criarOcupacao($prof, $this->statusGlobalSugestaoE72(false), self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00');
        $this->conferirSugestaoE72($tipo, '09:00', '09:00-09:30', ['profissional' => $prof]);
    }

    #[Group('hom006e72')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE72SugestaoRespeitaOcupacaoIniciadaDiaAnterior(string $tipo): void
    {
        $this->prepararSugestaoE72();
        $prof = $this->criarEntidade('profissional', false);
        $this->criarOcupacao($prof, $this->statusGlobalSugestaoE72(true), '2030-06-09 23:30:00', self::SEGUNDA . ' 08:30:00');
        $this->conferirSugestaoE72($tipo, '08:00', '08:30-09:00', ['profissional' => $prof]);
    }

    /** E8: usa o mesmo contrato publico e a auditoria dos fluxos operacionais. */
    private function gravarE8(array $extra = []): array
    {
        $d = array_replace([
            'id' => null, 'cliente' => null, 'servico' => null,
            'status' => $this->statusGlobalSugestaoE72(true),
            'profissional' => null, 'local' => null, 'convenio' => null,
            'inicio' => self::SEGUNDA . ' 08:00:00', 'fim' => self::SEGUNDA . ' 08:30:00',
            'descricao' => 'HOM006 E8', 'titulo' => 'HOM006 E8', 'liberado' => false,
        ], $extra);
        $db = $this->bancoProgramacao();
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertSame($db, \Cake\Datasource\ConnectionManager::get('test'));
        return \App\Service\ContextoAuditoria::executar($db, 9102, static fn (Connection $conn) => $conn->execute(
            'SELECT * FROM public.fn_agendamento(CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint),
                CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS bigint), CAST(? AS integer),
                CAST(? AS timestamp), CAST(? AS timestamp), CAST(? AS text), CAST(? AS varchar), CAST(? AS boolean))',
            [$d['id'], self::A, $d['cliente'], $d['servico'], $d['status'], $d['profissional'], $d['local'],
                $d['convenio'], $d['inicio'], $d['fim'], $d['descricao'], $d['titulo'], $d['liberado'] ? 'true' : 'false']
        )->fetch('assoc'));
    }

    private function criarE8(array $dados): int
    {
        $ret = $this->gravarE8($dados);
        self::assertSame(1, (int)$ret['code'], json_encode($ret, JSON_UNESCAPED_UNICODE));
        self::assertTrue($ret['status']);
        self::assertGreaterThan(0, (int)$ret['agendamento_id']);
        return (int)$ret['agendamento_id'];
    }

    private function conferirEdicaoE8(array $antes, array $ret, int $id, array $campos, bool $liberado = false): void
    {
        self::assertSame(1, (int)$ret['code'], json_encode($ret, JSON_UNESCAPED_UNICODE));
        self::assertTrue($ret['status']);
        self::assertSame($id, (int)$ret['agendamento_id']);
        $depois = $this->estadoDuracao();
        self::assertCount(count($antes['agenda']), $depois['agenda']);
        self::assertCount(count($antes['historico']) + 1, $depois['historico']);
        $agenda = $this->bancoProgramacao()->execute('SELECT * FROM public.agendamentos WHERE id = :id AND estabelecimento_id = :est',
            ['id' => $id, 'est' => self::A])->fetch('assoc');
        $registro = $depois['historico'][array_key_last($depois['historico'])];
        self::assertSame($id, (int)$registro['agendamento_id']);
        self::assertSame(9102, (int)$registro['usuario_id']);
        self::assertSame($liberado, $registro['liberado']);
        foreach ($campos as $campo => $valor) {
            self::assertSame($valor, is_int($valor) ? (int)$agenda[$campo] : $agenda[$campo]);
            self::assertSame($valor, is_int($valor) ? (int)$registro[$campo] : $registro[$campo]);
        }
        self::assertSame($antes['historico'], array_slice($depois['historico'], 0, count($antes['historico'])));
    }

    public static function trocasE8(): array
    {
        $casos = [];
        foreach (['profissional', 'servico', 'convenio', 'local'] as $entidade) {
            foreach (['indisponivel', 'disponivel', 'liberado'] as $modo) {
                $casos[$entidade . ' / ' . $modo] = [$entidade, $modo];
            }
        }
        return $casos;
    }

    #[Group('hom006e8')]
    #[DataProvider('trocasE8')]
    public function testE8TrocaVinculoComMesmoIntervalo(string $entidade, string $modo): void
    {
        $this->prepararClinica();
        $original = $this->criarEntidade($entidade, false);
        $destino = $this->criarEntidade($entidade, true);
        $prof = $entidade === 'profissional' ? $original : $this->criarEntidade('profissional', false);
        $base = ['profissional' => $prof, $entidade => $original];
        $id = $this->criarE8($base);
        $this->semanal(2, $modo === 'disponivel' ? '08:00' : '09:00', '12:00', [$entidade => $destino]);
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(array_replace($base, ['id' => $id, $entidade => $destino, 'liberado' => $modo === 'liberado']));
        if ($modo === 'indisponivel') {
            $this->conferirNegado($antes, $ret);
        } else {
            $this->conferirEdicaoE8($antes, $ret, $id, [$entidade . '_id' => $destino], $modo === 'liberado');
        }
    }

    #[Group('hom006e8')]
    public function testE8TrocaProfissionalOcupadoSemMudarHorario(): void
    {
        $this->prepararClinica();
        $a = $this->criarEntidade('profissional', false);
        $b = $this->criarEntidade('profissional', false);
        $id = $this->criarE8(['profissional' => $a]);
        $this->criarE8(['profissional' => $b]);
        $antes = $this->estadoDuracao();
        $this->conferirNegado($antes, $this->gravarE8(['id' => $id, 'profissional' => $b]));
    }

    private function statusE8(bool $ocupa, string $nome): int
    {
        $row = $this->bancoProgramacao()->execute(
            'INSERT INTO public.status (estabelecimento_id, nome, ativar, ocupa_horario)
             VALUES (:est, :nome, true, CAST(:ocupa AS boolean)) RETURNING id',
            ['est' => self::A, 'nome' => $nome, 'ocupa' => $ocupa ? 'true' : 'false']
        )->fetch('assoc');
        self::assertGreaterThan(0, (int)$row['id']);
        return (int)$row['id'];
    }

    public static function transicoesE8(): array
    {
        return [
            'ocupante para ocupante' => [true, true, false, true],
            'ocupante para livre' => [true, false, false, true],
            'livre para livre' => [false, false, false, true],
            'livre para ocupante' => [false, true, false, false],
            'livre para ocupante liberado' => [false, true, true, true],
        ];
    }

    #[Group('hom006e8')]
    #[DataProvider('transicoesE8')]
    public function testE8TransicaoStatusEmHorarioOcupado(bool $origem, bool $destino, bool $liberado, bool $aceita): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $anterior = $this->statusE8($origem, 'E8 origem');
        $novo = $this->statusE8($destino, 'E8 destino');
        $id = $this->criarE8(['profissional' => $prof, 'status' => $anterior]);
        $this->criarE8(['profissional' => $prof, 'liberado' => true]);
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(['id' => $id, 'profissional' => $prof, 'status' => $novo, 'liberado' => $liberado]);
        if (!$aceita) {
            $this->conferirNegado($antes, $ret);
        } else {
            $this->conferirEdicaoE8($antes, $ret, $id, ['statu_id' => $novo], $liberado);
        }
    }

    #[Group('hom006e8')]
    public function testE8RestaurarStatusLivreComHorarioDisponivel(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $livre = $this->statusE8(false, 'E8 livre');
        $ocupa = $this->statusE8(true, 'E8 ocupa');
        $id = $this->criarE8(['profissional' => $prof, 'status' => $livre]);
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(['id' => $id, 'profissional' => $prof, 'status' => $ocupa]);
        $this->conferirEdicaoE8($antes, $ret, $id, ['statu_id' => $ocupa]);
    }

    #[Group('hom006e8')]
    public function testE8NovoStatusLivreNaoExigeDisponibilidade(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $livre = $this->statusE8(false, 'E8 livre');
        $this->criarE8(['profissional' => $prof]);
        $this->bloquearPeriodo(self::SEGUNDA . ' 08:00:00', self::SEGUNDA . ' 09:00:00');
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(['profissional' => $prof, 'status' => $livre]);
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' 08:30:00');
        $depois = $this->estadoDuracao();
        $row = $depois['historico'][array_key_last($depois['historico'])];
        self::assertSame($livre, (int)$row['statu_id']);
        self::assertFalse($row['liberado']);
    }

    #[Group('hom006e8')]
    public function testE8EdicaoStatusLivrePodeAlterarIntervaloIndisponivel(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $livre = $this->statusE8(false, 'E8 livre');
        $id = $this->criarE8(['profissional' => $prof, 'status' => $livre]);
        $this->bloquearPeriodo(self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00');
        $antes = $this->estadoDuracao();
        $inicio = self::SEGUNDA . ' 09:00:00';
        $fim = self::SEGUNDA . ' 09:30:00';
        $ret = $this->gravarE8(['id' => $id, 'profissional' => $prof, 'status' => $livre, 'inicio' => $inicio, 'fim' => $fim]);
        $this->conferirEdicaoE8($antes, $ret, $id, ['data_hora_inicio' => $inicio, 'data_hora_fim' => $fim, 'statu_id' => $livre]);
    }

    #[Group('hom006e8')]
    public function testE8CorrecaoAdministrativaPreservaHorarioBloqueado(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $id = $this->criarE8(['profissional' => $prof]);
        $this->bloquearPeriodo(self::SEGUNDA . ' 08:00:00', self::SEGUNDA . ' 09:00:00');
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(['id' => $id, 'profissional' => $prof, 'titulo' => 'Titulo corrigido', 'descricao' => 'Descricao corrigida']);
        $this->conferirEdicaoE8($antes, $ret, $id, ['titulo' => 'Titulo corrigido', 'descricao' => 'Descricao corrigida']);
    }

    private function desativarVinculoE8(string $entidade, int $id): void
    {
        $tabela = match ($entidade) {
            'profissional' => 'profissionais',
            'servico' => 'servicos',
            'convenio' => 'convenios',
            'local' => 'locais',
            'status' => 'status',
            default => throw new \LogicException('Entidade nao prevista'),
        };
        $db = $this->bancoProgramacao();
        $db->execute("UPDATE public.$tabela SET ativar = false WHERE id = :id AND estabelecimento_id = :est",
            ['id' => $id, 'est' => self::A]);
        $row = $db->execute("SELECT ativar FROM public.$tabela WHERE id = :id AND estabelecimento_id = :est",
            ['id' => $id, 'est' => self::A])->fetch('assoc');
        self::assertIsArray($row);
        self::assertFalse($row['ativar']);
    }

    private function conferirInativoNegadoE8(array $antes, array $ret): void
    {
        self::assertSame($antes, $this->estadoDuracao(), 'Cadastro inativo nao pode gerar nova reserva nem auditoria.');
        self::assertSame(0, (int)$ret['code'], json_encode($ret, JSON_UNESCAPED_UNICODE));
        self::assertFalse($ret['status']);
        foreach (['agendamento_id', 'data_hora_inicio', 'data_hora_fim'] as $campo) {
            self::assertArrayHasKey($campo, $ret);
            self::assertNull($ret[$campo]);
        }
    }

    public static function inativosE8(): array
    {
        $casos = [];
        foreach (['profissional', 'servico', 'convenio', 'local'] as $entidade) {
            foreach ([false, true] as $liberado) {
                $casos[$entidade . ($liberado ? ' / liberado' : ' / normal')] = [$entidade, $liberado];
            }
        }
        return $casos;
    }

    #[Group('hom006e8')]
    #[Group('hom006e83b')]
    #[DataProvider('inativosE8')]
    public function testE8RestauracaoNaoReservaComVinculoInativo(string $entidade, bool $liberado): void
    {
        $this->prepararClinica();
        $vinculo = $this->criarEntidade($entidade, false);
        $prof = $entidade === 'profissional' ? $vinculo : $this->criarEntidade('profissional', false);
        $livre = $this->statusE8(false, 'E83B livre');
        $ocupa = $this->statusE8(true, 'E83B ocupa');
        $base = ['profissional' => $prof, $entidade => $vinculo, 'status' => $livre];
        $id = $this->criarE8($base);
        $this->desativarVinculoE8($entidade, $vinculo);
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(array_replace($base, ['id' => $id, 'status' => $ocupa, 'liberado' => $liberado]));
        $this->conferirInativoNegadoE8($antes, $ret);
    }

    #[Group('hom006e8')]
    #[Group('hom006e83b')]
    #[DataProvider('inativosE8')]
    public function testE8TrocaOperacionalNaoMantemOutroVinculoInativo(string $entidade, bool $liberado): void
    {
        $this->prepararClinica();
        $vinculo = $this->criarEntidade($entidade, false);
        $prof = $entidade === 'profissional' ? $vinculo : $this->criarEntidade('profissional', false);
        $base = ['profissional' => $prof, $entidade => $vinculo];
        $id = $this->criarE8($base);
        $outro = $entidade === 'profissional' ? 'servico' : 'profissional';
        $destino = $this->criarEntidade($outro, false);
        $this->desativarVinculoE8($entidade, $vinculo);
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(array_replace($base, ['id' => $id, $outro => $destino, 'liberado' => $liberado]));
        $this->conferirInativoNegadoE8($antes, $ret);
    }

    public static function entidadesInativasE8(): array
    {
        return [
            'profissional' => ['profissional'], 'servico' => ['servico'],
            'convenio' => ['convenio'], 'local' => ['local'],
        ];
    }

    #[Group('hom006e8')]
    #[Group('hom006e83b')]
    #[DataProvider('entidadesInativasE8')]
    public function testE8CancelamentoPreservaVinculoHistoricoInativo(string $entidade): void
    {
        $this->prepararClinica();
        $vinculo = $this->criarEntidade($entidade, false);
        $prof = $entidade === 'profissional' ? $vinculo : $this->criarEntidade('profissional', false);
        $base = ['profissional' => $prof, $entidade => $vinculo];
        $id = $this->criarE8($base);
        $livre = $this->statusE8(false, 'E83B livre');
        $this->desativarVinculoE8($entidade, $vinculo);
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(array_replace($base, ['id' => $id, 'status' => $livre]));
        $this->conferirEdicaoE8($antes, $ret, $id, ['statu_id' => $livre, $entidade . '_id' => $vinculo]);
    }

    #[Group('hom006e8')]
    #[Group('hom006e83b')]
    #[DataProvider('entidadesInativasE8')]
    public function testE8FimCalculadoIgualPreservaHistoricoInativo(string $entidade): void
    {
        $this->prepararClinica();
        $vinculo = $this->criarEntidade($entidade, false);
        $prof = $entidade === 'profissional' ? $vinculo : $this->criarEntidade('profissional', false);
        $base = ['profissional' => $prof, $entidade => $vinculo];
        $id = $this->criarE8($base);
        $this->desativarVinculoE8($entidade, $vinculo);
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(array_replace($base, ['id' => $id, 'fim' => null, 'descricao' => 'Correcao historica']));
        $this->conferirEdicaoE8($antes, $ret, $id, [
            $entidade . '_id' => $vinculo, 'data_hora_fim' => self::SEGUNDA . ' 08:30:00',
            'descricao' => 'Correcao historica',
        ]);
    }

    public static function liberacoesE83B(): array
    {
        return ['normal' => [false], 'liberado' => [true]];
    }

    #[Group('hom006e8')]
    #[Group('hom006e83b')]
    #[DataProvider('liberacoesE83B')]
    public function testE8NovaReservaNaoMantemStatusOcupanteInativo(bool $liberado): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $destino = $this->criarEntidade('profissional', false);
        $status = $this->statusE8(true, 'E83B ocupa');
        $id = $this->criarE8(['profissional' => $prof, 'status' => $status]);
        $this->desativarVinculoE8('status', $status);
        $antes = $this->estadoDuracao();
        $ret = $this->gravarE8(['id' => $id, 'profissional' => $destino, 'status' => $status, 'liberado' => $liberado]);
        $this->conferirInativoNegadoE8($antes, $ret);
    }

    public function testE01ClinicaOfereceProgramacaoSemanal(): void
    {
        $this->prepararClinica();
        self::assertSame($this->manha(), $this->consultarProgramacao());
    }

    public static function limitesClinica(): array
    {
        return ['inicio anterior' => ['07:30', '10:00', ['08:00-08:30', '08:30-09:00', '09:00-09:30', '09:30-10:00']],
            'fim posterior' => ['10:00', '13:00', ['10:00-10:30', '10:30-11:00', '11:00-11:30', '11:30-12:00']]];
    }

    #[DataProvider('limitesClinica')]
    public function testE02ProfissionalNaoAmpliaClinica(string $inicio, string $fim, array $esperado): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, $inicio, $fim, ['profissional' => $prof]);
        self::assertSame($esperado, $this->consultarProgramacao(['profissional' => $prof]));
    }

    public function testE03ProfissionalNaoAbreDiaFechado(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(1, '08:00', '12:00', ['profissional' => $prof]);
        self::assertSame([], $this->consultarProgramacao(['profissional' => $prof], '2030-06-16'));
    }

    public static function flagsProgramacao(): array
    {
        return ['desabilitada' => [false], 'habilitada sem periodos' => [true]];
    }

    #[DataProvider('flagsProgramacao')]
    public function testE04ProfissionalSemProgramacaoHerdaClinica(bool $flag): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', $flag);
        self::assertSame($this->manha(), $this->consultarProgramacao(['profissional' => $prof]));
    }

    public function testE05ProfissionalComSemanaPropriaNaoHerdaDiaOmitido(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '09:00', '10:00', ['profissional' => $prof]);
        self::assertSame(['09:00-09:30', '09:30-10:00'], $this->consultarProgramacao(['profissional' => $prof]));
        self::assertSame([], $this->consultarProgramacao(['profissional' => $prof], self::TERCA));
    }

    public function testE06ProfissionalPreservaPeriodosSeparados(): void
    {
        $this->prepararClinica('18:00');
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '08:00', '09:00', ['profissional' => $prof]);
        $this->semanal(2, '14:00', '15:00', ['profissional' => $prof]);
        self::assertSame(['08:00-08:30', '08:30-09:00', '14:00-14:30', '14:30-15:00'],
            $this->consultarProgramacao(['profissional' => $prof]));
    }

    public static function entidadesRestritivas(): array
    {
        return ['servico' => ['servico'], 'convenio' => ['convenio'], 'local' => ['local']];
    }

    #[DataProvider('entidadesRestritivas')]
    public function testE07EntidadeSemDiaProprioNaoRestringeProfissional(string $entidade): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '09:00', '10:00', ['profissional' => $prof]);
        $id = $this->criarEntidade($entidade, true);
        $this->semanal(3, '08:00', '09:00', [$entidade => $id]);
        self::assertSame(['09:00-09:30', '09:30-10:00'], $this->consultarProgramacao(['profissional' => $prof, $entidade => $id]));
    }

    #[DataProvider('entidadesRestritivas')]
    public function testE08EntidadeRestringeSemAmpliarProfissional(string $entidade): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '09:00', '11:00', ['profissional' => $prof]);
        $id = $this->criarEntidade($entidade, true);
        $this->semanal(2, '10:00', '13:00', [$entidade => $id]);
        self::assertSame(['10:00-10:30', '10:30-11:00'], $this->consultarProgramacao(['profissional' => $prof, $entidade => $id]));
    }

    public static function entidadesProgramaveis(): array
    {
        return ['profissional' => ['profissional'], ...self::entidadesRestritivas()];
    }

    #[DataProvider('entidadesProgramaveis')]
    public function testE09ProgramacaoDesabilitadaPreservadaNaoRestringe(string $entidade): void
    {
        $this->prepararClinica();
        $id = $this->criarEntidade($entidade, false);
        $this->semanal(2, '08:00', '08:30', [$entidade => $id]);
        $vinculos = [$entidade => $id];
        // Outra entidade habilitada nao pode reintroduzir o periodo desabilitado.
        $outra = $entidade === 'profissional' ? 'convenio' : 'profissional';
        $outroId = $this->criarEntidade($outra, true);
        $this->semanal(2, '09:00', '11:00', [$outra => $outroId]);
        $vinculos[$outra] = $outroId;
        self::assertSame(['09:00-09:30', '09:30-10:00', '10:00-10:30', '10:30-11:00'], $this->consultarProgramacao($vinculos));
    }

    public function testE10TodasAsProgramacoesSaoCombinadas(): void
    {
        $this->prepararClinica();
        $vinculos = [];
        foreach (['profissional' => ['08:30', '11:30'], 'servico' => ['09:00', '12:00'],
            'convenio' => ['09:30', '11:30'], 'local' => ['10:00', '13:00']] as $entidade => [$inicio, $fim]) {
            $id = $this->criarEntidade($entidade, true);
            $vinculos[$entidade] = $id;
            $this->semanal(2, $inicio, $fim, [$entidade => $id]);
        }
        self::assertSame(['10:00-10:30', '10:30-11:00', '11:00-11:30'], $this->consultarProgramacao($vinculos));
    }

    public function testE11ClinicaPreservaPeriodosSeparados(): void
    {
        $this->prepararClinica();
        $this->semanal(2, '14:00', '15:00');
        self::assertSame([...$this->manha(), '14:00-14:30', '14:30-15:00'], $this->consultarProgramacao());
    }

    /** Cadeia 2: excecao positiva de um unico dia, sem alterar a semana habitual. */
    private function personalizada(string $dia, string $inicio, string $fim, array $vinculos = []): void
    {
        $ids = array_replace(['profissional' => null, 'servico' => null, 'convenio' => null, 'local' => null], $vinculos);
        $this->bancoProgramacao()->execute(
            'INSERT INTO public.periodos (estabelecimento_id, profissional_id, servico_id, convenio_id, local_id,
                cadeia_id, dia_semana, status, data_personalizada, data_hora_inicio, data_hora_fim)
             VALUES (:est, :profissional, :servico, :convenio, :local, 2, :semana, true, :personalizada, :inicio, :fim)',
            ['est' => self::A, ...$ids, 'semana' => (int)(new \DateTimeImmutable($dia))->format('w') + 1,
                'personalizada' => $dia . ' 00:00:00', 'inicio' => $dia . ' ' . $inicio . ':00',
                'fim' => $dia . ' ' . $fim . ':00']
        );
    }

    public function testE12ExcecaoClinicaSubstituiSemanaSemAfetarOutroDia(): void
    {
        $this->prepararClinica();
        $this->personalizada(self::SEGUNDA, '14:00', '15:00');
        self::assertSame(['14:00-14:30', '14:30-15:00'], $this->consultarProgramacao());
        self::assertSame($this->manha(), $this->consultarProgramacao([], self::TERCA));
    }

    public function testE13ExcecaoDaPropriaClinicaPodeAbrirDiaFechado(): void
    {
        $this->prepararClinica();
        $domingo = '2030-06-16';
        $this->personalizada($domingo, '10:00', '11:00');
        self::assertSame(['10:00-10:30', '10:30-11:00'], $this->consultarProgramacao([], $domingo));
        self::assertSame([], $this->consultarProgramacao([], '2030-06-23'));
    }

    public function testE14ExcecaoProfissionalSubstituiSemanaMasNaoAmpliaClinica(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '09:00', '10:00', ['profissional' => $prof]);
        $this->personalizada(self::SEGUNDA, '10:30', '13:00', ['profissional' => $prof]);
        self::assertSame(['10:30-11:00', '11:00-11:30', '11:30-12:00'],
            $this->consultarProgramacao(['profissional' => $prof]));
    }

    public function testE15ExcecaoProfissionalNaoAbreDiaFechadoDaClinica(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->personalizada('2030-06-16', '08:00', '10:00', ['profissional' => $prof]);
        self::assertSame([], $this->consultarProgramacao(['profissional' => $prof], '2030-06-16'));
    }

    public function testE16ExcecaoProfissionalPodeAtenderDiaOmitidoComClinicaAberta(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '09:00', '10:00', ['profissional' => $prof]);
        $this->personalizada(self::TERCA, '10:00', '11:00', ['profissional' => $prof]);
        self::assertSame(['10:00-10:30', '10:30-11:00'],
            $this->consultarProgramacao(['profissional' => $prof], self::TERCA));
        self::assertSame([], $this->consultarProgramacao(['profissional' => $prof], '2030-06-18'));
    }

    #[DataProvider('entidadesRestritivas')]
    public function testE17ExcecaoEspecificaSubstituiApenasSuaProgramacao(string $entidade): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '09:00', '11:00', ['profissional' => $prof]);
        $id = $this->criarEntidade($entidade, true);
        $this->semanal(2, '08:00', '09:30', [$entidade => $id]);
        $this->personalizada(self::SEGUNDA, '10:00', '13:00', [$entidade => $id]);
        self::assertSame(['10:00-10:30', '10:30-11:00'],
            $this->consultarProgramacao(['profissional' => $prof, $entidade => $id]));
    }

    #[DataProvider('entidadesProgramaveis')]
    public function testE18ExcecaoDesabilitadaNaoInterfere(string $entidade): void
    {
        $this->prepararClinica();
        $id = $this->criarEntidade($entidade, false);
        $this->personalizada(self::SEGUNDA, '08:00', '08:30', [$entidade => $id]);
        $outra = $entidade === 'profissional' ? 'convenio' : 'profissional';
        $outroId = $this->criarEntidade($outra, true);
        $this->semanal(2, '09:00', '11:00', [$outra => $outroId]);
        self::assertSame(['09:00-09:30', '09:30-10:00', '10:00-10:30', '10:30-11:00'],
            $this->consultarProgramacao([$entidade => $id, $outra => $outroId]));
    }

    public function testE19ExcecaoClinicaPreservaPeriodosSeparados(): void
    {
        $this->prepararClinica();
        $this->personalizada(self::SEGUNDA, '08:00', '09:00');
        $this->personalizada(self::SEGUNDA, '14:00', '15:00');
        self::assertSame(['08:00-08:30', '08:30-09:00', '14:00-14:30', '14:30-15:00'],
            $this->consultarProgramacao());
    }

    /** Cadeia 3: intervalo absoluto de indisponibilidade, sem alterar a semana. */
    private function bloquearPeriodo(string $inicio, string $fim, array $vinculos = [], int $est = self::A): void
    {
        $ids = array_replace(['profissional' => null, 'servico' => null, 'convenio' => null, 'local' => null], $vinculos);
        $dia = new \DateTimeImmutable($inicio);
        $this->bancoProgramacao()->execute(
            'INSERT INTO public.periodos (estabelecimento_id, profissional_id, servico_id, convenio_id, local_id,
                cadeia_id, dia_semana, status, data_personalizada, data_hora_inicio, data_hora_fim)
             VALUES (:est, :profissional, :servico, :convenio, :local, 3, :semana, true, :personalizada, :inicio, :fim)',
            ['est' => $est, ...$ids, 'semana' => (int)$dia->format('w') + 1,
                'personalizada' => $dia->format('Y-m-d') . ' 00:00:00', 'inicio' => $inicio, 'fim' => $fim]
        );
    }

    public static function combinacoesBloqueioE94(): array
    {
        return [
            'profissional e servico' => [['profissional', 'servico']],
            'profissional servico e convenio' => [['profissional', 'servico', 'convenio']],
            'quatro vinculos' => [['profissional', 'servico', 'convenio', 'local']],
        ];
    }

    #[Group('hom006e94')]
    #[DataProvider('combinacoesBloqueioE94')]
    public function testE94BloqueioCompostoExigeTodosVinculos(array $entidades): void
    {
        $this->configurarGradeE91();
        $this->prepararClinica();
        $vinculos = [];
        foreach ($entidades as $entidade) {
            $vinculos[$entidade] = $this->criarEntidade($entidade, false);
        }
        $this->bloquearPeriodo(self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00', $vinculos);
        self::assertSame(['08:00', '08:30', '10:00', '10:30', '11:00', '11:30'], $this->iniciosE91($vinculos));
        foreach ($entidades as $entidade) {
            $semVinculo = $vinculos;
            unset($semVinculo[$entidade]);
            self::assertSame($this->manha(), $this->consultarProgramacao($semVinculo));
            $outro = array_replace($vinculos, [$entidade => $this->criarEntidade($entidade, false)]);
            self::assertSame($this->manha(), $this->consultarProgramacao($outro));
        }
        self::assertSame($this->manha(), $this->consultarProgramacao($vinculos, self::TERCA));
        $antes = $this->estadoDuracao();
        $this->conferirNegado($antes, $this->gravarE8($vinculos + [
            'inicio' => self::SEGUNDA . ' 09:00:00', 'fim' => self::SEGUNDA . ' 09:30:00',
        ]));
        $this->criarE8($vinculos + ['inicio' => self::SEGUNDA . ' 10:00:00', 'fim' => self::SEGUNDA . ' 10:30:00']);
    }

    #[Group('hom006e94')]
    public function testE94DesativarEReativarBloqueioPreservaRegistro(): void
    {
        $this->configurarGradeE91();
        $this->prepararClinica();
        $vinculos = ['profissional' => $this->criarEntidade('profissional', false),
            'servico' => $this->criarEntidade('servico', false)];
        $this->bloquearPeriodo(self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00', $vinculos);
        $table = $this->getTableLocator()->get('Periodos');
        $periodo = $table->find()->where(['estabelecimento_id' => self::A, 'cadeia_id' => 3,
            'profissional_id' => $vinculos['profissional'], 'servico_id' => $vinculos['servico']])->firstOrFail();
        $id = $periodo->id;
        $bloqueado = ['08:00', '08:30', '10:00', '10:30', '11:00', '11:30'];
        self::assertSame($bloqueado, $this->iniciosE91($vinculos));
        foreach ([false, true] as $status) {
            $periodo->set('status', $status);
            self::assertNotFalse($table->save($periodo));
            $persistido = $table->get($id);
            self::assertSame($status, (bool)$persistido->status);
            self::assertSame($vinculos['profissional'], (int)$persistido->profissional_id);
            self::assertSame($vinculos['servico'], (int)$persistido->servico_id);
            self::assertSame($id, $persistido->id);
            if ($status) {
                self::assertSame($bloqueado, $this->iniciosE91($vinculos));
            } else {
                self::assertSame($this->manha(), $this->consultarProgramacao($vinculos));
            }
        }
    }

    #[Group('hom006e94')]
    #[DataProvider('tiposSugestaoE72')]
    public function testE94SugestaoContinuaAposBloqueioComposto(string $tipo): void
    {
        $this->configurarGradeE91();
        $this->prepararSugestaoE72();
        $vinculos = ['profissional' => $this->criarEntidade('profissional', false),
            'servico' => $this->criarEntidade('servico', false), 'convenio' => $this->criarEntidade('convenio', false)];
        $this->bloquearPeriodo(self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00', $vinculos);
        $this->conferirSugestaoE72($tipo, '09:00', '10:00-10:30', $vinculos);
    }

    public static function cadeiasCompostasE94(): array
    {
        $casos = [];
        foreach ([1 => 'semanal', 2 => 'personalizada', 3 => 'bloqueio'] as $cadeia => $nome) {
            foreach (['novo', 'edicao'] as $modo) {
                $casos[$nome . ' / ' . $modo] = [$cadeia, $modo === 'edicao'];
            }
        }
        return $casos;
    }

    #[Group('hom006e94')]
    #[DataProvider('cadeiasCompostasE94')]
    public function testE94OrmRestringeCombinacaoSomenteEmProgramacaoPositiva(int $cadeia, bool $editar): void
    {
        $this->configurarGradeE91();
        $prof = $this->criarEntidade('profissional', true);
        $serv = $this->criarEntidade('servico', true);
        $this->periodoE92($cadeia, self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00', ['profissional' => $prof]);
        $table = $this->getTableLocator()->get('Periodos');
        $original = $table->find()->where(['estabelecimento_id' => self::A,
            'cadeia_id' => $cadeia, 'profissional_id' => $prof])->firstOrFail();
        $contagem = $table->find()->where(['estabelecimento_id' => self::A])->count();
        $periodo = $original;
        if (!$editar) {
            $periodo = $table->newEmptyEntity();
            foreach (['estabelecimento_id', 'cadeia_id', 'profissional_id', 'dia_semana',
                'status', 'data_personalizada', 'data_hora_inicio', 'data_hora_fim'] as $campo) {
                $periodo->set($campo, $original->get($campo));
            }
        }
        $periodo->set('servico_id', $serv);
        $salvo = $table->save($periodo);
        if ($cadeia === 3) {
            self::assertNotFalse($salvo, json_encode($periodo->getErrors()));
            self::assertSame($serv, (int)$table->get($periodo->id)->servico_id);
            self::assertSame($contagem + ($editar ? 0 : 1), $table->find()->where(['estabelecimento_id' => self::A])->count());
        } else {
            self::assertFalse($salvo, 'Programacao positiva nao pode receber dois vinculos.');
            self::assertNotEmpty($periodo->getErrors());
            self::assertSame($contagem, $table->find()->where(['estabelecimento_id' => self::A])->count());
            self::assertNull($table->get($original->id)->servico_id);
        }
    }

    public function testE20FechamentoClinicaTresDiasPrevaleceSobreProgramacoes(): void
    {
        $this->prepararClinica();
        $this->semanal(4, '08:00', '12:00');
        $this->semanal(5, '08:00', '12:00');
        $prof = $this->criarEntidade('profissional', true);
        foreach ([2, 3, 4, 5] as $dia) {
            $this->semanal($dia, '08:00', '12:00', ['profissional' => $prof]);
        }
        $this->personalizada(self::TERCA, '09:00', '11:00', ['profissional' => $prof]);
        $this->personalizada(self::SEGUNDA, '08:00', '12:00');
        $this->bloquearPeriodo('2030-06-10 00:00:00', '2030-06-13 00:00:00');
        foreach (['2030-06-10', '2030-06-11', '2030-06-12'] as $dia) {
            self::assertSame([], $this->consultarProgramacao(['profissional' => $prof], $dia));
        }
        self::assertSame($this->manha(), $this->consultarProgramacao(['profissional' => $prof], '2030-06-13'));
    }

    public static function escoposBloqueio(): array
    {
        return ['clinica' => ['clinica'], ...self::entidadesProgramaveis()];
    }

    #[DataProvider('escoposBloqueio')]
    #[Group('hom006e91b')]
    public function testE21BloqueioParcialRemoveApenasIniciosBloqueados(string $entidade): void
    {
        $this->prepararClinica();
        $vinculos = $entidade === 'clinica' ? [] : [$entidade => $this->criarEntidade($entidade, true)];
        if ($vinculos !== []) {
            $this->semanal(2, '08:00', '12:00', $vinculos);
        }
        // DEC-006-73.2: 09:30 permanece; apenas o inicio 10:00 cai no bloqueio.
        $this->bloquearPeriodo('2030-06-10 09:45:00', '2030-06-10 10:15:00', $vinculos);
        self::assertSame(['08:00-08:30', '08:30-09:00', '09:00-09:30', '09:30-10:00',
            '10:30-11:00', '11:00-11:30', '11:30-12:00'], $this->consultarProgramacao($vinculos));
    }

    #[DataProvider('entidadesProgramaveis')]
    public function testE22BloqueioPermaneceComProgramacaoDesabilitada(string $entidade): void
    {
        $this->prepararClinica();
        $vinculos = [$entidade => $this->criarEntidade($entidade, false)];
        $this->bloquearPeriodo('2030-06-10 09:00:00', '2030-06-10 10:00:00', $vinculos);
        self::assertSame(['08:00-08:30', '08:30-09:00', '10:00-10:30', '10:30-11:00',
            '11:00-11:30', '11:30-12:00'], $this->consultarProgramacao($vinculos));
    }

    public function testE23BloqueioDeOutroProfissionalNaoRestringeConsulta(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $outro = $this->criarEntidade('profissional', false);
        $this->bloquearPeriodo('2030-06-10 00:00:00', '2030-06-11 00:00:00', ['profissional' => $outro]);
        self::assertSame($this->manha(), $this->consultarProgramacao(['profissional' => $prof]));
    }

    public function testE24BloqueioDeOutroEstabelecimentoNaoRestringeConsulta(): void
    {
        $this->prepararClinica();
        $this->bloquearPeriodo('2030-06-10 00:00:00', '2030-06-11 00:00:00', [], self::B);
        self::assertSame($this->manha(), $this->consultarProgramacao());
    }

    public function testE25BloqueioAtravessaMeiaNoiteSemEliminarDiaInteiro(): void
    {
        $this->prepararClinica();
        $this->bloquearPeriodo('2030-06-10 11:00:00', '2030-06-11 09:00:00');
        self::assertSame(['08:00-08:30', '08:30-09:00', '09:00-09:30', '09:30-10:00',
            '10:00-10:30', '10:30-11:00'], $this->consultarProgramacao());
        self::assertSame(['09:00-09:30', '09:30-10:00', '10:00-10:30', '10:30-11:00',
            '11:00-11:30', '11:30-12:00'], $this->consultarProgramacao([], self::TERCA));
    }

    private function configurarIntervalo(?int $minutos): void
    {
        $this->bancoProgramacao()->execute(
            'UPDATE public.estabelecimentos SET intervalo_atendimento = :minutos WHERE id = :est',
            ['minutos' => $minutos, 'est' => self::A]
        );
    }

    /** DEC-006-73: valida duracao real e limites do inicio, nao do termino. */
    private function conferirDuracao(array $horarios, int $minutos, string $primeiro, string $limite): void
    {
        self::assertNotEmpty($horarios, 'Deve existir pelo menos um horario valido.');
        self::assertSame($primeiro, explode('-', $horarios[0])[0]);
        self::assertSame($horarios, array_values(array_unique($horarios)));
        foreach ($horarios as $horario) {
            [$inicio, $fim] = explode('-', $horario);
            $inicioData = new \DateTimeImmutable(self::SEGUNDA . ' ' . $inicio . ':00');
            $fimData = new \DateTimeImmutable(self::SEGUNDA . ' ' . $fim . ':00');
            self::assertSame($minutos * 60, $fimData->getTimestamp() - $inicioData->getTimestamp(), $horario);
            self::assertTrue($inicio >= $primeiro && $inicio < $limite, $horario);
        }
    }

    public static function duracoesServico(): array
    {
        return ['15 minutos' => [15], '45 minutos' => [45], '90 minutos' => [90]];
    }

    #[DataProvider('duracoesServico')]
    #[Group('hom006e91b')]
    public function testE26ConsultaUtilizaDuracaoDoServico(int $minutos): void
    {
        $this->prepararClinica();
        $servico = (int)$this->servico(self::A, ['duracao' => (string)$minutos])->id;
        $horarios = $this->consultarProgramacao(['servico' => $servico]);
        $this->conferirDuracao($horarios, $minutos, '08:00', '12:00');
        self::assertSame(
            array_map(static fn (string $slot): string => substr($slot, 0, 5), $this->manha()),
            array_map(static fn (string $slot): string => substr($slot, 0, 5), $horarios)
        );
    }

    public static function intervalosInvalidos(): array
    {
        return ['nulo' => [null], 'zero' => [0], 'negativo' => [-5]];
    }

    #[DataProvider('intervalosInvalidos')]
    #[Group('hom006e91b')]
    public function testE27ServicoValidoPermiteManualMasNaoGradeComPadraoInvalido(?int $minutos): void
    {
        $this->prepararClinica();
        $this->configurarIntervalo($minutos);
        $servico = (int)$this->servico(self::A, ['duracao' => '15'])->id;
        // DEC-006-76: duracao valida nao substitui a grade da clinica.
        self::assertSame([], $this->consultarProgramacao(['servico' => $servico]));
        $antes = $this->estadoDuracao();
        $ret = $this->gravarDuracao(null, $servico, self::SEGUNDA . ' 08:00:00', null);
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' 08:15:00');
        $antes = $this->estadoDuracao();
        $ret = $this->gravarDuracao(null, null, self::SEGUNDA . ' 08:15:00', self::SEGUNDA . ' 08:30:00');
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' 08:30:00', self::SEGUNDA . ' 08:15:00');
    }

    #[DataProvider('intervalosInvalidos')]
    public function testE28SemServicoNaoInventaDuracaoQuandoPadraoInvalido(?int $minutos): void
    {
        $this->prepararClinica();
        $this->configurarIntervalo($minutos);
        self::assertSame([], $this->consultarProgramacao());
    }

    #[Group('hom006e91b')]
    public function testE29InicioRespeitaPeriodosSeparados(): void
    {
        $this->prepararClinica('18:00');
        $prof = $this->criarEntidade('profissional', true);
        $this->semanal(2, '08:00', '08:30', ['profissional' => $prof]);
        $this->semanal(2, '14:00', '15:00', ['profissional' => $prof]);
        $servico = (int)$this->servico(self::A, ['duracao' => '60'])->id;
        self::assertSame(['08:00-09:00', '14:00-15:00', '14:30-15:30'], $this->consultarProgramacao(['profissional' => $prof, 'servico' => $servico]));
    }

    private function estadoDuracao(): array
    {
        $db = $this->bancoProgramacao();
        return [
            'agenda' => $db->execute('SELECT * FROM public.agendamentos WHERE estabelecimento_id = :est ORDER BY id', ['est' => self::A])->fetchAll('assoc'),
            'historico' => $db->execute('SELECT * FROM public.registros WHERE estabelecimento_id = :est ORDER BY id', ['est' => self::A])->fetchAll('assoc'),
        ];
    }

    private function gravarDuracao(?int $prof, ?int $servico, string $inicio, ?string $fim): array
    {
        $titulo = $this->nome();
        return \App\Service\ContextoAuditoria::executar($this->bancoProgramacao(), 9102,
            static function (Connection $db) use ($prof, $servico, $inicio, $fim, $titulo): array {
                $ret = $db->execute('SELECT * FROM public.fn_agendamento(
                    NULL::bigint, CAST(:est AS bigint), NULL::bigint, CAST(:servico AS bigint),
                    1::bigint, CAST(:prof AS bigint), NULL::bigint, NULL::integer,
                    CAST(:inicio AS timestamp without time zone), CAST(:fim AS timestamp without time zone),
                    NULL::text, CAST(:titulo AS varchar), false)', [
                        'est' => self::A, 'servico' => $servico, 'prof' => $prof,
                        'inicio' => $inicio, 'fim' => $fim, 'titulo' => $titulo,
                    ])->fetch('assoc');
                self::assertIsArray($ret);
                return $ret;
            });
    }

    private function conferirNegado(array $antes, array $ret): void
    {
        self::assertSame($antes, $this->estadoDuracao(), 'Indisponibilidade nao pode gravar agenda nem auditoria.');
        self::assertSame(2, (int)$ret['code'], json_encode($ret, JSON_UNESCAPED_UNICODE));
        self::assertFalse($ret['status']);
        foreach (['agendamento_id', 'data_hora_inicio', 'data_hora_fim'] as $campo) {
            self::assertArrayHasKey($campo, $ret);
            self::assertNull($ret[$campo]);
        }
    }

    public static function intervalosIndisponiveis(): array
    {
        return ['fecha antes do termino' => ['fechamento', '11:30:00', '12:30:00', '12:00:00', '12:30:00'],
            'atravessa intervalo do profissional' => ['jornada', '09:30:00', '11:30:00', '10:00:00', '10:30:00'],
            'atravessa bloqueio parcial' => ['bloqueio', '09:30:00', '10:30:00', '10:00:00', '10:30:00']];
    }

    #[DataProvider('intervalosIndisponiveis')]
    #[Group('hom006e91b')]
    public function testE30GravacaoNormalValidaInicioNaoTermino(string $cenario, string $inicio, string $fim, string $inicioNegado, string $fimNegado): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', $cenario === 'jornada');
        if ($cenario === 'jornada') {
            $this->semanal(2, '08:00', '10:00', ['profissional' => $prof]);
            $this->semanal(2, '11:00', '12:00', ['profissional' => $prof]);
        } elseif ($cenario === 'bloqueio') {
            $this->bloquearPeriodo(self::SEGUNDA . ' 10:00:00', self::SEGUNDA . ' 10:30:00', ['profissional' => $prof]);
        }
        $antes = $this->estadoDuracao();
        $negado = $this->gravarDuracao($prof, null, self::SEGUNDA . ' ' . $inicioNegado, self::SEGUNDA . ' ' . $fimNegado);
        $this->conferirNegado($antes, $negado);
        $ret = $this->gravarDuracao($prof, null, self::SEGUNDA . ' ' . $inicio, self::SEGUNDA . ' ' . $fim);
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' ' . $fim, self::SEGUNDA . ' ' . $inicio);
    }

    private function conferirGravado(array $antes, array $ret, string $fim, string $inicio = self::SEGUNDA . ' 08:00:00'): void
    {
        self::assertSame(1, (int)$ret['code'], json_encode($ret, JSON_UNESCAPED_UNICODE));
        self::assertTrue($ret['status']);
        self::assertSame($inicio, $ret['data_hora_inicio']);
        self::assertSame($fim, $ret['data_hora_fim']);
        $depois = $this->estadoDuracao();
        self::assertCount(count($antes['agenda']) + 1, $depois['agenda']);
        self::assertCount(count($antes['historico']) + 1, $depois['historico']);
        $agenda = $depois['agenda'][array_key_last($depois['agenda'])];
        $registro = $depois['historico'][array_key_last($depois['historico'])];
        self::assertSame((int)$agenda['id'], (int)$ret['agendamento_id']);
        self::assertSame((int)$agenda['id'], (int)$registro['agendamento_id']);
        self::assertSame($inicio, $agenda['data_hora_inicio']);
        self::assertSame($inicio, $registro['data_hora_inicio']);
        self::assertSame($fim, $agenda['data_hora_fim']);
        self::assertSame($fim, $registro['data_hora_fim']);
        self::assertSame(9102, (int)$registro['usuario_id']);
        self::assertFalse($registro['liberado']);
    }

    public function testE31TerminoExplicitoValidoNaoExigeSlotPadraoInteiro(): void
    {
        $this->prepararClinica('08:15');
        $antes = $this->estadoDuracao();
        $fim = self::SEGUNDA . ' 08:15:00';
        $ret = $this->gravarDuracao(null, null, self::SEGUNDA . ' 08:00:00', $fim);
        $this->conferirGravado($antes, $ret, $fim);
    }

    #[Group('hom006e91b')]
    public function testE32TerminoCalculadoPodeUltrapassarClinica(): void
    {
        $this->prepararClinica();
        $servico = (int)$this->servico(self::A, ['duracao' => '60'])->id;
        $antes = $this->estadoDuracao();
        $ret = $this->gravarDuracao(null, $servico, self::SEGUNDA . ' 11:30:00', null);
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' 12:30:00', self::SEGUNDA . ' 11:30:00');
    }

    public function testE33ServicoCurtoCabeEmPeriodoMenorQuePadrao(): void
    {
        $this->prepararClinica('08:15');
        $servico = (int)$this->servico(self::A, ['duracao' => '15'])->id;
        self::assertSame(['08:00-08:15'], $this->consultarProgramacao(['servico' => $servico]));
        $antes = $this->estadoDuracao();
        $ret = $this->gravarDuracao(null, $servico, self::SEGUNDA . ' 08:00:00', null);
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' 08:15:00');
    }
    /** Registros sinteticos na mesma transacao, com auditoria real. */
    private function criarOcupacao(int $prof, int $status, string $inicio, string $fim): int
    {
        $titulo = $this->nome();
        return \App\Service\ContextoAuditoria::executar($this->bancoProgramacao(), 9102,
            static function (Connection $db) use ($prof, $status, $inicio, $fim, $titulo): int {
                $row = $db->execute('INSERT INTO public.agendamentos
                    (estabelecimento_id, profissional_id, statu_id, titulo, data_hora_inicio, data_hora_fim)
                    VALUES (:est, :prof, :status, :titulo, :inicio, :fim) RETURNING id',
                    ['est' => self::A, 'prof' => $prof, 'status' => $status, 'titulo' => $titulo,
                        'inicio' => $inicio, 'fim' => $fim])->fetch('assoc');
                self::assertIsArray($row);
                self::assertGreaterThan(0, (int)$row['id']);
                return (int)$row['id'];
            });
    }

    public static function statusOcupacao(): array
    {
        return [
            'Agendado' => [1, true], 'Cancelado' => [2, false], 'Faltou' => [3, false],
            'Confirmado' => [4, true], 'Aguardando atendimento' => [5, true],
            'Em atendimento' => [6, true], 'Atendido' => [7, true], 'Reagendado' => [8, false],
            'personalizado ocupa' => [null, true], 'personalizado libera' => [null, false],
        ];
    }

    #[DataProvider('statusOcupacao')]
    public function testE34StatusDeterminaOcupacao(?int $status, bool $ocupa): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        if ($status === null) {
            $row = $this->bancoProgramacao()->execute('INSERT INTO public.status
                (estabelecimento_id, nome, ativar, ocupa_horario)
                VALUES (:est, :nome, true, CAST(:ocupa AS boolean)) RETURNING id',
                ['est' => self::A, 'nome' => $this->nome(), 'ocupa' => $ocupa ? 'true' : 'false'])->fetch('assoc');
            self::assertIsArray($row);
            $status = (int)$row['id'];
        }
        $this->criarOcupacao($prof, $status, self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00');
        $antes = $this->estadoDuracao();
        $esperado = $ocupa ? ['08:00-08:30', '08:30-09:00', '10:00-10:30', '10:30-11:00',
            '11:00-11:30', '11:30-12:00'] : $this->manha();
        self::assertSame($esperado, $this->consultarProgramacao(['profissional' => $prof]));
        self::assertSame($antes, $this->estadoDuracao(), 'Consulta nao pode alterar agenda ou auditoria.');
    }

    public function testE35OcupacaoIniciadaNoDiaAnterior(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $this->criarOcupacao($prof, 1, '2030-06-09 22:00:00', self::SEGUNDA . ' 09:00:00');
        self::assertSame(['09:00-09:30', '09:30-10:00', '10:00-10:30', '10:30-11:00',
            '11:00-11:30', '11:30-12:00'], $this->consultarProgramacao(['profissional' => $prof]));
    }

    public function testE36OcupacaoDeOutroProfissionalNaoRestringe(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $outro = $this->criarEntidade('profissional', false);
        $this->criarOcupacao($outro, 1, self::SEGUNDA . ' 08:00:00', self::SEGUNDA . ' 12:00:00');
        self::assertSame($this->manha(), $this->consultarProgramacao(['profissional' => $prof]));
    }

    #[Group('hom006e91b')]
    public function testE37GravacaoAceitaSobreposicaoComInicioLivre(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $this->criarOcupacao($prof, 1, self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00');
        $antes = $this->estadoDuracao();
        $ret = $this->gravarDuracao($prof, null, self::SEGUNDA . ' 08:30:00', self::SEGUNDA . ' 09:30:00');
        $this->conferirGravado($antes, $ret, self::SEGUNDA . ' 09:30:00', self::SEGUNDA . ' 08:30:00');
        $antes = $this->estadoDuracao();
        $negado = $this->gravarDuracao($prof, null, self::SEGUNDA . ' 09:30:00', self::SEGUNDA . ' 10:30:00');
        $this->conferirNegado($antes, $negado);
    }

    /** DEC-006-86: a agenda sem profissional e independente das agendas individuais. */
    #[Group('hom006e95')]
    public function testE95AgendasAvulsaEProfissionaisSaoIndependentes(): void
    {
        $this->prepararClinica();
        $a = $this->criarEntidade('profissional', false);
        $b = $this->criarEntidade('profissional', false);
        $livres = array_slice($this->manha(), 1);
        $this->criarE8(['profissional' => $a]);
        self::assertSame($livres, $this->consultarProgramacao(['profissional' => $a]));
        self::assertSame($this->manha(), $this->consultarProgramacao());
        $this->criarE8([]);
        self::assertSame($livres, $this->consultarProgramacao());
        self::assertSame($this->manha(), $this->consultarProgramacao(['profissional' => $b]));
        $this->criarE8(['profissional' => $b]);
        self::assertSame($livres, $this->consultarProgramacao(['profissional' => $b]));
    }

    #[Group('hom006e95')]
    public function testE95SegundoAvulsoExigeLiberacaoComAuditoria(): void
    {
        $this->prepararClinica();
        $this->criarE8([]);
        $antes = $this->estadoDuracao();
        $this->conferirNegado($antes, $this->gravarE8([]));
        $ret = $this->gravarE8(['liberado' => true]);
        self::assertSame(1, (int)$ret['code']);
        self::assertTrue($ret['status']);
        $depois = $this->estadoDuracao();
        self::assertCount(count($antes['agenda']) + 1, $depois['agenda']);
        self::assertCount(count($antes['historico']) + 1, $depois['historico']);
        $registro = $depois['historico'][array_key_last($depois['historico'])];
        self::assertSame((int)$ret['agendamento_id'], (int)$registro['agendamento_id']);
        self::assertNull($registro['profissional_id']);
        self::assertSame(9102, (int)$registro['usuario_id']);
        self::assertTrue($registro['liberado']);
        self::assertSame('INSERT', $registro['operacao']);
        self::assertSame(array_slice($this->manha(), 1), $this->consultarProgramacao());
    }

    public static function trocasAgendaE95(): array
    {
        return ['avulso para profissional' => [true], 'profissional para avulso' => [false]];
    }

    #[Group('hom006e95')]
    #[DataProvider('trocasAgendaE95')]
    public function testE95TrocaDeAgendaRevalidaDestino(bool $paraProfissional): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $origem = $paraProfissional ? null : $prof;
        $destino = $paraProfissional ? $prof : null;
        $id = $this->criarE8(['profissional' => $origem]);
        $ocupacao = $this->criarE8(['profissional' => $destino]);
        $antes = $this->estadoDuracao();
        $this->conferirNegado($antes, $this->gravarE8(['id' => $id, 'profissional' => $destino]));
        $livre = $this->statusE8(false, 'E95 nao ocupa');
        $this->conferirEdicaoE8($antes, $this->gravarE8(['id' => $ocupacao, 'profissional' => $destino, 'status' => $livre]),
            $ocupacao, ['statu_id' => $livre]);
        $antes = $this->estadoDuracao();
        $this->conferirEdicaoE8($antes, $this->gravarE8(['id' => $id, 'profissional' => $destino]),
            $id, ['profissional_id' => $destino]);
        self::assertSame($this->manha(), $this->consultarProgramacao(['profissional' => $origem]));
        self::assertSame(array_slice($this->manha(), 1), $this->consultarProgramacao(['profissional' => $destino]));
    }

    #[Group('hom006e95')]
    public function testE95AvulsoSemOcupacaoNaoReservaHorario(): void
    {
        $this->prepararClinica();
        $livre = $this->statusE8(false, 'E95 nao ocupa');
        $this->criarE8(['status' => $livre]);
        self::assertSame($this->manha(), $this->consultarProgramacao());
        $antes = $this->estadoDuracao();
        $this->conferirGravado($antes, $this->gravarE8([]), self::SEGUNDA . ' 08:30:00');
        self::assertSame(array_slice($this->manha(), 1), $this->consultarProgramacao());
    }

    public static function agendasStatusE96(): array
    {
        return ['agenda profissional' => [true], 'agenda avulsa' => [false]];
    }

    /** DEC-006-87: alterar a configuracao do status afeta a ocupacao existente. */
    #[Group('hom006e96')]
    #[DataProvider('agendasStatusE96')]
    public function testE96AlteracaoOperacionalDoStatusPreservaAgendaEHistorico(bool $comProfissional): void
    {
        $this->prepararClinica();
        $prof = $comProfissional ? $this->criarEntidade('profissional', false) : null;
        $outro = $this->criarEntidade('profissional', false);
        $vinculos = ['profissional' => $prof];
        $status = $this->statusE8(false, $this->nome());
        $inicio = self::SEGUNDA . ' 08:30:00';
        $fim = self::SEGUNDA . ' 09:00:00';
        $segundo = $vinculos + ['inicio' => $inicio, 'fim' => $fim];

        $this->criarE8($vinculos);
        $this->criarE8($vinculos + ['status' => $status]);
        $this->criarE8($segundo + ['status' => $status]);
        $antes = $this->estadoDuracao();
        $livres = array_slice($this->manha(), 1);
        $ocupados = array_slice($this->manha(), 2);
        self::assertSame($livres, $this->consultarProgramacao($vinculos));

        $table = $this->getTableLocator()->get('Status');
        self::assertSame($this->bancoProgramacao(), $table->getConnection());
        foreach ([
            [['ocupa_horario' => true], $ocupados],
            [['nome' => $this->nome()], $ocupados],
            [['ativar' => false], $ocupados],
            [['ativar' => true], $ocupados],
            [['ocupa_horario' => false], $livres],
        ] as [$campos, $esperado]) {
            $entity = $table->patchEntity($table->get($status), $campos, ['associated' => []]);
            self::assertFalse($entity->hasErrors(), json_encode($entity->getErrors(), JSON_UNESCAPED_UNICODE));
            self::assertNotFalse($table->save($entity, ['associated' => []]), json_encode($entity->getErrors(), JSON_UNESCAPED_UNICODE));
            $persistido = $table->get($status);
            foreach ($campos as $campo => $valor) {
                self::assertSame($valor, $persistido->get($campo));
            }
            self::assertSame($esperado, $this->consultarProgramacao($vinculos));
            self::assertSame($this->manha(), $this->consultarProgramacao(['profissional' => $outro]));
            self::assertSame($antes, $this->estadoDuracao(), 'Configuracao do status nao reescreve agendamentos ou historico.');
            if ($esperado === $ocupados) {
                $this->conferirNegado($antes, $this->gravarE8($segundo));
            }
        }
        $this->conferirGravado($antes, $this->gravarE8($segundo), $fim, $inicio);
    }

    #[Group('hom006e91b')]
    public function testE38LiberacaoExplicitaMantemAuditoriaComInicioOcupado(): void
    {
        $this->prepararClinica();
        $prof = $this->criarEntidade('profissional', false);
        $this->criarOcupacao($prof, 1, self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:00:00');
        $antes = $this->estadoDuracao();
        $negado = $this->gravarDuracao($prof, null, self::SEGUNDA . ' 09:00:00', self::SEGUNDA . ' 10:30:00');
        $this->conferirNegado($antes, $negado);
        $ret = \App\Service\ContextoAuditoria::executar($this->bancoProgramacao(), 9102,
            function (Connection $db) use ($prof): array {
                return $db->execute('SELECT * FROM public.fn_agendamento(
                    NULL::bigint, CAST(:est AS bigint), NULL::bigint, NULL::bigint, 1::bigint,
                    CAST(:prof AS bigint), NULL::bigint, NULL::integer,
                    CAST(:inicio AS timestamp without time zone), CAST(:fim AS timestamp without time zone),
                    NULL::text, CAST(:titulo AS varchar), true)',
                    ['est' => self::A, 'prof' => $prof, 'inicio' => self::SEGUNDA . ' 09:00:00',
                        'fim' => self::SEGUNDA . ' 10:30:00', 'titulo' => $this->nome()])->fetch('assoc');
            });
        self::assertSame(1, (int)$ret['code'], json_encode($ret, JSON_UNESCAPED_UNICODE));
        self::assertTrue($ret['status']);
        $depois = $this->estadoDuracao();
        self::assertCount(count($antes['agenda']) + 1, $depois['agenda']);
        self::assertCount(count($antes['historico']) + 1, $depois['historico']);
        $registro = $depois['historico'][array_key_last($depois['historico'])];
        self::assertSame((int)$ret['agendamento_id'], (int)$registro['agendamento_id']);
        self::assertSame(self::SEGUNDA . ' 09:00:00', $registro['data_hora_inicio']);
        self::assertSame(self::SEGUNDA . ' 10:30:00', $registro['data_hora_fim']);
        self::assertSame(9102, (int)$registro['usuario_id']);
        self::assertTrue($registro['liberado']);
        self::assertSame('INSERT', $registro['operacao']);
    }
}
