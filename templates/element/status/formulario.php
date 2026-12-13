<?php
$this->BreadcrumbsPlus->add([['title' => 'Status', 'url' => ['action' => 'index']], ['title' => $title]]);
?>
<?= $this->element('barra-titulo', ['title' => $title]) ?>
<div class="card">
    <div class="card-body">
        <?= $this->Form->create($registro) ?>
        <div class="row">
            <div class="col-md-8 mb-3">
                <?= $this->Form->control('nome', ['label' => 'Nome', 'class' => 'form-control', 'maxlength' => 30, 'required' => true]) ?>
            </div>
            <div class="col-md-4 mb-3">
                <?= $this->Form->control('cor', ['label' => 'Cor', 'class' => 'form-control', 'type' => 'text', 'maxlength' => 10, 'placeholder' => '#123456']) ?>
                <div class="form-text">Use uma cor hexadecimal, por exemplo #123456.</div>
            </div>
        </div>
        <div class="form-check form-switch mb-3">
            <?= $this->Form->checkbox('ativar', ['class' => 'form-check-input', 'id' => 'ativar']) ?>
            <?= $this->Form->label('ativar', 'Ativo', ['class' => 'form-check-label']) ?>
            <?= $this->Form->error('ativar') ?>
        </div>
        <div class="form-check form-switch mb-3">
            <?= $this->Form->checkbox('ocupa_horario', ['class' => 'form-check-input', 'id' => 'ocupa-horario']) ?>
            <?= $this->Form->label('ocupa_horario', 'Ocupa horário', ['class' => 'form-check-label', 'for' => 'ocupa-horario']) ?>
            <?= $this->Form->error('ocupa_horario') ?>
            <div class="form-text">Define se os agendamentos com este status devem ocupar um horário. A integração com o motor de disponibilidade será concluída no HOM-006.</div>
        </div>
        <div class="d-flex gap-2 justify-content-end">
            <?= $this->Html->link('Voltar', ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
            <?= $this->Form->button('Salvar', ['class' => 'btn btn-success']) ?>
        </div>
        <?= $this->Form->end() ?>
    </div>
</div>
