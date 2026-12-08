<?php
declare(strict_types=1);

namespace App\Controller;
use App\Controller\Traits\SearchableTrait;
use Cake\Log\Log;
use Cake\I18n\FrozenTime;

/**
 * Servicos Controller
 *
 * @property \App\Model\Table\ServicosTable $Servicos
 */
class ServicosController extends AppController
{
    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void Renders view
     */




    private function estabelecimentoAtual(): int
    {
        $id = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($id <= 0) {
            throw new \Cake\Http\Exception\ForbiddenException();
        }
        return $id;
    }

    /** Somente campos do formulário; associações N:N aceitam exclusivamente IDs. */
    private function dadosFormularioServico(int $estabelecimentoId): array
    {
        $data = array_intersect_key($this->request->getData(), array_flip([
            'nome', 'descricao', 'duracao', 'valor', 'ativar', 'habilitar_programacao',
            'periodos', 'profissionais', 'convenios',
        ]));
        $data['estabelecimento_id'] = $estabelecimentoId;
        try {
            return $this->Servicos->normalizarVinculosFormulario($data, $estabelecimentoId);
        } catch (\InvalidArgumentException $e) {
            throw new \Cake\Http\Exception\BadRequestException($e->getMessage());
        }
    }

    public function index()
    {
        $estabelecimentoId = $this->estabelecimentoAtual();
        $query = $this->Servicos->find()
            ->where(['Servicos.estabelecimento_id' => $estabelecimentoId])
            ->contain(['Estabelecimentos',
                'Profissionais' => fn($q) => $q->where(['Profissionais.estabelecimento_id' => $estabelecimentoId, 'Profissionais.tipo' => 1]),
                'Convenios' => fn($q) => $q->where(['Convenios.estabelecimento_id' => $estabelecimentoId]),
            ]);
        // HOM-003-008: filtros legados incompatíveis com a listagem Vue e associações N:N.
        /*
        // pega o parâmetro do GET
        $estabelecimentoId = $this->request->getQuery('estabelecimento_id', );
        if (!empty($estabelecimentoId)) {
            $query->where(['Servicos.estabelecimento_id' => $estabelecimentoId]);
        }
        $profissionalId = $this->request->getQuery('profissional_id', );
        if (!empty($servicoId)) {
            $query->where(['Servicos.profissional_id' => $profissionalId]);
        }
        $convenioId = $this->request->getQuery('convenio_id', );
        if (!empty($convenioId)) {
            $query->where(['Servicos.convenio_id' => $convenioId]);
        }

        */
        $profissionalId = $convenioId = null;

        $servicos = $this->paginate($query);


        // lista de estabelecimentos para o select
        $estabelecimentos = $this->Servicos->Estabelecimentos
            ->find('list', keyField: 'id', valueField: 'nome_fantasia')
            ->where(['id' => $estabelecimentoId])
            ->order(['nome_fantasia' => 'ASC'])
            ->all();
        $profissionais = $this->Servicos->Profissionais
            ->find('list', keyField: 'id', valueField: 'nome')
            ->where(['estabelecimento_id' => $estabelecimentoId, 'tipo' => 1])
            ->order(['nome' => 'ASC'])
            ->all();
        $convenios = $this->Servicos->Convenios
            ->find('list', keyField: 'id', valueField: 'nome')
            ->where(['estabelecimento_id' => $estabelecimentoId])
            ->order(['nome' => 'ASC'])
            ->all();

        $title = 'Lista de Serviços'; // defina o título
        $this->set(compact(
            'servicos',
            'estabelecimentos',
            'estabelecimentoId',
            'profissionais',
            'profissionalId',
            'convenios',
            'convenioId',
            'title'
        ));
    }

    /**
     * View method
     *
     * @param string|null $id Servico id.
     * @return \Cake\Http\Response|null|void Renders view
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */


    public function visualizar($id = null)
    {
        //$profissional = $this->Profissionais->get($id, contain: ['Estabelecimentos', 'Convenios', 'Servicos', 'Agendamentos', 'Bloqueios', 'Periodos']);
        $estabelecimentoId = $this->estabelecimentoAtual();
        $servico = $this->Servicos->find()
            ->where(['Servicos.id' => $id, 'Servicos.estabelecimento_id' => $estabelecimentoId])
            ->contain(['Estabelecimentos',
                'Convenios' => fn($q) => $q->where(['Convenios.estabelecimento_id' => $estabelecimentoId]),
                'Profissionais' => fn($q) => $q->where(['Profissionais.estabelecimento_id' => $estabelecimentoId, 'Profissionais.tipo' => 1]),
                'Agendamentos' => fn($q) => $q->where(['Agendamentos.estabelecimento_id' => $estabelecimentoId]),
                'Bloqueios' => fn($q) => $q->where(['Bloqueios.estabelecimento_id' => $estabelecimentoId]),
                'Periodos' => fn($q) => $q->where(['Periodos.estabelecimento_id' => $estabelecimentoId]),
            ])->firstOrFail();
        $this->set(compact('servico'));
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
        $estabelecimentoId = $this->estabelecimentoAtual();
        $servico = $this->Servicos->newEmptyEntity();
        if ($this->request->is('post')) {
            $data = $this->dadosFormularioServico($estabelecimentoId);
            if (array_key_exists('periodos', $data)) {
                if (!is_array($data['periodos'])) {
                    throw new \Cake\Http\Exception\BadRequestException('Períodos inválidos.');
                }
                $periodos = [];
                foreach ($data['periodos'] as $periodo) {
                    if (!is_array($periodo) || !is_scalar($periodo['cadeia_id'] ?? null)
                        || !in_array((string)$periodo['cadeia_id'], ['1', '2', '3'], true)
                        || (isset($periodo['id']) && $periodo['id'] !== '')) {
                        throw new \Cake\Http\Exception\BadRequestException('Período inválido.');
                    }
                    $periodos[] = array_intersect_key($periodo, array_flip([
                        'data_hora_inicio', 'data_hora_fim', 'dia_semana', 'data_personalizada', 'cadeia_id', 'status',
                    ]));
                }
                $data['periodos'] = $this->Servicos->normalizarEstabelecimentoPeriodos($periodos, $estabelecimentoId);
            }

            // ---------- PATCH ENTITY ----------
            $servico = $this->Servicos->patchEntity($servico, $data, [
                'associated' => ['Periodos', 'Profissionais', 'Convenios']
            ]);

            //$servico["estabelecimento_id"] = $this->getRequest()->getSession()->read('Auth.Estabelecimento.id');


            if ($this->Servicos->save($servico, ['associated' => ['Periodos', 'Profissionais', 'Convenios']])) {
                $this->Flash->success(__('Serviço cadastrado com sucesso.'));
                return $this->redirect(['action' => 'index']);
            }

            $this->Servicos->completarErrosFormulario($servico);
            $this->Flash->error(__('Serviço não cadastrado. Verifique os campos e tente novamente.'));
            //Log::error('[SERVICOS::novo] Erros ao salvar: ' . json_encode($servico->getErrors(), JSON_UNESCAPED_UNICODE));
        }

        render_form:
        //$estabelecimentos = $this->Servicos->Estabelecimentos->find('list', limit: 200)->all();
        //$convenios        = $this->Servicos->Convenios->find('list', limit: 200)->all();


        $convenios = $this->Servicos->Convenios->find('list', limit: 200)
            ->where(['estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')])
            ->all();
        $profissionais = $this->Servicos->Profissionais->find('list', limit: 200)->where(['estabelecimento_id' => $estabelecimentoId, 'tipo' => 1])->all();

        $title = 'Novo Serviço';
        $this->set(compact('servico', 'convenios', 'profissionais', 'title'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Servico id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */


    public function editar($id = null)
    {
        $estabelecimentoId = $this->estabelecimentoAtual();
        $servico = $this->Servicos->find()
            ->where(['Servicos.id' => $id, 'Servicos.estabelecimento_id' => $estabelecimentoId])
            ->contain(['Profissionais' => fn($q) => $q->where(['Profissionais.estabelecimento_id' => $estabelecimentoId, 'Profissionais.tipo' => 1]),
                'Convenios' => fn($q) => $q->where(['Convenios.estabelecimento_id' => $estabelecimentoId]),
                'Periodos' => function ($query) use ($id, $estabelecimentoId) {
                return $query->where($this->Servicos->escopoPeriodosServico((int)$id, $estabelecimentoId));
            }])
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->dadosFormularioServico($estabelecimentoId);
            // Não confiar em identificadores de períodos enviados pelo navegador.
            if (array_key_exists('periodos', $data)) {
                if (!is_array($data['periodos'])) {
                    throw new \Cake\Http\Exception\BadRequestException('Períodos inválidos.');
                }
                $ids = array_map(static fn($p) => (string)$p->id, $servico->periodos);
                $usados = [];
                $periodos = [];
                foreach ($data['periodos'] as $periodo) {
                    if (!is_array($periodo) || !in_array((string)($periodo['cadeia_id'] ?? ''), ['1', '2', '3'], true)) {
                        throw new \Cake\Http\Exception\BadRequestException('Período inválido.');
                    }
                    $periodoId = $periodo['id'] ?? null;
                    if ($periodoId !== null && $periodoId !== '') {
                        if (!is_scalar($periodoId) || !in_array((string)$periodoId, $ids, true) || isset($usados[(string)$periodoId])) {
                            throw new \Cake\Http\Exception\BadRequestException('Período inválido.');
                        }
                        $usados[(string)$periodoId] = true;
                    }
                    $periodo = array_intersect_key($periodo, array_flip([
                        'id', 'data_hora_inicio', 'data_hora_fim', 'dia_semana', 'data_personalizada', 'cadeia_id', 'status',
                    ]));
                    $periodos[] = array_replace($periodo, [
                        'servico_id' => (int)$servico->id,
                        'profissional_id' => null,
                        'local_id' => null,
                        'convenio_id' => null,
                    ]);
                }
                $data['periodos'] = $this->Servicos->normalizarEstabelecimentoPeriodos($periodos, $estabelecimentoId);
            }

            $desabilitar = array_key_exists('habilitar_programacao', $data) &&
                in_array($data['habilitar_programacao'], [false, 0, '0'], true);
            if ($desabilitar && isset($data['periodos'])) {
                $data['periodos'] = array_values(array_filter($data['periodos'], static fn($p) => (string)$p['cadeia_id'] !== '1'));
            }
            $servico = $this->Servicos->patchEntity($servico, $data, ['associated' => ['Periodos', 'Profissionais', 'Convenios']]);
            // Fallback para POST direto: nunca excluir antes de salvar com sucesso.
            $salvou = $this->Servicos->getConnection()->transactional(function () use ($servico, $desabilitar, $estabelecimentoId) {
                if (!$this->Servicos->save($servico, ['associated' => ['Periodos', 'Profissionais', 'Convenios']])) {
                    return false;
                }
                if ($desabilitar) {
                    $this->Servicos->excluirProgramacaoSemanal((int)$servico->id, $estabelecimentoId);
                }
                return true;
            });
            if ($salvou) {
                $this->Flash->success(__('Serviço atualizado com sucesso.'));
                return $this->redirect(['action' => 'index']);
            } else {
                $this->Servicos->completarErrosFormulario($servico);
                $this->Flash->error(__('Não foi possível atualizar o serviço.'));
            }
        }

        $convenios = $this->Servicos->Convenios->find('list', limit: 200)
            ->where(['estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')])
            ->all();

        $profissionais = $this->Servicos->Profissionais->find('list', limit: 200)
            ->where(['estabelecimento_id' => $estabelecimentoId, 'tipo' => 1])
            ->all();

        

        $title = 'Editar Serviço';
        $this->set(compact('servico', 'convenios', 'profissionais', 'title'));
    }

    /** HOM-003-017: confirmação na interface; operação independente de Salvar. */
    public function desabilitarProgramacao($id = null)
    {
        $this->request->allowMethod(['post']);
        $estabelecimentoId = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        $this->autoRender = false;
        if ($estabelecimentoId <= 0 || !is_scalar($id) || !ctype_digit((string)$id) || (int)$id <= 0) {
            return $this->response->withStatus(404)->withType('application/json')
                ->withStringBody(json_encode(['success' => false, 'message' => 'Serviço não encontrado.']));
        }
        try {
            $success = $this->Servicos->desabilitarProgramacaoServico((int)$id, $estabelecimentoId);
            return $this->response->withStatus($success ? 200 : 404)->withType('application/json')
                ->withStringBody(json_encode(['success' => $success, 'message' => $success
                    ? 'Programação semanal desabilitada.' : 'Serviço não encontrado.']));
        } catch (\Exception $e) {
            $this->log('Falha ao desabilitar programação do serviço: ' . $e->getMessage(), 'error');
            return $this->response->withStatus(500)->withType('application/json')
                ->withStringBody(json_encode(['success' => false, 'message' => 'Não foi possível desabilitar a programação.']));
        }
    }

    /**
     * Delete method
     *
     * @param string|null $id Servico id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $servico = $this->Servicos->find()
            ->where(['Servicos.id' => $id, 'Servicos.estabelecimento_id' => $this->estabelecimentoAtual()])
            ->firstOrFail();
        $json = $this->request->is('ajax')
            || str_contains(strtolower($this->request->getHeaderLine('Accept')), 'application/json');
        try {
            $success = $this->Servicos->excluirCadastro($servico);
            $status = $success ? 200 : 404;
            $message = $success ? __('Serviço excluído com sucesso.') : __('Serviço não encontrado.');
        } catch (\Exception $e) {
            if (!$this->violacaoForeignKey($e)) {
                throw $e;
            }
            $success = false;
            $status = 409;
            $message = __('Este serviço possui vínculos e não pode ser excluído. Você pode desativá-lo.');
        }

        if ($json) {
            return $this->response->withStatus($status)->withType('application/json')
                ->withStringBody(json_encode(['success' => $success, 'message' => $message], JSON_THROW_ON_ERROR));
        }
        if ($success) {
            $this->Flash->success($message);
        } else {
            $this->Flash->error($message);
        }

        return $this->redirect(['action' => 'index']);
    }

    private function violacaoForeignKey(\Throwable $erro): bool
    {
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            if ((string)$e->getCode() === '23503'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23503')) {
                return true;
            }
        }

        return false;
    }
    use SearchableTrait;
    public function search()
    {

        $allowedFilters = [
            'estabelecimento_id' => ['field' => 'Servicos.estabelecimento_id', 'value' => $this->estabelecimentoAtual()],
            'q' => [
                'operator' => 'MULTI_LIKE',
                'fields' => [
                    'Servicos.nome',
                    'Servicos.descricao'
                ]
            ],
            'ativar'    => ['field' => 'Servicos.ativar'],
            'nome'      => ['field' => 'Servicos.nome', 'operator' => 'LIKE'],
            'descricao' => ['field' => 'Servicos.descricao', 'operator' => 'LIKE'],
        ];
        return $this->doAdvancedSearch($this->Servicos, $allowedFilters, ['Servicos.nome' => 'ASC'], ['Estabelecimentos']);

    }

    public function view($id)
    {
        $servico = $this->Servicos->find()
            ->where(['Servicos.id' => $id, 'Servicos.estabelecimento_id' => $this->estabelecimentoAtual()])
            ->firstOrFail();

        $this->set(compact('servico'));
        $this->viewBuilder()->setOption('serialize', ['servico']);
    }
}
