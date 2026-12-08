<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Http\Exception\NotFoundException;
use Cake\ORM\Query\SelectQuery;

/**
 * Periodos Controller
 *
 * @property \App\Model\Table\PeriodosTable $Periodos
 */
class PeriodosController extends AppController
{
    private function estabelecimentoAtual(): int
    {
        $id = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($id <= 0) {
            throw new NotFoundException('Período não encontrado.');
        }

        return $id;
    }

    private function consultaComVinculos(int $estabelecimentoId): SelectQuery
    {
        $contain = ['Estabelecimentos'];
        foreach (['Profissionais', 'Servicos', 'Locais', 'Convenios'] as $alias) {
            $contain[$alias] = static fn(SelectQuery $q): SelectQuery =>
                $q->where([$alias . '.estabelecimento_id' => $estabelecimentoId]);
        }

        return $this->Periodos->consultaDoEstabelecimento($estabelecimentoId)->contain($contain);
    }

    private function buscarPeriodo($id, bool $comVinculos = false)
    {
        $estabelecimentoId = $this->estabelecimentoAtual();
        if ((!is_string($id) && !is_int($id)) ||
            filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new NotFoundException('Período não encontrado.');
        }
        $query = $comVinculos ? $this->consultaComVinculos($estabelecimentoId)
            : $this->Periodos->consultaDoEstabelecimento($estabelecimentoId);
        $periodo = $query->where(['Periodos.id' => $id])->first();
        if ($periodo === null) {
            throw new NotFoundException('Período não encontrado.');
        }

        return $periodo;
    }

    private function listas(int $estabelecimentoId): void
    {
        $estabelecimentos = $this->Periodos->Estabelecimentos->find('list', limit: 200)
            ->where(['Estabelecimentos.id' => $estabelecimentoId])->all();
        $profissionais = $this->Periodos->Profissionais->find('list', limit: 200)
            ->where(['Profissionais.estabelecimento_id' => $estabelecimentoId, 'Profissionais.tipo' => 1])->all();
        $servicos = $this->Periodos->Servicos->find('list', limit: 200)
            ->where(['Servicos.estabelecimento_id' => $estabelecimentoId])->all();
        $locais = $this->Periodos->Locais->find('list', limit: 200)
            ->where(['Locais.estabelecimento_id' => $estabelecimentoId])->all();
        $convenios = $this->Periodos->Convenios->find('list', limit: 200)
            ->where(['Convenios.estabelecimento_id' => $estabelecimentoId])->all();
        $this->set(compact('estabelecimentos', 'profissionais', 'servicos', 'locais', 'convenios'));
    }

    private function dadosFormulario(int $estabelecimentoId): array
    {
        $campos = ['profissional_id', 'servico_id', 'local_id', 'convenio_id',
            'data_hora_inicio', 'data_hora_fim', 'dia_semana', 'data_personalizada', 'cadeia_id', 'status'];
        $data = array_intersect_key($this->request->getData(), array_flip($campos));
        $data['estabelecimento_id'] = $estabelecimentoId;

        return $data;
    }

    public function index()
    {
        $id = $this->estabelecimentoAtual();
        $periodos = $this->paginate($this->consultaComVinculos($id));
        $this->listas($id);
        $this->set(compact('periodos'));
    }

    public function view($id = null)
    {
        $periodo = $this->buscarPeriodo($id, true);
        $this->set(compact('periodo'));
    }

    public function novo()
    {
        $id = $this->estabelecimentoAtual();
        $periodo = $this->Periodos->newEmptyEntity();
        if ($this->request->is('post')) {
            $periodo = $this->Periodos->patchEntity($periodo, $this->dadosFormulario($id), ['associated' => []]);
            if ($this->Periodos->save($periodo, ['associated' => []])) {
                $this->Flash->success(__('Período cadastrado.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Não foi possível cadastrar o período.'));
        }
        $this->listas($id);
        $this->set(compact('periodo'));
    }

    public function edit($id = null)
    {
        $periodo = $this->buscarPeriodo($id);
        $estabelecimentoId = $this->estabelecimentoAtual();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $periodo = $this->Periodos->patchEntity($periodo, $this->dadosFormulario($estabelecimentoId), ['associated' => []]);
            if ($this->Periodos->save($periodo, ['associated' => []])) {
                $this->Flash->success(__('Período atualizado.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Não foi possível atualizar o período.'));
        }
        $this->listas($estabelecimentoId);
        $this->set(compact('periodo'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $json = $this->request->is('ajax') ||
            str_contains(strtolower($this->request->getHeaderLine('Accept')), 'application/json');
        try {
            $periodo = $this->buscarPeriodo($id);
        } catch (NotFoundException $e) {
            if (!$json) {
                throw $e;
            }

            return $this->response->withStatus(404)->withType('application/json')
                ->withStringBody(json_encode(['success' => false, 'message' => 'Período não encontrado.']));
        }
        $success = $this->Periodos->delete($periodo);
        $message = $success ? __('O período foi excluído com sucesso.') : __('Não foi possível excluir o período.');
        if ($json) {
            return $this->response->withStatus($success ? 200 : 409)->withType('application/json')
                ->withStringBody(json_encode(['success' => $success, 'message' => $message]));
        }
        if ($success) {
            $this->Flash->success($message);
        } else {
            $this->Flash->error($message);
        }

        return $this->redirect(['action' => 'index']);
    }
}
