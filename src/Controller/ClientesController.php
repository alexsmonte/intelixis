<?php
declare(strict_types=1);

namespace App\Controller;
use App\Controller\Traits\SearchableTrait;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\ForbiddenException;
use Cake\I18n\Date;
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
        // A listagem é carregada exclusivamente pelo endpoint search via Vue.
        $title = 'Lista de Clientes';
        $this->set(compact('title'));
    }


    /**
     * View method
     *
     * @param string|null $id Cliente id.
     * @return \Cake\Http\Response|null|void Renders view
     */
    public function visualizar($id = null)
    {
        $this->request->allowMethod(['get']);
        $estabelecimentoId = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($estabelecimentoId <= 0) {
            throw new \Cake\Http\Exception\ForbiddenException('Selecione um estabelecimento.');
        }
        $cliente = $this->Clientes->find()
            ->where(['Clientes.id' => $id, 'Clientes.estabelecimento_id' => $estabelecimentoId])
            ->contain([
                'Estabelecimentos',
                'ClientesConvenios.Convenios' => static function ($query) use ($estabelecimentoId) {
                    return $query->where(['Convenios.estabelecimento_id' => $estabelecimentoId]);
                },
            ])
            ->first();
        if ($cliente === null) {
            // Não renderizar uma página de exceção com dados de diagnóstico.
            return $this->response->withStatus(404)->withType('text/plain')
                ->withHeader('Cache-Control', 'private, no-store')
                ->withStringBody('Paciente não encontrado.');
        }
        $this->response = $this->response->withHeader('Cache-Control', 'private, no-store');
        $title = 'Visualizar Paciente';
        $this->set(compact('cliente', 'title'));

        if ($this->request->is('ajax')) {
            $this->viewBuilder()->disableAutoLayout();
            return $this->render('visualizar_modal');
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
        $conveniosIniciais = [];
        if ($this->request->is('post')) {
            $data = $this->request->getData();

            if (array_key_exists('data_nascimento', $data)) {
                $data['data_nascimento'] = $this->normalizarDataNascimento($data['data_nascimento']);
            }
            $data['clientes_convenios'] = $this->normalizarConveniosCliente($data['clientes_convenios'] ?? [], []);
            unset($data['estabelecimento_id'], $data['estabelecimento'], $data['id'], $data['created'], $data['modified']);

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
            $mensagem = $this->mensagemErroCarteira($cliente)
                ?? __('O cliente não pôde ser salvo, verifique os campos destacados e tente novamente.');
            if ($this->request->is('ajax')) {
                return $this->response
                    ->withStatus(422)
                    ->withType('application/json')
                    ->withStringBody(json_encode([
                        'success' => false,
                        'message' => $mensagem,
                        'errors' => $cliente->getErrors(),
                    ], JSON_THROW_ON_ERROR));
            }
            $this->Flash->error($mensagem);
            // Reexibe somente os campos permitidos pelo normalizador, sem IDs de vínculos.
            // Entradas não escalares não devem ser repassadas aos controles Vue.
            foreach ($data['clientes_convenios'] as $linha) {
                $conveniosIniciais[] = array_filter($linha, static fn ($valor): bool => is_scalar($valor) || $valor === null);
            }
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
        $this->set(compact('cliente', 'estabelecimentos', 'convenios', 'title', 'conveniosIniciais'));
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

        // Captura os dados históricos antes de o marshaller modificar a entity.
        $conveniosIniciais = [];
        foreach ($cliente->clientes_convenios ?? [] as $cc) {
            $conveniosIniciais[$cc->id] = [
                'id' => $cc->id,
                'convenio_id' => $cc->convenio_id,
                'convenio_nome' => $cc->convenio->nome ?? '',
                'numero_carteirinha' => $cc->numero_carteirinha,
                'nome_titular' => $cc->nome_titular,
                'cpf_titular' => $cc->cpf_titular,
                'is_titular' => $cc->is_titular ? 1 : 0,
                'grau_dependencia' => $cc->grau_dependencia,
                'plano' => $cc->plano,
                'data_inicio' => $cc->data_inicio ? $cc->data_inicio->format('Y-m-d') : '',
                'data_validade' => $cc->data_validade ? $cc->data_validade->format('Y-m-d') : '',
                'acomodacao' => $cc->acomodacao,
                'abrangencia' => $cc->abrangencia,
                'status' => $cc->status,
                'observacoes' => $cc->observacoes,
            ];
        }

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();

            if (array_key_exists('data_nascimento', $data)) {
                $data['data_nascimento'] = $this->normalizarDataNascimento($data['data_nascimento']);
            }
            $data['clientes_convenios'] = $this->normalizarConveniosCliente(
                $data['clientes_convenios'] ?? [],
                $cliente->clientes_convenios ?? []
            );
            unset($data['estabelecimento_id'], $data['estabelecimento'], $data['id'], $data['created'], $data['modified']);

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
            $this->Flash->error($this->mensagemErroCarteira($cliente)
                ?? __('O cliente não pôde ser atualizado, verifique os campos destacados e tente novamente.'));

            // Os IDs e status já foram verificados pelo normalizador. Os valores
            // inválidos de novas carteiras são mantidos apenas para reexibição.
            $novas = [];
            foreach ($data['clientes_convenios'] as $linha) {
                if (isset($linha['id'])) {
                    $conveniosIniciais[$linha['id']]['status'] = $linha['status'];
                } else {
                    $novas[] = array_filter($linha, static fn ($valor): bool => is_scalar($valor) || $valor === null);
                }
            }
            $conveniosIniciais = array_merge(array_values($conveniosIniciais), $novas);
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
        $conveniosIniciais = array_values($conveniosIniciais);
        $this->set(compact('cliente', 'estabelecimentos', 'convenios', 'title', 'conveniosIniciais'));
    }

    /** As carteiras são editadas em um componente Vue; apresentar o erro também no Flash. */
    private function mensagemErroCarteira(\App\Model\Entity\Cliente $cliente): ?string
    {
        $erros = $cliente->getErrors()['clientes_convenios'] ?? [];
        $mensagem = null;
        array_walk_recursive($erros, static function ($erro) use (&$mensagem): void {
            if ($mensagem === null && is_string($erro) && $erro !== '') {
                $mensagem = $erro;
            }
        });
        return $mensagem;
    }

    /** Aceita apenas datas de calendário, no formato ISO ou brasileiro. */
    private function normalizarDataNascimento(mixed $valor): ?Date
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (!is_string($valor)) {
            throw new BadRequestException('Informe uma data de nascimento válida.');
        }

        $valor = trim($valor);
        if ($valor === '') {
            return null;
        }
        if (preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $valor, $partes)) {
            [, $ano, $mes, $dia] = $partes;
        } elseif (preg_match('/\A([0-9]{2})\/([0-9]{2})\/([0-9]{4})\z/', $valor, $partes)) {
            [, $dia, $mes, $ano] = $partes;
        } else {
            throw new BadRequestException('Informe uma data de nascimento válida.');
        }
        if (!checkdate((int)$mes, (int)$dia, (int)$ano)) {
            throw new BadRequestException('Informe uma data de nascimento válida.');
        }

        return new Date(sprintf('%04d-%02d-%02d', (int)$ano, (int)$mes, (int)$dia));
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
        try {
            return $this->persistirClienteComFoto($cliente, $jpeg, $remover);
        } catch (\Throwable $erro) {
            // A UNIQUE protege também a corrida entre a verificação do ORM e o INSERT/UPDATE.
            for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
                $estado = (string)$e->getCode() === '23505'
                    || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23505');
                if ($estado && str_contains($e->getMessage(), 'uq_clientes_estabelecimento_documento')) {
                    $cliente->setError('documento', ['unique' => __('Já existe um cadastro com este documento.')]);
                    return false;
                }
                if ($estado && str_contains($e->getMessage(), 'uk_cc_cliente_conv_carteirinha')) {
                    $cliente->setError('clientes_convenios', ['unique' => __('Já existe uma carteirinha com este número para o convênio.')]);
                    return false;
                }
            }
            throw $erro;
        }
    }

    private function persistirClienteComFoto(\App\Model\Entity\Cliente $cliente, ?string $jpeg, bool $remover): bool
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
        $limpezaPendente = false;
        try {
            $excluido = $this->excluirCadastroComFoto($cliente, $limpezaPendente);
        } catch (\Throwable $erro) {
            if (!$this->violacaoFkExclusao($erro)) {
                throw $erro;
            }
            $mensagem = __('Este paciente possui vínculos e não pode ser excluído.');
            if ($this->request->is('ajax')) {
                return $this->respostaExclusao(false, $mensagem, 409);
            }
            $this->Flash->error($mensagem);
            return $this->redirect(['action' => 'index']);
        }

        if (!$excluido) {
            throw new NotFoundException();
        }
        $mensagem = $limpezaPendente
            ? __('O cliente foi excluído, mas a limpeza da fotografia precisa de revisão.')
            : __('O cliente foi excluído com sucesso.');
        if ($this->request->is('ajax')) {
            return $this->respostaExclusao(true, $mensagem, 200);
        }
        $this->Flash->success($mensagem);
        return $this->redirect(['action' => 'index']);
    }

    /** Coordena a exclusão do cadastro e do avatar, sem apagar outros arquivos. */
    private function excluirCadastroComFoto(\App\Model\Entity\Cliente $cliente, bool &$limpezaPendente): bool
    {
        $db = $this->Clientes->getConnection();
        $path = $backup = null;
        $movido = false;
        $limpezaPendente = false;
        try {
            $resultado = $db->transactional(function () use ($cliente, &$path, &$backup, &$movido): bool {
                // O DELETE bloqueia a linha e o PostgreSQL verifica os vínculos antes de tocar no disco.
                if (!$this->Clientes->excluirCadastro($cliente)) {
                    return false;
                }
                $dir = $this->diretorioFotoCliente($cliente->id);
                $path = $dir . DS . 'avatar.jpg';
                $base = dirname($dir, 3);
                // Nunca seguir links em storage/clientes/{id}/imagens ou no próprio avatar.
                foreach ([$base, dirname($dir, 2), dirname($dir), $dir] as $parte) {
                    clearstatcache(true, $parte);
                    if (is_link($parte) || (file_exists($parte) && !is_dir($parte))) {
                        throw new \RuntimeException('Caminho da fotografia inválido.');
                    }
                    if (!file_exists($parte)) {
                        return true;
                    }
                    if (!is_executable($parte)) {
                        throw new \RuntimeException('Não foi possível acessar o diretório da fotografia.');
                    }
                }
                clearstatcache(true, $path);
                if (is_link($path) || (file_exists($path) && !is_file($path))) {
                    throw new \RuntimeException('Caminho da fotografia inválido.');
                }
                if (!file_exists($path)) {
                    return true;
                }
                // A flag foto não é usada: um avatar residual também deve ser removido.
                $backup = $this->arquivoTemporarioFoto($dir);
                if (!@rename($path, $backup)) {
                    throw new \RuntimeException('Não foi possível remover a fotografia.');
                }
                $movido = true;
                return true;
            });
            if ($resultado === false && $movido) {
                throw new \RuntimeException('Transação de exclusão rejeitada.');
            }
        } catch (\Throwable $erro) {
            if ($movido) {
                if (!@rename($backup, $path)) {
                    // Preserva a cópia para recuperação manual, sem expor o caminho na resposta.
                    \Cake\Log\Log::error('Falha ao restaurar fotografia após exclusão do cliente ID ' . $cliente->id);
                }
            } elseif ($backup !== null && !@unlink($backup)) {
                \Cake\Log\Log::error('Falha ao limpar arquivo temporário de fotografia do cliente ID ' . $cliente->id);
            }
            throw $erro;
        }
        // Só descarta a cópia depois de a transação de exclusão ser confirmada.
        if ($movido && !@unlink($backup)) {
            $limpezaPendente = true;
            \Cake\Log\Log::error('Limpeza de fotografia pendente após exclusão do cliente ID ' . $cliente->id);
        }
        return (bool)$resultado;
    }

    private function violacaoFkExclusao(\Throwable $erro): bool
    {
        for ($e = $erro; $e !== null; $e = $e->getPrevious()) {
            if ((string)$e->getCode() === '23503'
                || ($e instanceof \PDOException && ($e->errorInfo[0] ?? null) === '23503')) {
                return true;
            }
        }
        return false;
    }

    private function respostaExclusao(bool $sucesso, string $mensagem, int $status): \Cake\Http\Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody(json_encode([
                'success' => $sucesso,
                'message' => $mensagem,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    use SearchableTrait;

    public function search()
    {
        $this->request->allowMethod(['get']);
        $estabelecimentoId = (int)$this->request->getSession()->read('Auth.Estabelecimento.id');
        if ($estabelecimentoId <= 0) {
            throw new ForbiddenException('Selecione um estabelecimento.');
        }

        $filtros = [];
        foreach (['q', 'nome', 'documento', 'email', 'sort', 'direction', 'page', 'limit'] as $campo) {
            $valor = $this->request->getQuery($campo);
            if ($valor !== null && !is_scalar($valor)) {
                return $this->response->withStatus(400)->withType('application/json')
                    ->withStringBody(json_encode(['error' => 'Filtro inválido.'], JSON_THROW_ON_ERROR));
            }
            if ($valor !== null) {
                $filtros[$campo] = (string)$valor;
            }
        }

        $query = $this->Clientes->find('listagem', estabelecimentoId: $estabelecimentoId, filtros: $filtros);
        $total = $query->count();
        $page = max(1, (int)($filtros['page'] ?? 1));
        $limit = max(1, min(100, (int)($filtros['limit'] ?? 50)));
        $pageCount = max(1, (int)ceil($total / $limit));
        $results = [];
        if ($total > 0 && $page <= $pageCount) {
            // Preservar a associação já presente no contrato JSON.
            $results = $query->contain(['Estabelecimentos'])
                ->limit($limit)->offset(($page - 1) * $limit)->all()->toArray();
        }

        return $this->response->withType('application/json')
            ->withHeader('Cache-Control', 'private, no-store')
            ->withStringBody(json_encode([
                'data' => $results,
                'paginator' => [
                    'page' => $page,
                    'limit' => $limit,
                    'count' => count($results),
                    'total' => $total,
                    'pageCount' => $pageCount,
                ],
            ], JSON_THROW_ON_ERROR));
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
            ->select(['Clientes.id', 'Clientes.nome', 'Clientes.nome_social'])
            ->where([
                'Clientes.estabelecimento_id' => $estabelecimentoId,
                'OR' => [
                    'Clientes.nome LIKE' => "%{$termo}%",
                    'Clientes.nome_social LIKE' => "%{$termo}%",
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
                'label' => $cliente->nome_exibicao,
                'aniversario' => false,
            ];
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode($resultado, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

}
