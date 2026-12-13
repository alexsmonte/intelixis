<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Entity\Status;
use App\Model\Table\StatusTable;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;

class StatusController extends AppController
{
    private const CAMPOS = ['nome', 'ativar', 'cor', 'ocupa_horario'];
    private const MENSAGEM_VINCULOS = 'Este status possui vínculos e não pode ser excluído.';

    private function tabela(): StatusTable
    {
        return $this->fetchTable('Status');
    }

    private function estabelecimentoId(): int
    {
        $id = (int)$this->getRequest()->getSession()->read('Auth.Estabelecimento.id');
        if ($id <= 0) {
            throw new ForbiddenException('Selecione um estabelecimento.');
        }
        return $id;
    }

    private function localizar(mixed $id): ?Status
    {
        $est = $this->estabelecimentoId();
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return null;
        }
        return $this->tabela()->find('doEstabelecimento', estabelecimentoId: $est)
            ->where(['Status.id' => $id])->first();
    }

    private function texto(int $codigo, string $mensagem): Response
    {
        return $this->response->withStatus($codigo)->withType('text/plain')
            ->withHeader('Cache-Control', 'private, no-store')->withStringBody($mensagem);
    }

    public function index()
    {
        $this->request->allowMethod(['get']);
        $registros = $this->tabela()->find('doEstabelecimento', estabelecimentoId: $this->estabelecimentoId())
            ->orderBy(['Status.id' => 'ASC'])->all();
        $this->response = $this->response->withHeader('Cache-Control', 'private, no-store');
        $this->set(['registros' => $registros, 'title' => 'Status']);
    }

    public function visualizar($id = null)
    {
        $this->request->allowMethod(['get']);
        $registro = $this->localizar($id);
        if ($registro === null) {
            return $this->texto(404, 'Status não encontrado.');
        }
        $this->response = $this->response->withHeader('Cache-Control', 'private, no-store');
        $this->set(['registro' => $registro, 'title' => 'Visualizar Status']);
    }

    public function novo()
    {
        $this->request->allowMethod(['get', 'post']);
        $registro = $this->tabela()->newEmptyEntity();
        $registro->set('estabelecimento_id', $this->estabelecimentoId());
        if ($this->request->is('post')) {
            if ($this->salvarFormulario($registro)) {
                $this->Flash->success('Status cadastrado com sucesso.');
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error('Verifique os dados e tente novamente.');
        } else {
            $registro->set(['ativar' => true, 'ocupa_horario' => true]);
        }
        $this->set(['registro' => $registro, 'title' => 'Novo Status']);
    }

    public function editar($id = null)
    {
        $this->request->allowMethod(['get', 'patch', 'post', 'put']);
        $registro = $this->localizar($id);
        if ($registro === null) {
            return $this->texto(404, 'Status não encontrado.');
        }
        if ($registro->estabelecimento_id === null) {
            return $this->texto(403, 'Status global não pode ser alterado.');
        }
        if ($this->request->is(['patch', 'post', 'put'])) {
            if ($this->salvarFormulario($registro)) {
                $this->Flash->success('Status atualizado com sucesso.');
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error('Verifique os dados e tente novamente.');
        }
        $this->set(['registro' => $registro, 'title' => 'Editar Status']);
    }

    private function salvarFormulario(Status $registro): bool
    {
        $data = array_intersect_key($this->request->getData(), array_flip(self::CAMPOS));
        foreach (['nome', 'cor'] as $campo) {
            if (isset($data[$campo]) && is_string($data[$campo])) {
                $data[$campo] = trim($data[$campo]);
            }
        }
        $this->tabela()->patchEntity($registro, $data, ['associated' => []]);
        if ($registro->hasErrors()) {
            return false;
        }
        return (bool)$this->tabela()->save($registro, ['associated' => []]);
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $registro = $this->localizar($id);
        if ($registro === null) {
            return $this->texto(404, 'Status não encontrado.');
        }
        if ($registro->estabelecimento_id === null) {
            return $this->texto(403, 'Status global não pode ser excluído.');
        }
        $tabela = $this->tabela();
        $est = $this->estabelecimentoId();
        try {
            // Sem cascata ORM. A FK PostgreSQL decide inclusive em caso de corrida.
            $removidos = $tabela->getConnection()->transactional(fn () => $tabela->deleteAll([
                'id' => $registro->id, 'estabelecimento_id' => $est,
            ]));
        } catch (\Throwable $erro) {
            if (!$this->violacaoFk($erro)) {
                throw $erro;
            }
            return $this->resultadoExclusao(false, self::MENSAGEM_VINCULOS, 409);
        }
        if ($removidos !== 1) {
            return $this->texto(404, 'Status não encontrado.');
        }
        return $this->resultadoExclusao(true, 'Status excluído com sucesso.', 200);
    }

    private function violacaoFk(\Throwable $erro): bool
    {
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            if ((string)$e->getCode() === '23503' || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23503')) {
                return true;
            }
        }
        return false;
    }

    private function resultadoExclusao(bool $success, string $message, int $codigo): Response
    {
        if ($this->request->is('ajax') || ($this->request->accepts('application/json') && !$this->request->accepts('text/html'))) {
            return $this->response->withStatus($codigo)->withType('application/json')
                ->withHeader('Cache-Control', 'private, no-store')
                ->withStringBody(json_encode(compact('success', 'message'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        }
        if ($success) {
            $this->Flash->success($message);
        } else {
            $this->Flash->error($message);
        }
        return $this->redirect(['action' => 'index']);
    }
}
