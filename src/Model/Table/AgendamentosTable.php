<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Agendamentos Model
 *
 * @property \App\Model\Table\EstabelecimentosTable&\Cake\ORM\Association\BelongsTo $Estabelecimentos
 * @property \App\Model\Table\ClientesTable&\Cake\ORM\Association\BelongsTo $Clientes
 * @property \App\Model\Table\ServicosTable&\Cake\ORM\Association\BelongsTo $Servicos
 * @property \App\Model\Table\StatusTable&\Cake\ORM\Association\BelongsTo $Status
 * @property \App\Model\Table\ProfissionaisTable&\Cake\ORM\Association\BelongsTo $Profissionais
 * @property \App\Model\Table\LocaisTable&\Cake\ORM\Association\BelongsTo $Locais
 * @property \App\Model\Table\ConveniosTable&\Cake\ORM\Association\BelongsTo $Convenios
 *
 * @method \App\Model\Entity\Agendamento newEmptyEntity()
 * @method \App\Model\Entity\Agendamento newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\Agendamento> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Agendamento get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Agendamento findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Agendamento patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\Agendamento> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Agendamento|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Agendamento saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\Agendamento>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Agendamento>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Agendamento>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Agendamento> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Agendamento>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Agendamento>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Agendamento>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Agendamento> deleteManyOrFail(iterable $entities, array $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class AgendamentosTable extends Table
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

        $this->setTable('agendamentos');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Estabelecimentos', [
            'foreignKey' => 'estabelecimento_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('Clientes', [
            'foreignKey' => 'cliente_id',
        ]);
        $this->belongsTo('Servicos', [
            'foreignKey' => 'servico_id',
        ]);
        $this->belongsTo('Status', [
            'foreignKey' => 'statu_id',
            'joinType' => 'INNER',
            
        ]);
        $this->belongsTo('Profissionais', [
            'foreignKey' => 'profissional_id',
        ]);
        $this->belongsTo('Locais', [
            'foreignKey' => 'local_id',
        ]);
        $this->belongsTo('Convenios', [
            'foreignKey' => 'convenio_id',
        ]);
    }

    public function validationAgendar(Validator $validator): Validator
    {
        $temPaciente = static function (array $context): bool {
            $id = $context['data']['cliente_id'] ?? null;
            return (is_int($id) || is_string($id))
                && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
        };

        $validator
            ->notEmptyString('estabelecimento_id')
            ->notEmptyString('statu_id');

        foreach (['cliente_id', 'servico_id', 'profissional_id', 'local_id'] as $campo) {
            $validator->allowEmptyString($campo);
        }
        $validator->integer('convenio_id')->allowEmptyString('convenio_id');

        // O titulo de um paciente sera gerado pelo backend, nao pelo formulario.
        $validator
            ->requirePresence('titulo', static fn(array $context): bool => !$temPaciente($context), 'Informe o título.')
            ->allowEmptyString('titulo', 'Informe o título.', $temPaciente)
            ->add('titulo', 'tituloAvulso', [
                'rule' => static fn($valor, array $context): bool => $temPaciente($context)
                    || (is_string($valor) && preg_match('/\S/u', $valor) === 1 && mb_strlen($valor, 'UTF-8') <= 300),
                'message' => 'Informe um título de até 300 caracteres.',
            ]);

        $validator
            ->requirePresence('data_inicio', true, 'Informe a data inicial.')
            ->notEmptyString('data_inicio', 'Informe a data inicial.')
            ->add('data_inicio', 'dataValida', [
                'rule' => static fn($valor): bool => self::dataAgendaValida($valor),
                'message' => 'Informe uma data válida.',
            ]);
        $validator
            ->requirePresence('hora_inicio', true, 'Informe a hora inicial.')
            ->notEmptyString('hora_inicio', 'Informe a hora inicial.')
            ->add('hora_inicio', 'horaValida', [
                'rule' => static fn($valor): bool => self::horaAgendaValida($valor),
                'message' => 'Informe uma hora válida (HH:MM).',
            ]);

        // Sem termino informado, a fn_agendamento calcula a duracao.
        // Quando presente, o termino deve formar um intervalo valido.
        $validator
            ->notEmptyString('data_fim', 'Informe uma data final válida.')
            ->add('data_fim', 'dataValida', [
                'rule' => static fn($valor): bool => self::dataAgendaValida($valor),
                'message' => 'Informe uma data final válida.',
            ])
            ->add('data_fim', 'naoAnterior', [
                'rule' => static function ($valor, array $context): bool {
                    $inicio = $context['data']['data_inicio'] ?? null;
                    return !self::dataAgendaValida($inicio) || !self::dataAgendaValida($valor) || $valor >= $inicio;
                },
                'message' => 'A data final não pode ser anterior à inicial.',
            ]);
        $validator
            ->notEmptyString('hora_fim', 'Informe uma hora final válida.')
            ->add('hora_fim', 'horaValida', [
                'rule' => static fn($valor): bool => self::horaAgendaValida($valor),
                'message' => 'Informe uma hora válida (HH:MM).',
            ])
            ->add('hora_fim', 'intervaloPositivo', [
                'rule' => static function ($valor, array $context): bool {
                    $dados = $context['data'];
                    $dataInicio = $dados['data_inicio'] ?? null;
                    $dataFim = $dados['data_fim'] ?? $dataInicio;
                    $horaInicio = $dados['hora_inicio'] ?? null;
                    if (!self::dataAgendaValida($dataInicio) || !self::dataAgendaValida($dataFim)
                        || !self::horaAgendaValida($horaInicio) || !self::horaAgendaValida($valor)) {
                        return true; // O erro de formato pertence ao campo correspondente.
                    }
                    return $dataFim . ' ' . $valor > $dataInicio . ' ' . $horaInicio;
                },
                'message' => 'O término deve ser posterior ao início.',
            ]);

        $validator
            ->allowEmptyString('liberado', 'Liberação inválida.', static fn(array $context): bool => ($context['data']['liberado'] ?? null) === null)
            ->add('liberado', 'booleanoEstrito', [
                'rule' => static fn($valor): bool => in_array($valor, [true, false, 1, 0, '1', '0'], true),
                'message' => 'Liberação inválida.',
            ]);

        $validator->scalar('descricao')->allowEmptyString('descricao');

        return $validator;
    }

    /**
     * Prepara um lote depois da normalizacao dos IDs e da verificacao de escopo.
     * O estabelecimento deve vir do contexto autenticado, nunca do formulario.
     * Nao grava, nao calcula duracao e nao executa a funcao PostgreSQL.
     */
    public function prepararLoteAgendamento(array $dados, int $estabelecimentoId, ?string $tituloHistorico = null): array
    {
        $camposBase = ['cliente_id', 'servico_id', 'statu_id', 'profissional_id',
            'local_id', 'convenio_id', 'titulo', 'descricao', 'liberado'];
        $camposIntervalo = ['data_inicio', 'hora_inicio', 'data_fim', 'hora_fim'];
        $base = array_intersect_key($dados, array_flip($camposBase));
        $base['estabelecimento_id'] = $estabelecimentoId;
        $base['statu_id'] = $base['statu_id'] ?? 1;
        $base['cliente_id'] = $base['cliente_id'] ?? null;

        // O formulario legado envia strings true/false e um campo oculto vazio.
        // Nao usar cast booleano: (bool)'false' e true em PHP.
        $liberado = $base['liberado'] ?? null;
        $base['liberado'] = match ($liberado) {
            null, '', false, 0, '0', 'false' => false,
            true, 1, '1', 'true' => true,
            default => $liberado, // O Validator rejeitara qualquer outro valor.
        };

        $principal = array_intersect_key($dados, array_flip($camposIntervalo));
        $entradas = ['principal' => $principal];
        $erros = [];
        $retorno = $dados['retorno'] ?? null;
        if ($retorno !== null && $retorno !== []) {
            if (!is_array($retorno)) {
                $erros['retorno'] = ['formato' => 'Retorno inválido.'];
            } else {
                $entradas['retorno'] = array_intersect_key($retorno, array_flip($camposIntervalo));
            }
        }
        $recorrencias = $dados['agenda_recorrente'] ?? [];
        if (!is_array($recorrencias)) {
            $erros['agenda_recorrente'] = ['formato' => 'Recorrências inválidas.'];
        } elseif (count($recorrencias) > 52) {
            $erros['agenda_recorrente'] = ['limite' => 'Informe de 1 a 52 recorrências.'];
        } else {
            foreach ($recorrencias as $indice => $recorrencia) {
                if (!is_array($recorrencia)) {
                    $erros['agenda_recorrente.' . $indice] = ['formato' => 'Recorrência inválida.'];
                    continue;
                }
                $entradas['agenda_recorrente.' . $indice] = array_intersect_key($recorrencia, array_flip($camposIntervalo));
            }
        }

        $intervalos = [];
        foreach ($entradas as $chave => $entrada) {
            $falhas = $this->getValidator('agendar')->validate($base + $entrada, true);
            // Uma data final isolada nao define um termino explicito.
            if (array_key_exists('data_fim', $entrada) && !array_key_exists('hora_fim', $entrada)) {
                $falhas['hora_fim']['terminoIncompleto'] = 'Informe a hora final.';
            }
            if ($falhas !== []) {
                if ($chave === 'principal') {
                    $erros += $falhas;
                } else {
                    $erros[$chave] = $falhas;
                }
                continue;
            }
            $intervalos[$chave] = [
                'inicio' => $entrada['data_inicio'] . ' ' . $entrada['hora_inicio'] . ':00',
                'fim' => array_key_exists('hora_fim', $entrada)
                    ? ($entrada['data_fim'] ?? $entrada['data_inicio']) . ' ' . $entrada['hora_fim'] . ':00'
                    : null,
            ];
        }
        if ($estabelecimentoId <= 0) {
            $erros['estabelecimento_id']['contexto'] = 'Estabelecimento inválido.';
        }
        if ($erros !== []) {
            return ['erros' => $erros, 'base' => [], 'intervalos' => []];
        }

        if ($base['cliente_id'] !== null) {
            // Somente o atendimento original pode usar o titulo historico.
            // Se houver novas reservas, a base compartilhada recebe o titulo atual.
            $titulo = $this->resolverTituloPaciente(
                $base['cliente_id'], $estabelecimentoId,
                count($intervalos) === 1 ? $tituloHistorico : null
            );
            if ($titulo['erros'] !== []) {
                return ['erros' => $titulo['erros'], 'base' => [], 'intervalos' => []];
            }
            $base['titulo'] = $titulo['titulo'];
        }
        $base['descricao'] = $base['descricao'] ?? '';

        return ['erros' => [], 'base' => $base, 'intervalos' => $intervalos];
    }

    /**
     * Titulo confiavel para paciente proprio. O historico, quando fornecido,
     * deve vir do atendimento persistido com o mesmo paciente, nunca da requisicao.
     */
    public function resolverTituloPaciente(mixed $clienteId, int $estabelecimentoId, ?string $tituloHistorico = null): array
    {
        if ((!is_int($clienteId) && !is_string($clienteId)) || filter_var($clienteId, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]) === false) {
            return ['erros' => ['cliente_id' => ['vinculo' => 'Vínculo inválido.']], 'titulo' => null];
        }
        $cliente = $this->Clientes->find()
            ->select(['id', 'nome', 'nome_social', 'celular', 'telefone'])
            ->where(['Clientes.id' => (int)$clienteId, 'Clientes.estabelecimento_id' => $estabelecimentoId])
            ->first();
        if ($cliente === null) {
            return ['erros' => ['cliente_id' => ['vinculo' => 'Vínculo inválido.']], 'titulo' => null];
        }
        if ($tituloHistorico !== null) {
            return ['erros' => [], 'titulo' => $tituloHistorico];
        }
        // Preservar a prioridade de nome social estabelecida no HOM-005.
        $nome = $cliente->nome_exibicao;
        $telefone = trim((string)$cliente->celular);
        if ($telefone === '') {
            $telefone = trim((string)$cliente->telefone);
        }
        $titulo = $nome . ($telefone !== '' ? ' - ' . $telefone : '');
        if ($nome === '' || mb_strlen($titulo, 'UTF-8') > 300) {
            return ['erros' => ['titulo' => ['paciente' => 'Título inválido.']], 'titulo' => null];
        }
        return ['erros' => [], 'titulo' => $titulo];
    }

    /**
     * Unica chamada PHP de gravacao do motor PostgreSQL.
     * O chamador deve fornecer a conexao da transacao de auditoria e dados validados.
     */
    public function gravarPeloMotor(
        \Cake\Database\Connection $connection,
        int $estabelecimentoId,
        array $base,
        string $inicio,
        ?string $fim
    ): array {
        if ($connection !== $this->getConnection() || !$connection->inTransaction()) {
            throw new \LogicException('Gravacao de agenda exige a transacao de auditoria.');
        }

        $params = [
            $base['id'],
            $estabelecimentoId,
            $base['cliente_id'],
            $base['servico_id'],
            $base['statu_id'],
            $base['profissional_id'],
            $base['local_id'],
            $base['convenio_id'],
            $inicio,
            $fim,
            $base['descricao'],
            $base['titulo'],
            $base['liberado'],
        ];

        $retorno = $connection->execute(
            "SELECT * FROM public.fn_agendamento(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            $params
        )->fetch('assoc');

        // Uma resposta de sucesso incompleta nao pode confirmar o lote.
        // A falha retorna ao fluxo existente, que executa rollback.
        if (!is_array($retorno) || !isset($retorno['code'], $retorno['message'])
            || ((int)$retorno['code'] === 1 && (!isset(
                $retorno['agendamento_id'], $retorno['data_hora_inicio'], $retorno['data_hora_fim']
            ) || (int)$retorno['agendamento_id'] <= 0))) {
            return [
                'code' => 0,
                'status' => false,
                'message' => 'Não foi possível salvar o agendamento.',
            ];
        }

        return $retorno;
    }

    private static function dataAgendaValida(mixed $valor): bool
    {
        return is_string($valor)
            && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $valor, $partes) === 1
            && checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1]);
    }

    private static function horaAgendaValida(mixed $valor): bool
    {
        return is_string($valor) && preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $valor) === 1;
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
          ->allowEmptyString('cliente_id');

        
         // $validator
          //->notEmptyString('cliente_id','Informe um cliente')
          //->requirePresence('cliente_id', 'create')
          //->notEmptyString('client_id', 'Informe um Cliente');

          $validator->
          allowEmptyString('servico_id', null);

        $validator
            ->notEmptyString('statu_id');

        $validator
            ->allowEmptyString('profissional_id');

        $validator
            ->allowEmptyString('local_id');

        $validator
            ->integer('convenio_id')
            ->allowEmptyString('convenio_id');

       /* $validator
            ->dateTime('data_hora_inicio',['ymd'],'Informe uma data válida')
            ->requirePresence('data_hora_inicio', 'create')
            ->notEmptyDateTime('data_hora_inicio'); */

            $validator
            ->date('data_inicio', ['ymd'], 'Informe uma data válida')
            ->requirePresence('data_inicio', 'create')
            ->notEmptyDate('data_inicio', 'Informe uma data válida');

            $validator
                ->requirePresence('hora_inicio', 'create')
                ->notEmptyString('hora_inicio', 'Informe a hora inicial')
                ->add('hora_inicio', 'formato', [
                    'rule' => ['custom', '/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
                    'message' => 'Hora inválida. O formato deve ser HH:MM',
                ]);

                $validator
                ->requirePresence('hora_fim', 'create')
                ->notEmptyString('hora_fim', 'Informe a hora final')
                ->add('hora_fim', 'formato', [
                    'rule' => ['custom', '/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
                    'message' => 'Hora inválida. O formato deve ser HH:MM',
                ]);

        
        $validator
            ->scalar('descricao')
            ->allowEmptyString('descricao');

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

        // O registro persistido deve continuar pertencendo ao mesmo estabelecimento.
        $rules->addUpdate(function ($entity): bool {
            $id = $entity->get('id');
            $est = (int)$entity->get('estabelecimento_id');
            return $id !== null && $est > 0 && !$entity->isDirty('id')
                && $this->exists(['id' => $id, 'estabelecimento_id' => $est]);
        }, 'titularidadeImutavel', [
            'errorField' => 'estabelecimento_id',
            'message' => 'Não é permitido transferir o agendamento.',
        ]);

        foreach (array_keys(self::VINCULOS_AGENDA) as $campo) {
            $rules->add(function ($entity) use ($campo): bool {
                return $this->vinculoPertenceAoEstabelecimento(
                    $campo,
                    $entity->get($campo),
                    (int)$entity->get('estabelecimento_id')
                );
            }, 'escopo_' . $campo, [
                'errorField' => $campo,
                'message' => 'Vínculo inválido.',
            ]);
        }

        // Cadastros inativos e fornecedores podem permanecer no histórico,
        // mas não ser reutilizados em agendamentos.
        foreach (array_keys(self::VINCULOS_AGENDA) as $campo) {
            if ($campo === 'cliente_id') {
                continue;
            }
            $rules->add(function ($entity) use ($campo): bool {
                $id = $entity->get($campo);
                $estabelecimentoId = (int)$entity->get('estabelecimento_id');
                if ($this->vinculoPertenceAoEstabelecimento($campo, $id, $estabelecimentoId, true)) {
                    return true;
                }
                if ($entity->isNew() || $id === null || $entity->get('id') === null) {
                    return false;
                }

                // Comparar com o registro persistido, não com os dados do formulário.
                $anterior = $this->findDoEstabelecimento($this->find(), $estabelecimentoId)
                    ->select(['id', $campo, 'data_hora_inicio', 'data_hora_fim'])
                    ->where(['Agendamentos.id' => $entity->get('id')])
                    ->first();
                return $anterior !== null && $anterior->get($campo) !== null
                    && (string)$anterior->get($campo) === (string)$id
                    && $anterior->get('data_hora_inicio') == $entity->get('data_hora_inicio')
                    && $anterior->get('data_hora_fim') == $entity->get('data_hora_fim');
            }, 'ativacao_' . $campo, [
                'errorField' => $campo,
                'message' => 'Cadastro inativo ou inválido.',
            ]);
        }

        // Protege tambem a persistencia via ORM sem passar pelo Validator.
        $rules->add(static function ($entity): bool {
            $inicio = $entity->get('data_hora_inicio');
            $fim = $entity->get('data_hora_fim');
            return $inicio instanceof \DateTimeInterface && $fim instanceof \DateTimeInterface && $fim > $inicio;
        }, 'intervaloPositivo', [
            'errorField' => 'data_hora_fim',
            'message' => 'O término deve ser posterior ao início.',
        ]);

        return $rules;
    }

    private const VINCULOS_AGENDA = [
        'cliente_id' => 'Clientes',
        'servico_id' => 'Servicos',
        'statu_id' => 'Status',
        'profissional_id' => 'Profissionais',
        'local_id' => 'Locais',
        'convenio_id' => 'Convenios',
    ];

    /** Valida a titularidade e, quando solicitado, a elegibilidade para a agenda. */
    public function vinculoPertenceAoEstabelecimento(
        string $campo,
        mixed $id,
        int $estabelecimentoId,
        bool $exigirAtivo = false
    ): bool {
        if ($estabelecimentoId <= 0 || !isset(self::VINCULOS_AGENDA[$campo])) {
            return false;
        }
        if ($id === null) {
            return $campo !== 'statu_id';
        }
        if ((!is_int($id) && !is_string($id)) || filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]) === false) {
            return false;
        }

        $tabela = $this->getAssociation(self::VINCULOS_AGENDA[$campo])->getTarget();
        $alias = $tabela->getAlias();
        $condicoes = [$alias . '.id' => (int)$id];
        if ($campo === 'statu_id') {
            $condicoes['OR'] = [
                $alias . '.estabelecimento_id IS' => null,
                $alias . '.estabelecimento_id' => $estabelecimentoId,
            ];
        } else {
            $condicoes[$alias . '.estabelecimento_id'] = $estabelecimentoId;
        }
        if ($exigirAtivo && $campo !== 'cliente_id') {
            $condicoes[$alias . '.ativar'] = true;
        }
        if ($exigirAtivo && $campo === 'profissional_id') {
            $condicoes[$alias . '.tipo'] = 1;
        }
        return $tabela->exists($condicoes);
    }

    /** DEC-006-76: a grade automatica depende do intervalo valido da clinica. */
    public function possuiIntervaloDeAtendimentoValido(int $estabelecimentoId): bool
    {
        return $estabelecimentoId > 0 && $this->getAssociation('Estabelecimentos')->getTarget()->exists([
            'Estabelecimentos.id' => $estabelecimentoId,
            'Estabelecimentos.intervalo_atendimento >' => 0,
        ]);
    }

    /** Valida e normaliza os parametros da politica de sugestoes (DEC-091 a DEC-095). */
    public function prepararParametrosSugestoes(array $dados): array
    {
        $tipo = $dados['p_tipo'] ?? null;
        $validator = new Validator();
        $validator
            ->requirePresence('p_tipo', true, 'Tipo de sugestão inválido.')
            ->notEmptyString('p_tipo', 'Tipo de sugestão inválido.')
            ->add('p_tipo', 'tipoSugestao', [
                'rule' => static fn($valor): bool => in_array($valor, ['retorno', 'recorrencia'], true),
                'message' => 'Tipo de sugestão inválido.',
            ])
            ->requirePresence('p_data_agendamento', true, 'Informe uma data válida.')
            ->notEmptyString('p_data_agendamento', 'Informe uma data válida.')
            ->add('p_data_agendamento', 'dataValida', [
                'rule' => static fn($valor): bool => self::dataAgendaValida($valor),
                'message' => 'Informe uma data válida.',
            ])
            ->allowEmptyString('p_hora_agendamento', 'Informe uma hora válida.',
                static fn(array $context): bool => in_array($context['data']['p_hora_agendamento'] ?? null, [null, ''], true))
            ->add('p_hora_agendamento', 'horaValida', [
                'rule' => static fn($valor): bool => is_string($valor)
                    && preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/', $valor) === 1,
                'message' => 'Informe uma hora válida.',
            ]);

        // Retorno nao depende de periodicidade nem de quantidade.
        if ($tipo === 'recorrencia') {
            $validator
                ->requirePresence('p_periodo', true, 'Selecione uma periodicidade válida.')
                ->notEmptyString('p_periodo', 'Selecione uma periodicidade válida.')
                ->add('p_periodo', 'periodicidade', [
                    'rule' => static fn($valor): bool => in_array($valor, [
                        'semanal', 'quinzenal', 'mensal', 'trimestral', 'semestral', 'anual',
                    ], true),
                    'message' => 'Selecione uma periodicidade válida.',
                ])
                ->requirePresence('p_qtd_recorrencia', true, 'Informe de 1 a 52 recorrências.')
                ->notEmptyString('p_qtd_recorrencia', 'Informe de 1 a 52 recorrências.')
                ->add('p_qtd_recorrencia', 'quantidadeRecorrencias', [
                    'rule' => static fn($valor): bool => (is_int($valor) || is_string($valor))
                        && preg_match('/\A[1-9][0-9]?\z/', (string)$valor) === 1
                        && (int)$valor <= 52,
                    'message' => 'Informe de 1 a 52 recorrências.',
                ]);
        }

        $erros = $validator->validate($dados, true);
        if ($erros !== []) {
            $campo = reset($erros);
            return ['erro' => reset($campo), 'parametros' => []];
        }

        $hora = $dados['p_hora_agendamento'] ?? null;
        return ['erro' => null, 'parametros' => [
            'p_tipo' => $tipo,
            'p_data_agendamento' => $dados['p_data_agendamento'],
            'p_hora_agendamento' => $hora === '' ? null : $hora,
            'p_periodo' => $tipo === 'recorrencia' ? $dados['p_periodo'] : null,
            'p_qtd_recorrencia' => $tipo === 'recorrencia' ? (int)$dados['p_qtd_recorrencia'] : null,
        ]];
    }

    /** Normaliza os filtros de disponibilidade e valida o escopo antes da consulta SQL. */
    public function normalizarVinculosDisponibilidade(array $dados, int $estabelecimentoId, string $prefixo = ''): ?array
    {
        $vinculos = [];
        foreach (['profissional_id', 'servico_id', 'local_id', 'convenio_id'] as $campo) {
            $chave = $prefixo . $campo;
            $id = $dados[$chave] ?? null;
            if ($id === '') {
                $id = null;
            }
            if (!$this->vinculoPertenceAoEstabelecimento($campo, $id, $estabelecimentoId, true)) {
                return null;
            }
            $vinculos[$chave] = $id === null ? null : (int)$id;
        }
        return $vinculos;
    }

    /** Consulta de agendamentos restrita ao estabelecimento informado pelo backend. */
    public function findDoEstabelecimento(SelectQuery $query, int $estabelecimentoId): SelectQuery
    {
        return $query->where(['Agendamentos.estabelecimento_id' => $estabelecimentoId]);
    }
}
