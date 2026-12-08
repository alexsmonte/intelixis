<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * ProfissionaisServico Entity
 *
 * @property int $id
 * @property int $profissional_id
 * @property int $servico_id
 * @property bool|null $tem_horario_personalizado
 * @property bool|null $tem_preco_personalizado
 * @property bool|null $tem_duracao_personalizada
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 *
 * @property \App\Model\Entity\Profissional $profissional
 * @property \App\Model\Entity\Servico $servico
 */
class ProfissionaisServico extends Entity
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
        'profissional_id' => true,
        'servico_id' => true,
        'tem_horario_personalizado' => true,
        'tem_preco_personalizado' => true,
        'tem_duracao_personalizada' => true,
        'created' => true,
        'modified' => true,
        'profissional' => true,
        'servico' => true,
    ];
}
