<?php
declare(strict_types=1);

namespace App\Test\Fixture\Security;

use Cake\TestSuite\Fixture\TestFixture;

class AssinaturasFixture extends TestFixture
{
    public string $table = 'assinaturas';

    public function init(): void
    {
        $this->records = [
            ['id' => 9201, 'conta_id' => 9101, 'plano_id' => 9101, 'data_vencimento' => '2099-12-31', 'status' => 'ativa'],
            ['id' => 9202, 'conta_id' => 9102, 'plano_id' => 9101, 'data_vencimento' => '2099-12-31', 'status' => 'ativa'],
        ];
        parent::init();
    }
}
