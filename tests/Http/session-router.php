<?php
declare(strict_types=1);

// Router exclusivo do servidor temporário dos testes. Nunca usar no webroot.
$key = getenv('INTELIXIS_HTTP_TEST_KEY');
$dir = getenv('INTELIXIS_HTTP_SESSION_DIR');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1' ||
    !is_string($key) || strlen($key) < 48 ||
    !hash_equals($key, $_SERVER['HTTP_X_INTELIXIS_TEST'] ?? '') ||
    !is_string($dir) || !is_dir($dir) ||
    !in_array($method . ' ' . $path, [
        'GET /__test_ready', 'GET /__test_session_start',
        'GET /usuarios/login', 'POST /usuarios/login',
        'GET /usuarios/search', 'GET /usuarios/logout',
    ], true)) {
    http_response_code(404);
    exit;
}
if ($path === '/__test_ready') {
    header('Content-Type: text/plain');
    echo hash('sha256', $key);
    return;
}

// Não iniciar a aplicação web sem passar pelo mesmo bootstrap de proteção dos testes.
$root = dirname(__DIR__, 2);
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/webroot/index.php';
set_time_limit(180);
require $root . '/tests/bootstrap.php';

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Session;
use Cake\Http\Server;
use Cake\TestSuite\Fixture\TransactionStrategy;

foreach ([ConnectionManager::get('default'), ConnectionManager::get('test'), ConnectionManager::get('default', false)] as $connection) {
    if ($connection->execute('SELECT current_database()')->fetch('num')[0] !== 'intelixis_test') {
        throw new RuntimeException('HTTP de testes bloqueado: banco não autorizado.');
    }
}
if (ConnectionManager::get('default') !== ConnectionManager::get('test')) {
    throw new RuntimeException('HTTP de testes bloqueado: alias default não aponta para test.');
}

// O bootstrap só fixa o ID em CLI/PHPDBG. No HTTP, PHP lê/gera o cookie real.
if (session_status() === PHP_SESSION_ACTIVE) {
    throw new RuntimeException('Sessão iniciou antes do isolamento.');
}
// Não chamar session_id(): mesmo uma string vazia interfere na leitura do cookie.
Configure::write('debug', false);
Configure::write('App.base', '');
Configure::write('App.baseUrl', false);
Configure::write('Session', [
    'defaults' => 'php',
    'cookie' => 'INTELIXIS_TEST_SID',
    'timeout' => 1, // minuto; somente neste servidor de teste
    'ini' => [
        'session.save_handler' => 'files',
        'session.save_path' => $dir,
        'session.serialize_handler' => 'php',
        'session.use_cookies' => 1,
        'session.use_only_cookies' => 1,
        'session.use_strict_mode' => 1,
        'session.gc_probability' => 0, // exercitar timeout do Cake, não a coleta do PHP
        'session.cookie_secure' => 0, // exclusivamente loopback HTTP
        'session.cookie_httponly' => 1,
        'session.cookie_samesite' => 'Lax',
        'session.cookie_path' => '/',
        'session.cookie_domain' => '',
        'session.cookie_lifetime' => 0,
    ],
]);

// Cria uma sessão anônima real para verificar a rotação na autenticação.
// Não grava identidade e não é uma rota do Intelixis.
if ($path === '/__test_session_start') {
    $session = Session::create((array)Configure::read('Session'));
    $session->write('SecurityTest.anonymous', true);
    $session->close();
    header('Content-Type: text/plain');
    echo 'anonymous';
    return;
}

// Fixtures são recriadas na transação de CADA requisição, com IDs estáveis.
// O navegador mantém o cookie; nenhuma fixture precisa ser commitada no banco.
$strategy = new TransactionStrategy();
try {
    if ($method === 'POST' || $path === '/usuarios/search') {
        $strategy->setupTest([
            'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
            'app.Security/Estabelecimentos', 'app.Security/Usuarios',
            'app.Security/UsuariosEstabelecimentos',
        ]);
    }
    $server = new Server(new \App\Application($root . '/config'));
    $response = $server->run();
    $server->emit($response);
} finally {
    $strategy->teardownTest();
}
