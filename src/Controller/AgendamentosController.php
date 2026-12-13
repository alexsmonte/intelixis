<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\Database\Expression\QueryExpression;
use Cake\I18n\DateTime;
use Cake\Datasource\ConnectionManager;
use SebastianBergmann\CodeCoverage\Report\Text;
use Cake\Database\Expression\IdentifierExpression;


/**
 * Agendamentos Controller
 *
 * @property \App\Model\Table\AgendamentosTable $Agendamentos
 */
class AgendamentosController extends AppController
{
    private function executarComAuditoria(callable $operacao): mixed
    {
        $identity = $this->getRequest()->getAttribute('identity');
        $usuarioId = $identity === null ? 0 : (int)$identity->getIdentifier();
        if ($usuarioId <= 0 || $usuarioId > 2147483647) {
            throw new \Cake\Http\Exception\ForbiddenException('Usuario nao identificado.');
        }

        return \App\Service\ContextoAuditoria::executar(
            $this->Agendamentos->getConnection(),
            $usuarioId,
            $operacao
        );
    }

    private function estabelecimentoAgenda(): int
    {
        $id = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($id <= 0) {
            throw new \Cake\Http\Exception\ForbiddenException('Selecione um estabelecimento.');
        }
        return $id;
    }

    private function consultaAgenda(int $estabelecimentoId)
    {
        return $this->Agendamentos->findDoEstabelecimento(
            $this->Agendamentos->find(),
            $estabelecimentoId
        );
    }

    private function associacoesAgenda(int $estabelecimentoId): array
    {
        $associacoes = [];
        foreach (['Clientes', 'Servicos', 'Profissionais', 'Locais', 'Convenios'] as $alias) {
            $associacoes[$alias] = static fn ($q) => $q->where([
                $alias . '.estabelecimento_id' => $estabelecimentoId,
            ]);
        }
        $associacoes['Status'] = static fn ($q) => $q->where([
            'OR' => [
                'Status.estabelecimento_id IS' => null,
                'Status.estabelecimento_id' => $estabelecimentoId,
            ],
        ]);
        return $associacoes;
    }

    private function erroAgenda(int $codigo, string $mensagem, array $erros = []): \Cake\Http\Response
    {
        return $this->response->withStatus($codigo)->withType('application/json')
            ->withStringBody(json_encode([
                'success' => false, 'message' => $mensagem, 'errors' => $erros,
            ], JSON_THROW_ON_ERROR));
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void Renders view
     */
    public function index()
    {
        $this->request->allowMethod(['get']);
        $estabelecimentoId = $this->estabelecimentoAgenda();
        $query = $this->consultaAgenda($estabelecimentoId)
            ->contain(['Estabelecimentos'] + $this->associacoesAgenda($estabelecimentoId));


        $agendamentos = $this->paginate($query);

        $estabelecimentos = $this->fetchTable('Estabelecimentos');
        $estabelecimento = $estabelecimentos->get(
            $estabelecimentoId,
            contain: [
                'Periodos' => function ($q) use ($estabelecimentoId) {
                    $repo = $q->getRepository();

                    // menor início
                    $subMin = $repo->find()
                        ->select(['min_inicio' => $q->func()->min('data_hora_inicio')])
                        ->where(['estabelecimento_id' => $estabelecimentoId]);

                    // maior fim
                    $subMax = $repo->find()
                        ->select(['max_fim' => $q->func()->max('data_hora_fim')])
                        ->where(['estabelecimento_id' => $estabelecimentoId]);

                    return $q
                        ->select([
                            'id',
                            'estabelecimento_id',
                            'data_hora_inicio',
                            'data_hora_fim',
                        ])
                        ->where([
                            'OR' => [
                                ['data_hora_inicio' => $subMin],
                                ['data_hora_fim' => $subMax]
                            ]
                        ])
                        ->limit(2);
                }


            ]
        );
        //debug($estabelecimento);
        //exit;
        $clientes = $this->Agendamentos->Clientes->find('list')->where(['estabelecimento_id' => $estabelecimentoId])->all();
        $servicos = $this->Agendamentos->Servicos->find('list')->where(['estabelecimento_id' => $estabelecimentoId, 'ativar' => true])->all();
        $status = $this->Agendamentos->Status->find()->where([
            'OR' => ['estabelecimento_id' => $estabelecimentoId, 'estabelecimento_id IS' => null],
            'ativar' => true,
        ])->all();
        $profissionais = $this->Agendamentos->Profissionais->find('list')->where(['estabelecimento_id' => $estabelecimentoId, 'ativar' => true, 'tipo' => 1])->all();
        $locais = $this->Agendamentos->Locais->find('list')->where(['estabelecimento_id' => $estabelecimentoId, 'ativar' => true])->all();
        $convenios = $this->Agendamentos->Convenios->find('list')->where(['estabelecimento_id' => $estabelecimentoId, 'ativar' => true])->all();


        $this->set(compact('agendamentos', 'estabelecimento', 'clientes', 'servicos', 'status', 'profissionais', 'locais', 'convenios'));
    }

    // Datas do calendario sao civis: o offset do navegador nao desloca o dia.
    private function limiteCivilCalendario(mixed $valor): ?string
    {
        if (!is_string($valor) || !preg_match(
            '/\A(\d{4})-(\d{2})-(\d{2})(?:[T ]([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?(?:Z|[+-](?:[01]\d|2[0-3]):?[0-5]\d)?)?\z/',
            $valor,
            $partes
        ) || !checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1])) {
            return null;
        }

        return substr($valor, 0, 10) . ' ' . ($partes[4] ?? '00') . ':'
            . ($partes[5] ?? '00') . ':' . ($partes[6] ?? '00');
    }

    /**
     * View method
     *
     * @param string|null $id Agendamento id.
     * @return \Cake\Http\Response|null|void Renders view
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view()
    {
        $this->request->allowMethod(['get']);
        $estabelecimentoId = $this->estabelecimentoAgenda();

        $dataFullCalendar = $this->request->getQueryParams();

        $inicio = $this->limiteCivilCalendario($dataFullCalendar['start'] ?? null);
        $fim = $this->limiteCivilCalendario($dataFullCalendar['end'] ?? null);
        if ($inicio === null || $fim === null || $inicio >= $fim) {
            return $this->response->withType('application/json')->withStatus(422)
                ->withStringBody(json_encode(['success' => false, 'error' => 'Informe um período válido.']));
        }


        $conditions = ['Agendamentos.estabelecimento_id' => $estabelecimentoId];

        // Filtros opcionais
        if (!empty($dataFullCalendar['status'])) {
            $conditions['Agendamentos.statu_id IN'] = explode(',', $dataFullCalendar['status']);
        }

        if (!empty($dataFullCalendar['profissional'])) {
            $conditions['Agendamentos.profissional_id IN '] = explode(',', $dataFullCalendar['profissional']);
        }

        if (!empty($dataFullCalendar['local'])) {
            $conditions['Agendamentos.local_id IN '] = explode(',', $dataFullCalendar['local']);
        }

        if (!empty($dataFullCalendar['convenio'])) {
            $conditions['Agendamentos.convenio_id IN '] = explode(',', $dataFullCalendar['convenio']);
        }

        if (!empty($dataFullCalendar['servico'])) {
            $conditions['Agendamentos.servico_id IN '] = explode(',', $dataFullCalendar['servico']);
        }


        $queryAgendamentos = $this->Agendamentos->find()
            // FullCalendar usa fim exclusivo. Incluir eventos iniciados antes da janela.
            ->where([
                'Agendamentos.data_hora_inicio <' => $fim,
                'Agendamentos.data_hora_fim >' => $inicio,
            ])
            ->andWhere($conditions)
            ->contain($this->associacoesAgenda($estabelecimentoId));

        $busca = $dataFullCalendar['titulo'] ?? '';
        if (!is_string($busca)) {
            return $this->response->withType('application/json')->withStatus(422)
                ->withStringBody(json_encode(['success' => false, 'error' => 'Filtro inválido.']));
        }
        $busca = trim($busca);
        if ($busca !== '') {
            // A subconsulta de IDs nao exclui agendamentos avulsos nem duplica eventos.
            $pacientes = $this->Agendamentos->Clientes->find('localizacao',
                estabelecimentoId: $estabelecimentoId,
                termo: $busca,
                incluirEmail: false
            )->select(['Clientes.id']);
            $padrao = '%' . addcslashes(mb_strtolower($busca, 'UTF-8'), '\\%_') . '%';
            $or = $queryAgendamentos->newExpr()->or([]);
            $or->like($queryAgendamentos->func()->lower(['Agendamentos.titulo' => 'identifier']), $padrao, 'string');
            $or->in('Agendamentos.cliente_id', $pacientes);
            $queryAgendamentos->where($or);
        }

        $agendamentos = $queryAgendamentos
            ->orderByAsc('Agendamentos.data_hora_inicio')
            ->toArray();

        $agenda = [];
        $hoje = \Cake\I18n\DateTime::now(new \DateTimeZone('America/Sao_Paulo'))->format('m-d');



        foreach ($agendamentos as $agendamento) {
            // Não expor vínculos legados inconsistentes de outro estabelecimento.
            foreach (['cliente_id' => 'cliente', 'servico_id' => 'servico',
                'profissional_id' => 'profissional', 'local_id' => 'local',
                'convenio_id' => 'convenio', 'statu_id' => 'status'] as $campo => $propriedade) {
                if ($agendamento->get($campo) !== null && $agendamento->get($propriedade) === null) {
                    continue 2;
                }
            }
            $chave = count($agenda);

            $agenda[$chave]["id"] = $agendamento->id;
            $agenda[$chave]["title"] = $agendamento->titulo;
            $agenda[$chave]["descricao"] = $agendamento->descricao;
            $agenda[$chave]["local_id"] = $agendamento->local_id;
            $agenda[$chave]["servico_id"] = $agendamento->servico_id;
            $agenda[$chave]["cliente_id"] = $agendamento->cliente_id;
            $agenda[$chave]["profissional_id"] = $agendamento->profissional_id;
            $agenda[$chave]["convenio_id"] = $agendamento->convenio_id;

            // Somente vinculos do proprio evento, ja conferidos pelo escopo acima.
            $agenda[$chave]['vinculos_historicos'] = [];
            foreach (['profissional_id' => 'profissional', 'servico_id' => 'servico',
                'local_id' => 'local', 'convenio_id' => 'convenio', 'statu_id' => 'status'] as $campo => $propriedade) {
                $vinculo = $agendamento->get($propriedade);
                if ($vinculo !== null && (!$vinculo->ativar
                    || ($campo === 'profissional_id' && (int)$vinculo->tipo !== 1))) {
                    $agenda[$chave]['vinculos_historicos'][$campo] = [
                        'id' => $vinculo->id,
                        'nome' => $vinculo->nome,
                    ];
                }
            }

            // Aniversario e uma informacao visual do dia atual, independente da data do evento.
            // A associacao do paciente ja foi conferida pelo escopo acima.
            $nascimento = $agendamento->cliente?->data_nascimento;
            $agenda[$chave]['aniversario'] = $nascimento !== null
                && $nascimento->format('m-d') === $hoje;

            $agenda[$chave]["statu_id"] = null;
            if (!is_null($agendamento->statu_id)) {
                $agenda[$chave]["statu_id"] = $agendamento->status->id;
                $agenda[$chave]["color"] = $agendamento->status->cor;
                $agenda[$chave]["status_nome"] = $agendamento->status->nome;
            }

            if (!empty($agendamento->profissional_id)) {
                $agenda[$chave]["borderColor"] = $agendamento->profissional->cor;
            }

            if (!empty($agendamento->data_hora_fim))
                $agenda[$chave]["start"] = (new DateTime($agendamento->data_hora_inicio))->format('Y-m-d H:i:s');

            $agenda[$chave]["end"] = '';

            if (!empty($agendamento->data_hora_fim))
                $agenda[$chave]["end"] = (new DateTime($agendamento->data_hora_fim))->format('Y-m-d H:i:s');

        }

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode($agenda));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    /**public function novo()
    {

        $novoAgendamento    =   true;

        if ($this->request->is('post')) {

            $dadosAgendamento   =   $this->request->getData();
            $dadosAgendamento['estabelecimento_id'] =$this->request->getSession()->read('Auth.Estabelecimento.id');
            debug($dadosAgendamento);
            exit;

            if(empty($dadosAgendamento["statu_id"]))
                $dadosAgendamento["statu_id"]    =   1;

            $dadosAgendamento["data_hora_inicio"]   =   (new DateTime($dadosAgendamento["data_inicio"]." ".$dadosAgendamento["hora_inicio"].":00"))->format('Y-m-d H:i:s');
            $dadosAgendamento["data_hora_fim"]      =   (new DateTime($dadosAgendamento["data_inicio"]." ".$dadosAgendamento["hora_fim"].":00"))->format('Y-m-d H:i:s');


            //debug($dadosAgendamento);
            //exit;
            if(empty($this->request->getData("id")))
                $agendamento = $this->Agendamentos->newEntity($dadosAgendamento,['validate' => 'agendar']);
            else{
                $novoAgendamento    =   false;
                $agendamento = $this->Agendamentos->get($this->request->getData("id"),['contain' => [],'conditions' =>['Agendamentos.estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')]]);
            }

            if ($agendamento->hasErrors()) {
                return $this->response
                    ->withType('application/json')
                    ->withStringBody(json_encode([
                        'success' => false,
                        'errors' => $agendamento->getErrors()
                    ]));
            }

            $agendamento = $this->Agendamentos->patchEntity($agendamento, $dadosAgendamento);

            if ($this->Agendamentos->save($agendamento)) {
                if ($this->request->is('ajax') || $this->request->accepts('application/json')) {

                    return $this->response
                        ->withType('application/json')
                        ->withStringBody(json_encode(['success' => true,'message' => 'Agendamento realizado com sucesso!', 'data'=>$agendamento]));

                }

            }

            $this->autoRender = false;
            return $this->response 
                ->withType('application/json')
                ->withStringBody(json_encode([
                    'success' => false,
                    'errors' => $agendamento->getErrors()  
                ]));
        }

    }*/

    public function novo2()
    {
        // Manter a rota legada, sem um caminho alternativo de gravação.
        $this->request = $this->request->withData('liberado', null);
        return $this->novo();
    }

    public function novo()
    {
        $this->request->allowMethod(['post']);
        if ($this->request->is('post')) {
            $estabelecimentoId = $this->estabelecimentoAgenda();
            $dados = $this->request->getData();

            // Normalizar somente os identificadores aceitos, sem confiar em titularidade
            // ou objetos de associação enviados pelo cliente.
            foreach (['id', 'cliente_id', 'servico_id', 'statu_id',
                'profissional_id', 'local_id', 'convenio_id'] as $campo) {
                $valor = $dados[$campo] ?? null;
                if ($valor === null || $valor === '') {
                    $dados[$campo] = $campo === 'statu_id' ? 1 : null;
                    continue;
                }
                if ((!is_int($valor) && !is_string($valor)) || filter_var($valor, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1],
                ]) === false) {
                    return $this->erroAgenda(422, 'Identificador inválido.', [$campo => 'Identificador inválido.']);
                }
                $dados[$campo] = (int)$valor;
            }

            $anterior = $dados['id'] === null ? null : $this->consultaAgenda($estabelecimentoId)
                ->where(['Agendamentos.id' => $dados['id']])->first();
            if ($dados['id'] !== null && $anterior === null) {
                return $this->erroAgenda(404, 'Agendamento não encontrado.');
            }

            foreach (['cliente_id', 'servico_id', 'statu_id', 'profissional_id', 'local_id', 'convenio_id'] as $campo) {
                if (!$this->Agendamentos->vinculoPertenceAoEstabelecimento($campo, $dados[$campo], $estabelecimentoId)) {
                    return $this->erroAgenda(422, 'Vínculo inválido.', [$campo => 'Vínculo inválido.']);
                }
            }

            // DEC-101: somente a identidade persistida autoriza preservar o titulo.
            $tituloHistorico = $anterior !== null && $dados['cliente_id'] !== null
                && (string)$anterior->cliente_id === (string)$dados['cliente_id']
                ? $anterior->titulo : null;
            // O Model valida e prepara todo o lote antes de qualquer escrita.
            $lote = $this->Agendamentos->prepararLoteAgendamento($dados, $estabelecimentoId, $tituloHistorico);
            if ($lote['erros'] !== []) {
                return $this->response->withType('application/json')->withStringBody(json_encode([
                    'success' => false,
                    'message' => 'Verifique os dados do agendamento.',
                    'errors' => $lote['erros'],
                ], JSON_THROW_ON_ERROR));
            }

            $base = $lote['base'];
            $base['id'] = $dados['id'];
            // Parametro booleano PostgreSQL, sem conversao implicita de false para string vazia.
            $base['liberado'] = $base['liberado'] ? 'true' : 'false';
            $intervalos = $lote['intervalos'];
            $inicio = $intervalos['principal']['inicio'];
            $fim = $intervalos['principal']['fim'];
            $agendamentosCriados = [];

            // Antes de qualquer gravação, validar a ativação dos vínculos.
            // Retorno e recorrência são novas utilizações, mesmo na edição histórica.
            $novosAgendamentos = count($intervalos) > 1;
            // Se o fim foi omitido, apenas o motor pode decidir se o intervalo
            // efetivo mudou. Nao rejeitar antecipadamente o vinculo historico
            // inalterado; fn_agendamento resolve o fim e revalida antes de gravar.
            $intervaloPossivelmentePreservado = $anterior !== null
                && $anterior->data_hora_inicio->format('Y-m-d H:i:s') === $inicio
                && ($fim === null || $anterior->data_hora_fim->format('Y-m-d H:i:s') === $fim);
            foreach (['profissional_id', 'servico_id', 'convenio_id', 'local_id', 'statu_id'] as $campo) {
                $id = $base[$campo];
                if ($this->Agendamentos->vinculoPertenceAoEstabelecimento(
                    $campo, $id, $estabelecimentoId, true
                )) {
                    continue;
                }
                if (!$novosAgendamentos && $intervaloPossivelmentePreservado && $id !== null
                    && (string)$anterior->get($campo) === (string)$id) {
                    continue;
                }
                return $this->erroAgenda(422, 'Cadastro inativo ou inválido.', [
                    $campo => 'Cadastro inativo ou inválido.',
                ]);
            }

            // O lote inteiro compartilha a mesma transacao e identidade de auditoria.
            // Respostas de erro da funcao precisam provocar rollback, nao commit parcial.
            $respostaFalha = null;
            $resultado = $this->executarComAuditoria(function (\Cake\Database\Connection $connection) use (
                $estabelecimentoId, $intervalos, $base, $tituloHistorico, $inicio, $fim, $agendamentosCriados, &$respostaFalha
            ) {
                $runFN = fn ($base, $inicio, $fim) => $this->Agendamentos->gravarPeloMotor(
                    $connection, $estabelecimentoId, $base, $inicio, $fim
                );

                $basePrincipal = $base;
                if ($tituloHistorico !== null) {
                    $basePrincipal['titulo'] = $tituloHistorico;
                }
                $ret = $runFN($basePrincipal, $inicio, $fim);

                //debug($ret);
                //exit;

                // Interrompe caso erro
                if ($ret['code'] != 1) {
                    $this->response = $this->response->withType('application/json');
                    $this->response = $this->response->withStringBody(json_encode([

                        'success' => false,
                        'message' => (int)$ret['code'] === 3
                            ? 'Configure um intervalo de atendimento válido nas configurações do estabelecimento ou do serviço.'
                            : $ret['message'],
                        'error_code' => $ret['code'],
                        'data' => null

                    ]));
                    $respostaFalha = $this->response;
                    return false;

                }

                $agendamentosCriados[] = [
                    'inicio' => $ret['data_hora_inicio'],
                    'fim' => $ret['data_hora_fim'],
                    'agendamento_id' => $ret['agendamento_id'],
                    'status' => $ret
                ];


                // --------------------------------------
                // 2. AGENDAMENTO DE RETORNO (SE EXISTIR)
                // --------------------------------------
                if (isset($intervalos['retorno'])) {

                    $inicio = $intervalos['retorno']['inicio'];
                    $fim = $intervalos['retorno']['fim'];

                    $base['id'] = null; // sempre novo

                    $ret = $runFN($base, $inicio, $fim);

                    if ($ret['code'] != 1) {
                        $respostaFalha = $this->response
                            ->withType('application/json')
                            ->withStringBody(json_encode([
                                'success' => false,
                                'message' => (int)$ret['code'] === 3
                                    ? 'Configure um intervalo de atendimento válido nas configurações do estabelecimento ou do serviço.'
                                    : $ret['message'],
                                'error_code' => $ret['code']
                            ]));
                        return false;
                    }

                    $agendamentosCriados[] = [
                        'inicio' => $ret['data_hora_inicio'],
                        'fim' => $ret['data_hora_fim'],
                        'agendamento_id' => $ret['agendamento_id'],
                        'status' => $ret
                    ];
                }


                // --------------------------------------
                // 3. AGENDAMENTOS RECORRENTES
                // --------------------------------------
                if (count($intervalos) > 1) {

                    foreach ($intervalos as $chave => $rec) {
                        if (!str_starts_with($chave, 'agenda_recorrente.')) {
                            continue;
                        }

                        $inicio = $rec['inicio'];
                        $fim = $rec['fim'];

                        $base['id'] = null; // sempre novo

                        $ret = $runFN($base, $inicio, $fim);

                        if ($ret['code'] != 1) {
                            $respostaFalha = $this->response
                                ->withType('application/json')
                                ->withStringBody(json_encode([
                                    'success' => false,
                                    'message' => (int)$ret['code'] === 3
                                        ? 'Configure um intervalo de atendimento válido nas configurações do estabelecimento ou do serviço.'
                                        : $ret['message'],
                                    'error_code' => $ret['code']
                                ]));
                            return false;
                        }

                        $agendamentosCriados[] = [
                            'inicio' => $ret['data_hora_inicio'],
                            'fim' => $ret['data_hora_fim'],
                            'agendamento_id' => $ret['agendamento_id'],
                            'status' => $ret
                        ];
                    }
                }


                // --------------------------------------
                // FINAL: RETORNO DE SUCESSO
                // --------------------------------------
                return $this->response
                    ->withType('application/json')
                    ->withStringBody(json_encode([
                        'success' => true,
                        'message' => $ret['message'],
                        'data' => $agendamentosCriados
                    ]));
            });

            return $resultado === false ? $respostaFalha : $resultado;
        }
    }



    /**
     * Edit method
     *
     * @param string|null $id Agendamento id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $this->request->allowMethod(['get', 'patch', 'post', 'put']);
        $estabelecimentoId = $this->estabelecimentoAgenda();
        $agendamento = $this->consultaAgenda($estabelecimentoId)
            ->where(['Agendamentos.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            // A rota legada recebe timestamps e permite edicao parcial.
            // Preservar campos omitidos, titularidade, ID e metadados internos.
            $campos = ['cliente_id', 'servico_id', 'statu_id', 'profissional_id',
                'local_id', 'convenio_id', 'data_hora_inicio', 'data_hora_fim', 'titulo', 'descricao'];
            $dados = array_intersect_key($this->request->getData(), array_flip($campos));
            $clienteAnterior = $agendamento->cliente_id;
            $tituloAnterior = $agendamento->titulo;
            $clienteInformado = array_key_exists('cliente_id', $dados) ? $dados['cliente_id'] : $clienteAnterior;
            if ($clienteInformado !== null && $clienteInformado !== '') {
                // Paciente vinculado: nunca aceitar titulo do navegador.
                unset($dados['titulo']);
            }
            $agendamento = $this->Agendamentos->patchEntity(
                $agendamento, $dados, ['associated' => [], 'fields' => $campos]
            );
            $mensagem = 'Não foi possível salvar o agendamento.';
            if (!$agendamento->hasErrors() && $agendamento->cliente_id !== null) {
                $tituloHistorico = (string)$clienteAnterior === (string)$agendamento->cliente_id
                    ? $tituloAnterior : null;
                $titulo = $this->Agendamentos->resolverTituloPaciente(
                    $agendamento->cliente_id, $estabelecimentoId, $tituloHistorico
                );
                if ($titulo['erros'] !== []) {
                    $agendamento->setErrors($titulo['erros']);
                } elseif ($agendamento->titulo !== $titulo['titulo']) {
                    $agendamento->set('titulo', $titulo['titulo']);
                }
            }
            if (!$agendamento->hasErrors() && $this->Agendamentos->checkRules(
                $agendamento, \Cake\ORM\RulesChecker::UPDATE
            )) {
                // Como no save() anterior, nao gerar UPDATE se nada foi alterado.
                if (!$agendamento->isDirty()) {
                    $this->Flash->success('Agendamento atualizado com sucesso!');

                    return $this->redirect(['action' => 'index']);
                }
                // A rota edit nao autoriza liberacao, mesmo se enviada no formulario.
                $base = $agendamento->extract(['id', 'cliente_id', 'servico_id', 'statu_id',
                    'profissional_id', 'local_id', 'convenio_id', 'titulo', 'descricao']);
                $base['liberado'] = 'false';
                $inicio = $agendamento->data_hora_inicio->format('Y-m-d H:i:s.u');
                $fim = $agendamento->data_hora_fim->format('Y-m-d H:i:s.u');
                $retorno = null;
                $gravado = $this->executarComAuditoria(function (\Cake\Database\Connection $connection) use (
                    $estabelecimentoId, $base, $inicio, $fim, &$retorno
                ) {
                    $retorno = $this->Agendamentos->gravarPeloMotor(
                        $connection, $estabelecimentoId, $base, $inicio, $fim
                    );
                    return (int)$retorno['code'] === 1;
                });
                if ($gravado) {
                    $this->Flash->success('Agendamento atualizado com sucesso!');

                    return $this->redirect(['action' => 'index']);
                }
                $mensagem = $retorno['message'] ?? $mensagem;
            }
            $this->Flash->error($mensagem);
        }
        $estabelecimentos = $this->Agendamentos->Estabelecimentos->find('list', limit: 200)->where(['id' => $estabelecimentoId])->all();
        $clientes = $this->Agendamentos->Clientes->find('list', limit: 200)->where(['estabelecimento_id' => $estabelecimentoId])->all();
        $servicos = $this->Agendamentos->Servicos->find('list', limit: 200)->where(['estabelecimento_id' => $estabelecimentoId, 'ativar' => true])->all();
        $status = $this->Agendamentos->Status->find('list', limit: 200)->where(['OR' => ['estabelecimento_id' => $estabelecimentoId, 'estabelecimento_id IS' => null], 'ativar' => true])->all();
        $profissionais = $this->Agendamentos->Profissionais->find('list', limit: 200)->where(['estabelecimento_id' => $estabelecimentoId, 'ativar' => true, 'tipo' => 1])->all();
        $locais = $this->Agendamentos->Locais->find('list', limit: 200)->where(['estabelecimento_id' => $estabelecimentoId, 'ativar' => true])->all();
        $convenios = $this->Agendamentos->Convenios->find('list', limit: 200)->where(['estabelecimento_id' => $estabelecimentoId, 'ativar' => true])->all();
        $this->set('title', 'Editar agendamento');
        $this->set(compact('agendamento', 'estabelecimentos', 'clientes', 'servicos', 'status', 'profissionais', 'locais', 'convenios'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Agendamento id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $agendamento = $this->consultaAgenda($this->estabelecimentoAgenda())
            ->where(['Agendamentos.id' => $id])->firstOrFail();
        if ($this->executarComAuditoria(fn () => $this->Agendamentos->delete($agendamento))) {
            $this->Flash->success(__('The agendamento has been deleted.'));
        } else {
            $this->Flash->error(__('The agendamento could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }







    // Endpoint JSON para o FullCalendar



    // JSON com slots

    public function verCalendario()
    {
        $this->viewBuilder()->disableAutoLayout(); // mantém sem layout
    }

    public function calendario()
    {
        $this->request->allowMethod(['get']);
        $this->viewBuilder()->disableAutoLayout();
        $this->autoRender = false;

        $slots = [
            ['start' => '2025-09-18T08:00:00', 'end' => '2025-09-18T08:30:00', 'title' => 'Disponível', 'color' => '#28a745'],
            ['start' => '2025-09-18T08:30:00', 'end' => '2025-09-18T09:00:00', 'title' => 'Indisponível', 'color' => '#dc3545'],
            ['start' => '2025-09-18T09:00:00', 'end' => '2025-09-18T09:30:00', 'title' => 'Disponível', 'color' => '#28a745']
        ];

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode($slots));
    }



    public function getDisponiveis()
    {
        $this->autoRender = false;
        $this->viewBuilder()->disableAutoLayout();
        $this->response = $this->response->withType('application/json');

        try {
            $data = $this->request->getData();
            $estabelecimentoId = (int)$this->getRequest()->getSession()->read('Auth.Estabelecimento.id');
            if ($estabelecimentoId <= 0) {
                return $this->response->withStatus(403)->withStringBody(json_encode([
                    'success' => false, 'error' => 'Selecione um estabelecimento.', 'horarios' => [],
                ]));
            }
            $vinculos = is_array($data) ? $this->fetchTable('Agendamentos')
                ->normalizarVinculosDisponibilidade($data, $estabelecimentoId) : null;
            if ($vinculos === null) {
                return $this->response->withStatus(422)->withStringBody(json_encode([
                    'success' => false, 'error' => 'Vínculo inválido.', 'horarios' => [],
                ]));
            }

            if (!$this->fetchTable('Agendamentos')->possuiIntervaloDeAtendimentoValido($estabelecimentoId)) {
                return $this->response->withStatus(422)->withStringBody(json_encode([
                    'success' => false,
                    'error' => 'Configure o intervalo de atendimento nas configurações do estabelecimento.',
                    'horarios' => [],
                ]));
            }

            $conn = ConnectionManager::get('default');
            // Preservar HH:MI do contrato e acrescentar a data final civil real.
            $sql = "WITH duracao AS MATERIALIZED (
            SELECT public.fn_duracao_agendamento(:duracao_estabelecimento_id, :duracao_servico_id) AS minutos
        )
        SELECT h.*, (h.dia + CAST(h.horario_inicio AS time) + make_interval(mins => duracao.minutos))::date AS data_fim
        FROM public.fn_horarios_disponiveis(
            :estabelecimento_id,
            :profissional_id,
            :servico_id,
            :local_id,
            :convenio_id,
            :data_inicio,
            :data_fim
        ) AS h CROSS JOIN duracao
        ORDER BY h.dia, h.horario_inicio";

            $horarios = $conn->execute($sql, [
                'duracao_estabelecimento_id' => $estabelecimentoId,
                'duracao_servico_id' => $vinculos['servico_id'],
                'estabelecimento_id' => $estabelecimentoId,
                'profissional_id' => $vinculos['profissional_id'],
                'servico_id' => $vinculos['servico_id'],
                'local_id' => $vinculos['local_id'],
                'convenio_id' => $vinculos['convenio_id'],
                'data_inicio' => $data['data_inicio'] ?? date('Y-m-d'),
                'data_fim' => $data['data_fim'] ?? date('Y-m-d', strtotime('+7 days'))
            ])->fetchAll('assoc');

            // Retornar a resposta pelo CakePHP, sem encerrar o processo.
            return $this->response->withStringBody(json_encode(['success' => true, 'horarios' => $horarios, 'vinculos' => $vinculos]));
        } catch (\Throwable $e) {
            // DEC-006-88: reconhecer somente o SQLSTATE dedicado ao limite.
            for ($erro = $e; $erro !== null; $erro = $erro->getPrevious()) {
                if ($erro->getCode() === 'P0366'
                    || ($erro instanceof \PDOException && ($erro->errorInfo[0] ?? null) === 'P0366')) {
                    return $this->response->withStatus(422)->withStringBody(json_encode([
                        'success' => false, 'error' => 'Selecione um período de até 366 dias.', 'horarios' => [],
                    ]));
                }
            }
            return $this->response->withStatus(500)->withStringBody(json_encode([
                'success' => false, 'error' => 'Não foi possível consultar os horários.', 'horarios' => [],
            ]));
        }
    }


    public function sugestoes()
    {
        $this->request->allowMethod(['get']);
        $this->autoRender = false;
        $this->viewBuilder()->disableAutoLayout();
        $this->response = $this->response->withType('application/json');

        try {
            //$data = $this->request->getData();
            $data = $this->request->getQuery();
            $estabelecimentoId = (int)$this->getRequest()->getSession()->read('Auth.Estabelecimento.id');
            if ($estabelecimentoId <= 0) {
                return $this->response->withStatus(403)->withStringBody(json_encode([
                    'success' => false, 'error' => 'Selecione um estabelecimento.', 'horarios' => [],
                ]));
            }
            $vinculos = is_array($data) ? $this->fetchTable('Agendamentos')
                ->normalizarVinculosDisponibilidade($data, $estabelecimentoId, 'p_') : null;
            if ($vinculos === null) {
                return $this->response->withStatus(422)->withStringBody(json_encode([
                    'success' => false, 'error' => 'Vínculo inválido.', 'horarios' => [],
                ]));
            }

            $sugestao = $this->Agendamentos->prepararParametrosSugestoes($data);
            if ($sugestao['erro'] !== null) {
                return $this->response->withStatus(422)->withStringBody(json_encode([
                    'success' => false, 'error' => $sugestao['erro'], 'horarios' => [],
                ]));
            }
            $parametros = $sugestao['parametros'];

            if ($parametros['p_tipo'] === 'retorno') {
                $estabelecimento = $this->fetchTable('Estabelecimentos')->find()
                    ->select(['retorno_atendimento'])
                    ->where(['Estabelecimentos.id' => $estabelecimentoId])
                    ->firstOrFail();
                if ($estabelecimento->retorno_atendimento === null || $estabelecimento->retorno_atendimento <= 0) {
                    return $this->response->withStatus(422)->withStringBody(json_encode([
                        'success' => false,
                        'error' => 'Configure o prazo de retorno nas configurações do estabelecimento.',
                        'horarios' => [],
                    ]));
                }
            }

            if (!$this->fetchTable('Agendamentos')->possuiIntervaloDeAtendimentoValido($estabelecimentoId)) {
                return $this->response->withStatus(422)->withStringBody(json_encode([
                    'success' => false,
                    'error' => 'Configure o intervalo de atendimento nas configurações do estabelecimento.',
                    'horarios' => [],
                ]));
            }

            $conn = ConnectionManager::get('default');
            $sql = "SELECT * FROM public.fn_sugestoes_agendamento(
            :p_data_agendamento,
            :p_hora_agendamento,
            :p_tipo,
            :p_periodo,
            :p_qtd_recorrencia,
            :p_estabelecimento_id,
            :p_profissional_id,
            :p_servico_id,
            :p_local_id,
            :p_convenio_id 
        )";

            $sugestoes_horarios = $conn->execute($sql, $parametros + [
                'p_estabelecimento_id' => $estabelecimentoId,
                'p_profissional_id' => $vinculos['p_profissional_id'],
                'p_servico_id' => $vinculos['p_servico_id'],
                'p_local_id' => $vinculos['p_local_id'],
                'p_convenio_id' => $vinculos['p_convenio_id'],

            ])->fetchAll('assoc');

            //debug($sugestoes_horarios);

            // Retorna JSON puro
            return $this->response->withStringBody(
                json_encode(['success' => true, 'horarios' => $sugestoes_horarios])
            );
        } catch (\Throwable $e) {
            return $this->response->withStatus(500)->withStringBody(json_encode([
                'success' => false, 'error' => 'Não foi possível consultar os horários.', 'horarios' => [],
            ]));
        }

        //exit;
    }




    /**public function agendamentos()
{
    // ---------- OUTRAS LISTAS PARA VIEW ----------
    $estabelecimentoId = $this->getRequest()->getSession()->read('Auth.Estabelecimento.id');

    $profissionais = $this->fetchTable('Profissionais')->find('list')
        ->where(['estabelecimento_id' => $estabelecimentoId])
        ->all();

    $convenios = $this->fetchTable('Convenios')->find('list')
        ->where(['estabelecimento_id' => $estabelecimentoId])
        ->all();

    $servicos = $this->fetchTable('Servicos')->find('list')
        ->where(['estabelecimento_id' => $estabelecimentoId])
        ->all();

    $locais = $this->fetchTable('Locais')->find('list')
        ->where(['estabelecimento_id' => $estabelecimentoId])
        ->all();

        $agendamentos = $this->fetchTable('Agendamentos')->find()
        ->contain([
            'Clientes' => [
                'fields' => ['nome']
            ]
        ])
        ->where([
            'Agendamentos.estabelecimento_id' => $estabelecimentoId,
            'Agendamentos.data_hora_inicio >=' => date('Y-m-d H:i:s')
        ])
        ->select([
            'Agendamentos.profissional_id',
            'Agendamentos.data_hora_inicio',
            'Agendamentos.data_hora_fim'
        ])
        ->all()
        ->map(function ($ag) {
            return [
                'profissional_id' => $ag->profissional_id,
                'data_hora_inicio' => $ag->data_hora_inicio->format('Y-m-d H:i:s'),
                'data_hora_fim' => $ag->data_hora_fim->format('Y-m-d H:i:s'),
                'cliente_nome' => $ag->cliente->nome
            ];
        })
        ->toArray();

    $this->set(compact('profissionais', 'convenios', 'servicos', 'locais', 'agendamentos'));
}*/






}
