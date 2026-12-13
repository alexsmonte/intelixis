<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Validation\Cpf;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use Cake\Event\Event;

/**
 * Clientes Model
 *
 * @property \App\Model\Table\EstabelecimentosTable&\Cake\ORM\Association\BelongsTo $Estabelecimentos
 * @property \App\Model\Table\AgendamentosTable&\Cake\ORM\Association\HasMany $Agendamentos
 *
 * @method \App\Model\Entity\Cliente newEmptyEntity()
 * @method \App\Model\Entity\Cliente newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\Cliente> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Cliente get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Cliente findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Cliente patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\Cliente> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Cliente|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Cliente saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\Cliente>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Cliente>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Cliente>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Cliente> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Cliente>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Cliente>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Cliente>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Cliente> deleteManyOrFail(iterable $entities, array $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class ClientesTable extends Table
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

        $this->setTable('clientes');
        $this->setDisplayField('nome');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Estabelecimentos', [
            'foreignKey' => 'estabelecimento_id',
            'joinType' => 'INNER',
        ]);
        $this->hasMany('Agendamentos', [
            'foreignKey' => 'cliente_id',
        ]);

        $this->hasMany('ClientesConvenios', [
            'foreignKey' => 'cliente_id',
            'dependent' => false,
            'saveStrategy' => 'append',
        ]);
    }

    /**
     * Localizacao de pacientes na agenda e no autocomplete, sempre no escopo autenticado.
     * Nao aplica limite nem ordenacao: cada chamador define seu proprio resultado.
     */
    public function findLocalizacao(
        SelectQuery $query,
        int $estabelecimentoId,
        string $termo,
        bool $incluirEmail = true
    ): SelectQuery {
        $query->where(['Clientes.estabelecimento_id' => $estabelecimentoId]);
        $termo = trim($termo);
        if ($estabelecimentoId <= 0 || $termo === '') {
            return $query->where(['Clientes.id IS' => null]);
        }

        $padrao = '%' . addcslashes(mb_strtolower($termo, 'UTF-8'), '\\%_') . '%';
        $or = $query->newExpr()->or([]);
        $campos = ['nome', 'nome_social', 'documento', 'telefone', 'celular'];
        if ($incluirEmail) {
            $campos[] = 'email';
        }
        foreach ($campos as $campo) {
            $or->like($query->func()->lower(['Clientes.' . $campo => 'identifier']), $padrao, 'string');
        }

        // CPF e telefones sao normalizados no cadastro. Aceitar tambem a mascara digitada.
        // Nao extrair numeros de nomes ou enderecos de email.
        if (preg_match('/\A[0-9().+\s-]+\z/u', $termo)) {
            $digitos = preg_replace('/[^0-9]/', '', $termo);
            if ($digitos !== '' && $digitos !== $termo) {
                foreach (['documento', 'telefone', 'celular'] as $campo) {
                    $or->like('Clientes.' . $campo, '%' . $digitos . '%', 'string');
                }
            }
        }

        return $query->where($or);
    }

    /**
     * Busca paginável de pacientes, sem alterar a busca compartilhada de outros módulos.
     * O estabelecimento é fornecido pelo contexto autenticado, nunca pelos filtros da URL.
     */
    public function findListagem(SelectQuery $query, int $estabelecimentoId, array $filtros): SelectQuery
    {
        $query->where(['Clientes.estabelecimento_id' => $estabelecimentoId]);

        $termo = $filtros['q'] ?? '';
        if ($termo !== '') {
            $padrao = '%' . mb_strtolower($termo, 'UTF-8') . '%';
            $or = $query->newExpr()->or([]);
            foreach (['Clientes.nome', 'Clientes.nome_social', 'Clientes.documento', 'Clientes.email'] as $campo) {
                $or->like($query->func()->lower([$campo => 'identifier']), $padrao, 'string');
            }
            $query->where($or);
        }

        if (($filtros['nome'] ?? '') !== '') {
            $padrao = '%' . $filtros['nome'] . '%';
            $query->where(['OR' => [
                'Clientes.nome LIKE' => $padrao,
                'Clientes.nome_social LIKE' => $padrao,
            ]]);
        }
        foreach (['documento', 'email'] as $campo) {
            if (($filtros[$campo] ?? '') !== '') {
                $query->where(['Clientes.' . $campo . ' LIKE' => '%' . $filtros[$campo] . '%']);
            }
        }

        $sort = $filtros['sort'] ?? '';
        $direction = strtoupper($filtros['direction'] ?? 'ASC');
        if (!in_array($sort, ['nome', 'documento', 'email', 'estabelecimento_id'], true)) {
            $sort = 'nome';
            $direction = 'ASC';
        }
        $direction = $direction === 'DESC' ? 'DESC' : 'ASC';
        if ($sort === 'nome') {
            // Mesma prioridade da propriedade virtual nome_exibicao.
            // PostgreSQL não admite NUL em texto; os outros caracteres de trim() são tratados aqui.
            $espacos = " \t\n\r\v";
            $func = $query->func();
            $social = $func->btrim(['Clientes.nome_social' => 'identifier', $espacos]);
            $civil = $func->btrim(['Clientes.nome' => 'identifier', $espacos]);
            $nome = $func->coalesce([$func->nullif([$social, '']), $civil]);
            if ($direction === 'DESC') {
                $query->orderByDesc($nome);
            } else {
                $query->orderByAsc($nome);
            }
        } else {
            $query->orderBy(['Clientes.' . $sort => $direction]);
        }

        // Desempate estável antes da aplicação de LIMIT/OFFSET.
        return $query->orderByAsc('Clientes.id');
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
            ->minLength('nome', 5, __('O nome deve ter pelo menos 5 caracteres.'))
            ->maxLength('nome', 255)
            ->add('nome', 'fullName', [
                'rule' => 'isFullName',
                'provider' => 'table',
                'message' => __('Informe nome e sobrenome.'),
            ])
            ->requirePresence('nome', true)
            ->notEmptyString('nome', __('O nome é obrigatório.'));

        $validator
            ->scalar('nome_social')
            ->minLength('nome_social', 5, __('O nome deve ter pelo menos 5 caracteres.'))
            ->maxLength('nome_social', 255)
            ->add('nome_social', 'fullName', [
                'rule' => 'isFullName',
                'provider' => 'table',
                'message' => __('Informe nome e sobrenome.'),
            ])
            ->allowEmptyString('nome_social');
        $validator
            ->scalar('sexo')
            ->maxLength('sexo', 1)
            ->allowEmptyString('sexo')
            ->inList('sexo', ['M', 'F', 'I'], __('O sexo deve ser Masculino, Feminino ou Indefinido.'));
        $validator
            ->date('data_nascimento', ['dmy'], 'Informe uma data válida')
            ->allowEmptyDate('data_nascimento');

        $validator
            ->scalar('documento')
            ->allowEmptyString('documento')
            ->add('documento', 'cpfValido', [
                'rule' => static fn ($value): bool => Cpf::valido($value),
                'message' => __('Informe um CPF válido.'),
            ]);

        $validator
            ->email('email')
            ->maxLength('email', 255)
            ->allowEmptyString('email');

        $validator
            ->scalar('telefone')
            ->minLength('telefone', 10, __('O Telefone deve conter 10 caracteres.'))
            ->maxLength('telefone', 14)
            ->allowEmptyString('telefone');

        $validator
            ->scalar('celular')
            ->minLength('celular', 11, __('O Celular deve conter 11 caracteres.'))
            ->maxLength('celular', 15)
            ->allowEmptyString('celular');



        $validator
            ->scalar('cep')
            ->minLength('cep', 8, __('O CEP deve conter 8 caracteres.'))
            ->maxLength('cep', 8)
            ->allowEmptyString('cep');

        $validator
            ->scalar('logradouro')
            ->maxLength('logradouro', 50)
            ->allowEmptyString('logradouro');

        $validator
            ->scalar('numero')
            ->maxLength('numero', 10)
            ->allowEmptyString('numero');

        $validator
            ->scalar('complemento')
            ->maxLength('complemento', 100)
            ->allowEmptyString('complemento');

        $validator
            ->scalar('cidade')
            ->maxLength('cidade', 100)
            ->allowEmptyString('cidade');

        $validator
            ->scalar('bairro')
            ->maxLength('bairro', 45)
            ->allowEmptyString('bairro');

        $validator
            ->scalar('uf')
            ->maxLength('uf', 2)
            ->allowEmptyString('uf');

        $validator
            ->scalar('nome_responsavel')
            ->maxLength('nome_responsavel', 255)
            ->allowEmptyString('nome_responsavel');

        $validator
            ->scalar('documento_responsavel')
            ->allowEmptyString('documento_responsavel')
            ->add('documento_responsavel', 'cpfValido', [
                'rule' => static fn ($value): bool => Cpf::valido($value),
                'message' => __('Informe um CPF válido para o responsável.'),
            ]);

        $validator
            ->scalar('telefone_responsavel')
            ->minLength('telefone_responsavel', 10, __('O Telefone deve conter pelo menos 10 caracteres.'))
            ->maxLength('telefone_responsavel', 14)
            ->allowEmptyString('telefone_responsavel');

        $validator
            ->scalar('parentesco_responsavel')
            ->maxLength('parentesco_responsavel', 20)
            ->allowEmptyString('parentesco_responsavel');

        $validator
            ->boolean('foto')
            ->allowEmptyString('foto');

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

        // Também protege gravações via ORM que não passaram pelo marshaller.
        $rules->add(static function ($entity): bool {
            if (!$entity->isNew() && !$entity->isDirty('documento')) {
                return true;
            }
            $cpf = $entity->get('documento');
            return $cpf === null || Cpf::valido($cpf);
        }, 'cpfValido', [
            'errorField' => 'documento',
            'message' => __('Informe um CPF válido.'),
        ]);
        $rules->add(static function ($entity): bool {
            if (!$entity->isNew() && !$entity->isDirty('documento_responsavel')) {
                return true;
            }
            $cpf = $entity->get('documento_responsavel');
            return $cpf === null || Cpf::valido($cpf);
        }, 'cpfResponsavelValido', [
            'errorField' => 'documento_responsavel',
            'message' => __('Informe um CPF válido para o responsável.'),
        ]);
        $rules->add($rules->isUnique(['estabelecimento_id', 'documento'], ['allowMultipleNulls' => true]), [
            'errorField' => 'documento',
            'message' => __('Já existe um cadastro com este documento.'),
        ]);

        return $rules;
    }

    /** Exclui apenas o cadastro, sem desvincular o histórico pelo ORM. */
    public function excluirCadastro(\App\Model\Entity\Cliente $cliente): bool
    {
        return $this->getConnection()->transactional(function () use ($cliente): bool {
            return $this->deleteAll([
                'id' => $cliente->id,
                'estabelecimento_id' => $cliente->estabelecimento_id,
            ]) === 1;
        });
    }

    public function isFullName($value, array $context): bool
    {
        if (!is_string($value)) {
            return false;
        }

        // Normaliza espaços
        $value = trim(preg_replace('/\s+/u', ' ', $value));

        // Separa por espaço
        $parts = explode(' ', $value);

        // Mantém apenas partes com pelo menos 2 letras (Unicode)
        $validParts = array_filter($parts, function ($w) {
            $lettersOnly = preg_replace('/[^\\p{L}]/u', '', $w);
            return mb_strlen($lettersOnly) >= 2;
        });

        // Precisa de pelo menos duas partes válidas
        return count($validParts) >= 2;
    }

    public function beforeMarshal(Event $event, \ArrayObject $data, \ArrayObject $options)
    {

        $caracterInvalido = [" ", ".", "-", "/", ")", "(", ","];

        if ($data->offsetExists('documento')) {
            $data['documento'] = Cpf::normalizar($data['documento']);
        }
        if (isset($data['sexo']) && is_string($data['sexo']) && trim($data['sexo']) === '') {
            $data['sexo'] = null;
        }

        if ($data->offsetExists('documento_responsavel')) {
            $data['documento_responsavel'] = Cpf::normalizar($data['documento_responsavel']);
        }

        if (isset($data['telefone']))
            $data['telefone'] = preg_replace('/[\p{L}]/', '', str_replace($caracterInvalido, "", $data['telefone']));
        if (isset($data['telefone_responsavel']))
            $data['telefone_responsavel'] = preg_replace('/[\p{L}]/', '', str_replace($caracterInvalido, "", $data['telefone_responsavel']));

        if (isset($data['celular']))
            $data['celular'] = preg_replace('/[\p{L}]/', '', str_replace($caracterInvalido, "", $data['celular']));

        if (isset($data['cep']))
            $data['cep'] = preg_replace('/[\p{L}]/', '', str_replace($caracterInvalido, "", $data['cep']));

    }

}
