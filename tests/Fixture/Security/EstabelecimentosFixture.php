<?php
declare(strict_types=1);

namespace App\Test\Fixture\Security;

use Cake\TestSuite\Fixture\TestFixture;

class EstabelecimentosFixture extends TestFixture
{
    public string $table = 'estabelecimentos';

    public function init(): void
    {
        $this->records = [
            ['id' => 9111, 'conta_id' => 9101, 'assinatura_id' => 9201, 'razao_social' => 'Clinica ficticia A1', 'nome_fantasia' => 'Clinica A1', 'cpf_cnpj' => '00000000000011', 'email' => 'a1@example.invalid', 'ativar' => true, 'intervalo_atendimento' => 30, 'retorno_atendimento' => 30],
            ['id' => 9112, 'conta_id' => 9101, 'assinatura_id' => 9201, 'razao_social' => 'Clinica ficticia A2', 'nome_fantasia' => 'Clinica A2', 'cpf_cnpj' => '00000000000012', 'email' => 'a2@example.invalid', 'ativar' => true, 'intervalo_atendimento' => 30, 'retorno_atendimento' => 30],
            ['id' => 9121, 'conta_id' => 9102, 'assinatura_id' => 9202, 'razao_social' => 'Clinica ficticia B1', 'nome_fantasia' => 'Clinica B1', 'cpf_cnpj' => '00000000000021', 'email' => 'b1@example.invalid', 'ativar' => true, 'intervalo_atendimento' => 30, 'retorno_atendimento' => 30],
        ];
        parent::init();
    }
}
