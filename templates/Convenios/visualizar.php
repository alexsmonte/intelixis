<?php $this->BreadcrumbsPlus->add([['title' => 'Convênios', 'url' => ['action' => 'index']], ['title' => 'Visualizar']]); ?>
<?= $this->element('barra-titulo', ['title' => $title]) ?>
<div class="card"><div class="card-body">
    <?= $this->element('convenios/resumo', ['convenio' => $convenio]) ?>
</div></div>
