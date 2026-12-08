<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Cake\Event\Event;


/**
 * Convenios Model
 *
 * @property \App\Model\Table\EstabelecimentosTable&\Cake\ORM\Association\BelongsTo $Estabelecimentos
 * @property \App\Model\Table\AgendamentosTable&\Cake\ORM\Association\HasMany $Agendamentos
 * @property \App\Model\Table\PeriodosTable&\Cake\ORM\Association\HasMany $Periodos
 * @property \App\Model\Table\ProfissionaisTable&\Cake\ORM\Association\BelongsToMany $Profissionais
 * @property \App\Model\Table\ServicosTable&\Cake\ORM\Association\BelongsToMany $Servicos
 *
 * @method \App\Model\Entity\Convenio newEmptyEntity()
 * @method \App\Model\Entity\Convenio newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\Convenio> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Convenio get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Convenio findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Convenio patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\Convenio> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Convenio|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Convenio saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\Convenio>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Convenio>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Convenio>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Convenio> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Convenio>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Convenio>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Convenio>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Convenio> deleteManyOrFail(iterable $entities, array $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class ConveniosTable extends Table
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

        $this->setTable('convenios');
        $this->setDisplayField('nome');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Estabelecimentos', [
            'foreignKey' => 'estabelecimento_id',
            'joinType' => 'INNER',
        ]);
        $this->hasMany('Agendamentos', [
            'foreignKey' => 'convenio_id',
        ]);
        /*$this->hasMany('Periodos', [
            'foreignKey' => 'convenio_id',
        ]);*/
        $this->hasMany('Periodos', [
            'foreignKey' => 'convenio_id',
            'saveStrategy' => 'append',
            'dependent' => false,
        ]);
        $this->belongsToMany('Profissionais', [
            'foreignKey' => 'convenio_id',
            'targetForeignKey' => 'profissional_id',
            'joinTable' => 'convenios_profissionais',
            'through' => 'ConveniosProfissionais',
        ]);
        $this->belongsToMany('Servicos', [
            'foreignKey' => 'convenio_id',
            'targetForeignKey' => 'servico_id',
            'joinTable' => 'convenios_servicos',
            'through' => 'ConveniosServicos',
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
            ->notEmptyString('estabelecimento_id');

        $validator
            ->scalar('nome')
            ->maxLength('nome', 150)
            ->requirePresence('nome', 'create')
            ->notEmptyString('nome', __('O nome do convênio é obrigatório.'));

        $validator
            ->scalar('registro_ans')
            ->maxLength('registro_ans', 50)
            ->allowEmptyString('registro_ans');

        $validator
            ->scalar('cnpj')
            ->allowEmptyString('cnpj')
            ->add('cnpj', 'digitosVerificadores', [
                'rule' => static fn ($value): bool => self::cnpjValido($value),
                'message' => __('Informe um CNPJ válido.'),
            ]);

        $validator
            ->scalar('telefone')
            ->minLength('telefone', 10, __('O Telefone deve conter 10 caracteres.'))
            ->maxLength('telefone', 14)
            ->allowEmptyString('telefone');

        $validator
            ->email('email')
            ->allowEmptyString('email');

        $validator
            ->scalar('site')
            ->maxLength('site', 255)
            ->allowEmptyString('site');

        $validator
            ->boolean('ativar')
            ->notEmptyString('ativar');

        $validator->boolean('habilitar_programacao')->notEmptyString('habilitar_programacao');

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
        $rules->add($rules->existsIn(['estabelecimento_id'], 'Estabelecimentos'), ['errorField' => 'estabelecimento_id']);

        $rules->addUpdate(function ($entity): bool {
            return $this->exists(['id' => $entity->id, 'estabelecimento_id' => $entity->estabelecimento_id]);
        }, 'estabelecimentoImutavel', [
            'errorField' => 'estabelecimento_id',
            'message' => __('Não é possível transferir o convênio.'),
        ]);

        // Também protege entidades preenchidas diretamente, sem passar pelo Marshaller.
        $rules->add(static function ($entity): bool {
            if (!$entity->isNew() && !$entity->isDirty('nome')) {
                return true;
            }
            $nome = $entity->get('nome');
            return is_string($nome) && trim($nome) !== '' && mb_strlen($nome) <= 150;
        }, 'nomePreenchido', [
            'errorField' => 'nome',
            'message' => __('Informe um nome válido para o convênio.'),
        ]);

        $rules->add(static function ($entity): bool {
            if (!$entity->isNew() && !$entity->isDirty('cnpj')) {
                return true;
            }
            $cnpj = $entity->get('cnpj');
            return $cnpj === null || $cnpj === '' || self::cnpjValido($cnpj);
        }, 'cnpjValido', [
            'errorField' => 'cnpj',
            'message' => __('Informe um CNPJ válido.'),
        ]);

        // A mesma expressão do índice PostgreSQL, inclusive para registros inativos.
        $rules->add(function ($entity): bool {
            if (!$entity->isNew() && !$entity->isDirty('nome') && !$entity->isDirty('estabelecimento_id')) {
                return true;
            }
            $nome = $entity->get('nome');
            if (!is_string($nome) || trim($nome) === '') {
                return false;
            }
            $query = $this->find()->where(['Convenios.estabelecimento_id' => $entity->estabelecimento_id]);
            $func = $query->func();
            $coluna = $func->lower([$func->btrim(['Convenios.nome' => 'identifier'])]);
            $valor = $func->lower([$func->btrim([$nome], ['string'])]);
            $query->where($query->newExpr()->eq($coluna, $valor));
            if (!$entity->isNew()) {
                $query->where(['Convenios.id !=' => $entity->id]);
            }
            return $query->first() === null;
        }, 'nomeUnicoNormalizado', [
            'errorField' => 'nome',
            'message' => __('Já existe um cadastro com este nome.'),
        ]);

        return $rules;
    }

    /** A FK do banco decide se há vínculo; não remover associações pelo ORM. */
    public function excluirCadastro(\Cake\Datasource\EntityInterface $convenio): bool
    {
        return (bool)$this->getConnection()->transactional(fn () => $this->deleteAll([
            'id' => $convenio->id, 'estabelecimento_id' => $convenio->estabelecimento_id,
        ]) === 1);
    }

    public function limparProgramacaoSemanalPropria(\Cake\Datasource\EntityInterface $convenio): int
    {
        return $this->Periodos->deleteAll([
            'convenio_id' => $convenio->id,
            'estabelecimento_id' => $convenio->estabelecimento_id,
            'cadeia_id' => 1,
            'profissional_id IS' => null,
            'servico_id IS' => null,
            'local_id IS' => null,
        ]);
    }

    /** Módulo 11: ASCII menos 48, válido para CNPJ numérico e alfanumérico. */
    private static function cnpjValido(mixed $value): bool
    {
        if (!is_string($value) || preg_match('/\A[A-Z0-9]{12}[0-9]{2}\z/', $value) !== 1) {
            return false;
        }
        if (preg_match('/\A([0-9])\\1{13}\z/', $value) === 1) {
            return false;
        }
        $base = substr($value, 0, 12);
        foreach ([[5,4,3,2,9,8,7,6,5,4,3,2], [6,5,4,3,2,9,8,7,6,5,4,3,2]] as $pesos) {
            $soma = 0;
            foreach ($pesos as $i => $peso) {
                $soma += (ord($base[$i]) - 48) * $peso;
            }
            $resto = $soma % 11;
            $base .= (string)($resto < 2 ? 0 : 11 - $resto);
        }
        return $base === $value;
    }

    public function beforeMarshal(Event $event, \ArrayObject $data, \ArrayObject $options): void
    {
        if (isset($data['nome']) && is_string($data['nome'])) {
            $data['nome'] = trim($data['nome']);
        }

        if (isset($data['cnpj']) && is_string($data['cnpj'])) {
            $cnpj = strtoupper(trim($data['cnpj']));
            // Aceitar somente a máscara conhecida ou a forma sem máscara.
            // Não remover caracteres arbitrários de uma entrada inválida.
            if (preg_match('/\A[A-Z0-9]{2}\.[A-Z0-9]{3}\.[A-Z0-9]{3}\/[A-Z0-9]{4}-[0-9]{2}\z/', $cnpj) === 1) {
                $cnpj = str_replace(['.', '/', '-'], '', $cnpj);
            }
            $data['cnpj'] = $cnpj;
        }

        if (isset($data['telefone']) && is_string($data['telefone'])) {
            $caracterInvalido = [' ', '.', '-', '/', ')', '(', ','];
            $data['telefone'] = preg_replace('/[\p{L}]/', '', str_replace($caracterInvalido, '', $data['telefone']));
        }
    }

    public function findAtivar(SelectQuery $query)
    {
        return $query->where(['Convenios.ativar' => 1]);
    }

}
