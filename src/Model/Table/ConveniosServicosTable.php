<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ConveniosServicos Model
 *
 * @property \App\Model\Table\ConveniosTable&\Cake\ORM\Association\BelongsTo $Convenios
 * @property \App\Model\Table\ServicosTable&\Cake\ORM\Association\BelongsTo $Servicos
 *
 * @method \App\Model\Entity\ConveniosServico newEmptyEntity()
 * @method \App\Model\Entity\ConveniosServico newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ConveniosServico> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ConveniosServico get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ConveniosServico findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ConveniosServico patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ConveniosServico> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ConveniosServico|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ConveniosServico saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ConveniosServico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ConveniosServico>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ConveniosServico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ConveniosServico> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ConveniosServico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ConveniosServico>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ConveniosServico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ConveniosServico> deleteManyOrFail(iterable $entities, array $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class ConveniosServicosTable extends Table
{
    /**
     * Initialize method
     *
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('convenios_servicos');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Convenios', [
            'foreignKey' => 'convenio_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Servicos', [
            'foreignKey' => 'servico_id',
            'joinType' => 'INNER',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('convenio_id')
            ->notEmptyString('convenio_id');

        $validator
            ->notEmptyString('servico_id');

        return $validator;
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['convenio_id', 'servico_id']), ['errorField' => 'convenio_id']);
        $rules->add($rules->existsIn(['convenio_id'], 'Convenios'), ['errorField' => 'convenio_id']);
        $rules->add($rules->existsIn(['servico_id'], 'Servicos'), ['errorField' => 'servico_id']);

        $rules->add(function (EntityInterface $entity): bool {
            $servico = $this->Servicos->getTarget()->find()
                ->select(['estabelecimento_id'])
                ->where(['id' => $entity->get('servico_id')])
                ->first();
            if (!$servico || (int)$servico->estabelecimento_id <= 0) {
                return false;
            }

            return $this->Convenios->getTarget()->exists([
                'id' => $entity->get('convenio_id'),
                'estabelecimento_id' => $servico->estabelecimento_id,
            ]);
        }, 'vinculoMesmoEstabelecimento', [
            'errorField' => 'convenio_id',
            'message' => __('Vínculo inválido para o serviço.'),
        ]);

        return $rules;
    }
}
