<?php
declare(strict_types=1);

namespace App\Controller;

use App\Controller\Traits\SearchableTrait;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;

/** @property \App\Model\Table\ConveniosTable $Convenios */
class ConveniosController extends AppController
{
    use SearchableTrait;

    private function estabelecimentoId(): int
    {
        $id = (int)$this->getRequest()->getSession()->read('Auth.Estabelecimento.id');
        if ($id <= 0) {
            throw new ForbiddenException('Selecione um estabelecimento.');
        }
        return $id;
    }

    private function consulta()
    {
        return $this->Convenios->find()->where(['Convenios.estabelecimento_id' => $this->estabelecimentoId()]);
    }

    private function associacoes(bool $apenasProprios = false): array
    {
        $est = $this->estabelecimentoId();
        return [
            'Profissionais' => fn ($q) => $q->where(['Profissionais.estabelecimento_id' => $est, 'Profissionais.tipo' => 1]),
            'Servicos' => fn ($q) => $q->where(['Servicos.estabelecimento_id' => $est]),
            'Periodos' => function ($q) use ($est, $apenasProprios) {
                $q->where(['Periodos.estabelecimento_id' => $est]);
                if ($apenasProprios) {
                    $q->where(['Periodos.profissional_id IS' => null, 'Periodos.servico_id IS' => null, 'Periodos.local_id IS' => null]);
                }
                return $q->orderBy(['Periodos.cadeia_id' => 'ASC', 'Periodos.dia_semana' => 'ASC', 'Periodos.data_hora_inicio' => 'ASC']);
            },
        ];
    }

    public function index()
    {
        $this->request->allowMethod(['get']);
        $convenios = $this->paginate($this->consulta()->contain(['Estabelecimentos']));
        $title = 'Convênios';
        $this->set(compact('convenios', 'title'));
    }

    public function visualizar($id = null)
    {
        $this->request->allowMethod(['get']);
        $convenio = $this->consulta()->where(['Convenios.id' => $id])->contain($this->associacoes())->firstOrFail();
        $title = 'Visualizar Convênio';
        $this->set(compact('convenio', 'title'));
        if ($this->request->is('ajax')) {
            $this->viewBuilder()->disableAutoLayout();
            return $this->render('visualizar_modal');
        }
    }

    public function novo()
    {
        $this->request->allowMethod(['get', 'post']);
        $convenio = $this->Convenios->newEmptyEntity();
        if ($this->request->is('post')) {
            $convenio->set('estabelecimento_id', $this->estabelecimentoId());
            if ($this->salvarFormulario($convenio)) {
                $this->Flash->success(__('Convênio cadastrado com sucesso.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Verifique os dados e tente novamente.'));
        }
        $this->prepararFormulario($convenio, 'Novo Convênio', true);
    }

    public function editar($id = null)
    {
        $this->request->allowMethod(['get', 'patch', 'post', 'put']);
        $convenio = $this->consulta()->where(['Convenios.id' => $id])->contain($this->associacoes(true))->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            if ($this->salvarFormulario($convenio)) {
                $this->Flash->success(__('Convênio atualizado com sucesso.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Verifique os dados e tente novamente.'));
        }
        $this->prepararFormulario($convenio, 'Editar Convênio');
    }

    private function prepararFormulario($convenio, string $title, bool $novo = false): void
    {
        $est = $this->estabelecimentoId();
        $profQuery = $this->Convenios->Profissionais->getTarget()->find('list')
            ->where(['Profissionais.estabelecimento_id' => $est, 'Profissionais.tipo' => 1]);
        $servQuery = $this->Convenios->Servicos->getTarget()->find('list')
            ->where(['Servicos.estabelecimento_id' => $est]);
        if ($novo) {
            $profQuery->limit(200);
            $servQuery->limit(200);
        }
        $profissionais = $profQuery->all();
        $servicos = $servQuery->all();
        $this->set(compact('convenio', 'profissionais', 'servicos', 'title'));
    }

    /** Somente IDs positivos, sem objetos aninhados ou alterações no cadastro relacionado. */
    private function idsValidos(mixed $value): ?array
    {
        if ($value === '' || $value === []) {
            return [];
        }
        if (!is_array($value) || array_keys($value) !== ['_ids']) {
            return null;
        }
        $ids = $value['_ids'];
        if ($ids === '') {
            return [];
        }
        if (!is_array($ids)) {
            return null;
        }
        $validos = [];
        foreach ($ids as $id) {
            if ((!is_int($id) && !is_string($id)) || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                return null;
            }
            $validos[] = (int)$id;
        }
        return array_values(array_unique($validos));
    }

    /** Períodos próprios somente; combinações são preservadas e geridas no fluxo apropriado. */
    private function normalizarPeriodos(mixed $value, $convenio): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $est = $this->estabelecimentoId();
        $periodos = [];
        $vistos = [];
        foreach ($value as $p) {
            if (!is_array($p)) {
                return null;
            }
            foreach (['profissional_id', 'servico_id', 'local_id'] as $campo) {
                if (isset($p[$campo]) && $p[$campo] !== '') {
                    return null;
                }
            }
            if (isset($p['convenio_id']) && $p['convenio_id'] !== '' && (string)$p['convenio_id'] !== (string)$convenio->id) {
                return null;
            }
            $cadeia = $p['cadeia_id'] ?? null;
            if (!in_array($cadeia, [1, 2, 3, '1', '2', '3'], true)) {
                return null;
            }
            $linha = array_intersect_key($p, array_flip(['data_hora_inicio', 'data_hora_fim', 'dia_semana', 'data_personalizada', 'cadeia_id', 'status']));
            $linha['estabelecimento_id'] = $est;
            $linha['profissional_id'] = $linha['servico_id'] = $linha['local_id'] = null;
            if (!empty($p['id'])) {
                $id = filter_var($p['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!$id || $convenio->isNew() || isset($vistos[$id]) || !$this->Convenios->Periodos->exists([
                    'id' => $id, 'estabelecimento_id' => $est, 'convenio_id' => $convenio->id,
                    'profissional_id IS' => null, 'servico_id IS' => null, 'local_id IS' => null,
                    'cadeia_id' => (int)$cadeia,
                ])) {
                    return null;
                }
                $vistos[$id] = true;
                $linha['id'] = $id;
            }
            $periodos[] = $linha;
        }
        return $periodos;
    }

    private function salvarFormulario($convenio): bool
    {
        $raw = $this->request->getData();
        $est = $this->estabelecimentoId();
        $data = array_intersect_key($raw, array_flip(['nome', 'registro_ans', 'cnpj', 'telefone', 'email', 'site', 'ativar', 'habilitar_programacao']));
        $errors = [];
        foreach (['profissionais' => 'Profissionais', 'servicos' => 'Servicos'] as $campo => $alias) {
            if (!array_key_exists($campo, $raw)) {
                continue;
            }
            $ids = $this->idsValidos($raw[$campo]);
            $conditions = [$alias . '.estabelecimento_id' => $est];
            if ($alias === 'Profissionais') {
                $conditions['Profissionais.tipo'] = 1;
            }
            if ($ids === null || ($ids && $this->Convenios->getAssociation($alias)->getTarget()->find()
                ->where($conditions + [$alias . '.id IN' => $ids])->count() !== count($ids))) {
                $errors[$campo] = 'Vínculo inválido.';
            } else {
                $data[$campo] = ['_ids' => $ids];
            }
        }
        if (array_key_exists('periodos', $raw)) {
            $periodos = $this->normalizarPeriodos($raw['periodos'], $convenio);
            if ($periodos === null) {
                $errors['periodos'] = 'Programação inválida.';
            } else {
                $data['periodos'] = $periodos;
            }
        }
        $associadas = ['Profissionais' => ['onlyIds' => true], 'Servicos' => ['onlyIds' => true], 'Periodos'];
        $this->Convenios->patchEntity($convenio, $data, ['associated' => $associadas]);
        foreach ($errors as $campo => $msg) {
            $convenio->setError($campo, $msg);
            $this->Flash->error($msg);
        }
        if ($convenio->hasErrors()) {
            return false;
        }
        $desabilitar = array_key_exists('habilitar_programacao', $data) && !$convenio->habilitar_programacao;
        // Se o campo foi omitido, não há autorização para remover programação.
        try {
            return (bool)$this->Convenios->getConnection()->transactional(function () use ($convenio, $desabilitar) {
                if (!$this->Convenios->save($convenio, ['associated' => ['Profissionais', 'Servicos', 'Periodos']])) {
                    return false;
                }
                if ($desabilitar) {
                    $this->Convenios->limparProgramacaoSemanalPropria($convenio);
                }
                return true;
            });
        } catch (\Throwable $e) {
            // Concorrência: outra requisição pode inserir o mesmo nome após o RulesChecker.
            // A transação já foi revertida. Não mascarar outras violações do banco.
            $unique = false;
            $indice = false;
            for ($erro = $e; $erro !== null; $erro = $erro->getPrevious()) {
                $unique = $unique || (string)$erro->getCode() === '23505'
                    || ($erro instanceof \PDOException && ($erro->errorInfo[0] ?? null) === '23505');
                $indice = $indice || str_contains($erro->getMessage(), 'uk_convenios_est_nome_normalizado');
            }
            if (!$unique || !$indice) {
                throw $e;
            }
            $convenio->setError('nome', __('Já existe um cadastro com este nome.'));
            return false;
        }
    }

    private function json(bool $success, string $message, int $status = 200): Response
    {
        return $this->response->withStatus($status)->withType('application/json')
            ->withStringBody(json_encode(compact('success', 'message'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function querJson(): bool
    {
        return $this->request->is('ajax') || str_contains($this->request->getHeaderLine('Accept'), 'application/json');
    }

    public function desabilitarProgramacao($id = null): Response
    {
        $this->request->allowMethod(['post']);
        $convenio = $this->consulta()->where(['Convenios.id' => $id])->firstOrFail();
        $ok = $this->Convenios->getConnection()->transactional(function () use ($convenio) {
            $convenio->set('habilitar_programacao', false);
            if (!$this->Convenios->save($convenio, ['associated' => []])) {
                return false;
            }
            $this->Convenios->limparProgramacaoSemanalPropria($convenio);
            return true;
        });
        return $this->json((bool)$ok, $ok ? 'Programação desabilitada.' : 'Não foi possível desabilitar a programação.', $ok ? 200 : 409);
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        try {
            $convenio = $this->consulta()->where(['Convenios.id' => $id])->firstOrFail();
        } catch (RecordNotFoundException $e) {
            if ($this->querJson()) {
                return $this->json(false, 'Convênio não encontrado.', 404);
            }
            throw $e;
        }
        try {
            $ok = $this->Convenios->excluirCadastro($convenio);
            $message = $ok ? 'Convênio excluído com sucesso.' : 'Não foi possível excluir o convênio.';
            $status = $ok ? 200 : 409;
        } catch (\Throwable $e) {
            $fk = false;
            for ($erro = $e; $erro !== null; $erro = $erro->getPrevious()) {
                if ((string)$erro->getCode() === '23503' || ($erro instanceof \PDOException && ($erro->errorInfo[0] ?? null) === '23503')) {
                    $fk = true;
                    break;
                }
            }
            if (!$fk) {
                throw $e;
            }
            $ok = false;
            $status = 409;
            $message = 'Este convênio possui vínculos e não pode ser excluído. Você pode desativá-lo.';
        }
        if ($this->querJson()) {
            return $this->json($ok, $message, $status);
        }
        if ($ok) {
            $this->Flash->success($message);
        } else {
            $this->Flash->error($message);
        }
        return $this->redirect(['action' => 'index']);
    }

    public function search2()
    {
        $this->request->allowMethod(['get']);
        $q = $this->request->getQuery('q');
        if ($q !== null && !is_string($q)) {
            throw new BadRequestException('Busca inválida.');
        }
        $associacoes = $this->associacoes();
        unset($associacoes['Periodos']);
        $query = $this->consulta()->contain(['Estabelecimentos']);
        $query->contain($associacoes);
        if ($q !== null && trim($q) !== '') {
            $termo = mb_strtolower(trim($q), 'UTF-8');
            $query->where(['OR' => ['LOWER(Convenios.nome) LIKE' => "%$termo%", 'LOWER(Convenios.cnpj) LIKE' => "%$termo%"]]);
        }
        return $this->response->withType('application/json')->withStringBody(json_encode([
            'data' => $query->orderBy(['Convenios.nome' => 'ASC', 'Convenios.id' => 'ASC'])->limit(50)->all()->toArray(),
        ], JSON_THROW_ON_ERROR));
    }

    public function search()
    {
        $this->request->allowMethod(['get']);
        foreach (['q', 'nome', 'cnpj', 'ativar', 'sort', 'direction', 'page', 'limit', 'estabelecimento_id'] as $campo) {
            $value = $this->request->getQuery($campo);
            if ($value !== null && !is_scalar($value)) {
                throw new BadRequestException('Filtro inválido.');
            }
        }
        $status = $this->request->getQuery('ativar');
        if ($status !== null && !in_array($status, ['', '0', '1', 0, 1], true)) {
            throw new BadRequestException('Status inválido.');
        }
        $allowedFilters = [
            'estabelecimento_id' => ['field' => 'Convenios.estabelecimento_id', 'value' => $this->estabelecimentoId()],
            'q' => ['operator' => 'MULTI_LIKE', 'fields' => ['Convenios.nome', 'Convenios.registro_ans', 'Convenios.cnpj', 'Convenios.telefone', 'Convenios.email']],
            'nome' => ['field' => 'Convenios.nome', 'operator' => 'LIKE'],
            'cnpj' => ['field' => 'Convenios.cnpj', 'operator' => 'LIKE'],
            'ativar' => ['field' => 'Convenios.ativar'],
        ];
        return $this->doAdvancedSearch($this->Convenios, $allowedFilters, ['Convenios.nome' => 'ASC'], ['Estabelecimentos']);
    }
}
