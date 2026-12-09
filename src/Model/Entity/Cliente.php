<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Cliente Entity
 *
 * @property int $id
 * @property int $estabelecimento_id
 * @property string $nome
 * @property string|null $nome_social
 * @property string $nome_exibicao
 * @property string|null $documento
 * @property string|null $email
 * @property string|null $telefone
 * @property string|null $celular
 * @property string|null $cep
 * @property string|null $endereco
 * @property string|null $cidade
 * @property string|null $bairro
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 *
 * @property \App\Model\Entity\Estabelecimento $estabelecimento
 * @property \App\Model\Entity\Agendamento[] $agendamentos
 */
class Cliente extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'estabelecimento_id' => true,
        'nome' => true,
        'nome_social' => true,
        'sexo' => true,
        'documento' => true,
        'data_nascimento' => true,
        'email' => true,
        'telefone' => true,
        'celular' => true,
        'cep' => true,
        'logradouro' => true,
        'numero' => true,
        'complemento' => true,
        'cidade' => true,
        'uf' => true,
        'bairro' => true,
        'nome_responsavel' => true,
        'documento_responsavel' => true,
        'telefone_responsavel' => true,
        'parentesco_responsavel' => true,
        'created' => false,
        'modified' => false,
        'estabelecimento' => true,
        'agendamentos' => true,
        'clientes_convenios' => true,
        'foto' => false,
    ];

    protected array $_virtual = ['nome_exibicao'];

    protected function _getNomeExibicao(): string
    {
        $social = trim((string)($this->_fields['nome_social'] ?? ''));
        return $social !== '' ? $social : trim((string)($this->_fields['nome'] ?? ''));
    }

    protected function _getFoto(): bool
    {
        return !empty($this->_fields['foto']);
    }
}
