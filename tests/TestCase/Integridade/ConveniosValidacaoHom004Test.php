<?php
declare(strict_types=1);

namespace App\Test\TestCase\Integridade;

use App\Test\Fixture\Security\UsuariosFixture;
use Cake\Datasource\EntityInterface;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

require_once __DIR__ . '/Hom003Base.php';

/** Regras aprovadas DEC-004-06..21; apenas banco de teste e dados ficticios. */
#[Group('hom004')]
#[Group('hom004-d')]
class ConveniosValidacaoHom004Test extends Hom003Base
{
    use IntegrationTestTrait;

    private ?string $hostAnterior = null;

    protected function setUp(): void
    {
        $this->hostAnterior = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'intelixis.test';
        try {
            parent::setUp();
        } catch (\Throwable $e) {
            $this->restaurarHost();
            throw $e;
        }
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->restaurarHost();
        }
    }

    private function restaurarHost(): void
    {
        if ($this->hostAnterior === null) {
            unset($_SERVER['HTTP_HOST']);
        } else {
            $_SERVER['HTTP_HOST'] = $this->hostAnterior;
        }
    }

    private function login(): void
    {
        $this->enableCsrfToken();
        $this->post('/usuarios/login?redirect=%2Fdashboard', [
            'email' => 'usuario-a1@example.invalid', 'password' => UsuariosFixture::SENHA,
        ]);
        $this->assertResponseCode(302);
        $this->assertSession(self::A, 'Auth.Estabelecimento.id');
        $this->_session = $_SESSION ?? [];
    }

    private function enviar(string $url, array $dados): void
    {
        $this->enableCsrfToken();
        $this->configRequest(['headers' => ['Accept' => 'text/html']]);
        $this->post($url, $dados);
    }

    private function dadosConvenio(array $extra = []): array
    {
        return array_replace([
            'estabelecimento_id' => self::A, 'nome' => $this->nome(),
            'ativar' => true, 'habilitar_programacao' => false,
        ], $extra);
    }

    private function salvar(EntityInterface $e): EntityInterface|false
    {
        return $this->conv->save($e, ['associated' => []]);
    }

    private function rejeitarCampo(EntityInterface $e, string $campo): void
    {
        self::assertFalse($this->salvar($e));
        self::assertNotEmpty($e->getError($campo), 'Erro esperado no campo ' . $campo);
    }

    public static function nomesInvalidos(): array
    {
        return [
            'ausente' => [null, true],
            'vazio' => ['', false],
            'somente espacos' => ['   ', false],
            'acima de 150 caracteres' => [str_repeat('A', 151), false],
        ];
    }

    #[DataProvider('nomesInvalidos')]
    public function testNomeInvalido(?string $nome, bool $omitir): void
    {
        $dados = $this->dadosConvenio(['nome' => $nome]);
        if ($omitir) {
            unset($dados['nome']);
        }
        $e = $this->conv->newEntity($dados, ['associated' => []]);
        $this->rejeitarCampo($e, 'nome');
    }

    public function testNomeNoLimite(): void
    {
        $nome = str_pad($this->nome(), 150, 'X');
        $e = $this->gravar($this->conv, $this->dadosConvenio(['nome' => $nome]));
        self::assertSame($nome, $this->conv->get($e->id)->nome);
    }

    public static function opcionais(): array
    {
        $campos = ['cnpj', 'registro_ans', 'telefone', 'email', 'site'];
        return [
            'omitidos' => [[]],
            'vazios' => [array_fill_keys($campos, '')],
            'nulos' => [array_fill_keys($campos, null)],
        ];
    }

    #[DataProvider('opcionais')]
    public function testCamposOpcionaisESemVinculos(array $extra): void
    {
        $e = $this->gravar($this->conv, $this->dadosConvenio($extra));
        $row = $this->conv->get($e->id, contain: ['Profissionais', 'Servicos']);
        foreach (['cnpj', 'registro_ans', 'telefone', 'email', 'site'] as $campo) {
            self::assertContains($row->get($campo), [null, '']);
        }
        self::assertSame([], $row->profissionais);
        self::assertSame([], $row->servicos);
    }

    public static function cnpjsValidos(): array
    {
        return [
            'numerico sem mascara' => ['11222333000181', '11222333000181'],
            'numerico com mascara' => ['11.222.333/0001-81', '11222333000181'],
            'alfanumerico sem mascara' => ['12ABC34501DE35', '12ABC34501DE35'],
            'alfanumerico com mascara' => ['12.ABC.345/01DE-35', '12ABC34501DE35'],
        ];
    }

    #[DataProvider('cnpjsValidos')]
    public function testCnpjValido(string $entrada, string $normalizado): void
    {
        $e = $this->gravar($this->conv, $this->dadosConvenio(['cnpj' => $entrada]));
        self::assertSame($normalizado, $this->conv->get($e->id)->cnpj);
    }

    public static function cnpjsInvalidos(): array
    {
        return [
            'curto' => ['1122233300018'],
            'longo' => ['112223330001810'],
            'dv numerico invalido' => ['11.222.333/0001-99'],
            'dv alfanumerico invalido' => ['12.ABC.345/01DE-36'],
            'zeros' => ['00000000000000'],
            'dv deve ser numerico' => ['12ABC34501DE3A'],
            'caractere nao permitido' => ['12#BC34501DE35'],
        ];
    }

    #[DataProvider('cnpjsInvalidos')]
    public function testCnpjInvalido(string $cnpj): void
    {
        $dados = $this->dadosConvenio(['cnpj' => $cnpj]);
        $e = $this->conv->newEntity($dados, ['associated' => []]);
        $this->rejeitarCampo($e, 'cnpj');
        self::assertFalse($this->conv->exists(['estabelecimento_id' => self::A, 'nome' => $dados['nome']]));
    }

    public function testEdicaoRejeitaCnpjInvalidoPreservaOriginal(): void
    {
        $e = $this->gravar($this->conv, $this->dadosConvenio(['cnpj' => '11222333000181']));
        $this->conv->patchEntity($e, ['cnpj' => '11222333000199'], ['associated' => []]);
        $this->rejeitarCampo($e, 'cnpj');
        self::assertSame('11222333000181', $this->conv->get($e->id)->cnpj);
    }

    public static function variantesNome(): array
    {
        return [
            'identico' => ['%s', true, false],
            'minusculas' => ['%s', true, true],
            'maiusculas' => ['%s', true, null],
            'espacos externos' => ['  %s  ', true, false],
            'original inativo' => ['%s', false, false],
        ];
    }

    #[DataProvider('variantesNome')]
    public function testNomeDuplicado(string $formato, bool $ativo, ?bool $minusculas): void
    {
        $nome = $this->nome();
        $original = $this->gravar($this->conv, $this->dadosConvenio(['nome' => $nome, 'ativar' => $ativo]));
        $base = $minusculas === true ? mb_strtolower($nome) : ($minusculas === null ? mb_strtoupper($nome) : $nome);
        $e = $this->conv->newEntity($this->dadosConvenio(['nome' => sprintf($formato, $base)]), ['associated' => []]);
        $this->rejeitarCampo($e, 'nome');
        self::assertSame($nome, $this->conv->get($original->id)->nome);
    }

    public function testMesmoNomeEmOutroEstabelecimento(): void
    {
        $a = $this->convenio(self::A);
        $b = $this->gravar($this->conv, $this->dadosConvenio(['nome' => $a->nome, 'estabelecimento_id' => self::B]));
        self::assertNotSame((int)$a->id, (int)$b->id);
        self::assertSame(self::B, (int)$this->conv->get($b->id)->estabelecimento_id);
    }

    public function testCnpjEAnsRepetidosComNomesDistintos(): void
    {
        $dados = ['cnpj' => '11222333000181', 'registro_ans' => '123456'];
        $a = $this->gravar($this->conv, $this->dadosConvenio($dados));
        $b = $this->gravar($this->conv, $this->dadosConvenio($dados));
        self::assertNotSame((int)$a->id, (int)$b->id);
        self::assertNotSame($a->nome, $b->nome);
        foreach ([$a, $b] as $e) {
            $row = $this->conv->get($e->id);
            self::assertSame($dados['cnpj'], $row->cnpj);
            self::assertSame($dados['registro_ans'], $row->registro_ans);
        }
    }

    public function testEdicaoMantemProprioNome(): void
    {
        $e = $this->convenio();
        $this->conv->patchEntity($e, ['nome' => $e->nome, 'registro_ans' => '123456'], ['associated' => []]);
        self::assertNotFalse($this->salvar($e));
        self::assertSame('123456', $this->conv->get($e->id)->registro_ans);
    }

    public function testEdicaoRejeitaNomeDeOutroConvenio(): void
    {
        $a = $this->convenio();
        $b = $this->convenio();
        $nomeAnterior = $b->nome;
        $this->conv->patchEntity($b, ['nome' => ' ' . mb_strtoupper($a->nome) . ' '], ['associated' => []]);
        $this->rejeitarCampo($b, 'nome');
        self::assertSame($nomeAnterior, $this->conv->get($b->id)->nome);
    }

    public function testCadastroHttpMostraDuplicidade(): void
    {
        $a = $this->convenio();
        $antes = $this->conv->find()->where(['estabelecimento_id' => self::A])->count();
        $this->login();
        $this->enviar('/convenios/novo', ['nome' => $a->nome, 'ativar' => '1', 'habilitar_programacao' => '0']);
        $this->assertResponseCode(200);
        $this->assertResponseContains('Já existe um cadastro com este nome.');
        self::assertSame($antes, $this->conv->find()->where(['estabelecimento_id' => self::A])->count());
    }

    public function testEdicaoHttpMostraDuplicidade(): void
    {
        $a = $this->convenio();
        $b = $this->convenio();
        $this->login();
        $this->enviar('/convenios/editar/' . $b->id, ['nome' => $a->nome, 'ativar' => '1', 'habilitar_programacao' => '0']);
        $this->assertResponseCode(200);
        $this->assertResponseContains('Já existe um cadastro com este nome.');
        self::assertSame($b->nome, $this->conv->get($b->id)->nome);
    }

    public function testBancoRejeitaNomeNormalizadoDuplicado(): void
    {
        $a = $this->convenio();
        $db = $this->conv->getConnection();
        $estado = null;
        try {
            // SQL deliberado: verifica a autoridade do banco, sem passar pelo RulesChecker.
            // O savepoint da transacao interna isola a violacao esperada.
            $db->transactional(function () use ($db, $a): void {
                $db->execute('INSERT INTO convenios (estabelecimento_id, nome, ativar) VALUES (:est, :nome, false)',
                    ['est' => self::A, 'nome' => '  ' . mb_strtoupper($a->nome) . '  '],
                    ['est' => 'integer', 'nome' => 'string']);
            });
        } catch (\Throwable $e) {
            for ($erro = $e; $erro !== null; $erro = $erro->getPrevious()) {
                if ((string)$erro->getCode() === '23505' || ($erro instanceof \PDOException && ($erro->errorInfo[0] ?? null) === '23505')) {
                    $estado = '23505';
                    break;
                }
            }
            if ($estado === null) {
                throw $e;
            }
        }
        self::assertSame('23505', $estado, 'O PostgreSQL deve rejeitar duplicidade normalizada.');
        self::assertTrue($db->inTransaction());
        self::assertTrue($this->conv->exists(['id' => $a->id]));
    }

    public function testDesativacaoEReativacaoPreservamVinculosECarteirinha(): void
    {
        $c = $this->convenio();
        $c->set('habilitar_programacao', true);
        self::assertNotFalse($this->salvar($c));
        $p = $this->profissional();
        $s = $this->servico();
        $jp = $this->conv->Profissionais->junction();
        $v1 = $this->gravar($jp, ['convenio_id' => $c->id, 'profissional_id' => $p->id]);
        $v2 = $this->gravar($this->cj, ['convenio_id' => $c->id, 'servico_id' => $s->id]);
        $per = $this->periodo(self::A, ['convenio_id' => $c->id]);
        $db = $this->conv->getConnection();
        // Mesma estrutura de dados ficticios usada em ConveniosHistoricoTest.
        $cliente = $db->execute("INSERT INTO clientes (estabelecimento_id, nome, documento, sexo) VALUES (:est, :nome, '00000095101', 'I') RETURNING id", ['est' => self::A, 'nome' => $this->nome()])->fetch('assoc');
        $carteira = $db->execute("INSERT INTO clientes_convenios (cliente_id, convenio_id, numero_carteirinha, nome_titular, cpf_titular, plano, status) VALUES (:cliente, :convenio, 'HOM004-TESTE', 'Titular Ficticio', '00000095101', 'Original', 'ATIVO') RETURNING id", ['cliente' => $cliente['id'], 'convenio' => $c->id])->fetch('assoc');
        $ct = $this->getTableLocator()->get('ClientesConvenios');
        self::assertSame($db, $ct->getConnection());
        $registros = [[$jp, $v1->id], [$this->cj, $v2->id], [$this->per, $per->id], [$ct, $carteira['id']]];
        $antes = array_map(static fn ($r) => $r[0]->get($r[1])->toArray(), $registros);
        $this->login();
        foreach (['0', '1'] as $ativo) {
            // Omitir as associacoes nao autoriza remover historico. O switch de horario continua ligado.
            $this->enviar('/convenios/editar/' . $c->id, ['nome' => $c->nome, 'ativar' => $ativo, 'habilitar_programacao' => '1']);
            $this->assertResponseCode(302);
            $row = $this->conv->get($c->id);
            self::assertSame($ativo === '1', (bool)$row->ativar);
            self::assertTrue((bool)$row->habilitar_programacao);
            self::assertEquals($antes, array_map(static fn ($r) => $r[0]->get($r[1])->toArray(), $registros));
        }
    }

    public function testFinderAtivarExcluiInativoEPermiteReativacao(): void
    {
        $a = $this->convenio();
        $b = $this->convenio();
        $b->set('ativar', false);
        self::assertNotFalse($this->salvar($b));
        $ids = [$a->id, $b->id];
        $buscar = fn () => array_map('intval', $this->conv->find('ativar')->where(['Convenios.id IN' => $ids, 'Convenios.estabelecimento_id' => self::A])->orderBy(['Convenios.id' => 'ASC'])->all()->extract('id')->toList());
        self::assertSame([(int)$a->id], $buscar());
        $b->set('ativar', true);
        self::assertNotFalse($this->salvar($b));
        $esperados = array_map('intval', $ids);
        sort($esperados);
        self::assertSame($esperados, $buscar());
    }
}
