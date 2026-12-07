<?php
declare(strict_types=1);

namespace App\Controller;

use App\Controller\Traits\SearchableTrait;
use Cake\Http\Exception\BadRequestException;
use Cake\ORM\Query\SelectQuery;
use Cake\I18n\FrozenDate;

/**
 * Profissionais Controller
 *
 * @property \App\Model\Table\ProfissionaisTable $Profissionais
 */
class ProfissionaisController extends AppController
{

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void Renders view
     * 
     * 
     */


    private function estabelecimentoAtual(): int
    {
        return (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
    }

    /** O contexto e o tipo nunca sao determinados pelo corpo da requisicao. */
    private function dadosCadastro(array $data, int $tipo, ?int $profissionalId = null): array
    {
        $campos = ['nome', 'documento', 'email', 'telefone', 'celular', 'cep',
            'logradouro', 'numero', 'complemento', 'bairro', 'cidade', 'uf',
            'ativar', 'data_nascimento'];
        if ($tipo === 1) {
            $campos = array_merge($campos, ['conselho', 'habilitar_programacao', 'periodos', 'servicos', 'convenios']);
        }
        $data = array_intersect_key($data, array_flip($campos));
        foreach (['servicos' => 'Servicos', 'convenios' => 'Convenios'] as $campo => $alias) {
            if (!array_key_exists($campo, $data)) {
                continue;
            }
            $associacao = $data[$campo];
            if (!is_array($associacao) || array_diff(array_keys($associacao), ['_ids']) || !array_key_exists('_ids', $associacao)) {
                throw new BadRequestException('Associacao invalida.');
            }
            $ids = $associacao['_ids'];
            if ($ids === '' || $ids === null) {
                $ids = [];
            }
            if (!is_array($ids) || !array_is_list($ids)) {
                throw new BadRequestException('Associacao invalida.');
            }
            $validados = [];
            foreach ($ids as $id) {
                if ($id === '') {
                    continue;
                }
                if ((!is_string($id) && !is_int($id)) || !preg_match('/^[1-9][0-9]*$/D', (string)$id)
                    || filter_var($id, FILTER_VALIDATE_INT) === false) {
                    throw new BadRequestException('Identificador invalido.');
                }
                $validados[] = (int)$id;
            }
            $validados = array_values(array_unique($validados));
            if ($validados && $this->Profissionais->getAssociation($alias)->getTarget()->find()
                ->where(['id IN' => $validados, 'estabelecimento_id' => $this->estabelecimentoAtual()])->count() !== count($validados)) {
                throw new BadRequestException('Associacao invalida para este estabelecimento.');
            }
            $data[$campo] = ['_ids' => $validados];
        }
        if (array_key_exists('periodos', $data)) {
            if (!is_array($data['periodos'])) {
                throw new BadRequestException('Periodos invalidos.');
            }
            $vistos = [];
            $camposPeriodo = array_flip(['id', 'servico_id', 'local_id', 'convenio_id',
                'data_hora_inicio', 'data_hora_fim', 'dia_semana', 'data_personalizada', 'cadeia_id', 'status']);
            foreach ($data['periodos'] as &$periodo) {
                if (!is_array($periodo)) {
                    throw new BadRequestException('Periodo invalido.');
                }
                $periodo = array_intersect_key($periodo, $camposPeriodo);
                $id = $periodo['id'] ?? null;
                if ($id !== null && $id !== '') {
                    $id = $this->idPositivo($id);
                    if (!$profissionalId || isset($vistos[$id]) || !$this->Profissionais->Periodos->exists([
                        'id' => $id, 'profissional_id' => $profissionalId,
                        'estabelecimento_id' => $this->estabelecimentoAtual(),
                    ])) {
                        throw new BadRequestException('Periodo invalido para este profissional.');
                    }
                    $vistos[$id] = true;
                    $periodo['id'] = $id;
                } else {
                    unset($periodo['id']);
                }
                foreach (['servico_id' => 'Servicos', 'local_id' => 'Locais', 'convenio_id' => 'Convenios'] as $campo => $alias) {
                    if (!array_key_exists($campo, $periodo)) {
                        continue;
                    }
                    if ($periodo[$campo] === '' || $periodo[$campo] === null) {
                        $periodo[$campo] = null;
                        continue;
                    }
                    $id = $this->idPositivo($periodo[$campo]);
                    if (!$this->fetchTable($alias)->exists(['id' => $id, 'estabelecimento_id' => $this->estabelecimentoAtual()])) {
                        throw new BadRequestException('Vinculo do periodo invalido para este estabelecimento.');
                    }
                    $periodo[$campo] = $id;
                }
                $periodo['estabelecimento_id'] = $this->estabelecimentoAtual();
            }
            unset($periodo);
        }
        return $data;
    }

    private function idPositivo(mixed $id): int
    {
        if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]*$/D', (string)$id)
            || filter_var($id, FILTER_VALIDATE_INT) === false) {
            throw new BadRequestException('Identificador invalido.');
        }
        return (int)$id;
    }

    private function escopoAssociacoes(bool $periodos = false): array
    {
        $id = $this->estabelecimentoAtual();
        $contain = ['Servicos' => fn(SelectQuery $q) => $q->where(['Servicos.estabelecimento_id' => $id]),
            'Convenios' => fn(SelectQuery $q) => $q->where(['Convenios.estabelecimento_id' => $id])];
        if ($periodos) {
            $contain['Periodos'] = fn(SelectQuery $q) => $q->where(['Periodos.estabelecimento_id' => $id]);
        }
        return $contain;
    }

    public function index()
    {
        $query = $this->Profissionais->find()
            ->where([
                'Profissionais.estabelecimento_id' => $this->estabelecimentoAtual(),
                'Profissionais.tipo IN' => [1]
            ])
            ->contain(['Estabelecimentos'] + $this->escopoAssociacoes());
        // pega o parâmetro do GET
        $estabelecimentoId = $this->request->getQuery('estabelecimento_id', );
        if (!empty($estabelecimentoId)) {
            if ((string)$estabelecimentoId !== (string)$this->estabelecimentoAtual()) {
                throw new BadRequestException('Estabelecimento invalido.');
            }
        }
        $servicoId = $this->request->getQuery('servico_id', );
        if (!empty($servicoId)) {
            $query->innerJoinWith('Servicos', fn(SelectQuery $q) => $q->where([
                'Servicos.id' => $servicoId, 'Servicos.estabelecimento_id' => $this->estabelecimentoAtual(),
            ]))->distinct();
        }
        $convenioId = $this->request->getQuery('convenio_id', );
        if (!empty($convenioId)) {
            $query->innerJoinWith('Convenios', fn(SelectQuery $q) => $q->where([
                'Convenios.id' => $convenioId, 'Convenios.estabelecimento_id' => $this->estabelecimentoAtual(),
            ]))->distinct();
        }
        $profissionais = $this->paginate($query);


        // lista de estabelecimentos para o select
        $estabelecimentos = $this->Profissionais->Estabelecimentos
            ->find('list', ['keyField' => 'id', 'valueField' => 'nome_fantasia'])
            ->where(['id' => $this->estabelecimentoAtual()])
            ->order(['nome_fantasia' => 'ASC'])
            ->all();
        $servicos = $this->Profissionais->Servicos
            ->find('list', ['keyField' => 'id', 'valueField' => 'nome'])
            ->where(['estabelecimento_id' => $this->estabelecimentoAtual()])
            ->order(['nome' => 'ASC'])
            ->all();
        $convenios = $this->Profissionais->Convenios
            ->find('list', ['keyField' => 'id', 'valueField' => 'nome'])
            ->where(['estabelecimento_id' => $this->estabelecimentoAtual()])
            ->order(['nome' => 'ASC'])
            ->all();
        $title = 'Lista de Profissionais'; // defina o título
        $this->set(compact(
            'profissionais',
            'estabelecimentos',
            'estabelecimentoId',
            'servicos',
            'servicoId',
            'convenios',
            'convenioId',
            'title'
        ));
    }


    /**
     * View method
     *
     * @param string|null $id Profissional id.
     * @return \Cake\Http\Response|null|void Renders view
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function visualizar($id = null)
    {
        //$profissional = $this->Profissionais->get($id, contain: ['Estabelecimentos', 'Convenios', 'Servicos', 'Agendamentos', 'Bloqueios', 'Periodos']);
        $profissional = $this->Profissionais->find()
            ->where(['Profissionais.id' => $id, 'Profissionais.estabelecimento_id' => $this->estabelecimentoAtual()])
            ->contain(['Estabelecimentos'] + $this->escopoAssociacoes())
            ->firstOrFail();
        $this->set(compact('profissional'));
        if ($this->request->is('ajax')) {
            $this->viewBuilder()->disableAutoLayout();
            $this->render('visualizar_modal'); // view com HTML puro
        }
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */


    public function novo()
    {
        $profissional = $this->Profissionais->newEmptyEntity();



        if ($this->request->is('post')) {
            $data = $this->dadosCadastro($this->request->getData(), 1);
            $data["estabelecimento_id"] = $this->getRequest()->getSession()->read('Auth.Estabelecimento.id');
            $data["tipo"] = 1;


            //debug($data);
            //die;

            if (!empty($data['periodos'])) {
                $data['periodos'] = array_map(
                    fn($periodo) => array_replace($periodo, ['estabelecimento_id' => $this->estabelecimentoAtual()]),
                    $data['periodos']
                );
            }


            // ---------- PATCH ENTITY ----------
            if (!empty($data['data_nascimento'])) {
                $data['data_nascimento'] = new FrozenDate($data['data_nascimento']);
            } else {
                $data['data_nascimento'] = null;
            }
            $profissional = $this->Profissionais->patchEntity($profissional, $data, ['associated' => ['Periodos', 'Servicos', 'Convenios']]);

            if ($this->Profissionais->save($profissional, ['associated' => ['Periodos', 'Servicos', 'Convenios']])) {
                $this->Flash->success(__('Profissional cadastrado com sucesso.'));
                return $this->redirect(['action' => 'index']);
            }

            $this->Flash->error(__('Ocorreu um erro. Verifique os dados e tente novamente.'));
            //Log::error('[SERVICOS::novo] Erros ao salvar: ' . json_encode($servico->getErrors(), JSON_UNESCAPED_UNICODE));
        }

        //render_form:
        //$estabelecimentos = $this->Servicos->Estabelecimentos->find('list', limit: 200)->all();
        //$convenios        = $this->Servicos->Convenios->find('list', limit: 200)->all();


        $convenios = $this->Profissionais->Convenios->find('list')
            ->where(['estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')])
            ->all();
        $servicos = $this->Profissionais->Servicos->find('list')->where(['estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')])->all();

        $title = 'Novo Profissional';
        $this->set(compact('profissional', 'convenios', 'servicos', 'title'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Profissional id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */


    public function editar($id = null)
    {
        $profissional = $this->Profissionais->find()
            ->where(['Profissionais.id' => $id, 'Profissionais.estabelecimento_id' => $this->estabelecimentoAtual(), 'Profissionais.tipo' => 1])
            ->contain($this->escopoAssociacoes(true))
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->dadosCadastro($this->request->getData(), 1, (int)$profissional->id);
            //debug($data);
            //die;
            try {
                // 1. Extrair e validar dados
                $habilitarProgramacao = (int) ($data['habilitar_programacao'] ?? 0);
                $periodos = $data['periodos'] ?? [];

                // 2. Validar se períodos é array
                if (!is_array($periodos)) {
                    throw new \InvalidArgumentException('Períodos deve ser um array');
                }

                $temPeriodos = !empty($periodos);

                // 3. Lógica de deleção
                if ($habilitarProgramacao === 0 || ($habilitarProgramacao === 1 && !$temPeriodos)) {
                    $this->Profissionais->Periodos->deleteAll([
                        'profissional_id' => $profissional->id,
                        'estabelecimento_id' => $this->estabelecimentoAtual(),
                        'cadeia_id' => 1
                    ]);
                }

                // 4. Processar períodos
                if ($temPeriodos) {


                    $data['periodos'] = array_map(
                        fn($periodo) => array_replace($periodo, ['estabelecimento_id' => $this->estabelecimentoAtual()]),
                        $data['periodos']
                    );

                }

            } catch (\InvalidArgumentException $e) {
                // Logar erro ou tratar exceção
                $this->log("Erro ao processar períodos: " . $e->getMessage());
                throw $e; // Re-lançar se necessário
            }


            if (!empty($data['data_nascimento'])) {
                $data['data_nascimento'] = new FrozenDate($data['data_nascimento']);
            } else {
                $data['data_nascimento'] = null;
            }

            //debug($data);
            //die;
            $profissional = $this->Profissionais->patchEntity($profissional, $data, ['associated' => ['Periodos', 'Servicos', 'Convenios']]);
            //debug ($profissional);
            //die;
            // Salva profissional e associações
            if ($this->Profissionais->save($profissional)) {
                $this->Flash->success(__('Profissional atualizado com sucesso.'));
                return $this->redirect(['action' => 'index']);
            } else {
                $this->Flash->error(__('Não foi possível atualizar o profissional.'));
            }
        }

        $convenios = $this->Profissionais->Convenios->find('list')
            ->where(['estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')])
            ->all();

        $servicos = $this->Profissionais->Servicos->find('list')
            ->where(['estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')])
            ->all();


        $title = 'Editar Profissional';
        $this->set(compact('profissional', 'convenios', 'servicos', 'title'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Profissional id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $profissional = $this->Profissionais->find()
            ->where(['Profissionais.id' => $id, 'Profissionais.estabelecimento_id' => $this->estabelecimentoAtual(), 'Profissionais.tipo' => 1])
            ->firstOrFail();

        return $this->excluirCadastro($profissional, 'index');
    }


    use SearchableTrait {
        doSearch as private;
        doAdvancedSearch as private;
        doDelete as private;
    }

    private function excluirCadastro($profissional, string $destino)
    {
        try {
            $success = $this->Profissionais->excluirCadastro($profissional);
        } catch (\Exception $e) {
            // FK concorrente: nao apresentar detalhes do banco ao cliente.
            $sqlstate = null;
            for ($erro = $e; $erro !== null; $erro = $erro->getPrevious()) {
                if ((string)$erro->getCode() === '23503' || ($erro instanceof \PDOException && ($erro->errorInfo[0] ?? null) === '23503')) {
                    $sqlstate = '23503';
                    break;
                }
            }
            if ($sqlstate !== '23503') {
                throw $e;
            }
            $success = false;
            $message = __('Este cadastro possui vínculos e não pode ser excluído. Você pode desativá-lo.');
        }
        $message ??= $success ? __('Cadastro excluído com sucesso.') : __('Não foi possível excluir o cadastro.');
        if ($this->request->is('json') || $this->request->is('ajax') || $this->request->accepts('application/json')) {
            return $this->response->withStatus($success ? 200 : 409)->withType('application/json')
                ->withStringBody(json_encode(['success' => (bool)$success, 'message' => $message]));
        }
        if ($success) {
            $this->Flash->success($message);
        } else {
            $this->Flash->error($message);
        }
        return $this->redirect(['action' => $destino]);
    }



    public function search()
    {
        $this->request->allowMethod(['get']);
        foreach (['q', 'nome', 'email', 'ativar', 'sort', 'direction', 'page', 'limit'] as $campo) {
            $valor = $this->request->getQuery($campo);
            if ($valor !== null && !is_scalar($valor)) {
                throw new BadRequestException('Filtro invalido.');
            }
        }
        $tipo = $this->request->getQuery('tipo');
        if ($tipo !== null && (!is_scalar($tipo) || !in_array((string)$tipo, ['1', '2', '1,2', '2,1', ''], true))) {
            throw new BadRequestException('Tipo invalido.');
        }
        $ativar = $this->request->getQuery('ativar');
        if ($ativar !== null && !in_array((string)$ativar, ['', '0', '1'], true)) {
            throw new BadRequestException('Situacao invalida.');
        }

        $allowedFilters = [
            'estabelecimento_id' => ['field' => 'Profissionais.estabelecimento_id', 'value' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')],
            'tipo' => ['field' => 'Profissionais.tipo', 'operator' => 'IN'],
            'q' => [
                'operator' => 'MULTI_LIKE',
                'fields' => [
                    'Profissionais.nome',
                    'Profissionais.email',
                    'Profissionais.celular'
                ]
            ],
            'ativar' => ['field' => 'Profissionais.ativar'],
            'nome' => ['field' => 'Profissionais.nome', 'operator' => 'LIKE'],
            'email' => ['field' => 'Profissionais.email', 'operator' => 'LIKE'],
        ];
        return $this->doAdvancedSearch($this->Profissionais, $allowedFilters, ['Profissionais.nome' => 'ASC'], ['Estabelecimentos']);
    }

    public function localizar()
    {
        $this->request->allowMethod(['get']);
        $termo = $this->request->getQuery('termo');
        if ($termo !== null && !is_string($termo)) {
            throw new BadRequestException('Termo invalido.');
        }
        $query = $this->Profissionais->find()
            ->where(['Profissionais.estabelecimento_id' => $this->estabelecimentoAtual()]);

        if (!empty($termo)) {
            $query->where([
                'OR' => [
                    "Profissionais.nome LIKE" => "%$termo%",
                    "Profissionais.email LIKE" => "%$termo%",
                ]
            ]);
        }

        $profissionais = $query->orderBy('Profissionais.nome ASC')->limit(10)->all();
        $res = [];
        foreach ($profissionais as $p) {
            $res[] = [
                'id' => $p->id,
                'label' => trim($p->nome),
                'avatar' => null // Pode adicionar lógica de avatar se houver
            ];
        }

        $this->autoRender = false;
        $this->response = $this->response
            ->withType('application/json')
            ->withStringBody(json_encode($res));
        return $this->response;
    }

    #FORNECEDOR
    public function fornecedorIndex()
    {
        $query = $this->Profissionais->find()
            ->where([
                'Profissionais.estabelecimento_id' => $this->estabelecimentoAtual(),
                'Profissionais.tipo IN' => [2]
            ])
            ->contain(['Estabelecimentos']);
        // pega o parâmetro do GET
        $estabelecimentoId = $this->request->getQuery('estabelecimento_id', );
        if (!empty($estabelecimentoId)) {
            if ((string)$estabelecimentoId !== (string)$this->estabelecimentoAtual()) {
                throw new BadRequestException('Estabelecimento invalido.');
            }
        }

        $profissionais = $this->paginate($query);


        // lista de estabelecimentos para o select
        $estabelecimentos = $this->Profissionais->Estabelecimentos
            ->find('list', ['keyField' => 'id', 'valueField' => 'nome_fantasia'])
            ->where(['id' => $this->estabelecimentoAtual()])
            ->order(['nome_fantasia' => 'ASC'])
            ->all();
        $title = 'Lista de Fornecedores'; // defina o título
        $this->set(compact(
            'profissionais',
            'estabelecimentos',
            'estabelecimentoId',
            'title'
        ));
    }

    public function fornecedorNovo()
    {
        $profissional = $this->Profissionais->newEmptyEntity();



        if ($this->request->is('post')) {
            $data = $this->dadosCadastro($this->request->getData(), 2);
            $data["estabelecimento_id"] = $this->getRequest()->getSession()->read('Auth.Estabelecimento.id');
            $data["tipo"] = 2;


            //debug($data);
            //die;


            // ---------- PATCH ENTITY ----------
            if (!empty($data['data_nascimento'])) {
                $data['data_nascimento'] = new FrozenDate($data['data_nascimento']);
            } else {
                $data['data_nascimento'] = null;
            }
            $profissional = $this->Profissionais->patchEntity($profissional, $data, ['associated' => ['Periodos', 'Servicos', 'Convenios']]);

            if ($this->Profissionais->save($profissional)) {
                $this->Flash->success(__('Fornecedor cadastrado com sucesso.'));
                return $this->redirect(['action' => 'fornecedorIndex']);
            }

            $this->Flash->error(__('Ocorreu um erro. Verifique os dados e tente novamente.'));
            //Log::error('[SERVICOS::novo] Erros ao salvar: ' . json_encode($servico->getErrors(), JSON_UNESCAPED_UNICODE));
        }

        //render_form:
        //$estabelecimentos = $this->Servicos->Estabelecimentos->find('list', limit: 200)->all();
        //$convenios        = $this->Servicos->Convenios->find('list', limit: 200)->all();

        $title = 'Novo Fornecedor';
        $this->set(compact('profissional', 'title'));
    }


    public function fornecedorEditar($id = null)
    {
        $profissional = $this->Profissionais->find()
            ->where(['Profissionais.id' => $id, 'Profissionais.estabelecimento_id' => $this->estabelecimentoAtual(), 'Profissionais.tipo' => 2])
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->dadosCadastro($this->request->getData(), 2);
            //debug($data);
            //die;



            if (!empty($data['data_nascimento'])) {
                $data['data_nascimento'] = new FrozenDate($data['data_nascimento']);
            } else {
                $data['data_nascimento'] = null;
            }

            //debug($data);
            //die;
            $profissional = $this->Profissionais->patchEntity($profissional, $data);
            //debug ($profissional);
            //die;
            // Salva profissional e associações
            if ($this->Profissionais->save($profissional)) {
                $this->Flash->success(__('Fornecedor atualizado com sucesso.'));
                return $this->redirect(['action' => 'fornecedorIndex']);
            } else {
                $this->Flash->error(__('Não foi possível atualizar o fornecedor.'));
            }
        }





        $title = 'Editar Fornecedor';
        $this->set(compact('profissional', 'title'));
    }

    public function fornecedorDelete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $profissional = $this->Profissionais->find()
            ->where(['Profissionais.id' => $id, 'Profissionais.estabelecimento_id' => $this->estabelecimentoAtual(), 'Profissionais.tipo' => 2])
            ->firstOrFail();

        return $this->excluirCadastro($profissional, 'fornecedorIndex');
    }




}
