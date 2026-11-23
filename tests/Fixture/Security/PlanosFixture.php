<?php
declare(strict_types=1);

namespace App\Test\Fixture\Security;

use Cake\TestSuite\Fixture\TestFixture;

class PlanosFixture extends TestFixture
{
    public string $table = 'planos';

    public function init(): void
    {
        $this->records = [
            ['id' => 9101, 'nome' => 'Plano ficticio de testes', 'valor' => '99.00', 'numero_whatsapp' => 1, 'ativar' => true],
        ];
        parent::init();
    }
}
