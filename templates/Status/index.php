<?php
$this->BreadcrumbsPlus->add([['title' => 'Status']]);
?>
<?= $this->element('barra-titulo', ['title' => $title]) ?>
<div class="card">
    <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h4 class="card-title mb-0">Status de agendamentos</h4>
            <?= $this->Html->link('Novo Status', ['action' => 'novo'], ['class' => 'btn btn-success']) ?>
        </div>
        <p class="text-muted">Os status padrão do Intelixis são compartilhados e não podem ser alterados.</p>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Nome</th><th>Cor</th><th>Origem</th><th>Ativo</th><th>Ocupa horário</th><th>Ações</th></tr></thead>
                <tbody>
                <?php foreach ($registros as $registro): ?>
                    <?php
                    $global = $registro->estabelecimento_id === null;
                    $cor = trim((string)$registro->cor);
                    ?>
                    <tr>
                        <td><?= h($registro->nome) ?></td>
                        <td>
                            <?php if (preg_match('/^#[0-9a-fA-F]{6}$/D', $cor)): ?>
                                <span class="d-inline-block border rounded me-2" style="width:1rem;height:1rem;background-color:<?= h($cor) ?>" aria-hidden="true"></span>
                            <?php endif; ?>
                            <?= h($cor !== '' ? $cor : '—') ?>
                        </td>
                        <td><?= $global ? 'Padrão' : 'Personalizado' ?></td>
                        <td><?= $registro->ativar ? 'Sim' : 'Não' ?></td>
                        <td><?= $registro->ocupa_horario ? 'Sim' : 'Não' ?></td>
                        <td class="text-nowrap">
                            <?= $this->Html->link('Visualizar', ['action' => 'visualizar', $registro->id], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                            <?php if (!$global): ?>
                                <?= $this->Html->link('Editar', ['action' => 'editar', $registro->id], ['class' => 'btn btn-sm btn-outline-primary']) ?>
                                <?= $this->Form->postLink('Excluir', ['action' => 'delete', $registro->id], ['class' => 'btn btn-sm btn-outline-danger', 'confirm' => 'Deseja excluir este status?']) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
