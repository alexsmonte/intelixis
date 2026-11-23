<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

#[Group('integridade-fotografias')]
class FotografiasSegurancaTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios', 'app.Security/UsuariosEstabelecimentos',
    ];

    private string $sandbox;
    private ?string $hostAnterior = null;
    private mixed $storageAnterior = null;

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        parent::setUp();

        $db = ConnectionManager::get('test');
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertSame($db, ConnectionManager::get('default'));
        self::assertTrue($db->inTransaction(), 'Testes exigem transacao ativa.');
        self::assertSame('cli', PHP_SAPI);

        $this->sandbox = sys_get_temp_dir() . '/intelixis-fotos-teste-' . bin2hex(random_bytes(12));
        if (!mkdir($this->sandbox, 0700) || !is_dir($this->sandbox)) {
            throw new \RuntimeException('Nao foi possivel criar o storage isolado.');
        }
        $this->storageAnterior = Configure::read('Intelixis.testPhotoStorageRoot');
        Configure::write('Intelixis.testPhotoStorageRoot', $this->sandbox);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->storageAnterior === null) {
                Configure::delete('Intelixis.testPhotoStorageRoot');
            } else {
                Configure::write('Intelixis.testPhotoStorageRoot', $this->storageAnterior);
            }
            if (isset($this->sandbox) && is_dir($this->sandbox)) {
                $this->limparDiretorioDeTeste($this->sandbox);
            }
            parent::tearDown();
        } finally {
            if ($this->hostAnterior === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $this->hostAnterior;
            }
        }
    }

    private function limparDiretorioDeTeste(string $dir): void
    {
        $real = realpath($dir);
        $tmp = realpath(sys_get_temp_dir());
        if (!$real || !$tmp || !str_starts_with($real, $tmp . DIRECTORY_SEPARATOR . 'intelixis-fotos-teste-')) {
            throw new \RuntimeException('Recusada limpeza de caminho nao isolado.');
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($real, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }
        rmdir($real);
    }

    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        self::assertSame('intelixis_test', $db->execute('SELECT current_database()')->fetch('num')[0]);
        self::assertTrue($db->inTransaction());
        return $db;
    }

    private function preparar(bool $login = true): void
    {
        $this->banco()->execute("INSERT INTO clientes (id, estabelecimento_id, nome, documento, sexo, foto) VALUES
            (97101, 9111, 'Paciente Ficticio Um', '00000097101', 'I', false),
            (97102, 9111, 'Paciente Ficticio Dois', '00000097102', 'I', false),
            (97103, 9121, 'Paciente Ficticio Tres', '00000097103', 'I', false)");
        if ($login) {
            $this->enableCsrfToken();
            $this->post('/usuarios/login?redirect=%2Fdashboard', [
                'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
            ]);
            $this->assertResponseCode(302);
            $this->assertSession(9111, 'Auth.Estabelecimento.id');
            $this->_session = $_SESSION ?? [];
        }
    }

    private function caminho(int $id = 97101): string
    {
        return $this->sandbox . '/clientes/' . $id . '/imagens/avatar.jpg';
    }

    private function gerarImagem(string $tipo = 'png', int $largura = 32, int $altura = 24, int $vermelho = 160): string
    {
        $imagem = imagecreatetruecolor($largura, $altura);
        imagefill($imagem, 0, 0, imagecolorallocate($imagem, $vermelho, 75, 35));
        ob_start();
        try {
            if ($tipo === 'png') {
                imagepng($imagem);
            } else {
                imagejpeg($imagem, null, 90);
            }
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $this->assertIsString($bytes);
        return $bytes;
    }

    private function payload(string $tipo = 'png', int $largura = 32, int $altura = 24, int $vermelho = 160): string
    {
        return 'data:image/' . $tipo . ';base64,' . base64_encode($this->gerarImagem($tipo, $largura, $altura, $vermelho));
    }

    private function dadosEdicao(array $extra = []): array
    {
        return array_replace([
            'nome' => 'Paciente Ficticio Um', 'documento' => '00000097101',
            'sexo' => 'I', 'data_nascimento' => '',
        ], $extra);
    }

    private function editar(array $extra = [], int $id = 97101): void
    {
        $this->enableCsrfToken();
        $this->post('/clientes/editar/' . $id, $this->dadosEdicao($extra));
    }

    private function estado(int $id = 97101): array
    {
        $row = $this->banco()->execute('SELECT id, nome, documento, foto FROM clientes WHERE id = :id',
            ['id' => $id], ['id' => 'integer'])->fetch('assoc');
        $this->assertIsArray($row);
        return $row;
    }

    private function colocarFoto(int $id = 97101, int $vermelho = 160): string
    {
        $this->banco()->execute('UPDATE clientes SET foto = true WHERE id = :id',
            ['id' => $id], ['id' => 'integer']);
        $path = $this->caminho($id);
        if (!is_dir(dirname($path)) && !mkdir(dirname($path), 0700, true)) {
            throw new \RuntimeException('Falha ao preparar fotografia ficticia.');
        }
        file_put_contents($path, $this->gerarImagem('jpeg', 24, 24, $vermelho));
        return file_get_contents($path);
    }

    public function testFoto001CadastroComImagemValida(): void
    {
        $this->preparar();
        $this->enableCsrfToken();
        $this->post('/clientes/novo', [
            'nome' => 'Paciente Ficticio Novo', 'documento' => '00000097500',
            'sexo' => 'I', 'data_nascimento' => '', 'foto_base64' => $this->payload(),
        ]);
        $this->assertResponseCode(302);
        $row = $this->banco()->execute("SELECT id, foto FROM clientes WHERE documento = '00000097500'")->fetch('assoc');
        $this->assertIsArray($row);
        $this->assertTrue((bool)$row['foto']);
        $path = $this->caminho((int)$row['id']);
        $this->assertFileExists($path);
        $this->assertSame('image/jpeg', getimagesize($path)['mime']);
    }

    public function testFoto002SubstituicaoPreservaNovoArquivo(): void
    {
        $this->preparar();
        $anterior = $this->colocarFoto();
        $this->editar(['foto_base64' => $this->payload('png', 35, 35, 230)]);
        $this->assertResponseCode(302);
        $this->assertFileExists($this->caminho());
        $novo = file_get_contents($this->caminho());
        $this->assertNotSame($anterior, $novo);
        $this->assertSame('image/jpeg', getimagesize($this->caminho())['mime']);
        $this->assertTrue((bool)$this->estado()['foto']);
    }

    public function testFoto003RemocaoLogicaEArquivo(): void
    {
        $this->preparar();
        $this->colocarFoto();
        $this->editar(['foto_remover' => '1']);
        $this->assertResponseCode(302);
        $this->assertFileDoesNotExist($this->caminho());
        $this->assertFalse((bool)$this->estado()['foto']);
    }

    public static function dadosInvalidos(): array
    {
        return [
            'FOTO-004 base64 invalido' => ['data:image/jpeg;base64,abc!'],
            'FOTO-005 MIME forjado' => ['data:image/jpeg;base64,' . base64_encode("isso nao e uma imagem")],
            'FOTO-006 acima de 5 MiB' => ['data:image/jpeg;base64,' . str_repeat('A', 7 * 1024 * 1024)],
            'FOTO-009 tipo nao autorizado' => ['data:image/svg+xml;base64,' . base64_encode('<svg/>')],
        ];
    }

    #[DataProvider('dadosInvalidos')]
    public function testFotoRejeitaEntradaInvalida(string $entrada): void
    {
        $this->preparar();
        $this->editar(['foto_base64' => $entrada]);
        $this->assertResponseCode(400);
        $this->assertFalse((bool)$this->estado()['foto']);
        $this->assertFileDoesNotExist($this->caminho());
    }

    public function testFoto007RejeitaDimensaoExcessiva(): void
    {
        $this->preparar();
        $this->editar(['foto_base64' => $this->payload('png', 4097, 2)]);
        $this->assertResponseCode(400);
        $this->assertFileDoesNotExist($this->caminho());
        $this->assertFalse((bool)$this->estado()['foto']);
    }

    public function testFoto008IsolamentoEntreClinicas(): void
    {
        $this->preparar();
        $original = $this->colocarFoto(97103);
        $this->get('/clientes/foto/97103');
        $this->assertResponseCode(404);
        $this->editar(['foto_remover' => '1'], 97103);
        $this->assertResponseCode(404);
        $this->assertSame($original, file_get_contents($this->caminho(97103)));
        $this->assertTrue((bool)$this->estado(97103)['foto']);
    }

    public function testFoto010ErroDeValidacaoPreservaArquivoAnterior(): void
    {
        $this->preparar();
        $original = $this->colocarFoto();
        $this->editar(['foto_base64' => $this->payload('png', 28, 28, 245), 'nome' => 'A']);
        $this->assertResponseCode(200);
        $this->assertSame($original, file_get_contents($this->caminho()));
        $this->assertTrue((bool)$this->estado()['foto']);
    }

    public function testFoto011NaoPermiteManipularFlag(): void
    {
        $this->preparar();
        $this->editar(['foto' => '1']);
        $this->assertResponseCode(302);
        $this->assertFalse((bool)$this->estado()['foto']);
        $this->assertFileDoesNotExist($this->caminho());
    }

    public function testFoto012CabecalhosPrivados(): void
    {
        $this->preparar();
        $this->colocarFoto();
        $this->get('/clientes/foto/97101');
        $this->assertResponseCode(200);
        $headers = $this->_response->getHeaderLine('Cache-Control');
        $this->assertStringContainsString('private', $headers);
        $this->assertStringContainsString('no-store', $headers);
        $this->assertSame('nosniff', $this->_response->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('image/jpeg', $this->_response->getHeaderLine('Content-Type'));
    }

    public function testFoto014Redimensionamento(): void
    {
        $this->preparar();
        $this->editar(['foto_base64' => $this->payload('png', 2048, 1024)]);
        $this->assertResponseCode(302);
        $tamanho = getimagesize($this->caminho());
        $this->assertSame(1024, $tamanho[0]);
        $this->assertSame(512, $tamanho[1]);
        $this->assertSame('image/jpeg', $tamanho['mime']);
    }

    public function testFoto015BloqueioSemAutenticacao(): void
    {
        $this->preparar(false);
        $this->colocarFoto();
        $this->get('/clientes/foto/97101');
        $this->assertNotSame(200, $this->_response->getStatusCode());
    }
}
