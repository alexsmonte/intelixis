<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Validation\Cpf;
use Cake\Datasource\EntityInterface;
use Cake\Event\Event;
use Cake\I18n\Date;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class ClientesConveniosTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('clientes_convenios');
        $this->setDisplayField('numero_carteirinha');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Clientes', [
            'foreignKey' => 'cliente_id',
        ]);
        $this->belongsTo('Convenios', [
            'foreignKey' => 'convenio_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('convenio_id')
            ->requirePresence('convenio_id', 'create')
            ->notEmptyString('convenio_id', 'Selecione um convênio.');

        $validator
            ->scalar('numero_carteirinha')
            ->maxLength('numero_carteirinha', 50)
            ->requirePresence('numero_carteirinha', 'create')
            ->notEmptyString('numero_carteirinha', 'O número da carteirinha é obrigatório.');

        $validator
            ->scalar('nome_titular')
            ->maxLength('nome_titular', 255)
            ->requirePresence('nome_titular', 'create')
            ->notEmptyString('nome_titular', 'O nome do titular é obrigatório.');

        $validator
            ->scalar('cpf_titular')
            ->add('cpf_titular', 'cpfValido', [
                'rule' => static fn ($value): bool => Cpf::valido($value),
                'message' => __('Informe um CPF válido para o titular.'),
            ])
            ->requirePresence('cpf_titular', 'create')
            ->notEmptyString('cpf_titular', 'O CPF do titular é obrigatório.');

        $validator
            ->boolean('is_titular')
            ->allowEmptyString('is_titular');

        $validator
            ->scalar('grau_dependencia')
            ->maxLength('grau_dependencia', 50)
            ->allowEmptyString('grau_dependencia');

        $validator
            ->scalar('plano')
            ->maxLength('plano', 100)
            ->allowEmptyString('plano');

        $validator
            ->date('data_inicio')
            ->allowEmptyDate('data_inicio');

        $validator
            ->date('data_validade')
            ->allowEmptyDate('data_validade');

        $validator
            ->scalar('acomodacao')
            ->allowEmptyString('acomodacao')
            ->inList('acomodacao', ['ENFERMARIA', 'QUARTO_INDIVIDUAL'], 'Acomodação inválida.');

        $validator
            ->scalar('abrangencia')
            ->allowEmptyString('abrangencia')
            ->inList('abrangencia', ['MUNICIPAL', 'ESTADUAL', 'NACIONAL', 'INTERNACIONAL'], 'Abrangência inválida.');

        $validator
            ->scalar('status')
            ->inList('status', ['ATIVO', 'SUSPENSO', 'CANCELADO'], 'Status inválido.')
            ->notEmptyString('status');

        $validator
            ->scalar('observacoes')
            ->allowEmptyString('observacoes');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->addCreate($rules->existsIn(['cliente_id'], 'Clientes'), ['errorField' => 'cliente_id']);
        $rules->addCreate($rules->existsIn(['convenio_id'], 'Convenios'), ['errorField' => 'convenio_id']);

        // Carteiras novas exigem dados válidos; dados legados não impedem cancelamento.
        $rules->addCreate(static fn (EntityInterface $entity): bool => Cpf::valido($entity->get('cpf_titular')),
            'cpfTitularValido', [
                'errorField' => 'cpf_titular',
                'message' => __('Informe um CPF válido para o titular.'),
            ]);
        $rules->addCreate(static function (EntityInterface $entity): bool {
            $inicio = self::dataIso($entity->get('data_inicio'));
            $validade = self::dataIso($entity->get('data_validade'));
            if ($inicio === false || $validade === false) {
                return false;
            }
            return $inicio === null || $validade === null || $validade >= $inicio;
        }, 'periodoValido', [
            'errorField' => 'data_validade',
            'message' => __('A validade deve ser igual ou posterior à data de início.'),
        ]);
        $rules->add($rules->isUnique(['cliente_id', 'convenio_id', 'numero_carteirinha']), [
            'errorField' => 'numero_carteirinha',
            'message' => __('Já existe uma carteirinha com este número para o convênio.'),
        ]);
        $rules->addCreate(fn (EntityInterface $entity): bool => $this->convenioDisponivel($entity),
            'convenioDisponivel', [
                'errorField' => 'convenio_id',
                'message' => __('Convênio indisponível.'),
            ]);
        $rules->add(static function (EntityInterface $entity): bool {
            $status = $entity->get('status');
            return ($entity->isNew() && $status === null && !$entity->isDirty('status'))
                || in_array($status, ['ATIVO', 'SUSPENSO', 'CANCELADO'], true);
        }, 'statusValido', [
            'errorField' => 'status',
            'message' => __('Status de convênio inválido.'),
        ]);

        // O registro persistido é a referência para a proteção do histórico.
        $rules->addUpdate(function (EntityInterface $entity): bool {
            $original = $this->find()->where(['ClientesConvenios.id' => $entity->get('id')])->first();
            if ($original === null) {
                return false;
            }
            foreach ($entity->getDirty() as $campo) {
                if (in_array($campo, ['status', 'modified'], true) || !$this->getSchema()->hasColumn($campo)) {
                    continue;
                }
                $antes = $original->get($campo);
                $depois = $entity->get($campo);
                if ($antes === $depois) {
                    continue;
                }
                if (in_array($campo, ['id', 'cliente_id', 'convenio_id'], true)
                    && $antes !== null && $depois !== null && (string)$antes === (string)$depois) {
                    continue;
                }
                if ($antes instanceof Date && $depois instanceof Date
                    && $antes->format('Y-m-d') === $depois->format('Y-m-d')) {
                    continue;
                }
                return false;
            }
            return true;
        }, 'historicoImutavel', [
            'errorField' => 'numero_carteirinha',
            'message' => __('Os dados de uma carteirinha existente não podem ser alterados.'),
        ]);
        $rules->addUpdate(function (EntityInterface $entity): bool {
            if (!$entity->isDirty('status') || $entity->get('status') !== 'ATIVO') {
                return true;
            }
            $original = $this->find()->select(['id', 'status'])->where(['id' => $entity->get('id')])->first();
            return $original !== null && ($original->get('status') === 'ATIVO' || $this->convenioDisponivel($entity));
        }, 'reativacaoDisponivel', [
            'errorField' => 'status',
            'message' => __('Convênio indisponível para reativação.'),
        ]);

        return $rules;
    }

    private function convenioDisponivel(EntityInterface $entity): bool
    {
        $cliente = $this->Clientes->find()
            ->select(['Clientes.estabelecimento_id'])
            ->where(['Clientes.id' => $entity->get('cliente_id')])->first();
        return $cliente !== null && $this->Convenios->exists([
            'Convenios.id' => $entity->get('convenio_id'),
            'Convenios.estabelecimento_id' => $cliente->get('estabelecimento_id'),
            'Convenios.ativar' => true,
        ]);
    }

    private static function dataIso(mixed $valor): string|false|null
    {
        if ($valor === null) {
            return null;
        }
        if ($valor instanceof Date) {
            return $valor->format('Y-m-d');
        }
        if (is_string($valor) && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $valor, $partes)
            && checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1])) {
            return $valor;
        }
        return false;
    }

    public function beforeMarshal(Event $event, \ArrayObject $data, \ArrayObject $options): void
    {
        if ($data->offsetExists('cpf_titular')) {
            $data['cpf_titular'] = Cpf::normalizar($data['cpf_titular']);
        }
    }
}
