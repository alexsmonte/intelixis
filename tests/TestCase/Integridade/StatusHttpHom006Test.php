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
#[Group('hom006a')]
class StatusHttpHom006Test extends Hom003Base
{
    use IntegrationTestTrait;

    private ?string $hostAnterior = null;
    private const LOCAL = 99601;
    private const EXTERNO = 99602;

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        try {
            parent::setUp();
            $this->banco()->execute("INSERT INTO public.status
                (id, estabelecimento_id, nome, ativar, cor, ocupa_horario, created, modified)
                VALUES (99601, 9111, 'HOM006 Status Local', true, '#123456', true, '2020-01-01', '2020-01-01'),
                       (99602, 9121, 'HOM006 Status Externo', true, '#123456', true, '2020-01-01', '2020-01-01')");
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
        self::assertSame($db, $this->getTableLocator()->get('Status')->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function lerStatus(int $id): array|false
    {
        return $this->banco()->execute('SELECT * FROM public.status WHERE id = :id', ['id' => $id])->fetch('assoc');
    }

    private function loginStatus(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function dadosStatus(array $extra = []): array
    {
        return array_replace(['nome' => 'HOM006 Status Novo', 'ativar' => '1',
            'cor' => '#123456', 'ocupa_horario' => '0'], $extra);
    }

    private function enviarStatus(string $url, array $data = []): void
    {
        $this->enableCsrfToken();
        $this->post($url, $data);
    }

    private function exclusaoAjax(int $id): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']]);
        $this->enviarStatus('/status/delete/' . $id);
    }

    private function respostaJson(): array
    {
        self::assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($json);
        return $json;
    }

    public function testA08IndexMostraGlobaisEPropriosSemExporOutrasClinicas(): void
    {
        $this->loginStatus();
        $this->get('/status?estabelecimento_id=' . self::B);
        $this->assertResponseCode(200);
        $this->assertResponseContains('HOM006 Status Local');
        $this->assertResponseContains('Agendado');
        $this->assertResponseContains('Reagendado');
        $this->assertResponseNotContains('HOM006 Status Externo');
    }

    public function testA09VisualizacaoGlobalEPropria(): void
    {
        $this->loginStatus();
        foreach ([1 => 'Agendado', self::LOCAL => 'HOM006 Status Local'] as $id => $nome) {
            $this->get('/status/visualizar/' . $id);
            $this->assertResponseCode(200);
            $this->assertResponseContains($nome);
        }
    }

    public function testA10CadastroUsaSessaoIgnorandoCamposForjados(): void
    {
        $this->loginStatus();
        $externo = $this->lerStatus(self::EXTERNO);
        $global = $this->lerStatus(1);
        $this->enviarStatus('/status/novo', $this->dadosStatus([
            'id' => 1, 'estabelecimento_id' => self::B, 'estabelecimento' => ['id' => self::B],
            'created' => '2001-01-01 00:00:00', 'modified' => '2001-01-01 00:00:00',
        ]));
        $this->assertResponseCode(302);
        $row = $this->banco()->execute("SELECT *, ocupa_horario::int AS ocupa FROM public.status WHERE nome = 'HOM006 Status Novo'")->fetch('assoc');
        self::assertIsArray($row);
        self::assertSame(self::A, (int)$row['estabelecimento_id']);
        self::assertNotSame(1, (int)$row['id']);
        self::assertSame(0, (int)$row['ocupa']);
        self::assertNotEmpty($row['created']);
        self::assertNotSame('2001-01-01 00:00:00', (string)$row['created']);
        self::assertNotSame('2001-01-01 00:00:00', (string)$row['modified']);
        self::assertSame($externo, $this->lerStatus(self::EXTERNO));
        self::assertSame($global, $this->lerStatus(1));
    }

    public function testA11EdicaoPropriaPreservaTitularidadeEDataCriacao(): void
    {
        $this->loginStatus();
        $antes = $this->lerStatus(self::LOCAL);
        $externo = $this->lerStatus(self::EXTERNO);
        $this->enviarStatus('/status/editar/' . self::LOCAL, $this->dadosStatus([
            'nome' => 'HOM006 Status Editado', 'id' => self::EXTERNO, 'estabelecimento_id' => self::B,
            'created' => '2001-01-01 00:00:00', 'modified' => '2001-01-01 00:00:00',
        ]));
        $this->assertResponseCode(302);
        $row = $this->lerStatus(self::LOCAL);
        self::assertIsArray($row);
        self::assertSame('HOM006 Status Editado', $row['nome']);
        self::assertSame(self::A, (int)$row['estabelecimento_id']);
        self::assertSame($antes['created'], $row['created']);
        self::assertNotSame('2001-01-01 00:00:00', (string)$row['modified']);
        self::assertSame($externo, $this->lerStatus(self::EXTERNO));
    }

    public static function acessosExternos(): array
    {
        return ['visualizar' => ['GET', 'visualizar'], 'editar GET' => ['GET', 'editar'],
            'editar POST' => ['POST', 'editar'], 'excluir POST' => ['POST', 'delete']];
    }

    #[DataProvider('acessosExternos')]
    public function testA12NaoAcessaStatusExterno(string $metodo, string $acao): void
    {
        $this->loginStatus();
        $antes = $this->lerStatus(self::EXTERNO);
        $url = '/status/' . $acao . '/' . self::EXTERNO;
        if ($metodo === 'GET') {
            $this->get($url);
        } else {
            $this->enviarStatus($url, $this->dadosStatus());
        }
        $this->assertResponseCode(404);
        self::assertSame($antes, $this->lerStatus(self::EXTERNO));
    }

    public static function mudancasGlobaisHttp(): array
    {
        return ['editar GET' => ['GET', 'editar'], 'editar POST' => ['POST', 'editar'],
            'excluir POST' => ['POST', 'delete']];
    }

    #[DataProvider('mudancasGlobaisHttp')]
    public function testA13NaoModificaStatusGlobal(string $metodo, string $acao): void
    {
        $this->loginStatus();
        $antes = $this->lerStatus(1);
        $url = '/status/' . $acao . '/1';
        if ($metodo === 'GET') {
            $this->get($url);
        } else {
            $this->enviarStatus($url, $this->dadosStatus(['ativar' => '0']));
        }
        $this->assertResponseCode(403);
        self::assertSame($antes, $this->lerStatus(1));
    }

    public function testA14GetNaoExcluiStatus(): void
    {
        $this->loginStatus();
        $antes = $this->lerStatus(self::LOCAL);
        $this->get('/status/delete/' . self::LOCAL);
        $this->assertResponseCode(405);
        self::assertSame($antes, $this->lerStatus(self::LOCAL));
    }

    public function testA15ExclusaoSemVinculos(): void
    {
        $this->loginStatus();
        $this->exclusaoAjax(self::LOCAL);
        $this->assertResponseCode(200);
        self::assertTrue($this->respostaJson()['success'] ?? null);
        self::assertFalse($this->lerStatus(self::LOCAL));
        self::assertIsArray($this->lerStatus(self::EXTERNO));
    }

    private function criarAgendamentoVinculado(): array
    {
        return \App\Service\ContextoAuditoria::executar($this->banco(), 9102, fn () => $this->banco()->execute("INSERT INTO public.agendamentos
            (estabelecimento_id, statu_id, titulo, data_hora_inicio, data_hora_fim)
            VALUES (9111, 99601, 'HOM006 vinculo', '2027-01-12 09:00', '2027-01-12 09:30') RETURNING *")->fetch('assoc'));
    }

    private function lerAgendamento(int $id): array|false
    {
        return $this->banco()->execute('SELECT * FROM public.agendamentos WHERE id = :id', ['id' => $id])->fetch('assoc');
    }

    public function testA16ExclusaoComVinculosRetornaMensagemAmigavel(): void
    {
        $ag = $this->criarAgendamentoVinculado();
        $antes = $this->lerStatus(self::LOCAL);
        $this->loginStatus();
        $this->exclusaoAjax(self::LOCAL);
        $this->assertResponseCode(409);
        $json = $this->respostaJson();
        self::assertFalse($json['success'] ?? null);
        self::assertSame('Este status possui vínculos e não pode ser excluído.', $json['message'] ?? null);
        $this->assertResponseNotContains('SQLSTATE');
        $this->assertResponseNotContains('fk_age_status');
        self::assertSame($antes, $this->lerStatus(self::LOCAL));
        self::assertSame($ag, $this->lerAgendamento((int)$ag['id']));
    }

    public function testA17DesativarEReativarPreservandoVinculosEOcupacao(): void
    {
        $ag = $this->criarAgendamentoVinculado();
        $this->loginStatus();
        foreach (['0', '1'] as $ativo) {
            $this->enviarStatus('/status/editar/' . self::LOCAL, $this->dadosStatus([
                'nome' => 'HOM006 Status Local', 'ativar' => $ativo, 'ocupa_horario' => '1',
            ]));
            $this->assertResponseCode(302);
            $r = $this->banco()->execute('SELECT ativar::int AS ativo, ocupa_horario::int AS ocupa FROM public.status WHERE id = 99601')->fetch('assoc');
            self::assertSame((int)$ativo, (int)$r['ativo']);
            self::assertSame(1, (int)$r['ocupa']);
            self::assertSame($ag, $this->lerAgendamento((int)$ag['id']));
        }
    }
}
