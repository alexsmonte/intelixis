<?php $this->BreadcrumbsPlus->add([['title' => 'Pacientes', 'url' => ['action' => 'index']], ['title' => 'Visualizar']]); ?>
<?= $this->element('barra-titulo', ['title' => $title]) ?>
<div class="card"><div class="card-body">
    <?= $this->element('clientes/resumo', ['cliente' => $cliente]) ?>
    <div class="d-flex gap-2 mt-3">
        <?= $this->Html->link('Editar', ['action' => 'editar', $cliente->id], ['class' => 'btn btn-primary']) ?>
        <?= $this->Html->link('Voltar', ['action' => 'index'], ['class' => 'btn btn-secondary']) ?>
    </div>
</div></div>
