<?php
declare(strict_types=1);

namespace App\Controller;

/**
 * Procedimentos Controller
 *
 * @property \App\Model\Table\ProcedimentosTable $Procedimentos
 */
class ProcedimentosController extends AppController
{

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void Renders view
     */
    public function index()
    {
        $query = $this->Procedimentos->find()
            ->contain(['Consultas', 'Servicos', 'Profissionais']);
        $procedimentos = $this->paginate($query);

        $this->set(compact('procedimentos'));
    }

    /**
     * View method
     *
     * @param string|null $id Procedimento id.
     * @return \Cake\Http\Response|null|void Renders view
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $procedimento = $this->Procedimentos->get($id, contain: ['Consultas', 'Servicos', 'Profissionais', 'Documentos']);
        $this->set(compact('procedimento'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function salvar()
    {

        $this->request->allowMethod(['patch', 'post', 'put']);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $dadosProcedimento = $this->request->getData();
            $estabelecimentoId = $this->request->getSession()->read('Auth.Estabelecimento.id');
            if (!$estabelecimentoId) {
                throw new \Cake\Http\Exception\ForbiddenException('Selecione um estabelecimento.');
            }
            unset($dadosProcedimento['estabelecimento_id'], $dadosProcedimento['consulta'], $dadosProcedimento['clientes_convenio']);
            if (empty($dadosProcedimento['id'])) {
                $procedimento = $this->Procedimentos->newEmptyEntity();
            } else {
                $procedimento = $this->Procedimentos->find()
                    ->innerJoinWith('Consultas', fn($q) => $q->where(['Consultas.estabelecimento_id' => $estabelecimentoId]))
                    ->where(['Procedimentos.id' => $dadosProcedimento['id']])
                    ->contain(['Financas'])->firstOrFail();
                if (isset($dadosProcedimento['consulta_id']) && (string)$dadosProcedimento['consulta_id'] !== (string)$procedimento->consulta_id) {
                    throw new \Cake\Http\Exception\BadRequestException('Não é permitido transferir o procedimento.');
                }
                $dadosProcedimento['consulta_id'] = $procedimento->consulta_id;
            }
            if (empty($dadosProcedimento['consulta_id']) || !$this->Procedimentos->Consultas->exists([
                'Consultas.id' => $dadosProcedimento['consulta_id'],
                'Consultas.estabelecimento_id' => $estabelecimentoId,
            ])) {
                throw new \Cake\Http\Exception\NotFoundException('Consulta não encontrada.');
            }

            $procedimento = $this->Procedimentos->patchEntity($procedimento, $dadosProcedimento,['associated'=>['Documentos'=> ['accessibleFields' => ['id' => true]]]]);


            if ($this->Procedimentos->save($procedimento)) {
                return $this->response->withType('application/json')
                    ->withStringBody(json_encode([
                        'success' => true,
                        'id' => $procedimento->id,
                        'message' => 'Procedimento salvo com sucesso'
                    ]));
            }
        }

        // Se der erro, retornar erros do entity
        return $this->response->withType('application/json')
            ->withStringBody(json_encode([
                'success' => false,
                'errors' => $procedimento->getErrors(),
                'message' => 'Erro ao salvar procedimento'
            ]));
    }


    /**
     * Delete method
     *
     * @param string|null $id Procedimento id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $dadosProcedimento = $this->request->getData();

        try {
            $procedimento = $this->Procedimentos->get($id, [
                'conditions' => ['Procedimentos.consulta_id' => $dadosProcedimento["consulta_id"]]
            ]);
        } catch (\Exception $e) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode([
                    'success' => false,
                    'message' => 'Procedimento não encontrado.'
                ]));
        }

        if ($this->Procedimentos->delete($procedimento)) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode([
                    'success' => true,
                    'message' => 'Procedimento apagado com sucesso.'
                ]));
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode([
                'success' => false,
                'message' => 'Não foi possível apagar o procedimento.'
            ]));

    }
}
