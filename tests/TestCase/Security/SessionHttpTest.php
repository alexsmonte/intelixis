<?php
declare(strict_types=1);

namespace App\Test\TestCase\Security;

use App\Test\Fixture\Security\UsuariosFixture;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[Group('security')]
#[Group('security-http')]
class SessionHttpTest extends TestCase
{
    private const COOKIE = 'INTELIXIS_TEST_SID';
    private const SEARCH = '/usuarios/search?q=usuario-a1%40example.invalid';
    private string $dir = '';
    private string $url = '';
    private string $key = '';
    private $process = null;
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(function_exists('proc_open') && (bool)ini_get('allow_url_fopen'), 'HTTP requer proc_open e allow_url_fopen.');
        $this->dir = sys_get_temp_dir() . '/intelixis-http-' . bin2hex(random_bytes(12));
        $this->assertTrue(mkdir($this->dir, 0700));
        try {
            mkdir($this->dir . '/sessions', 0700);
            mkdir($this->dir . '/empty-docroot', 0700);
            $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
            $this->assertNotFalse($socket, 'Não foi possível reservar uma porta loopback.');
            $address = stream_socket_get_name($socket, false);
            fclose($socket);
            $this->assertIsString($address);
            $this->url = 'http://' . $address;
            $this->key = bin2hex(random_bytes(32));
            $root = dirname(__DIR__, 3);
            $env = getenv();
            unset($env['PHP_CLI_SERVER_WORKERS']);
            $env['INTELIXIS_HTTP_TEST_KEY'] = $this->key;
            $env['INTELIXIS_HTTP_SESSION_DIR'] = $this->dir . '/sessions';
            $this->process = proc_open([
                PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=1',
                '-S', $address, '-t', $this->dir . '/empty-docroot',
                $root . '/tests/Http/session-router.php',
            ], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $this->dir . '/server.log', 'a'], 2 => ['file', $this->dir . '/server.log', 'a']], $pipes, $root, $env);
            $this->assertIsResource($this->process);
            $ready = false;
            $ctx = stream_context_create(['http' => [
                'header' => 'X-Intelixis-Test: ' . $this->key . "\r\nConnection: close\r\n",
                'timeout' => 1, 'follow_location' => 0, 'ignore_errors' => true,
            ]]);
            for ($i = 0; $i < 40; $i++) {
                if (@file_get_contents($this->url . '/__test_ready', false, $ctx) === hash('sha256', $this->key)) {
                    $ready = true;
                    break;
                }
                if (!proc_get_status($this->process)['running']) {
                    break;
                }
                usleep(100000);
            }
            $this->assertTrue($ready, 'Servidor HTTP de testes não iniciou. Log: ' . $this->dir . '/server.log');
        } catch (\Throwable $e) {
            $this->stopServer();
            throw $e;
        }
    }

    protected function tearDown(): void
    {
        $this->stopServer();
        parent::tearDown();
    }

    private function stopServer(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }
        // Nunca guardar cookies/arquivos de sessão em relatório ou no Git.
        if ($this->dir !== '') {
            foreach (glob($this->dir . '/sessions/sess_*') ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($this->dir . '/sessions')) { rmdir($this->dir . '/sessions'); }
            if (is_dir($this->dir . '/empty-docroot')) { rmdir($this->dir . '/empty-docroot'); }
            // O log privado permanece para diagnóstico, sem armazenar os cookies.
        }
    }

    private function request(string $path, ?array $post = null): array
    {
        $headers = ['X-Intelixis-Test: ' . $this->key, 'Connection: close'];
        if ($this->cookies) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) { $pairs[] = $name . '=' . $value; }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        $options = ['method' => $post === null ? 'GET' : 'POST', 'ignore_errors' => true,
            'follow_location' => 0, 'max_redirects' => 0, 'timeout' => 180];
        if ($post !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
            $options['content'] = http_build_query($post);
        }
        $options['header'] = implode("\r\n", $headers) . "\r\n";
        $body = @file_get_contents($this->url . $path, false, stream_context_create(['http' => $options]));
        $this->assertNotFalse($body, 'Falha HTTP em ' . $path . '; log privado: ' . $this->dir . '/server.log');
        $lines = $http_response_header ?? [];
        $this->assertMatchesRegularExpression('/^HTTP\/\S+ \d{3}/', $lines[0] ?? '');
        preg_match('/^HTTP\/\S+ (\d{3})/', $lines[0], $match);
        $location = '';
        foreach ($lines as $line) {
            if (stripos($line, 'Location:') === 0) { $location = trim(substr($line, 9)); }
            if (stripos($line, 'Set-Cookie:') !== 0) { continue; }
            $cookie = trim(substr($line, 11));
            [$pair] = explode(';', $cookie, 2);
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            if ($value === '' || $value === 'deleted' || preg_match('/;\s*Max-Age=0(?:;|$)/i', $cookie)) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = $value;
            }
        }
        return ['status' => (int)$match[1], 'location' => $location, 'body' => $body];
    }

    private function assertStatus(int $status, array $response): void
    {
        $this->assertSame($status, $response['status'], 'HTTP inesperado; log privado: ' . $this->dir . '/server.log');
    }

    private function assertBlocked(array $response): void
    {
        $this->assertStatus(302, $response);
        $this->assertContains(parse_url($response['location'], PHP_URL_PATH), ['/', '/usuarios/login']);
    }

    private function assertAuthenticated(): void
    {
        $r = $this->request(self::SEARCH);
        $this->assertStatus(200, $r);
        $data = json_decode($r['body'], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(9102, (int)($data['data'][0]['id'] ?? 0), 'A busca deve identificar o usuário fictício autenticado.');
    }

    private function login(): array
    {
        $this->assertStatus(200, $this->request('/__test_session_start'));
        $this->assertArrayHasKey(self::COOKIE, $this->cookies);
        $before = $this->cookies;
        $this->assertStatus(200, $this->request('/usuarios/login'));
        $this->assertSame($before[self::COOKIE], $this->cookies[self::COOKIE] ?? null,
            'A sessao anonima deve continuar entre requisicoes antes do login.');
        $this->assertArrayHasKey('csrfToken', $this->cookies);
        $r = $this->request('/usuarios/login?redirect=%2Fusuarios%2Fsearch', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
            '_csrfToken' => rawurldecode($this->cookies['csrfToken']),
        ]);
        $this->assertStatus(302, $r);
        $this->assertSame('/usuarios/search', parse_url($r['location'], PHP_URL_PATH));
        $this->assertArrayHasKey(self::COOKIE, $this->cookies);
        $this->assertAuthenticated();
        return $before;
    }

    #[Group('AUTH-007')]
    #[TestDox('AUTH-007 | Sessao HTTP expira por inatividade e perde acesso')]
    public function testAuth007ExpiracaoHttp(): void
    {
        $this->login();
        $old = $this->cookies;
        // Tempo real, sem mudar o relógio ou adulterar a sessão.
        sleep(65);
        $this->cookies = $old;
        $this->assertBlocked($this->request(self::SEARCH));
    }

    #[Group('AUTH-012')]
    #[TestDox('AUTH-012 | Login regenera identificador HTTP e invalida cookie anonimo anterior')]
    public function testAuth012RotacaoHttp(): void
    {
        $before = $this->login();
        $this->assertNotSame($before[self::COOKIE], $this->cookies[self::COOKIE], 'O login deve regenerar o identificador.');
        $this->cookies = $before;
        $this->assertBlocked($this->request(self::SEARCH));
    }

    #[Group('AUTH-006')]
    #[TestDox('AUTH-006 | Cookie HTTP anterior ao logout nao restaura acesso')]
    public function testAuth006ReplayHttp(): void
    {
        $this->login();
        $old = $this->cookies;
        $this->assertBlocked($this->request('/usuarios/logout'));
        $this->cookies = $old;
        $this->assertBlocked($this->request(self::SEARCH));
    }
}
