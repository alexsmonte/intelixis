<?php
declare(strict_types=1);

namespace App\Controller;
use App\Controller\Traits\SearchableTrait;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\I18n\FrozenDate;
/**
 * Clientes Controller
 *
 * @property \App\Model\Table\ClientesTable $Clientes
 */
class ClientesController extends AppController
{
    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void Renders view
     */
    public function index()
    {
        $estabelecimentoIdAtual = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($estabelecimentoIdAtual <= 0) {
            throw new \Cake\Http\Exception\ForbiddenException('Selecione um estabelecimento.');
        }
        $query = $this->Clientes->find()
            ->where(['estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')])
            ->contain(['Estabelecimentos']);

        // pega o parâmetro do GET
        $estabelecimentoId = $this->request->getQuery('estabelecimento_id');
        if (!empty($estabelecimentoId)) {
            $query->where(['Clientes.estabelecimento_id' => $estabelecimentoId]);
        }

        $clientes = $this->paginate($query);

        // lista de estabelecimentos para o select
        $estabelecimentos = $this->Clientes->Estabelecimentos
            ->find('list', ['keyField' => 'id', 'valueField' => 'nome_fantasia'])
            ->where(['Estabelecimentos.id' => $estabelecimentoIdAtual])
            ->order(['nome_fantasia' => 'ASC'])
            ->all();
        $title = 'Lista de Clientes'; // defina o título
        $this->set(compact('clientes', 'estabelecimentos', 'estabelecimentoId', 'title'));
    }


    /**
     * View method
     *
     * @param string|null $id Cliente id.
     * @return \Cake\Http\Response|null|void Renders view
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function visualizar($id = null)
    {
        $estabelecimentoId = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($estabelecimentoId <= 0) {
            throw new \Cake\Http\Exception\ForbiddenException('Selecione um estabelecimento.');
        }
        $cliente = $this->Clientes->find()
            ->where(['Clientes.id' => $id, 'Clientes.estabelecimento_id' => $estabelecimentoId])
            ->contain(['Estabelecimentos'])
            ->firstOrFail();
        $this->set(compact('cliente'));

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
        $cliente = $this->Clientes->newEmptyEntity();
        if ($this->request->is('post')) {
            $data = $this->request->getData();

            if (!empty($data['data_nascimento'])) {
                $data['data_nascimento'] = new FrozenDate($data['data_nascimento']);
            }
            $data['clientes_convenios'] = $this->normalizarConveniosCliente($data['clientes_convenios'] ?? [], []);
            unset($data['estabelecimento_id'], $data['estabelecimento'], $data['id']);

            $foto = $this->prepararFotoCliente($data['foto_base64'] ?? null);
            unset($data['foto'], $data['foto_base64'], $data['foto_remover']);
            $cliente = $this->Clientes->patchEntity($cliente, $data, ['associated' => ['ClientesConvenios']]);
            $cliente->estabelecimento_id = $this->getRequest()->getSession()->read('Auth.Estabelecimento.id');
            $cliente->foto = false;

            if ($this->salvarClienteComFoto($cliente, $foto, false)) {

                if ($this->request->is('ajax')) {
                    return $this->response
                        ->withType('application/json')
                        ->withStringBody(json_encode([
                            'success' => true,
                            'message' => 'Cliente cadastrado com sucesso!',
                            'data' => $cliente
                        ]));
                }
                $this->Flash->success(__('Cliente cadastrado com sucesso.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('O cliente não pôde ser salvo, verifique os campos destacados e tente novamente.'));
        }

        $estabelecimentos = $this->Clientes->Estabelecimentos->find('list', limit: 200)
            ->where(['Estabelecimentos.id' => $this->request->getSession()->read('Auth.Estabelecimento.id')])->all();
        $convenios = $this->Clientes->ClientesConvenios->Convenios
            ->find('list', keyField: 'id', valueField: 'nome')
            ->where([
                'Convenios.ativar' => true,
                'Convenios.estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id'),
            ])
            ->orderBy(['Convenios.nome' => 'ASC'])
            ->all();
        $title = 'Cadastrar Cliente';
        $this->set(compact('cliente', 'estabelecimentos', 'convenios', 'title'));
    }


    /**
     * Edit method
     *
     * @param string|null $id Cliente id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function editar($id = null)
    {
        $cliente = $this->Clientes->find()
            ->where([
                'Clientes.id' => $id,
                'Clientes.estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id'),
            ])
            ->contain(['ClientesConvenios.Convenios'])
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();

            if (!empty($data['data_nascimento'])) {
                $data['data_nascimento'] = new FrozenDate($data['data_nascimento']);
            }
            $data['clientes_convenios'] = $this->normalizarConveniosCliente(
                $data['clientes_convenios'] ?? [],
                $cliente->clientes_convenios ?? []
            );
            unset($data['estabelecimento_id'], $data['estabelecimento'], $data['id']);

            $foto = $this->prepararFotoCliente($data['foto_base64'] ?? null);
            $remover = in_array($data['foto_remover'] ?? null, ['1', 1, true], true);
            if ($remover && $foto !== null) {
                throw new BadRequestException('Escolha entre remover ou substituir a fotografia.');
            }
            unset($data['foto'], $data['foto_base64'], $data['foto_remover']);
            $cliente = $this->Clientes->patchEntity($cliente, $data, ['associated' => ['ClientesConvenios']]);

            if ($this->salvarClienteComFoto($cliente, $foto, $remover)) {
                $this->Flash->success(__('Cliente atualizado com sucesso.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('O cliente não pôde ser atualizado, verifique os campos destacados e tente novamente.'));
        }

        $estabelecimentos = $this->Clientes->Estabelecimentos->find('list', limit: 200)
            ->where(['Estabelecimentos.id' => $this->request->getSession()->read('Auth.Estabelecimento.id')])->all();
        $convenios = $this->Clientes->ClientesConvenios->Convenios
            ->find('list', keyField: 'id', valueField: 'nome')
            ->where([
                'Convenios.ativar' => true,
                'Convenios.estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id'),
            ])
            ->orderBy(['Convenios.nome' => 'ASC'])
            ->all();
        $title = 'Editar Cliente';
        $this->set(compact('cliente', 'estabelecimentos', 'convenios', 'title'));
    }

    /**
     * Vínculos existentes preservam os dados originais. Apenas o status pode mudar.
     * Ausência de uma linha não implica exclusão ou cancelamento.
     */
    private function normalizarConveniosCliente(mixed $linhas, array $existentes): array
    {
        $estabelecimentoId = $this->getRequest()->getSession()->read('Auth.Estabelecimento.id');
        if (!$estabelecimentoId) {
            throw new ForbiddenException('Selecione um estabelecimento.');
        }
        if (!is_array($linhas)) {
            throw new BadRequestException('Convênios inválidos.');
        }

        $porId = [];
        foreach ($existentes as $existente) {
            $porId[$existente->id] = $existente;
        }
        $vistos = [];
        $resultado = [];
        $camposNovos = array_flip([
            'convenio_id', 'numero_carteirinha', 'nome_titular', 'cpf_titular',
            'is_titular', 'grau_dependencia', 'plano', 'data_inicio', 'data_validade',
            'acomodacao', 'abrangencia', 'status', 'observacoes',
        ]);
        foreach ($linhas as $linha) {
            if (!is_array($linha)) {
                throw new BadRequestException('Convênio inválido.');
            }
            $status = $linha['status'] ?? 'ATIVO';
            if (!in_array($status, ['ATIVO', 'SUSPENSO', 'CANCELADO'], true)) {
                throw new BadRequestException('Status de convênio inválido.');
            }
            if (isset($linha['id']) && $linha['id'] !== '') {
                $id = filter_var($linha['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($id === false || !isset($porId[$id]) || isset($vistos[$id])) {
                    throw new BadRequestException('Vínculo de convênio inválido.');
                }
                $vistos[$id] = true;
                $status = $linha['status'] ?? $porId[$id]->status;
                if ($status === 'ATIVO' && $porId[$id]->status !== 'ATIVO') {
                    $this->validarConvenioDisponivel($porId[$id]->convenio_id, $estabelecimentoId);
                }
                $resultado[] = ['id' => $id, 'status' => $status];
                continue;
            }
            $novo = array_intersect_key($linha, $camposNovos);
            $this->validarConvenioDisponivel($novo['convenio_id'] ?? null, $estabelecimentoId);
            $novo['status'] = $status;
            $resultado[] = $novo;
        }

        return $resultado;
    }

    private function validarConvenioDisponivel(mixed $id, mixed $estabelecimentoId): void
    {
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || !$this->Clientes->ClientesConvenios->Convenios->exists([
            'Convenios.id' => $id,
            'Convenios.estabelecimento_id' => $estabelecimentoId,
            'Convenios.ativar' => true,
        ])) {
            throw new BadRequestException('Convênio indisponível para este estabelecimento.');
        }
    }

    /**
     * Serve a foto de avatar do cliente a partir do storage protegido.
     */
    public function foto($id = null)
    {
        $this->request->allowMethod(['get']);
        if (!$this->getRequest()->getSession()->read('Auth.Estabelecimento.id')) {
            throw new ForbiddenException('Selecione um estabelecimento.');
        }

        $cliente = $this->Clientes->find()
            ->where([
                'Clientes.id' => $id,
                'Clientes.estabelecimento_id' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id'),
                'Clientes.foto' => true,
            ])
            ->firstOrFail();

        $path = $this->diretorioFotoCliente($cliente->id) . DS . 'avatar.jpg';

        if (!is_file($path) || !is_readable($path) || is_link($path)) {
            throw new NotFoundException();
        }
        $info = @getimagesize($path);
        $mime = $info['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new NotFoundException();
        }

        return $this->response->withFile($path, ['download' => false])
            ->withHeader('Content-Type', $mime)
            ->withHeader('Cache-Control', 'private, no-store, max-age=0')
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Permite redirecionar arquivos de fotografia exclusivamente em testes CLI.
     * Nunca aceita este override no servidor web ou fora de intelixis_test.
     */
    private function diretorioFotoCliente(int|string $clienteId): string
    {
        $base = ROOT . DS . 'storage';
        $teste = \Cake\Core\Configure::read('Intelixis.testPhotoStorageRoot');
        if ($teste !== null) {
            $temporarios = realpath(sys_get_temp_dir());
            $caminho = is_string($teste) ? realpath($teste) : false;
            if (PHP_SAPI !== 'cli'
                || ($this->Clientes->getConnection()
                    ->execute('SELECT current_database() AS banco')
                    ->fetch('assoc')['banco'] ?? null) !== 'intelixis_test'
                || $temporarios === false || $caminho === false
                || !str_starts_with($caminho, $temporarios . DS . 'intelixis-fotos-teste-')) {
                throw new \RuntimeException('Armazenamento de fotografias de teste fora do ambiente autorizado.');
            }
            $base = $caminho;
        }
        return $base . DS . 'clientes' . DS . $clienteId . DS . 'imagens';
    }

    /** Valida e recodifica a imagem antes de qualquer alteracao no banco/disco. */
    private function prepararFotoCliente(mixed $entrada): ?string
    {
        if ($entrada === null || $entrada === '') {
            return null;
        }
        $limite = 5 * 1024 * 1024;
        if (!is_string($entrada) || strlen($entrada) > 4 * (int)ceil($limite / 3) + 64
            || !preg_match('~\Adata:(image/(?:jpeg|png|webp));base64,~', $entrada, $m)) {
            throw new BadRequestException('Fotografia inválida ou acima de 5 MiB.');
        }
        $payload = substr($entrada, strlen($m[0]));
        $bytes = base64_decode($payload, true);
        if ($bytes === false || $bytes === '' || strlen($bytes) > $limite || base64_encode($bytes) !== $payload) {
            throw new BadRequestException('Conteúdo da fotografia inválido.');
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || ($info['mime'] ?? '') !== $m[1] || $info[0] < 1 || $info[1] < 1
            || $info[0] > 4096 || $info[1] > 4096 || $info[0] * $info[1] > 12000000) {
            throw new BadRequestException('Formato ou dimensões da fotografia inválidos.');
        }
        if (!function_exists('imagecreatefromstring')) {
            throw new \RuntimeException('Extensão GD indisponível no PHP.');
        }
        $imagem = @imagecreatefromstring($bytes);
        if ($imagem === false) {
            throw new BadRequestException('Não foi possível decodificar a fotografia.');
        }
        $proporcao = min(1, 1024 / max($info[0], $info[1]));
        $largura = max(1, (int)round($info[0] * $proporcao));
        $altura = max(1, (int)round($info[1] * $proporcao));
        $destino = imagecreatetruecolor($largura, $altura);
        if (!$destino) {
            throw new \RuntimeException('Falha ao preparar a fotografia.');
        }
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        if (!imagecopyresampled($destino, $imagem, 0, 0, 0, 0, $largura, $altura, $info[0], $info[1])) {
            throw new \RuntimeException('Falha ao redimensionar a fotografia.');
        }
        ob_start();
        try {
            $ok = imagejpeg($destino, null, 85);
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$ok || !is_string($jpeg) || $jpeg === '') {
            throw new \RuntimeException('Falha ao codificar a fotografia.');
        }
        return $jpeg;
    }

    /**
     * Grava cadastro e arquivo na mesma operacao logica. O rollback do arquivo
     * usa copia de seguranca local; nao altera o arquivo se o save for rejeitado.
     */
    private function salvarClienteComFoto(\App\Model\Entity\Cliente $cliente, ?string $jpeg, bool $remover): bool
    {
        if ($jpeg === null && !$remover) {
            return (bool)$this->Clientes->save($cliente, ['associated' => ['ClientesConvenios']]);
        }
        $db = $this->Clientes->getConnection();
        $path = $backup = $temporario = null;
        $alterado = false;
        try {
            $resultado = $db->transactional(function () use ($db, $cliente, $jpeg, $remover, &$path, &$backup, &$temporario, &$alterado) {
                if (!$cliente->isNew()) {
                    // Serializa alteracoes de foto do mesmo cliente.
                    $linha = $db->execute('SELECT id FROM clientes WHERE id = :id AND estabelecimento_id = :est FOR UPDATE',
                        ['id' => $cliente->id, 'est' => $cliente->estabelecimento_id])->fetch('assoc');
                    if (!$linha) {
                        throw new NotFoundException();
                    }
                }
                $cliente->foto = $jpeg !== null;
                if (!$this->Clientes->save($cliente, ['associated' => ['ClientesConvenios']])) {
                    return false;
                }
                $dir = $this->diretorioFotoCliente($cliente->id);
                $path = $dir . DS . 'avatar.jpg';
                if (is_link($path)) {
                    throw new \RuntimeException('Caminho da fotografia inválido.');
                }
                if ($remover && !file_exists($path)) {
                    return true;
                }
                if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
                    throw new \RuntimeException('Não foi possível criar o diretório da fotografia.');
                }
                if (file_exists($path)) {
                    $backup = $this->arquivoTemporarioFoto($dir);
                    if (!is_file($path) || !@copy($path, $backup)) {
                        throw new \RuntimeException('Não foi possível preservar a fotografia anterior.');
                    }
                }
                if ($jpeg !== null) {
                    $temporario = $this->arquivoTemporarioFoto($dir);
                    if (@file_put_contents($temporario, $jpeg) !== strlen($jpeg) || !@rename($temporario, $path)) {
                        throw new \RuntimeException('Não foi possível gravar a fotografia.');
                    }
                    $temporario = null;
                } elseif (!@unlink($path)) {
                    throw new \RuntimeException('Não foi possível remover a fotografia.');
                }
                $alterado = true;
                return true;
            });
            if ($resultado === false && $alterado) {
                throw new \RuntimeException('Transação da fotografia rejeitada.');
            }
        } catch (\Throwable $erro) {
            if ($alterado && $path !== null) {
                $restaurado = $backup !== null ? @rename($backup, $path) : @unlink($path);
                if (!$restaurado) {
                    // Mantem backup para recuperacao manual em caso de falha de disco.
                    \Cake\Log\Log::error('Falha ao restaurar fotografia do cliente ID ' . $cliente->id);
                    $backup = null;
                }
            }
            \Cake\Log\Log::error('Falha na operação de fotografia do cliente. Classe: ' . get_class($erro));
            throw $erro;
        } finally {
            foreach ([$backup, $temporario] as $arquivo) {
                if ($arquivo !== null && is_file($arquivo)) {
                    @unlink($arquivo);
                }
            }
        }
        return (bool)$resultado;
    }

    private function arquivoTemporarioFoto(string $dir): string
    {
        $arquivo = @tempnam($dir, '.foto-');
        if ($arquivo === false || realpath(dirname($arquivo)) !== realpath($dir)) {
            if (is_string($arquivo)) {
                @unlink($arquivo);
            }
            throw new \RuntimeException('Não foi possível preparar o arquivo da fotografia.');
        }
        return $arquivo;
    }

    /**
     * Delete method
     *
     * @param string|null $id Cliente id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $estabelecimentoId = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($estabelecimentoId <= 0) {
            throw new \Cake\Http\Exception\ForbiddenException('Selecione um estabelecimento.');
        }
        $cliente = $this->Clientes->find()
            ->where(['Clientes.id' => $id, 'Clientes.estabelecimento_id' => $estabelecimentoId])
            ->firstOrFail();
        if ($this->Clientes->delete($cliente)) {
            $this->Flash->success(__('O cliente foi excluído com sucesso.'));
        } else {
            $this->Flash->error(__('Houe um erro ao tentar excluir o cliente. Por favor, tente novamente.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    use SearchableTrait;

    public function search()
    {
        if (!(int)$this->request->getSession()->read('Auth.Estabelecimento.id')) {
            throw new \Cake\Http\Exception\ForbiddenException('Selecione um estabelecimento.');
        }
        // O trait aplica o value fixo do estabelecimento independentemente da query string.
        $allowedFilters = [
            'estabelecimento_id' => ['field' => 'Clientes.estabelecimento_id', 'value' => $this->getRequest()->getSession()->read('Auth.Estabelecimento.id')],
            'q' => [
                'operator' => 'MULTI_LIKE',
                'fields' => [
                    'Clientes.nome',
                    'Clientes.documento',
                    'Clientes.email'
                ]
            ],
            'nome' => ['field' => 'Clientes.nome', 'operator' => 'LIKE'],
            'documento' => ['field' => 'Clientes.documento', 'operator' => 'LIKE'],
            'email' => ['field' => 'Clientes.email', 'operator' => 'LIKE'],

        ];
        return $this->doAdvancedSearch($this->Clientes, $allowedFilters, ['Clientes.nome' => 'ASC'], ['Estabelecimentos']);

    }


    public function localizar()
    {
        $this->request->allowMethod(['get']);

        // O estabelecimento e obrigatorio em TODAS as pesquisas, mesmo sem termo.
        $estabelecimentoId = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($estabelecimentoId <= 0) {
            return $this->response->withStatus(403)->withType('application/json')
                ->withStringBody(json_encode(['error' => 'Estabelecimento nao selecionado']));
        }

        $termo = $this->request->getQuery('termo', '');
        if (!is_string($termo) || trim($termo) === '') {
            // Nunca listar os primeiros pacientes de outras clinicas por omissao.
            return $this->response->withType('application/json')->withStringBody('[]');
        }

        $termo = trim($termo);
        $clientes = $this->Clientes->find()
            ->select(['Clientes.id', 'Clientes.nome'])
            ->where([
                'Clientes.estabelecimento_id' => $estabelecimentoId,
                'OR' => [
                    'Clientes.nome LIKE' => "%{$termo}%",
                    'Clientes.documento LIKE' => "%{$termo}%",
                    'Clientes.email LIKE' => "%{$termo}%",
                    'Clientes.telefone LIKE' => "%{$termo}%",
                    'Clientes.celular LIKE' => "%{$termo}%",
                ],
            ])
            ->orderBy(['Clientes.nome' => 'ASC'])
            ->limit(5)
            ->all();

        $resultado = [];
        foreach ($clientes as $cliente) {
            $resultado[] = [
                'id' => $cliente->id,
                'label' => trim((string)$cliente->nome),
                'aniversario' => false,
            ];
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

}
