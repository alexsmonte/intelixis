<?php
declare(strict_types=1);

namespace App\Test\Fixture\Security;

use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\TestSuite\Fixture\TestFixture;

class UsuariosFixture extends TestFixture
{
    public const SENHA = 'SenhaFicticiaTeste!123';

    public string $table = 'usuarios';

    public function init(): void
    {
        // Fixtures escrevem diretamente no banco; o mutator da entidade não é chamado.
        $hash = (new DefaultPasswordHasher())->hash(self::SENHA);
        $this->records = [
            ['id' => 9101, 'conta_id' => 9101, 'nome' => 'Master A', 'email' => 'master-a@example.invalid', 'ativar' => true, 'tipo' => 'master'],
            ['id' => 9102, 'conta_id' => 9101, 'nome' => 'Usuario A1', 'email' => 'usuario-a1@example.invalid', 'ativar' => true, 'tipo' => 'usuario'],
            ['id' => 9103, 'conta_id' => 9101, 'nome' => 'Usuario inativo', 'email' => 'inativo-a@example.invalid', 'ativar' => false, 'tipo' => 'usuario'],
            ['id' => 9104, 'conta_id' => 9101, 'nome' => 'Usuario A2', 'email' => 'usuario-a2@example.invalid', 'ativar' => true, 'tipo' => 'usuario'],
            ['id' => 9105, 'conta_id' => 9101, 'nome' => 'Usuario sem vinculo', 'email' => 'sem-vinculo@example.invalid', 'ativar' => true, 'tipo' => 'usuario'],
            ['id' => 9106, 'conta_id' => 9101, 'nome' => 'Usuario multi', 'email' => 'multi-a@example.invalid', 'ativar' => true, 'tipo' => 'usuario'],
            ['id' => 9107, 'conta_id' => 9102, 'nome' => 'Master B', 'email' => 'master-b@example.invalid', 'ativar' => true, 'tipo' => 'master'],
            ['id' => 9108, 'conta_id' => 9102, 'nome' => 'Usuario B1', 'email' => 'usuario-b1@example.invalid', 'ativar' => true, 'tipo' => 'usuario'],
        ];
        foreach ($this->records as &$record) {
            $record['password'] = $hash;
            $record['profissional_id'] = null;
        }
        unset($record);
        parent::init();
    }
}
