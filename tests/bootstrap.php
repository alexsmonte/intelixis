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
 * @since     3.0.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\ConnectionHelper;

/**
 * Test runner bootstrap.
 *
 * Add additional configuration/setup your application needs when running
 * unit tests in this file.
 */
require dirname(__DIR__) . '/vendor/autoload.php';

require dirname(__DIR__) . '/config/bootstrap.php';

if (empty($_SERVER['HTTP_HOST']) && !Configure::read('App.fullBaseUrl')) {
    Configure::write('App.fullBaseUrl', 'http://localhost');
}

// DebugKit skips settings these connection config if PHP SAPI is CLI / PHPDBG.
// But since PagesControllerTest is run with debug enabled and DebugKit is loaded
// in application, without setting up these config DebugKit errors out.
ConnectionManager::setConfig('test_debug_kit', [
    'className' => 'Cake\Database\Connection',
    'driver' => 'Cake\Database\Driver\Sqlite',
    'database' => TMP . 'debug_kit.sqlite',
    'encoding' => 'utf8',
    'cacheMetadata' => true,
    'quoteIdentifiers' => false,
]);

ConnectionManager::alias('test_debug_kit', 'debug_kit');

// Fixate now to avoid one-second-leap-issues
Chronos::setTestNow(Chronos::now());

// Fixate sessionid early on, as php7.2+
// does not allow the sessionid to be set after stdout
// has been written to.
if (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg') {
    session_id('cli');
}

// Connection aliasing needs to happen before migrations are run.
// Otherwise, table objects inside migrations would use the default datasource
//ConnectionHelper::addTestAliases();
// Validação obrigatória do ambiente de testes.
// Destino autorizado dos testes: configuração local independente, não versionada.
$testTargetFile = dirname(__DIR__) . '/config/test_target.local.php';
if (!is_file($testTargetFile)) {
    throw new \RuntimeException('TESTES BLOQUEADOS: destino local não configurado.');
}
$testTarget = require $testTargetFile;
if (!is_array($testTarget) ||
    !is_string($testTarget['host'] ?? null) || $testTarget['host'] === '' ||
    !is_int($testTarget['port'] ?? null) || $testTarget['port'] < 1 || $testTarget['port'] > 65535 ||
    !is_string($testTarget['username'] ?? null) || $testTarget['username'] === '') {
    throw new \RuntimeException('TESTES BLOQUEADOS: destino local inválido.');
}

$testConfig = ConnectionManager::getConfig('test');

if (
    empty($testConfig) ||
    ($testConfig['database'] ?? null) !== 'intelixis_test' ||
    ($testConfig['host'] ?? null) !== $testTarget['host'] ||
    (int) ($testConfig['port'] ?? 0) !== $testTarget['port'] ||
    ($testConfig['username'] ?? null) !== $testTarget['username']
) {
    throw new \RuntimeException(
        'TESTES BLOQUEADOS: configuração do banco de testes inválida.'
    );
}

// Bloqueia conexões adicionais ainda não homologadas.
$conexoesPermitidas = [
    'default',
    'test',
    'debug_kit',
    'test_debug_kit',
];

if (array_diff(ConnectionManager::configured(), $conexoesPermitidas)) {
    throw new \RuntimeException(
        'TESTES BLOQUEADOS: existem conexões adicionais não homologadas.'
    );
}

// Confirma o banco efetivamente conectado.
$databaseInfo = ConnectionManager::get('test')
    ->execute('SELECT current_database() AS banco, current_user AS usuario')
    ->fetch('assoc');

if (($databaseInfo['banco'] ?? null) !== 'intelixis_test' ||  ($databaseInfo['usuario'] ?? null) !== $testTarget['username']) {
    throw new \RuntimeException(
        'TESTES BLOQUEADOS: conexão com banco não autorizado.'
    );
}

// Substitui também a configuração original de default
// exclusivamente durante a execução dos testes.
ConnectionManager::drop('default');
ConnectionManager::setConfig('default', $testConfig);

// Redirecionamento padrão do CakePHP.
ConnectionHelper::addTestAliases();

// Confirma o destino das conexões utilizadas pelo CakePHP.
foreach ([['default', true], ['test', true], ['default', false]] as [$connectionName, $useAliases]) {

    $database = ConnectionManager::get($connectionName, $useAliases)
        ->execute('SELECT current_database() AS banco')
        ->fetch('assoc');

    if (($database['banco'] ?? null) !== 'intelixis_test') {
        throw new \RuntimeException(
            'TESTES BLOQUEADOS: conexão insegura: ' . $connectionName
        );
    }
}

// Use migrations to build test database schema.
//
// Will rebuild the database if the migration state differs
// from the migration history in files.
//
// If you are not using CakePHP's migrations you can
// hook into your migration tool of choice here or
// load schema from a SQL dump file with
// use Cake\TestSuite\Fixture\SchemaLoader;
// (new SchemaLoader())->loadSqlFiles('./tests/schema.sql', 'test');

