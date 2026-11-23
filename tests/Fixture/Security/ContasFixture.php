<?php
declare(strict_types=1);

namespace App\Test\Fixture\Security;

use Cake\TestSuite\Fixture\TestFixture;

class ContasFixture extends TestFixture
{
    public string $table = 'contas';

    public function init(): void
    {
        $this->records = [
            ['id' => 9101, 'cpf_cnpj' => '00000000000001', 'nome' => 'Conta ficticia A', 'email' => 'conta-a@example.invalid', 'ativar' => true],
            ['id' => 9102, 'cpf_cnpj' => '00000000000002', 'nome' => 'Conta ficticia B', 'email' => 'conta-b@example.invalid', 'ativar' => true],
        ];
        parent::init();
    }
}
