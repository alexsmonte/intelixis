<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ProfissionaisServicos Model
 *
 * @property \App\Model\Table\ProfissionaisTable&\Cake\ORM\Association\BelongsTo $Profissionais
 * @property \App\Model\Table\ServicosTable&\Cake\ORM\Association\BelongsTo $Servicos
 *
 * @method \App\Model\Entity\ProfissionaisServico newEmptyEntity()
 * @method \App\Model\Entity\ProfissionaisServico newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ProfissionaisServico> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ProfissionaisServico get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ProfissionaisServico findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ProfissionaisServico patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ProfissionaisServico> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ProfissionaisServico|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ProfissionaisServico saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ProfissionaisServico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ProfissionaisServico>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ProfissionaisServico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ProfissionaisServico> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ProfissionaisServico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ProfissionaisServico>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ProfissionaisServico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ProfissionaisServico> deleteManyOrFail(iterable $entities, array $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class ProfissionaisServicosTable extends Table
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

        $this->setTable('profissionais_servicos');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Profissionais', [
            'foreignKey' => 'profissional_id',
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
            ->notEmptyString('profissional_id');

        $validator
            ->notEmptyString('servico_id');

        $validator
            ->boolean('tem_horario_personalizado')
            ->allowEmptyString('tem_horario_personalizado');

        $validator
            ->boolean('tem_preco_personalizado')
            ->allowEmptyString('tem_preco_personalizado');

        $validator
            ->boolean('tem_duracao_personalizada')
            ->allowEmptyString('tem_duracao_personalizada');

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
        $rules->add($rules->existsIn(['profissional_id'], 'Profissionais'), ['errorField' => 'profissional_id']);
        $rules->add($rules->existsIn(['servico_id'], 'Servicos'), ['errorField' => 'servico_id']);
        $rules->add($rules->isUnique(['profissional_id', 'servico_id']), [
            'errorField' => 'servico_id',
            'message' => __('Profissional já vinculado ao serviço.'),
        ]);

        $rules->add(function (EntityInterface $entity): bool {
            $servico = $this->Servicos->getTarget()->find()
                ->select(['estabelecimento_id'])
                ->where(['id' => $entity->get('servico_id')])
                ->first();
            if (!$servico || (int)$servico->estabelecimento_id <= 0) {
                return false;
            }

            return $this->Profissionais->getTarget()->exists([
                'id' => $entity->get('profissional_id'),
                'estabelecimento_id' => $servico->estabelecimento_id,
                'tipo' => 1,
            ]);
        }, 'vinculoMesmoEstabelecimento', [
            'errorField' => 'profissional_id',
            'message' => __('Vínculo inválido para o serviço.'),
        ]);

        return $rules;
    }
}
