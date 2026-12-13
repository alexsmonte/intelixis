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
#[Group('hom006e')]
#[Group('hom006e42')]
class AgendamentosRetiradaBloqueiosHom006Test extends Hom003Base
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

    private function bancoRetirada(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertSame($db, ConnectionManager::get('default'));
        self::assertSame($db, $this->getTableLocator()->get('Agendamentos')->getConnection());
        self::assertTrue($db->inTransaction());
        return $db;
    }

    public static function objetosLegados(): array
    {
        return [
            'tabela' => ['public.bloqueios'],
            'sequencia' => ['public.bloqueios_id_seq'],
        ];
    }

    #[DataProvider('objetosLegados')]
    public function testE42ObjetoLegadoNaoExiste(string $objeto): void
    {
        $row = $this->bancoRetirada()->execute(
            'SELECT to_regclass(CAST(:objeto AS text)) AS objeto',
            ['objeto' => $objeto]
        )->fetch('assoc');
        self::assertIsArray($row);
        self::assertNull($row['objeto'], 'Objeto legado ainda presente: ' . $objeto);
    }

    public static function classesLegadas(): array
    {
        return [
            'controller' => [\App\Controller\BloqueiosController::class],
            'entity' => [\App\Model\Entity\Bloqueio::class],
            'table' => [\App\Model\Table\BloqueiosTable::class],
        ];
    }

    #[DataProvider('classesLegadas')]
    public function testE42ClasseLegadaNaoExiste(string $classe): void
    {
        self::assertFalse(class_exists($classe), 'Classe legada ainda disponivel: ' . $classe);
    }

    public static function entidadesRelacionadas(): array
    {
        return [
            'estabelecimento' => ['Estabelecimentos'],
            'local' => ['Locais'],
            'profissional' => ['Profissionais'],
            'servico' => ['Servicos'],
        ];
    }

    #[DataProvider('entidadesRelacionadas')]
    public function testE42AssociacaoLegadaRetiradaSemPerderPeriodos(string $alias): void
    {
        $table = $this->getTableLocator()->get($alias);
        self::assertSame($this->bancoRetirada(), $table->getConnection());
        self::assertTrue($table->associations()->has('Periodos'));
        self::assertFalse($table->associations()->has('Bloqueios'));
    }

    public function testE42PeriodosPreservamProtecaoDeProfissionalEServico(): void
    {
        $rows = $this->bancoRetirada()->execute(
            "SELECT conname, confdeltype, convalidated::int AS validada,
                    confrelid::regclass::text AS destino
             FROM pg_constraint
             WHERE conrelid = 'public.periodos'::regclass AND contype = 'f'
               AND conname IN ('fk_pt_profissional', 'fk_pt_servico')
             ORDER BY conname"
        )->fetchAll('assoc');
        self::assertCount(2, $rows);
        foreach ($rows as $row) {
            self::assertSame('r', $row['confdeltype']);
            self::assertSame(1, (int)$row['validada']);
        }
        self::assertSame('fk_pt_profissional', $rows[0]['conname']);
        self::assertSame('fk_pt_servico', $rows[1]['conname']);
        self::assertContains($rows[0]['destino'], ['profissionais', 'public.profissionais']);
        self::assertContains($rows[1]['destino'], ['servicos', 'public.servicos']);
    }

    public function testE42CrudLegadoNaoEstaDisponivelPorHttp(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid',
            'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
        $this->get('/bloqueios');
        $this->assertResponseCode(404);
    }
}
