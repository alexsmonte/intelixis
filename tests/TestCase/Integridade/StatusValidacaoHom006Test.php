<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use Cake\Datasource\ConnectionManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

#[Group('hom006')]
#[Group('hom006a')]
class StatusValidacaoHom006Test extends Hom003Base
{
    private function tabelaStatus(): \Cake\ORM\Table
    {
        $table = $this->getTableLocator()->get('Status');
        self::assertSame(ConnectionManager::get('test'), $table->getConnection());
        self::assertTrue($table->getConnection()->inTransaction());
        return $table;
    }

    public static function dadosInvalidos(): array
    {
        return ['nome vazio' => ['nome', ''], 'nome longo' => ['nome', str_repeat('A', 31)],
            'ativar invalido' => ['ativar', 'invalido'], 'ocupacao invalida' => ['ocupa_horario', 'invalido'],
            'cor longa' => ['cor', str_repeat('A', 11)]];
    }

    #[DataProvider('dadosInvalidos')]
    public function testA18ValidadorRejeitaCampoInvalido(string $campo, mixed $valor): void
    {
        $t = $this->tabelaStatus();
        $data = array_replace(['nome' => 'HOM006 Validacao', 'ativar' => '1', 'ocupa_horario' => '0', 'cor' => '#123456'], [$campo => $valor]);
        $e = $t->newEntity($data, ['associated' => []]);
        self::assertNotEmpty($e->getError($campo), 'Campo invalido aceito: ' . $campo);
    }

    public function testA19MassAssignmentNaoAceitaTitularidadeNemTimestamps(): void
    {
        $e = $this->tabelaStatus()->newEmptyEntity();
        foreach (['id', 'estabelecimento_id', 'estabelecimento', 'created', 'modified'] as $campo) {
            self::assertFalse($e->isAccessible($campo), 'Campo protegido: ' . $campo);
        }
        foreach (['nome', 'ativar', 'cor', 'ocupa_horario'] as $campo) {
            self::assertTrue($e->isAccessible($campo), 'Campo editavel: ' . $campo);
        }
    }

    public function testA20AssociacaoNaoOmiteGlobais(): void
    {
        $global = $this->tabelaStatus()->find()->contain(['Estabelecimentos'])
            ->where(['Status.id' => 1, 'Status.estabelecimento_id IS' => null])->first();
        self::assertNotNull($global);
        self::assertSame('Agendado', $global->nome);
        self::assertNull($global->estabelecimento);
    }

    public function testA21GravaStatusPersonalizadoQueNaoOcupaHorario(): void
    {
        $t = $this->tabelaStatus();
        $e = $t->newEntity(['nome' => 'HOM006 Validacao', 'ativar' => '1', 'ocupa_horario' => '0', 'cor' => '#123456'], ['associated' => []]);
        $e->set('estabelecimento_id', self::A);
        self::assertFalse($e->hasErrors(), json_encode($e->getErrors()));
        self::assertNotFalse($t->save($e, ['associated' => []]), json_encode($e->getErrors()));
        self::assertFalse((bool)$t->get($e->id)->ocupa_horario);
    }
}
