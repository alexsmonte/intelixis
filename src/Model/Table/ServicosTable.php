<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Servicos Model
 *
 * @property \App\Model\Table\EstabelecimentosTable&\Cake\ORM\Association\BelongsTo $Estabelecimentos
 * @property \App\Model\Table\AgendamentosTable&\Cake\ORM\Association\HasMany $Agendamentos
 * @property \App\Model\Table\BloqueiosTable&\Cake\ORM\Association\HasMany $Bloqueios
 * @property \App\Model\Table\PeriodosTable&\Cake\ORM\Association\HasMany $Periodos
 * @property \App\Model\Table\ConveniosTable&\Cake\ORM\Association\BelongsToMany $Convenios
 * @property \App\Model\Table\ProfissionaisTable&\Cake\ORM\Association\BelongsToMany $Profissionais
 *
 * @method \App\Model\Entity\Servico newEmptyEntity()
 * @method \App\Model\Entity\Servico newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\Servico> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Servico get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Servico findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Servico patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\Servico> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Servico|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Servico saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\Servico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Servico>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Servico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Servico> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Servico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Servico>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Servico>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Servico> deleteManyOrFail(iterable $entities, array $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class ServicosTable extends Table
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

        $this->setTable('servicos');
        $this->setDisplayField('nome');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Estabelecimentos', [
            'foreignKey' => 'estabelecimento_id',
            'joinType' => 'INNER',
        ]);
        $this->hasMany('Agendamentos', [
            'foreignKey' => 'servico_id',
        ]);
        $this->hasMany('Bloqueios', [
            'foreignKey' => 'servico_id',
        ]);
        $this->hasMany('Materiais', [
            'foreignKey' => 'servico_id',
        ]);
        $this->hasMany('Periodos', [
            'foreignKey' => 'servico_id',
        ]);
        $this->hasMany('Procedimentos', [
            'foreignKey' => 'servico_id',
        ]);
        $this->belongsToMany('Convenios', [
            'foreignKey' => 'servico_id',
            'targetForeignKey' => 'convenio_id',
            'joinTable' => 'convenios_servicos',
            'through' => 'ConveniosServicos',
        ]);
/**        
$this->belongsToMany('Orcamentos', [
            'foreignKey' => 'servico_id',
            'targetForeignKey' => 'orcamento_id',
            'joinTable' => 'orcamentos_servicos',
        ]);
**/

        $this->hasMany('OrcamentosServicos', [
            'foreignKey' => 'servico_id',
        ]);
        $this->belongsToMany('Profissionais', [
            'foreignKey' => 'servico_id',
            'targetForeignKey' => 'profissional_id',
            'joinTable' => 'profissionais_servicos',
            'through' => 'ProfissionaisServicos',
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
            ->maxLength('nome', 255)
            ->requirePresence('nome', 'create')
            ->notEmptyString('nome', __('O nome é obrigatório.'));
           

        $validator
            ->scalar('descricao')
            ->allowEmptyString('descricao');

        $validator
            ->decimal('valor')
            ->allowEmptyString('valor')
            ->add('valor', 'naoNegativo', [
                'rule' => static function ($valor): bool {
                    // A validação decimal anterior verifica o formato localizado.
                    if (is_int($valor) || is_float($valor)) {
                        return is_finite((float)$valor) && $valor >= 0;
                    }

                    return is_string($valor) && !str_starts_with(ltrim($valor), '-');
                },
                'message' => __('O valor não pode ser negativo.'),
            ]);

        $validator
            ->requirePresence('duracao', 'create')
            ->notEmptyString('duracao', __('Informe a duração do serviço!'))
            ->integer('duracao', __('Informe a duração em minutos inteiros.'))
            ->greaterThanOrEqual('duracao', 1, __('A duração deve ser maior que zero.'))
            ->lessThanOrEqual('duracao', 32767, __('A duração máxima é de 32767 minutos.'));

        $validator
            ->boolean('ativar')
            ->allowEmptyString('ativar');

        $validator
            ->boolean('habilitar_programacao', __('Informe uma opção válida de programação.'))
            ->notEmptyString('habilitar_programacao');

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

        // Protege também atribuições diretas à entidade, sem passar pelo Validator.
        $rules->add(static function ($entity): bool {
            $valor = $entity->get('valor');
            return $valor === null || (is_numeric($valor) && is_finite((float)$valor) && $valor >= 0);
        }, 'valorNaoNegativo', [
            'errorField' => 'valor',
            'message' => __('Informe um valor válido, maior ou igual a zero.'),
        ]);

        $rules->add(fn(EntityInterface $entity): bool => $this->nomeUnicoPorEstabelecimento($entity),
            'nomeUnicoPorEstabelecimento', [
                'errorField' => 'nome',
                'message' => __(self::ERRO_NOME_DUPLICADO),
            ]);

        // HOM-003-003: impede transferência também em gravações diretas pelo ORM.
        $rules->addUpdate(function ($entity): bool {
            return $this->exists([
                'id' => $entity->id,
                'estabelecimento_id' => $entity->estabelecimento_id,
            ]);
        }, 'estabelecimentoImutavel', [
            'errorField' => 'estabelecimento_id',
            'message' => __('Não é possível transferir o serviço.'),
        ]);

        // HOM-003-004/014: segunda barreira para entidades com vínculos alterados.
        foreach (['profissionais', 'convenios'] as $campo) {
            $rules->add(function ($entity) use ($campo): bool {
                if (!$entity->isDirty($campo)) {
                    return true;
                }
                $vinculos = $entity->get($campo);
                if (!is_array($vinculos)) {
                    return false;
                }
                $ids = [];
                foreach ($vinculos as $vinculo) {
                    if (!$vinculo instanceof \Cake\Datasource\EntityInterface || $vinculo->isNew()) {
                        return false;
                    }
                    $ids[] = $vinculo->get('id');
                }
                try {
                    $this->normalizarVinculosFormulario([$campo => ['_ids' => $ids]], (int)$entity->estabelecimento_id);
                    return true;
                } catch (\InvalidArgumentException $e) {
                    return false;
                }
            }, 'vinculosValidos_' . $campo, [
                'errorField' => $campo,
                'message' => __('Vínculos inválidos.'),
            ]);
        }

        return $rules;
    }

    private const ERRO_NOME_DUPLICADO = 'Já existe um serviço com este nome.';

    /** Mesma expressão e collation do índice de unicidade no PostgreSQL. */
    private function nomeUnicoPorEstabelecimento(EntityInterface $entity): bool
    {
        $nome = $entity->get('nome');
        if (!is_string($nome) || trim($nome, ' ') === '') {
            return false;
        }
        $query = $this->find()->where([
            'Servicos.estabelecimento_id' => $entity->get('estabelecimento_id'),
        ]);
        $func = $query->func();
        $nomeCadastro = $func->lower([$func->btrim(['Servicos.nome' => 'identifier'])]);
        $nomeInformado = $func->lower([$func->btrim([$nome], ['string'])]);
        $query->where($query->newExpr()->eq($nomeCadastro, $nomeInformado));
        if (!$entity->isNew()) {
            $query->where(['Servicos.id !=' => $entity->get('id')]);
        }

        return $query->count() === 0;
    }

    /**
     * Completa os erros do formulário após uma gravação recusada.
     * O ORM não executa RulesChecker se já houver erros de validação.
     * O controller fornece uma entidade com o estabelecimento da sessão.
     */
    public function completarErrosFormulario(EntityInterface $entity): void
    {
        if (!$entity->hasErrors() || $entity->getError('nome') || $entity->getError('estabelecimento_id')) {
            return;
        }
        $nome = $entity->get('nome');
        if (!is_string($nome) || trim($nome, ' ') === '' || (int)$entity->get('estabelecimento_id') <= 0) {
            return;
        }
        if (!$this->nomeUnicoPorEstabelecimento($entity)) {
            $entity->setError('nome', ['nomeUnicoPorEstabelecimento' => __(self::ERRO_NOME_DUPLICADO)]);
        }
    }

    /** Aceita apenas IDs existentes no estabelecimento; fornecedores não são elegíveis. */
    public function normalizarVinculosFormulario(array $data, int $estabelecimentoId): array
    {
        if ($estabelecimentoId <= 0) {
            throw new \InvalidArgumentException('Estabelecimento inválido.');
        }
        foreach (['profissionais' => $this->Profissionais->getTarget(), 'convenios' => $this->Convenios->getTarget()] as $campo => $table) {
            if (!array_key_exists($campo, $data)) {
                continue;
            }
            $vinculos = $data[$campo];
            if (!is_array($vinculos) || array_keys($vinculos) !== ['_ids']) {
                throw new \InvalidArgumentException('Vínculos inválidos.');
            }
            $ids = $vinculos['_ids'];
            // FormHelper envia string vazia para uma seleção múltipla vazia.
            if ($ids === '') {
                $ids = [];
            }
            if (!is_array($ids)) {
                throw new \InvalidArgumentException('Vínculos inválidos.');
            }
            $normalizados = [];
            foreach ($ids as $id) {
                if ((!is_int($id) && !is_string($id)) || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                    throw new \InvalidArgumentException('Vínculos inválidos.');
                }
                $normalizados[(int)$id] = (int)$id;
            }
            $ids = array_values($normalizados);
            if ($ids !== []) {
                $conditions = ['id IN' => $ids, 'estabelecimento_id' => $estabelecimentoId];
                if ($campo === 'profissionais') {
                    $conditions['tipo'] = 1;
                }
                if ($table->find()->where($conditions)->count() !== count($ids)) {
                    throw new \InvalidArgumentException('Vínculos inválidos.');
                }
            }
            $data[$campo] = ['_ids' => $ids];
        }
        return $data;
    }

    /**
     * HOM-003-005: o contexto confiável prevalece sobre os dados do formulário.
     * O chamador deve fornecer o estabelecimento da sessão autenticada.
     */
    public function normalizarEstabelecimentoPeriodos(array $periodos, int $estabelecimentoId): array
    {
        return array_map(
            static fn(array $periodo): array => array_replace($periodo, [
                'estabelecimento_id' => $estabelecimentoId,
            ]),
            $periodos
        );
    }

    /** Escopo exclusivo do serviço; não inclui programação combinada. */
    public function escopoPeriodosServico(int $servicoId, int $estabelecimentoId): array
    {
        return [
            'servico_id' => $servicoId,
            'estabelecimento_id' => $estabelecimentoId,
            'profissional_id IS' => null,
            'local_id IS' => null,
            'convenio_id IS' => null,
        ];
    }

    public function excluirProgramacaoSemanal(int $servicoId, int $estabelecimentoId): int
    {
        return $this->Periodos->deleteAll($this->escopoPeriodosServico($servicoId, $estabelecimentoId) + [
            'cadeia_id' => 1,
        ]);
    }

    /** HOM-003-001/006: desativação e exclusão imediata, em uma transação. */
    public function desabilitarProgramacaoServico(int $servicoId, int $estabelecimentoId): bool
    {
        if ($servicoId <= 0 || $estabelecimentoId <= 0) {
            return false;
        }

        return $this->getConnection()->transactional(function () use ($servicoId, $estabelecimentoId): bool {
            // UPDATE escopado também serializa desativações concorrentes do mesmo serviço.
            $alterados = $this->updateAll([
                'habilitar_programacao' => false,
                'modified' => new \Cake\I18n\DateTime(),
            ], ['id' => $servicoId, 'estabelecimento_id' => $estabelecimentoId]);
            if ($alterados !== 1) {
                return false;
            }
            $this->excluirProgramacaoSemanal($servicoId, $estabelecimentoId);

            return true;
        });
    }

    /** Exclui somente o cadastro; os vínculos são protegidos pelas FKs. */
    public function excluirCadastro(\Cake\Datasource\EntityInterface $servico): bool
    {
        // A transação também permite recuperar uma violação de FK em transações aninhadas.
        return $this->getConnection()->transactional(fn() => $this->deleteAll([
            'id' => $servico->id,
            'estabelecimento_id' => $servico->estabelecimento_id,
        ]) === 1);
    }

    public function findAtivar(SelectQuery $query)
    {
        return $query->where(['Servicos.ativar' => 1]);
    }
}
