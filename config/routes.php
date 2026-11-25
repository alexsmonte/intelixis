<?php
/**
 * Routes configuration.
 *
 * In this file, you set up routes to your controllers and their actions.
 * Routes are very important mechanism that allows you to freely connect
 * different URLs to chosen controllers and their actions (functions).
 *
 * It's loaded within the context of `Application::routes()` method which
 * receives a `RouteBuilder` instance `$routes` as method argument.
 *
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */

use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

/*
 * This file is loaded in the context of the `Application` class.
 * So you can use `$this` to reference the application class instance
 * if required.
 */
return function (RouteBuilder $routes): void {
    /*
     * The default class to use for all routes
     *
     * The following route classes are supplied with CakePHP and are appropriate
     * to set as the default:
     *
     * - Route
     * - InflectedRoute
     * - DashedRoute
     *
     * If no call is made to `Router::defaultRouteClass()`, the class used is
     * `Route` (`Cake\Routing\Route\Route`)
     *
     * Note that `Route` does not do any inflections on URLs which will result in
     * inconsistently cased URLs when used with `{plugin}`, `{controller}` and
     * `{action}` markers.
     */
    $routes->setRouteClass(DashedRoute::class);
    $routes->setExtensions(['json']);

    $routes->scope('/', function (RouteBuilder $builder): void {
        /*
         * Here, we are connecting '/' (base path) to a controller called 'Pages',
         * its action called 'display', and we pass a param to select the view file
         * to use (in this case, templates/Pages/display.php)...
         */
        $builder->get('/financas/carregar-lancamentos', 
        ['controller' => 'Financas', 'action' => 'carregarLancamentos']);
    
    // 2. Rotas específicas com parâmetros
    $builder->connect('/signatures/hash/{id}', ['controller' => 'Documentos', 'action' => 'hashAssinatura'])->setPass(['id']);
    $builder->connect('/signatures/finalize', ['controller' => 'Documentos', 'action' => 'finalizarAssinatura']);

    $builder->get('/financas/get-categorias/{abaId}', 
        ['controller' => 'Financas', 'action' => 'getCategoriasPorAba'])
        ->setPass(['abaId']);
    
    // 3. Rotas específicas normais
    $builder->connect('/financas/lancamentos', 
        ['controller' => 'Financas', 'action' => 'lancamentos']);
    
    // 4. SÓ DEPOIS: rotas genéricas
    // HOM-001: actions mantidas nos controllers de seu domínio.
    $builder->get('/planos/escolher-plano', ['controller' => 'Planos', 'action' => 'escolherPlano']);
    $builder->post('/assinaturas/contratar-inicio', ['controller' => 'Assinaturas', 'action' => 'contratarInicio']);
    $builder->connect('/estabelecimentos/primeiro-cadastro', ['controller' => 'Estabelecimentos', 'action' => 'primeiroCadastro']);

    $builder->connect('/{controller}/{action}/*');


        $builder->connect('/', ['controller' => 'Usuarios', 'action' => 'login']);
        $builder->connect('meu-perfil', ['controller' => 'Usuarios', 'action' => 'meuPerfil']);
        $builder->connect('/dashboard', ['controller' => 'Pages', 'action' => 'index']);
        $builder->connect('/documentos/validar/{codigo}', ['controller' => 'Documentos','action' => 'validar'])->setPass(['codigo']);
        $builder->connect('/documentos/gerar-link-teste/{id}', ['controller' => 'Documentos','action' => 'gerarLinkTeste'])->setPass(['id']);
        $builder->connect('/documentos/gerar_link_teste/{id}', ['controller' => 'Documentos','action' => 'gerarLinkTeste'])->setPass(['id']);
        $builder->connect('/assinar/{codigo}', ['controller' => 'Documentos', 'action' => 'publicSign'])->setPass(['codigo']);
        $builder->post('/assinar/{codigo}/verificar', ['controller' => 'Documentos', 'action' => 'verificarAcesso'])->setPass(['codigo']);
        // Tela de assinatura do profissional
        $builder->connect('/documentos/assinar-profissional/{id}', ['controller' => 'Documentos', 'action' => 'assinarProfissional'])->setPass(['id']);
        $builder->get('/documentos/get-logs/{id}', ['controller' => 'Documentos', 'action' => 'getLogs'])->setPass(['id']);
        $builder->get('/documentos/download-logs/{id}', ['controller' => 'Documentos', 'action' => 'downloadLogs'])->setPass(['id']);

        $builder->connect('/fornecedor', ['controller' => 'Profissionais', 'action' => 'fornecedorIndex']);
        $builder->connect('/fornecedor/index', ['controller' => 'Profissionais', 'action' => 'fornecedorIndex']);
        $builder->connect('/fornecedor/novo', ['controller' => 'Profissionais', 'action' => 'fornecedorNovo']);
        $builder->connect('/fornecedor/editar/', ['controller' => 'Profissionais', 'action' => 'fornecedorEditar'])->setPass(['id']);
        $builder->connect('/fornecedor/delete/', ['controller' => 'Profissionais', 'action' => 'fornecedorDelete'])->setPass(['id']);


        /*
         * ...and connect the rest of 'Pages' controller's URLs.
         */
        //$builder->connect('/pages/*', 'Pages::display');

        /*
         * Connect catchall routes for all controllers.
         *
         * The `fallbacks` method is a shortcut for
         *
         * ```
         * $builder->connect('/{controller}', ['action' => 'index']);
         * $builder->connect('/{controller}/{action}/*', []);
         * ```
         *
         * It is NOT recommended to use fallback routes after your initial prototyping phase!
         * See https://book.cakephp.org/5/en/development/routing.html#fallbacks-method for more information
         */
        $builder->fallbacks();
    });

    /*
     * If you need a different set of middleware or none at all,
     * open new scope and define routes there.
     *
     * ```
     * $routes->scope('/api', function (RouteBuilder $builder): void {
     *     // No $builder->applyMiddleware() here.
     *
     *     // Parse specified extensions from URLs
     *     // $builder->setExtensions(['json', 'xml']);
     *
     *     // Connect API actions here.
     * });
     * ```
     */
};
