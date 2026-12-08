<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * ConveniosServico Entity
 *
 * @property int $id
 * @property int $convenio_id
 * @property int $servico_id
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 *
 * @property \App\Model\Entity\Convenio $convenio
 * @property \App\Model\Entity\Servico $servico
 */
class ConveniosServico extends Entity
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
        'convenio_id' => true,
        'servico_id' => true,
        'created' => true,
        'modified' => true,
        'convenio' => true,
        'servico' => true,
    ];
}
