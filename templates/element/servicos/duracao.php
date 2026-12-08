<?php
/** @var \App\Model\Entity\Servico $servico */
$errosDuracao = $servico->getError('duracao');
$duracaoInvalida = !empty($errosDuracao);
?>
<?php if ($duracaoInvalida): ?>
    <style>
        .servicos-duracao-invalida [data-vue="duracao-picker"] .form-control,
        .servicos-duracao-invalida [data-vue="duracao-picker"] .form-select {
            border-color: var(--bs-form-invalid-border-color, #dc3545);
        }
    </style>
<?php endif; ?>
<div class="col-md-3 mb-3<?= $duracaoInvalida ? ' servicos-duracao-invalida' : '' ?>"
    <?php if ($duracaoInvalida): ?>role="group" aria-invalid="true" aria-describedby="servicos-duracao-erros"<?php endif; ?>>
    <div data-vue="duracao-picker" data-duracao-inicial="<?= h($duracaoInvalida ? 0 : ($servico->duracao ?? 0)) ?>">
        <!-- Componente de duração: converte para minutos antes de enviar -->
    </div>
    <?php if ($duracaoInvalida): ?>
        <div id="servicos-duracao-erros" class="invalid-feedback d-block" role="alert">
            <?php foreach ($errosDuracao as $mensagem): ?>
                <div><?= h($mensagem) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
