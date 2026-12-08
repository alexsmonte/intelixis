<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

class ConveniosProfissional extends Entity
{
    protected array $_accessible = [
        'convenio_id' => true,
        'profissional_id' => true,
        'created' => true,
        'modified' => true,
    ];
}
