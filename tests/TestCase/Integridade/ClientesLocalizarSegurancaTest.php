<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\Fixture\FixtureStrategyInterface;
use Cake\TestSuite\Fixture\TransactionStrategy;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\Group;

#[Group('integridade-clientes-localizar')]
class ClientesLocalizarSegurancaTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Security/Contas', 'app.Security/Planos', 'app.Security/Assinaturas',
        'app.Security/Estabelecimentos', 'app.Security/Usuarios', 'app.Security/UsuariosEstabelecimentos',
    ];
    private ?string $hostAnterior = null;

    protected function getFixtureStrategy(): FixtureStrategyInterface
    {
        return new TransactionStrategy();
    }

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        parent::setUp();
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            if ($this->hostAnterior === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $this->hostAnterior;
            }
        }
    }

    private function banco(): Connection
    {
        $db = ConnectionManager::get('test');
        $this->assertSame('intelixis_test', $db->execute('SELECT current_database() AS banco')->fetch('assoc')['banco']);
        $this->assertSame($db, ConnectionManager::get('default'));
        $this->assertTrue($db->inTransaction(), 'Transacao obrigatoria para escrita de fixtures locais.');
        return $db;
    }

    private function preparar(): void
    {
        $db = $this->banco();
        $db->execute("INSERT INTO clientes (id, estabelecimento_id, nome, documento, sexo) VALUES
            (97101, 9111, 'Paciente Seguranca Local <img src=x onerror=alert(1)>', '00000097101', 'I'),
            (97102, 9121, 'Paciente Seguranca Externo', '00000097102', 'I')");

        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(9111, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    /** @return list<array<string, mixed>> */
    private function buscar(string $termo): array
    {
        $this->get('/clientes/localizar?termo=' . rawurlencode($termo));
        $this->assertResponseCode(200);
        $this->assertSame('application/json', $this->_response->getType());
        $json = json_decode((string)$this->_response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);
        return $json;
    }

    public function testBuscaVaziaNaoEnumeraPacientes(): void
    {
        $this->preparar();
        $this->assertSame([], $this->buscar(''));
    }

    public function testBuscaSoComEspacosNaoEnumeraPacientes(): void
    {
        $this->preparar();
        $this->assertSame([], $this->buscar('   '));
    }

    public function testBuscaComTermoRetornaSomentePacienteDaClinica(): void
    {
        $this->preparar();
        $resultados = $this->buscar('Paciente Seguranca');
        $this->assertCount(1, $resultados);
        $this->assertSame(97101, (int)$resultados[0]['id']);
        $this->assertSame('Paciente Seguranca Local <img src=x onerror=alert(1)>', $resultados[0]['label']);
    }

    public function testBuscaPorPacienteExclusivoDaOutraClinicaNaoRetorna(): void
    {
        $this->preparar();
        $this->assertSame([], $this->buscar('Paciente Seguranca Externo'));
    }

    public static function termosLocalizacaoI2(): array
    {
        return [
            'nome civil sem distinguir caixa' => ['paciente seguranca local'],
            'nome social' => ['Nome Social I2'],
            'nome social sem distinguir caixa' => ['nome social i2'],
            'CPF sem mascara' => ['00000097101'],
            'CPF com mascara' => ['000.000.971-01'],
            'celular sem mascara' => ['92987654321'],
            'celular com mascara' => ['(92) 98765-4321'],
            'telefone fixo com mascara' => ['(92) 3234-5678'],
            'email com sinal de mais' => ['paciente+i2@example.invalid'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('termosLocalizacaoI2')]
    #[Group('hom006i2busca')]
    public function testI2LocalizaPacientePorDadosCadastrais(string $termo): void
    {
        $this->preparar();
        $this->banco()->execute(
            "UPDATE clientes SET nome_social = 'Nome Social I2',
                celular = '92987654321', telefone = '9232345678',
                email = 'paciente+i2@example.invalid' WHERE id = 97101"
        );
        // Dados iguais em outra clinica nao podem aparecer no resultado.
        $this->banco()->execute(
            "UPDATE clientes SET nome_social = 'Nome Social I2',
                celular = '92987654321', telefone = '9232345678' WHERE id = 97102"
        );
        $resultados = $this->buscar($termo);
        $this->assertSame([97101], array_map('intval', array_column($resultados, 'id')));
        $this->assertSame('Nome Social I2', $resultados[0]['label']);
    }

    public static function fotografiasLocalizacaoI54(): array
    {
        return [
            'paciente com fotografia' => [true],
            'paciente sem fotografia' => [false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fotografiasLocalizacaoI54')]
    #[Group('hom006i54foto')]
    public function testI54LocalizacaoInformaFotoSemExporStorage(bool $temFoto): void
    {
        $this->preparar();
        $db = $this->banco();
        $db->execute('UPDATE clientes SET foto = :foto WHERE id = 97101',
            ['foto' => $temFoto], ['foto' => 'boolean']);
        $db->execute('UPDATE clientes SET foto = true WHERE id = 97102');

        $resultados = $this->buscar('Paciente Seguranca');
        $this->assertCount(1, $resultados);
        $this->assertSame(97101, (int)$resultados[0]['id']);
        $this->assertArrayHasKey('foto', $resultados[0]);
        $this->assertSame($temFoto, $resultados[0]['foto']);
        $this->assertSame('Paciente Seguranca Local <img src=x onerror=alert(1)>', $resultados[0]['label']);
        // O autocomplete nao retorna bytes, nome de arquivo ou caminho de storage.
        $chaves = array_keys($resultados[0]);
        sort($chaves);
        $this->assertSame(['aniversario', 'foto', 'id', 'label'], $chaves);
        $this->assertSame([], $this->buscar('Paciente Seguranca Externo'));
    }

    public static function aniversariosLocalizacaoI55(): array
    {
        return [
            'aniversario hoje' => ['1988-06-10', '2030-06-10', true],
            'aniversario amanha' => ['1988-06-11', '2030-06-10', false],
            'aniversario ontem' => ['1988-06-09', '2030-06-10', false],
            'nascimento nao informado' => [null, '2030-06-10', false],
            '29 de fevereiro em ano bissexto' => ['1988-02-29', '2032-02-29', true],
            '29 de fevereiro nao antecipa' => ['1988-02-29', '2030-02-28', false],
            '29 de fevereiro nao transfere' => ['1988-02-29', '2030-03-01', false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('aniversariosLocalizacaoI55')]
    #[Group('hom006i55aniversario')]
    public function testI55LocalizacaoInformaAniversarioHoje(?string $nascimento, string $hoje, bool $esperado): void
    {
        $this->preparar();
        $db = $this->banco();
        $db->execute('UPDATE clientes SET data_nascimento = :nascimento, foto = true WHERE id = 97101',
            ['nascimento' => $nascimento]);
        $db->execute('UPDATE clientes SET data_nascimento = :nascimento WHERE id = 97102',
            ['nascimento' => '1988' . substr($hoje, 4)]);

        $relogioAnterior = \Cake\I18n\DateTime::getTestNow();
        \Cake\I18n\DateTime::setTestNow(new \Cake\I18n\DateTime($hoje . ' 12:00:00', new \DateTimeZone('America/Sao_Paulo')));
        try {
            $resultados = $this->buscar('Paciente Seguranca');
            $this->assertSame([], $this->buscar('Paciente Seguranca Externo'));
        } finally {
            \Cake\I18n\DateTime::setTestNow($relogioAnterior);
        }
        $this->assertCount(1, $resultados);
        $this->assertSame(97101, (int)$resultados[0]['id']);
        $this->assertSame($esperado, $resultados[0]['aniversario']);
        $this->assertTrue($resultados[0]['foto']);
        $chaves = array_keys($resultados[0]);
        sort($chaves);
        $this->assertSame(['aniversario', 'foto', 'id', 'label'], $chaves);
    }
}
