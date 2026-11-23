<?php
/** @var \App\Model\Entity\Estabelecimento[] $estabelecimentos */
$this->assign('title', 'Selecionar estabelecimento');
?>
<div class="container py-5" style="max-width: 680px">
    <div class="card shadow-sm border-0 rounded-4">
        <div class="card-body p-4 p-md-5">
            <h1 class="h3 mb-2">Selecionar estabelecimento</h1>
            <p class="text-muted mb-4">Escolha a clínica em que deseja trabalhar. Você poderá trocar depois pelo menu.</p>
            <?= $this->Flash->render() ?>
            <?php if (!$estabelecimentos): ?>
                <div class="alert alert-warning" role="alert">
                    Nenhum estabelecimento ativo está vinculado à sua conta.
                    Peça ao administrador que verifique seu acesso.
                </div>
                <?= $this->Html->link('Sair da conta', ['controller' => 'Usuarios', 'action' => 'logout'], ['class' => 'btn btn-outline-secondary']) ?>
            <?php else: ?>
                <?= $this->Form->create(null, ['url' => ['controller' => 'Estabelecimentos', 'action' => 'selecionar']]) ?>
                <fieldset class="mb-4">
                    <legend class="h6 mb-3">Estabelecimentos disponíveis</legend>
                    <?php foreach ($estabelecimentos as $estabelecimento): ?>
                        <label class="d-flex align-items-center gap-3 p-3 border rounded-3 mb-2">
                            <input class="form-check-input m-0" type="radio" name="estabelecimento_id"
                                   value="<?= (int)$estabelecimento->id ?>" required>
                            <span><?= h($estabelecimento->nome_fantasia ?: $estabelecimento->razao_social) ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <?= $this->Form->button('Continuar', ['class' => 'btn btn-primary w-100 rounded-pill']) ?>
                <?= $this->Form->end() ?>
            <?php endif; ?>
        </div>
    </div>
</div>
