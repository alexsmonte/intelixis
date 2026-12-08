<?php
declare(strict_types=1);

namespace App\Controller;


/**
 * OrcamentosServicos Controller
 *
 * @property \App\Model\Table\OrcamentosServicosTable $OrcamentosServicos
 */
class OrcamentosServicosController extends AppController
{
    /**
     * Delete method
     *
     * @param string|null $id Orcamentos Servico id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $estabelecimentoId = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');

        try {
            // HOM-003-016: o item pertence ao estabelecimento do orçamento.
            $item = $estabelecimentoId > 0 && $id !== null
                ? $this->OrcamentosServicos->find()
                    ->innerJoinWith('Orcamentos', function ($query) use ($estabelecimentoId) {
                        return $query->where(['Orcamentos.estabelecimento_id' => $estabelecimentoId]);
                    })
                    ->where(['OrcamentosServicos.id' => $id])
                    ->first()
                : null;

            if ($item === null) {
                return $this->response
                    ->withStatus(404)
                    ->withType('application/json')
                    ->withStringBody(json_encode([
                        'success' => false,
                        'message' => 'Item não encontrado.',
                    ]));
            }

            if ($this->OrcamentosServicos->delete($item)) {
                $response = [
                    'success' => true,
                    'message' => 'Item removido com sucesso.'
                ];
            } else {
                $response = [
                    'success' => false,
                    'message' => 'Não foi possível remover o item.'
                ];
            }

        } catch (\Exception $e) {
            $response = [
                'success' => false,
                'message' => 'Erro ao excluir item.'
            ];
        }

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode($response));
    }
}
