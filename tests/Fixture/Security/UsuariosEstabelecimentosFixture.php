<?php
declare(strict_types=1);

namespace App\Test\Fixture\Security;

use Cake\TestSuite\Fixture\TestFixture;

class UsuariosEstabelecimentosFixture extends TestFixture
{
    public string $table = 'usuarios_estabelecimentos';

    public function init(): void
    {
        $this->records = [
            ['id' => 9101, 'usuario_id' => 9101, 'estabelecimento_id' => 9111],
            ['id' => 9102, 'usuario_id' => 9102, 'estabelecimento_id' => 9111],
            ['id' => 9103, 'usuario_id' => 9103, 'estabelecimento_id' => 9111],
            ['id' => 9104, 'usuario_id' => 9104, 'estabelecimento_id' => 9112],
            ['id' => 9105, 'usuario_id' => 9106, 'estabelecimento_id' => 9111],
            ['id' => 9106, 'usuario_id' => 9106, 'estabelecimento_id' => 9112],
            ['id' => 9107, 'usuario_id' => 9107, 'estabelecimento_id' => 9121],
            ['id' => 9108, 'usuario_id' => 9108, 'estabelecimento_id' => 9121],
        ];
        parent::init();
    }
}
