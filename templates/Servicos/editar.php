<?php
use Cake\Collection\Collection;



$collection = new Collection($servico->periodos);

if (!empty($estabelecimento->periodos))
    $collection = new Collection($servico->periodos);
$agrupados = $collection->groupBy('cadeia_id')->toArray();
$semanal = $agrupados['1'] ?? [];
$disponiveis = $agrupados['2'] ?? [];
$indisponiveis = $agrupados['3'] ?? [];

$this->BreadcrumbsPlus->add([
    ['title' => 'Serviços', 'url' => ['controller' => 'Servicos', 'action' => 'index']],
    ['title' => 'Editar']
]);
?>
<?= $this->element('barra-titulo', ['title' => $title]); ?>

<div class="card w-100 position-relative overflow-hidden">
    <div class="px-4 py-3 border-bottom">
        <div class="card-body p-4">
            <div class="d-flex mb-3 align-items-center">
                <h4 class="card-title mb-0"><?= __('Serviços') ?></h4>
            </div>

            <?= $this->Form->create($servico) ?>

            <div class="col-md-3 mb-3">
                <div class="form-check form-switch">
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
                <div class="col-md-7 mb-3">
                    <?= $this->Form->control('nome', [
                        'label' => 'Nome do Serviço',
                        'placeholder' => 'Digite o nome do serviço',
                        'class' => 'form-control',
                    ]); ?>
                </div>

                <div class="col-md-2 mb-3">
                    <?= $this->Form->control('valor', [
                        'label' => 'Valor',
                        'type' => 'text',
                        'class' => 'form-control',
                        'v-mask' => "'valor'",
                        'templates' => ['inputContainer' => '{{content}}'],
                        'title' => 'Digite o valor em R$',
                        'data-bs-toggle' => 'tooltip',
                        'data-bs-placement' => 'top'
                    ]); ?>
                </div>

                <?= $this->element('servicos/duracao', ['servico' => $servico]) ?>
            </div>

            <div class="row">
                <div class="col-md-12 mb-3">
                    <?= $this->Form->control('descricao', ['label' => 'Descrição', 'class' => 'form-control']); ?>
                </div>
            </div>

            <!-- Convênios -->
            <div class="row">
                <div class="col-md-12 mb-3">
                    <?= $this->Form->control('convenios._ids', [
                        'type' => 'select',
                        'multiple' => 'multiple',
                        'class' => 'select2-multiple form-control',
                        'options' => $convenios,
                        'label' => 'Convênios que cobrem este serviço'
                    ]); ?>
                </div>
            </div>

            <!-- Profissionais -->
            <div class="row">
                <div class="col-md-12 mb-3">
                    <?= $this->Form->control('profissionais._ids', [
                        'type' => 'select',
                        'multiple' => 'multiple',
                        'class' => 'select2-multiple form-control',
                        'options' => $profissionais,
                        'label' => 'Profissionais que atendem este serviço'
                    ]); ?>
                </div>
            </div>

            <!-- Programação semanal Vue -->
            <div data-vue="programacao-semanal" data-programacao-inicial='<?= json_encode($semanal ?? []) ?>'
                data-habilitar-inicial="<?= $servico->habilitar_programacao ? 'true' : 'false' ?>"
                data-token="<?= h($this->request->getAttribute('csrfToken')) ?>"
                data-desabilitar-url="<?= h($this->Url->build(['controller' => 'Servicos', 'action' => 'desabilitarProgramacao', $servico->id])) ?>">
                <!-- Inputs hidden gerados pelo Vue ficarão aqui dentro do form -->
            </div>

            <div data-vue="programacao-personalizada"
                data-programacao-inicial='<?= htmlspecialchars(json_encode($disponiveis ?? []), ENT_QUOTES, 'UTF-8') ?>'
                data-token="<?= h($this->request->getAttribute('csrfToken')) ?>"
                data-base-url="<?= $this->Url->build(['controller' => 'Periodos', 'action' => 'delete'], ['fullBase' => false]) ?>">
                <!-- Inputs hidden gerados pelo Vue ficarão aqui dentro do form -->
            </div>

            <div data-vue="dias-indisponiveis" data-periodos-iniciais='<?= json_encode($indisponiveis ?? []) ?>'
                data-token="<?= h($this->request->getAttribute('csrfToken')) ?>"
                data-base-url="<?= $this->Url->build(['controller' => 'Periodos', 'action' => 'delete'], ['fullBase' => false]) ?>">
            </div>


            <div class="row mt-3">
                <div class="col-md-2 offset-md-10 mb-3">
                    <?= $this->Form->button(__('Salvar'), ['class' => 'justify-content-center w-100 btn btn-success d-flex align-items-center']) ?>
                </div>
            </div>

            <?= $this->Form->end() ?>
        </div>
    </div>
</div>

<!-- vue  -->
<script src="https://unpkg.com/vue@3/dist/vue.global.prod.js"></script>
<?= $this->Html->script('vue/vue-masks.js?v=2.5') ?>
<!-- Componente de duração -->
<?= $this->Html->script('vue/duracao-picker.js?v=2.5') ?>
<?= $this->Html->script('vue/programacao-semanal.js') ?>
<?= $this->Html->script('vue/programacao-personalizada.js') ?>
<?= $this->Html->script('vue/programacao-indisponivel.js') ?>