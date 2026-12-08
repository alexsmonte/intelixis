<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;
use Cake\Datasource\EntityInterface;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\TestCase;

abstract class Hom003Base extends TestCase
{
    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios', 'app.Security/UsuariosEstabelecimentos',
    ];
    protected const A = 9111;
    protected const B = 9121;
    protected Table $serv;
    protected Table $per;
    protected Table $prof;
    protected Table $conv;
    protected Table $pj;
    protected Table $cj;
    private int $serial = 0;
    private string $prefix;

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    private function guard(): Connection
    {
        $db = ConnectionManager::get('test');
        if ($db !== ConnectionManager::get('default')) {
            throw new \RuntimeException('TESTES BLOQUEADOS: conexoes diferentes.');
        }
        $info = $db->execute('SELECT current_database() AS db, current_user AS usr, host(inet_server_addr()) AS addr, inet_server_port() AS port')->fetch('assoc');
        if ($info['db'] !== 'intelixis_test' || $info['usr'] !== 'intelixis_test_app' || $info['addr'] !== '127.0.0.1' || (int)$info['port'] !== 5432) {
            throw new \RuntimeException('TESTES BLOQUEADOS: destino nao autorizado.');
        }
        return $db;
    }

    protected function setUp(): void
    {
        $db = $this->guard();
        parent::setUp();
        self::assertTrue($db->inTransaction(), 'TransactionStrategy obrigatoria.');
        $db->enableSavePoints(true);
        $this->prefix = 'HOM003 teste ' . bin2hex(random_bytes(6));
        $locator = $this->getTableLocator();
        $this->serv = $locator->get('Servicos');
        $this->per = $locator->get('Periodos');
        $this->prof = $locator->get('Profissionais');
        $this->conv = $locator->get('Convenios');
        $this->pj = $this->serv->Profissionais->junction();
        $this->cj = $this->serv->Convenios->junction();
        foreach ([$this->serv, $this->per, $this->prof, $this->conv, $this->pj, $this->cj, $locator->get('Locais'), $locator->get('Estabelecimentos')] as $table) {
            self::assertSame($db, $table->getConnection());
        }
        $est = $locator->get('Estabelecimentos');
        self::assertNotSame((int)$est->get(self::A)->conta_id, (int)$est->get(self::B)->conta_id);
    }

    protected function nome(): string
    {
        return $this->prefix . ' ' . ++$this->serial;
    }

    protected function gravar(Table $table, array $data): EntityInterface
    {
        $entity = $table->newEntity($data, ['associated' => []]);
        self::assertFalse($entity->hasErrors(), json_encode($entity->getErrors(), JSON_UNESCAPED_UNICODE));
        self::assertNotFalse($table->save($entity, ['associated' => []]), json_encode($entity->getErrors(), JSON_UNESCAPED_UNICODE));
        return $entity;
    }

    protected function dadosServico(int $est = self::A): array
    {
        return ['estabelecimento_id' => $est, 'nome' => $this->nome(), 'duracao' => '30', 'ativar' => true];
    }

    protected function servico(int $est = self::A, array $extra = []): EntityInterface
    {
        return $this->gravar($this->serv, array_replace($this->dadosServico($est), $extra));
    }

    protected function profissional(int $est = self::A, int $tipo = 1): EntityInterface
    {
        $doc = str_pad((string)random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
        foreach ([10, 11] as $weight) {
            $sum = 0;
            foreach (str_split($doc) as $digit) { $sum += (int)$digit * $weight--; }
            $r = $sum % 11;
            $doc .= (string)($r < 2 ? 0 : 11 - $r);
        }
        $p = $this->gravar($this->prof, ['estabelecimento_id'=>$est, 'nome'=>$this->nome().' Pessoa', 'documento'=>$doc,
            'data_nascimento'=>null, 'tipo'=>$tipo, 'ativar'=>true, 'habilitar_programacao'=>false]);
        self::assertSame($tipo, (int)$p->tipo);
        return $p;
    }

    protected function convenio(int $est = self::A): EntityInterface
    {
        return $this->gravar($this->conv, ['estabelecimento_id'=>$est, 'nome'=>$this->nome(), 'ativar'=>true, 'habilitar_programacao'=>false]);
    }

    protected function dadosPeriodo(int $est = self::A, array $extra = []): array
    {
        return array_replace(['estabelecimento_id'=>$est, 'cadeia_id'=>1, 'data_hora_inicio'=>'07/12/2026 09:00:00',
            'data_hora_fim'=>'07/12/2026 10:00:00', 'dia_semana'=>2, 'status'=>'1'], $extra);
    }

    protected function periodo(int $est = self::A, array $extra = []): EntityInterface
    {
        return $this->gravar($this->per, $this->dadosPeriodo($est, $extra));
    }

    protected function rejeitar(Table $table, EntityInterface $entity, string $field, array $associated = []): void
    {
        self::assertFalse($table->save($entity, ['associated'=>$associated]));
        self::assertNotEmpty($entity->getError($field));
    }
}
