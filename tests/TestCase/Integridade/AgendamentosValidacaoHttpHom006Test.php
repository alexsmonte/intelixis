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
#[Group('hom006d')]
class AgendamentosValidacaoHttpHom006Test extends Hom003Base
{
    use IntegrationTestTrait;

    private ?string $hostAnterior = null;

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        try {
            parent::setUp();
            $this->configurarDuracao(30);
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

    private function configurarDuracao(?int $minutos): void
    {
        $this->banco()->execute('UPDATE public.estabelecimentos SET intervalo_atendimento = :minutos WHERE id = :est',
            ['minutos' => $minutos, 'est' => self::A]);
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
    }

    private function dados(array $extra = []): array
    {
        return array_replace([
            'id' => '', 'cliente_id' => null, 'servico_id' => null, 'statu_id' => 1,
            'profissional_id' => null, 'local_id' => null, 'convenio_id' => null,
            'titulo' => 'Compromisso HOM006 D', 'descricao' => 'Teste de validacao HTTP',
            'data_inicio' => '2030-06-10', 'hora_inicio' => '09:00', 'hora_fim' => '09:30',
            'liberado' => '1',
        ], $extra);
    }

    private function enviar(array $dados): array
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->enableCsrfToken();
        $this->post('/agendamentos/novo', $dados);
        self::assertContains($this->_response->getStatusCode(), [200, 422], 'Resposta de validacao nao pode ser erro 500.');
        self::assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        return $json;
    }

    private function estado(): array
    {
        $db = $this->banco();
        return [
            'agenda' => array_column($db->execute('SELECT * FROM public.agendamentos ORDER BY id')->fetchAll('assoc'), null, 'id'),
            'historico' => array_column($db->execute('SELECT * FROM public.registros ORDER BY id')->fetchAll('assoc'), null, 'id'),
        ];
    }

    private function paciente(string $nome, ?string $celular, ?string $telefone, int $est = self::A): int
    {
        // Dados sinteticos, na transacao protegida de Hom003Base.
        $row = $this->banco()->execute('INSERT INTO public.clientes (estabelecimento_id, nome, celular, telefone)
            VALUES (:est, :nome, :celular, :telefone) RETURNING id',
            ['est' => $est, 'nome' => $nome, 'celular' => $celular, 'telefone' => $telefone])->fetch('assoc');
        self::assertIsArray($row);
        return (int)$row['id'];
    }

    private function conferirInclusao(array $antes, array $json): array
    {
        self::assertTrue($json['success'] ?? false, json_encode($json, JSON_UNESCAPED_UNICODE));
        $this->assertResponseCode(200);
        $depois = $this->estado();
        self::assertSame($antes['agenda'], array_intersect_key($depois['agenda'], $antes['agenda']));
        self::assertSame($antes['historico'], array_intersect_key($depois['historico'], $antes['historico']));
        $novos = array_values(array_diff_key($depois['agenda'], $antes['agenda']));
        $historico = array_values(array_diff_key($depois['historico'], $antes['historico']));
        self::assertCount(1, $novos);
        self::assertCount(1, $historico);
        $agenda = $novos[0];
        $reg = $historico[0];
        self::assertSame(self::A, (int)$agenda['estabelecimento_id']);
        self::assertSame((int)$agenda['id'], (int)$reg['agendamento_id']);
        self::assertSame(9102, (int)$reg['usuario_id']);
        self::assertSame('INSERT', $reg['operacao']);
        foreach (['titulo', 'cliente_id', 'servico_id', 'data_hora_inicio', 'data_hora_fim'] as $campo) {
            self::assertSame($agenda[$campo], $reg[$campo], $campo);
        }
        self::assertSame($agenda['data_hora_inicio'], $json['data'][0]['inicio'] ?? null);
        self::assertSame($agenda['data_hora_fim'], $json['data'][0]['fim'] ?? null);
        return $agenda;
    }

    public static function titulosPaciente(): array
    {
        return [
            'celular prevalece' => ['Maria da Silva', '92999991234', '9233331234', false],
            'telefone fixo' => ['Maria da Silva', null, '9233331234', false],
            'sem telefone' => ['Maria da Silva', null, null, false],
            'titulo omitido' => ['Maria da Silva', '92999991234', null, true],
            'nome longo Unicode' => [str_repeat('á', 255), '92999991234', null, false],
        ];
    }

    #[DataProvider('titulosPaciente')]
    public function testD13HttpGeraTituloComDadosDoPaciente(string $nome, ?string $celular, ?string $telefone, bool $omitir): void
    {
        $id = $this->paciente($nome, $celular, $telefone);
        $this->autenticar();
        $dados = $this->dados(['cliente_id' => $id, 'titulo' => 'Nome e telefone forjados pelo navegador']);
        if ($omitir) {
            unset($dados['titulo']);
        }
        $antes = $this->estado();
        $agenda = $this->conferirInclusao($antes, $this->enviar($dados));
        self::assertSame($id, (int)$agenda['cliente_id']);
        $numero = $celular ?? $telefone;
        if ($numero === null) {
            self::assertSame($nome, $agenda['titulo']);
        } else {
            // Nao impor mascara de telefone: garantir nome integral, separador e digitos corretos.
            self::assertStringStartsWith($nome . ' - ', $agenda['titulo']);
            self::assertSame($numero, preg_replace('/\D/', '', mb_substr($agenda['titulo'], mb_strlen($nome) + 3)));
        }
    }

    public function testD14HttpPreservaTituloAvulso(): void
    {
        $this->autenticar();
        $titulo = 'Reuniao administrativa';
        $antes = $this->estado();
        $agenda = $this->conferirInclusao($antes, $this->enviar($this->dados(['titulo' => $titulo])));
        self::assertNull($agenda['cliente_id']);
        self::assertSame($titulo, $agenda['titulo']);
    }

    public static function duracoesHttp(): array
    {
        return [
            'padrao de 15 minutos' => [15, null, '09:00', null, null, '2030-06-10 09:15:00'],
            'servico prevalece' => [30, 45, '09:00', null, null, '2030-06-10 09:45:00'],
            'calculo atravessa meia noite' => [30, null, '23:45', null, null, '2030-06-11 00:15:00'],
            'termino explicito' => [30, 45, '09:00', '10:10', null, '2030-06-10 10:10:00'],
            'evento de varios dias' => [30, null, '09:00', '08:00', '2030-06-12', '2030-06-12 08:00:00'],
        ];
    }

    #[DataProvider('duracoesHttp')]
    public function testD15HttpRetornaTerminoEfetivamenteGravado(int $padrao, ?int $duracao, string $inicio, ?string $fim, ?string $dataFim, string $esperado): void
    {
        $this->configurarDuracao($padrao);
        $servico = $duracao === null ? null : (int)$this->servico(self::A, ['duracao' => (string)$duracao])->id;
        $this->autenticar();
        $dados = $this->dados(['servico_id' => $servico, 'hora_inicio' => $inicio]);
        if ($fim === null) {
            unset($dados['hora_fim']);
        } else {
            $dados['hora_fim'] = $fim;
        }
        if ($dataFim !== null) {
            $dados['data_fim'] = $dataFim;
        }
        $antes = $this->estado();
        $agenda = $this->conferirInclusao($antes, $this->enviar($dados));
        self::assertSame($esperado, $agenda['data_hora_fim']);
    }

    public static function entradasInvalidas(): array
    {
        return [
            'fim igual ao inicio' => [['hora_fim' => '09:00']],
            'fim anterior ao inicio' => [['hora_fim' => '08:59']],
            'data final anterior' => [['data_fim' => '2030-06-09']],
            'data inicial impossivel' => [['data_inicio' => '2030-02-30']],
            'hora final malformada' => [['hora_fim' => ['09:30']]],
            'liberacao malformada' => [['liberado' => 'qualquer']],
            'titulo avulso em branco' => [['titulo' => '   ']],
            'titulo avulso acima do limite' => [['titulo' => str_repeat('á', 301)]],
            'retorno com intervalo invertido' => [['retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '09:00', 'hora_fim' => '08:59']]],
            'recorrencia com data impossivel' => [['agenda_recorrente' => [
                ['data_inicio' => '2030-06-11', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'],
                ['data_inicio' => '2030-02-30', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'],
            ]]],
        ];
    }

    #[DataProvider('entradasInvalidas')]
    public function testD16HttpRejeitaDadosInvalidosSemAgendaOuAuditoria(array $extra): void
    {
        $this->autenticar();
        $antes = $this->estado();
        $json = $this->enviar($this->dados($extra));
        self::assertFalse($json['success'] ?? null);
        self::assertSame($antes, $this->estado());
        self::assertNotSame(2, (int)($json['error_code'] ?? 0), 'Erro estrutural nao e indisponibilidade liberavel.');
    }

    public function testD17HttpConfiguracaoInvalidaOrientaPainel(): void
    {
        $this->configurarDuracao(0);
        $this->autenticar();
        $dados = $this->dados();
        unset($dados['hora_fim']);
        $antes = $this->estado();
        $json = $this->enviar($dados);
        self::assertFalse($json['success'] ?? null);
        self::assertSame($antes, $this->estado());
        self::assertSame(3, (int)($json['error_code'] ?? 0));
        self::assertStringContainsString('intervalo', mb_strtolower((string)($json['message'] ?? '')));
        self::assertStringContainsString('configur', mb_strtolower((string)($json['message'] ?? '')));
    }

    public function testD29HttpLoteRetornaTodosOsIntervalosPersistidos(): void
    {
        $this->configurarDuracao(15);
        $this->autenticar();
        $dados = $this->dados([
            'retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '23:55'],
            'agenda_recorrente' => [
                ['data_inicio' => '2030-06-13', 'hora_inicio' => '10:00', 'hora_fim' => '10:40'],
                ['data_inicio' => '2030-06-14', 'hora_inicio' => '11:00'],
            ],
        ]);
        unset($dados['hora_fim']);
        $antes = $this->estado();
        $json = $this->enviar($dados);
        self::assertTrue($json['success'] ?? false, json_encode($json, JSON_UNESCAPED_UNICODE));
        $this->assertResponseCode(200);
        $depois = $this->estado();
        $novos = array_diff_key($depois['agenda'], $antes['agenda']);
        $historico = array_values(array_diff_key($depois['historico'], $antes['historico']));
        self::assertSame($antes['agenda'], array_intersect_key($depois['agenda'], $antes['agenda']));
        self::assertSame($antes['historico'], array_intersect_key($depois['historico'], $antes['historico']));
        self::assertCount(4, $novos);
        self::assertCount(4, $historico);
        self::assertCount(4, $json['data']);
        $esperados = [
            ['2030-06-10 09:00:00', '2030-06-10 09:15:00'],
            ['2030-06-11 23:55:00', '2030-06-12 00:10:00'],
            ['2030-06-13 10:00:00', '2030-06-13 10:40:00'],
            ['2030-06-14 11:00:00', '2030-06-14 11:15:00'],
        ];
        $ids = [];
        foreach ($esperados as $i => [$inicio, $fim]) {
            $item = $json['data'][$i];
            self::assertArrayHasKey('agendamento_id', $item);
            $id = (int)$item['agendamento_id'];
            self::assertArrayHasKey($id, $novos);
            $ids[] = $id;
            self::assertSame($id, (int)$item['status']['agendamento_id']);
            self::assertSame($inicio, $item['inicio']);
            self::assertSame($fim, $item['fim']);
            self::assertSame($inicio, $item['status']['data_hora_inicio']);
            self::assertSame($fim, $item['status']['data_hora_fim']);
            self::assertSame($inicio, $novos[$id]['data_hora_inicio']);
            self::assertSame($fim, $novos[$id]['data_hora_fim']);
            self::assertSame(self::A, (int)$novos[$id]['estabelecimento_id']);
            $registros = array_values(array_filter($historico, static fn(array $r): bool => (int)$r['agendamento_id'] === $id));
            self::assertCount(1, $registros);
            self::assertSame($inicio, $registros[0]['data_hora_inicio']);
            self::assertSame($fim, $registros[0]['data_hora_fim']);
            self::assertSame(9102, (int)$registros[0]['usuario_id']);
            self::assertSame('INSERT', $registros[0]['operacao']);
            self::assertTrue((bool)$registros[0]['liberado']);
        }
        self::assertCount(4, array_unique($ids));
    }

    public static function loteSemDuracao(): array
    {
        return [
            'retorno' => [['retorno' => ['data_inicio' => '2030-06-11', 'hora_inicio' => '09:00']]],
            'segunda recorrencia' => [['agenda_recorrente' => [
                ['data_inicio' => '2030-06-11', 'hora_inicio' => '09:00', 'hora_fim' => '09:30'],
                ['data_inicio' => '2030-06-12', 'hora_inicio' => '09:00'],
            ]]],
        ];
    }

    #[DataProvider('loteSemDuracao')]
    public function testD30HttpFalhaDeDuracaoDesfazLoteEHistorico(array $extra): void
    {
        $this->configurarDuracao(0);
        $this->autenticar();
        // O principal tem termino explicito valido; a falha acontece numa etapa posterior.
        $antes = $this->estado();
        $json = $this->enviar($this->dados($extra));
        self::assertFalse($json['success'] ?? null);
        self::assertSame(3, (int)($json['error_code'] ?? 0));
        self::assertStringContainsString('configur', mb_strtolower((string)($json['message'] ?? '')));
        self::assertSame($antes, $this->estado());
        self::assertEmpty($json['data'] ?? []);
    }

    public function testD31HttpEdicaoCalculadaPreservaIdentidadeEHistorico(): void
    {
        $this->configurarDuracao(15);
        $this->autenticar();
        $antes = $this->estado();
        $agenda = $this->conferirInclusao($antes, $this->enviar($this->dados()));
        $id = (int)$agenda['id'];
        $antesEdicao = $this->estado();
        $dados = $this->dados(['id' => $id, 'hora_inicio' => '10:00']);
        unset($dados['hora_fim']);
        $json = $this->enviar($dados);
        self::assertTrue($json['success'] ?? false, json_encode($json, JSON_UNESCAPED_UNICODE));
        $this->assertResponseCode(200);
        self::assertCount(1, $json['data']);
        $item = $json['data'][0];
        self::assertSame($id, (int)$item['agendamento_id']);
        self::assertSame('2030-06-10 10:00:00', $item['inicio']);
        self::assertSame('2030-06-10 10:15:00', $item['fim']);
        $depois = $this->estado();
        self::assertSame(array_keys($antesEdicao['agenda']), array_keys($depois['agenda']));
        self::assertSame($antesEdicao['historico'], array_intersect_key($depois['historico'], $antesEdicao['historico']));
        $novos = array_values(array_diff_key($depois['historico'], $antesEdicao['historico']));
        self::assertCount(1, $novos);
        self::assertSame($id, (int)$novos[0]['agendamento_id']);
        self::assertSame('UPDATE', $novos[0]['operacao']);
        self::assertSame(9102, (int)$novos[0]['usuario_id']);
        foreach ([$depois['agenda'][$id], $novos[0]] as $linha) {
            self::assertSame($item['inicio'], $linha['data_hora_inicio']);
            self::assertSame($item['fim'], $linha['data_hora_fim']);
        }
    }
}
