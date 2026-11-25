<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     0.2.9
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App\Controller;

use Cake\Controller\Controller;
use Cake\View\JsonView;
/**
 * Application Controller
 *
 * Add your application-wide methods in the class below, your controllers
 * will inherit them.
 *
 * @link https://book.cakephp.org/5/en/controllers.html#the-app-controller
 */
class AppController extends Controller
{
    public function viewClasses(): array
    {
        return [
            'json' => JsonView::class,
        ];
    }
    /**
     * Initialization hook method.
     *
     * Use this method to add common initialization code like loading components.
     *
     * e.g. `$this->loadComponent('FormProtection');`
     *
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();

        $this->loadComponent('Flash');
        $this->loadComponent('Authentication.Authentication');


        /*
         * Enable the following component for recommended CakePHP form protection settings.
         * see https://book.cakephp.org/5/en/controllers/components/form-protection.html
         */
        //$this->loadComponent('FormProtection');
    }

    public function beforeFilter(\Cake\Event\EventInterface $event): void
    {
        parent::beforeFilter($event);

        // F04-CONTEXTO-AUTENTICADO: verificacao por requisicao.
        // A identidade armazenada na sessao nao substitui o estado atual no banco.
        $controller = (string)$this->request->getParam('controller');
        $action = (string)$this->request->getParam('action');
        if ($controller === 'Usuarios' && in_array($action, ['login', 'logout'], true)) {
            return;
        }

        $identity = $this->request->getAttribute('identity');
        if ($identity === null) {
            // O AuthenticationComponent continua responsavel pela rota de login.
            return;
        }

        $userId = (int)$identity->getIdentifier();
        $session = $this->request->getSession();
        $usuario = $userId > 0
            ? $this->fetchTable('Usuarios')->find()
                ->select(['Usuarios.id', 'Usuarios.conta_id', 'Usuarios.ativar', 'Usuarios.tipo'])
                ->where(['Usuarios.id' => $userId])
                ->first()
            : null;

        if ($usuario === null || !(bool)$usuario->ativar ||
            ($session->check('Auth.id') && (int)$session->read('Auth.id') !== $userId)) {
            // AUTH-008: revoga imediatamente identidade e contexto anteriores.
            $this->Authentication->logout();
            $session->destroy();
            $event->setResult($this->redirect('/usuarios/login'));
            return;
        }

        // HOM001-PRIMEIRO-ACESSO: somente master em conta inteiramente nova.
        // A checagem usa o banco em cada requisicao e nao altera a regra F03
        // de que funcionarios precisam de vinculo explicito com uma clinica.
        $masterSemClinica = $usuario->tipo === 'master' &&
            !$this->fetchTable('Estabelecimentos')->exists([
                'Estabelecimentos.conta_id' => (int)$usuario->conta_id,
            ]);

        // HOM001: reaproveita os controllers de Planos, Assinaturas e Estabelecimentos.
        $rotaConfiguracaoInicial =
            ($controller === 'Planos' && $action === 'escolherPlano') ||
            ($controller === 'Assinaturas' && $action === 'contratarInicio') ||
            ($controller === 'Estabelecimentos' && $action === 'primeiroCadastro');
        if ($rotaConfiguracaoInicial && $masterSemClinica) {
            return;
        }
        if ($rotaConfiguracaoInicial && !$masterSemClinica) {
            // A escolha normal dos planos continua disponível a quem já tem clínica selecionada.
            // Quem não possui contexto nem é master continua proibido (AUTH-009).
            if (!($controller === 'Planos' && $action === 'escolherPlano' &&
                (int)$session->read('Auth.Estabelecimento.id') > 0)) {
                throw new \Cake\Http\Exception\ForbiddenException('Primeiro acesso nao permitido.');
            }
        }

        // A selecao precisa ser acessivel ANTES de definir o estabelecimento.
        // Nao exime essa rota da verificacao de usuario ativo acima.
        if ($controller === 'Estabelecimentos' && $action === 'selecionar') {
            if ($masterSemClinica) {
                $event->setResult($this->redirect('/planos/escolher-plano'));
            }
            return;
        }

        $estabelecimentoId = (int)$session->read('Auth.Estabelecimento.id');
        if ($estabelecimentoId <= 0) {
            // AUTH-009/011: nenhuma operacao sem contexto ativo.
            $event->setResult($this->redirect(
                $masterSemClinica ? '/planos/escolher-plano' : '/estabelecimentos/selecionar'
            ));
            return;
        }

        // Vinculo e ativacao sao reavaliados para impedir contexto revogado.
        $vinculado = $this->fetchTable('UsuariosEstabelecimentos')->exists([
            'UsuariosEstabelecimentos.usuario_id' => $userId,
            'UsuariosEstabelecimentos.estabelecimento_id' => $estabelecimentoId,
        ]);
        $estabelecimentoValido = $vinculado && $this->fetchTable('Estabelecimentos')->exists([
            'Estabelecimentos.id' => $estabelecimentoId,
            'Estabelecimentos.conta_id' => (int)$usuario->conta_id,
            'Estabelecimentos.ativar' => true,
        ]);
        if (!$estabelecimentoValido) {
            $session->delete('Auth.Estabelecimento');
            $session->delete('Auth.Assinatura');
            $event->setResult($this->redirect(
                $masterSemClinica ? '/planos/escolher-plano' : '/estabelecimentos/selecionar'
            ));
            return;
        }
    }

}