<?php
$this->BreadcrumbsPlus->add([['title' => 'Status', 'url' => ['action' => 'index']], ['title' => 'Visualizar']]);
$global = $registro->estabelecimento_id === null;
$cor = trim((string)$registro->cor);
?>
<?= $this->element('barra-titulo', ['title' => $title]) ?>
<div class="card">
    <div class="card-body">
        <h4 class="card-title mb-3"><?= h($registro->nome) ?></h4>
        <dl class="row">
            <dt class="col-sm-3">Origem</dt><dd class="col-sm-9"><?= $global ? 'Padrão do Intelixis' : 'Personalizado' ?></dd>
            <dt class="col-sm-3">Cor</dt><dd class="col-sm-9">
                <?php if (preg_match('/^#[0-9a-fA-F]{6}$/D', $cor)): ?>
                    <span class="d-inline-block border rounded me-2" style="width:1rem;height:1rem;background-color:<?= h($cor) ?>" aria-hidden="true"></span>
                <?php endif; ?>
                <?= h($cor !== '' ? $cor : '—') ?>
            </dd>
            <dt class="col-sm-3">Ativo</dt><dd class="col-sm-9"><?= $registro->ativar ? 'Sim' : 'Não' ?></dd>
            <dt class="col-sm-3">Ocupa horário</dt><dd class="col-sm-9"><?= $registro->ocupa_horario ? 'Sim' : 'Não' ?></dd>
        </dl>
        <div class="d-flex gap-2">
            <?= $this->Html->link('Voltar', ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
            <?php if (!$global): ?>
                <?= $this->Html->link('Editar', ['action' => 'editar', $registro->id], ['class' => 'btn btn-primary']) ?>
            <?php endif; ?>
        </div>
    </div>
</div>
