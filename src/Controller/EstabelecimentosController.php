<?php
declare(strict_types=1);

namespace App\Controller;
use App\Controller\Traits\SearchableTrait;

/**
 * Estabelecimentos Controller
 *
 * @property \App\Model\Table\EstabelecimentosTable $Estabelecimentos
 */
class EstabelecimentosController extends AppController
{
    use SearchableTrait;

    /**
     * Search API (used by Vue index)
     */
    public function search()
    {
        $allowedFilters = [
            'q' => [
                'operator' => 'MULTI_LIKE',
                'fields' => [
                    'Estabelecimentos.nome_fantasia',
                    'Estabelecimentos.razao_social',
                    'Estabelecimentos.cpf_cnpj',
                    'Estabelecimentos.email',
                    'Estabelecimentos.telefone',
                    'Contas.cpf_cnpj',
                ]
            ],
            'ativar' => ['field' => 'Estabelecimentos.ativar'],
        ];
        return $this->doAdvancedSearch($this->Estabelecimentos, $allowedFilters, ['Estabelecimentos.nome_fantasia' => 'ASC'], ['Contas']);
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void Renders view
     */
    public function index()
    {
        $query = $this->Estabelecimentos->find()
            ->contain(['Contas', 'Assinaturas']);
        $estabelecimentos = $this->paginate($query);


        

        $this->set(compact('estabelecimentos'));
    }

    /**
     * View method
     *
     * @param string|null $id Estabelecimento id.
     * @return \Cake\Http\Response|null|void Renders view
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $estabelecimento = $this->Estabelecimentos->get($id, contain: ['Contas', 'Assinaturas', 'Extensoes', 'Usuarios', 'Agendamentos', 'Bloqueios', 'Clientes', 'Convenios', 'Locais', 'Periodos', 'Profissionais', 'Servicos', 'Status', 'Whatsapps']);
        $this->set(compact('estabelecimento'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function novo()
    {
        $estabelecimento = $this->Estabelecimentos->newEmptyEntity();
        if ($this->request->is('post')) {
            $estabelecimento = $this->Estabelecimentos->patchEntity($estabelecimento, $this->request->getData());
            if ($this->Estabelecimentos->save($estabelecimento)) {
                $this->Flash->success(__('The estabelecimento has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The estabelecimento could not be saved. Please, try again.'));
        }
        $contas = $this->Estabelecimentos->Contas->find('list', [
            'keyField' => 'id',
            'valueField' => function ($c) {
                return $c->nome . ' (' . $c->cpf_cnpj . ')';
            }
        ])->limit(200)->all();
        
        $assinaturas = $this->Estabelecimentos->Assinaturas->find('list', [
            'keyField' => 'id',
            'valueField' => function ($a) {
                return 'ID: ' . $a->id . ' - ' . ($a->plano ? $a->plano->nome : '') . ' - ' . ($a->conta ? $a->conta->nome : '');
            }
        ])->contain(['Planos', 'Contas'])->limit(200)->all();
        
        $extensoes = $this->Estabelecimentos->Extensoes->find('list', limit: 200)->all();
        $usuarios = $this->Estabelecimentos->Usuarios->find('list', limit: 200)->all();
        $this->set(compact('estabelecimento', 'contas', 'assinaturas', 'extensoes', 'usuarios'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Estabelecimento id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function editar($id = null)
    {
        $estabelecimento = $this->Estabelecimentos->get($id, contain: ['Extensoes', 'Usuarios']);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $estabelecimento = $this->Estabelecimentos->patchEntity($estabelecimento, $this->request->getData());
            if ($this->Estabelecimentos->save($estabelecimento)) {
                $this->Flash->success(__('The estabelecimento has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The estabelecimento could not be saved. Please, try again.'));
        }
        $contas = $this->Estabelecimentos->Contas->find('list', [
            'keyField' => 'id',
            'valueField' => function ($c) {
                return $c->nome . ' (' . $c->cpf_cnpj . ')';
            }
        ])->limit(200)->all();
        
        $assinaturas = $this->Estabelecimentos->Assinaturas->find('list', [
            'keyField' => 'id',
            'valueField' => function ($a) {
                return 'ID: ' . $a->id . ' - ' . ($a->plano ? $a->plano->nome : '') . ' - ' . ($a->conta ? $a->conta->nome : '');
            }
        ])->contain(['Planos', 'Contas'])->limit(200)->all();
        
        $extensoes = $this->Estabelecimentos->Extensoes->find('list', limit: 200)->all();
        $usuarios = $this->Estabelecimentos->Usuarios->find('list', limit: 200)->all();
        $this->set(compact('estabelecimento', 'contas', 'assinaturas', 'extensoes', 'usuarios'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Estabelecimento id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $estabelecimento = $this->Estabelecimentos->get($id);
        if ($this->Estabelecimentos->delete($estabelecimento)) {
            $this->Flash->success(__('The estabelecimento has been deleted.'));
        } else {
            $this->Flash->error(__('The estabelecimento could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /**
     * F03: escolhe ou troca o estabelecimento autorizado da conta autenticada.
     * O POST e protegido pelo middleware CSRF da aplicacao.
     */
    /** Centraliza o contexto F03 de clínica para seleção e primeiro cadastro. */
    private function definirContexto(object $usuario, object $selecionado): void
    {
        $session = $this->request->getSession();
        $session->delete('Auth.Estabelecimento');
        $session->delete('Auth.Assinatura');
        unset($usuario->password);
        $session->write('Auth', $usuario);
        $campos = [
            'id', 'logo', 'nome_fantasia', 'cpf_cnpj', 'logradouro',
            'numero', 'cep', 'complemento', 'telefone', 'celular',
            'telefone_opcional', 'cidade', 'uf', 'retorno_atendimento',
        ];
        $contexto = [];
        foreach ($campos as $campo) {
            $contexto[$campo] = $selecionado->{$campo};
        }
        $session->write('Auth.Estabelecimento', $contexto);
        $session->write('Auth.Assinatura.id', $selecionado->assinatura_id);
        $session->renew();
    }

    /** HOM-001: cadastro inicial fica no domínio de Estabelecimentos. */
    public function primeiroCadastro()
    {
        $this->request->allowMethod(['get', 'post']);
        $usuarioId = (int)$this->request->getAttribute('identity')->getIdentifier();
        $contexto = $this->fetchTable('Contas')->contextoCadastroInicial($usuarioId);
        if ($contexto === null) {
            throw new \Cake\Http\Exception\ForbiddenException('Primeiro acesso não permitido.');
        }
        [, $contaId] = $contexto;
        if ($this->fetchTable('Assinaturas')->ultimaDoCadastroInicial($contaId) === null) {
            return $this->redirect(['controller' => 'Planos', 'action' => 'escolherPlano']);
        }

        $estabelecimento = $this->Estabelecimentos->newEmptyEntity();
        if ($this->request->is('post')) {
            $dados = (array)$this->request->getData();
            $permitidos = ['razao_social', 'nome_fantasia', 'cpf_cnpj', 'email',
                'telefone', 'celular', 'cep', 'logradouro', 'numero', 'complemento',
                'bairro', 'cidade', 'uf'];
            $dados = array_intersect_key($dados, array_flip($permitidos));
            try {
                $novo = $this->Estabelecimentos->criarPrimeiraClinica($usuarioId, $dados);
            } catch (\DomainException $e) {
                throw new \Cake\Http\Exception\ForbiddenException('Primeiro acesso não permitido.');
            } catch (\Throwable $e) {
                // Apenas IDs internos e tipo de falha, sem dados pessoais ou valores do formulario.
                $this->log(sprintf(
                    'HOM-001: falha ao criar primeira clinica; conta_id=%d, usuario_id=%d, excecao=%s',
                    $contaId,
                    $usuarioId,
                    get_class($e)
                ), 'error');
                $this->Flash->error('Não foi possível criar a clínica. Revise os dados.');
                $estabelecimento = $this->Estabelecimentos->newEntity($dados);
                $novo = null;
            }
            if ($novo !== null) {
                $usuario = $this->fetchTable('Usuarios')->get($usuarioId);
                $this->definirContexto($usuario, $novo);
                $this->Flash->success('Estabelecimento cadastrado com sucesso.');
                return $this->redirect('/dashboard');
            }
        }
        $this->viewBuilder()->setLayout('entrada');
        $title = 'Cadastrar primeira clínica';
        $this->set(compact('estabelecimento', 'title'));
    }

    public function selecionar()
    {
        $this->request->allowMethod(['get', 'post']);
        $identity = $this->request->getAttribute('identity');
        if ($identity === null) {
            return $this->redirect(['controller' => 'Usuarios', 'action' => 'login']);
        }

        $userId = (int)$identity->getIdentifier();
        $usuario = $this->fetchTable('Usuarios')->find()
            ->where(['Usuarios.id' => $userId, 'Usuarios.ativar' => true])
            ->firstOrFail();

        // O usuario so pode escolher clinicas ATIVAS, da propria conta e
        // vinculadas explicitamente a ele. Nao confiar no ID enviado no POST.
        $estabelecimentos = $this->Estabelecimentos->find()
            ->innerJoinWith('Usuarios', static fn($q) => $q->where(['Usuarios.id' => $userId]))
            ->where([
                'Estabelecimentos.conta_id' => $usuario->conta_id,
                'Estabelecimentos.ativar' => true,
            ])
            ->orderBy(['Estabelecimentos.nome_fantasia' => 'ASC'])
            ->all()->toList();

        if ($this->request->is('post')) {
            $pedido = filter_var(
                $this->request->getData('estabelecimento_id'),
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $selecionado = null;
            if ($pedido !== false) {
                foreach ($estabelecimentos as $estabelecimento) {
                    if ((int)$estabelecimento->id === $pedido) {
                        $selecionado = $estabelecimento;
                        break;
                    }
                }
            }
            if ($selecionado === null) {
                throw new \Cake\Http\Exception\ForbiddenException('Estabelecimento nao autorizado.');
            }

            $this->definirContexto($usuario, $selecionado);

            return $this->redirect('/dashboard');
        }

        $this->viewBuilder()->setLayout('entrada');
        $title = 'Selecionar estabelecimento';
        $this->set(compact('estabelecimentos', 'title'));
    }

    public function configuracoes()
    {

        if($this->request->getSession()->check('Auth.Estabelecimento.id'))
            $estabelecimento = $this->Estabelecimentos->get($this->request->getSession()->read('Auth.Estabelecimento.id'),
                contain: ['Extensoes',
                                'Usuarios',
                                'Periodos'  => function ($q) {
                                                return $q->where([
                                                    'Periodos.profissional_id IS NULL',
                                                    'Periodos.servico_id IS NULL',
                                                    'Periodos.local_id IS NULL',
                                                    'Periodos.convenio_id IS NULL'
                                                ]);
                                                },
                                'Assinaturas' => ['Planos']]);
        else
            $estabelecimento = $this->Estabelecimentos->newEmptyEntity();




        if ($this->request->is(['patch', 'post', 'put'])) {
            $dadosEstabelecimento   =   $this->request->getData();


            $dadosEstabelecimento["assinatura_id"]  =   $this->request->getSession()->read('Auth.Assinatura.id');
            $dadosEstabelecimento["conta_id"]       =   $this->request->getAttribute('identity')->conta_id;

            if ($this->request->getAttribute('identity')->tipo == 'master')
            $dadosEstabelecimento["usuarios"]["_ids"]   =   [$this->request->getAttribute('identity')->id];



            // Se o usuário marcou "remover foto"
            if (!empty($dadosEstabelecimento['remover_foto'])) {
                if (!empty($estabelecimento->logo)) {
                    $oldFilePath = WWW_ROOT . 'img' . DS . $estabelecimento->logo;
                    if (file_exists($oldFilePath)) {
                        @unlink($oldFilePath);
                    }
                }
                // Define como null no banco
                $dadosEstabelecimento['logo'] = null;
            } else {
                // Caso contrário, trata upload normalmente
                $uploadedFile = $dadosEstabelecimento['logo'] ?? null;

                if ($uploadedFile && $uploadedFile->getError() === UPLOAD_ERR_OK) {
                    $filename = time() . '_' . preg_replace('/\s+/', '_', $uploadedFile->getClientFilename());
                    $uploadPath = WWW_ROOT . 'img' . DS . 'logo' . DS;

                    if (!is_dir($uploadPath)) {
                        if (!mkdir($uploadPath, 0775, true) && !is_dir($uploadPath))
                            throw new \RuntimeException(sprintf('Não foi possível criar o diretório: %s', $uploadPath));
                    }

                    // Remove a foto antiga
                    if (!empty($estabelecimento->logo)) {
                        $oldFilePath = $uploadPath . $estabelecimento->logo;
                        if (file_exists($oldFilePath))
                            @unlink($oldFilePath);
                    }

                    $uploadedFile->moveTo($uploadPath . $filename);
                    $dadosEstabelecimento['logo'] = 'logo/' . $filename;
                } else {
                    // Não marcou remover e não enviou nova foto → mantém antiga
                    unset($dadosEstabelecimento['logo']);
                }
            }

            $estabelecimento = $this->Estabelecimentos->patchEntity($estabelecimento, $dadosEstabelecimento,['associated' => ['Periodos','Usuarios' ]]);

            if ($this->Estabelecimentos->save($estabelecimento)) {
                $this->Flash->success(__('Os dados foram salvos com sucesso.'));

                $this->request->getSession()->write('Estabelecimento.id', $estabelecimento->id);
                return $this->redirect(['action' => 'configuracoes']);
            }
            $this->Flash->error(__('Ocorreu um erro ao tentar salvar os dados do estabelecimento. Por favor, tente novamente.'));
        }

        $title  =   'Configurações do estabelecimento';

        $this->set(compact('estabelecimento', 'title'));
    }
}
