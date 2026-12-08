<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class ConveniosProfissionaisTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('convenios_profissionais');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->belongsTo('Convenios', ['foreignKey' => 'convenio_id', 'joinType' => 'INNER']);
        $this->belongsTo('Profissionais', ['foreignKey' => 'profissional_id', 'joinType' => 'INNER']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator->integer('convenio_id')->notEmptyString('convenio_id')
            ->integer('profissional_id')->notEmptyString('profissional_id');
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['convenio_id', 'profissional_id']), ['errorField' => 'profissional_id']);
        $rules->add($rules->existsIn(['convenio_id'], 'Convenios'), ['errorField' => 'convenio_id']);
        $rules->add($rules->existsIn(['profissional_id'], 'Profissionais'), ['errorField' => 'profissional_id']);
        $rules->add(function (EntityInterface $entity): bool {
            $p = $this->Profissionais->getTarget()->find()->select(['estabelecimento_id'])
                ->where(['id' => $entity->get('profissional_id'), 'tipo' => 1])->first();
            return $p !== null && $this->Convenios->getTarget()->exists([
                'id' => $entity->get('convenio_id'), 'estabelecimento_id' => $p->estabelecimento_id,
            ]);
        }, 'vinculoMesmoEstabelecimento', [
            'errorField' => 'profissional_id', 'message' => __('Vínculo inválido para o profissional.'),
        ]);
        return $rules;
    }
}
