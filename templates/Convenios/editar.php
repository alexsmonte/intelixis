<?php
use Cake\Collection\Collection;


$collection = new Collection($convenio->periodos);
$agrupados      = $collection->groupBy('cadeia_id')->toArray();
$semanal        = $agrupados['1'] ?? [];
$disponiveis    = $agrupados['2'] ?? [];
$indisponiveis  = $agrupados['3'] ?? [];


?>

<?php

$this->BreadcrumbsPlus->add([['title' => 'Convênios', 'url' => ['controller' => 'Convenios', 'action' => 'index']], ['title' => 'Editar']]);

?>

<?= $this->element('barra-titulo', ['title' => $title]); ?>

<div class="card w-100 position-relative overflow-hidden">
    <div class="px-4 py-3 border-bottom">
        <div class="card-body p-4">
            <div class="d-flex mb-3 align-items-center">
                <h4 class="card-title mb-0"><?= __('Editar Convênio') ?></h4>
            </div>

            <?= $this->Form->create($convenio) ?>
            <div class="row">
                <div class="form-check form-switch col-md-3 mb-3">
                    <?= $this->Form->checkbox('ativar', [
                        'class' => 'form-check-input',
                        'id' => 'ativar',
                        'default' => true,
                        'hiddenField' => true
                    ]) ?>
                    <?= $this->Form->label('ativar', 'Ativar', ['class' => 'form-check-label']) ?>
                </div>
            </div>
            <div class="row">

                <div class="col-md-3 mb-3">
                    <?= $this->Form->control('nome', ['label' => 'Nome', 'class' => 'form-control',]); ?>
                </div>
                <div class="col-md-3 mb-3">
                    <?= $this->Form->control('registro_ans', ['label' => 'Registro ANS', 'class' => 'form-control',]); ?>
                </div>
                <div class="col-md-3 mb-3">
                    <?= $this->Form->control('cnpj', ['label' => 'CNPJ', 'class' => 'form-control','v-mask' => "'cnpj'"]); ?>
                </div>
                <div class="col-md-3 mb-3">
                    <?= $this->Form->control('telefone', ['label' => 'Telefone', 'class' => 'form-control','v-mask' => "'telefone'"]); ?>
                </div>
                <div class="col-md-3 mb-3">
                    <?= $this->Form->control('email', ['label' => 'Email', 'class' => 'form-control',]); ?>
                </div>
                <div class="col-md-3 mb-3">
                    <?= $this->Form->control('site', ['label' => 'Website', 'class' => 'form-control',]); ?>
                </div>

                <!-- Profissionais -->
                <div class="row">
                    <div class="col-md-12 mb-3">
                        <?= $this->Form->control('profissionais._ids', [
                            'type' => 'select',
                            'multiple' => 'multiple',
                            'class' => 'select2-multiple form-control',
                            'options' => $profissionais,
                            'label' => 'Profissionais que atendem este convênio'
                        ]); ?>
                    </div>
                </div>
                <!-- Servicos -->
                <div class="row">
                    <div class="col-md-12 mb-3">
                        <?= $this->Form->control('servicos._ids', [
                            'type' => 'select',
                            'multiple' => 'multiple',
                            'class' => 'select2-multiple form-control',
                            'options' => $servicos,
                            'label' => ' Serviços cobertos por este convênio'
                        ]); ?>
                    </div>
                </div>

                <!-- Programação semanal Vue -->
                <div data-vue="programacao-semanal" data-desabilitar-url="<?= h($this->Url->build(['controller' => 'Convenios', 'action' => 'desabilitarProgramacao', $convenio->id])) ?>"
                                 data-habilitar-inicial="<?= $convenio->habilitar_programacao ? 'true' : 'false' ?>"
                                 data-programacao-inicial='<?= h(json_encode($semanal ?? [])) ?>'
								
                                 data-token="<?= h($this->request->getAttribute('csrfToken')) ?>"
                                 data-base-url="<?= $this->Url->build(['controller'=>'Periodos', 'action' =>'delete'], ['fullBase' => true]) ?>">
                                <!-- Inputs hidden gerados pelo Vue ficarão aqui dentro do form -->
	                            </div>

                <div data-vue="programacao-personalizada"
                                        data-programacao-inicial='<?= htmlspecialchars(json_encode($disponiveis ?? []), ENT_QUOTES, 'UTF-8') ?>'
                                        data-token="<?= h($this->request->getAttribute('csrfToken')) ?>"
                                        data-base-url="<?= $this->Url->build(['controller'=>'Periodos', 'action' =>'delete'], ['fullBase' => false]) ?>"
                                >
                                        <!-- Inputs hidden gerados pelo Vue ficarão aqui dentro do form -->
                                </div>

                                <div data-vue="dias-indisponiveis"
                                        data-periodos-iniciais='<?= h(json_encode($indisponiveis ?? [])) ?>'
                                         data-token="<?= h($this->request->getAttribute('csrfToken')) ?>"
                                         data-base-url="<?= $this->Url->build(['controller'=>'Periodos', 'action' =>'delete'], ['fullBase' => false]) ?>"
                                >
                                </div>

                <div class="col-md-12">
                    <div class="row">
                        <div class="col-md-2 offset-md-10  mb-3">
                            <?= $this->Form->button(__('Salvar'), ['class' => 'justify-content-center w-100 btn btn-success d-flex align-items-center']) ?>
                        </div>
                        <?= $this->Form->end() ?>
                    </div>
                </div>

            </div>

        </div>
    </div>
</div>

<!-- vue  -->
<script src="https://unpkg.com/vue@3/dist/vue.global.prod.js"></script>
<!-- Vue e componentes programacao.js -->
<?= $this->Html->script('vue/programacao-semanal.js') ?>
<?= $this->Html->script('vue/programacao-personalizada.js') ?>
<?= $this->Html->script('vue/programacao-indisponivel.js') ?>
<?= $this->Html->script('vue/vue-masks.js?v=' . filemtime(WWW_ROOT . 'js/vue/vue-masks.js')) ?>
