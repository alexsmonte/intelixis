<?php
/** @var \App\Model\Entity\Convenio $convenio */
$texto = static fn ($valor) => $valor === null || $valor === '' ? '—' : h((string)$valor);
$hora = static fn ($valor) => $valor instanceof \DateTimeInterface ? $valor->format('H:i') : $valor;
$data = static fn ($valor) => $valor instanceof \DateTimeInterface ? $valor->format('d/m/Y') : $valor;
$grupos = [1 => 'Programação semanal', 2 => 'Disponibilidade personalizada', 3 => 'Indisponibilidade'];
$dias = [1 => 'Domingo', 2 => 'Segunda-feira', 3 => 'Terça-feira', 4 => 'Quarta-feira', 5 => 'Quinta-feira', 6 => 'Sexta-feira', 7 => 'Sábado'];
?>
<section class="convenio-resumo">
    <div class="d-flex align-items-center justify-content-between gap-2 mb-3">
        <h4 class="mb-0 text-break"><?= h($convenio->nome) ?></h4>
        <span class="badge <?= $convenio->ativar ? 'bg-success' : 'bg-secondary' ?>"><?= $convenio->ativar ? 'Ativo' : 'Inativo' ?></span>
    </div>
    <dl class="row mb-3">
        <?php foreach (['registro_ans' => 'Registro ANS', 'cnpj' => 'CNPJ', 'telefone' => 'Telefone', 'email' => 'E-mail', 'site' => 'Site'] as $campo => $label): ?>
            <dt class="col-sm-4"><?= h($label) ?></dt>
            <dd class="col-sm-8 text-break"><?= $texto($convenio->get($campo)) ?></dd>
        <?php endforeach; ?>
    </dl>
    <div class="row g-3 mb-3">
        <?php foreach (['profissionais' => 'Profissionais que atendem', 'servicos' => 'Serviços cobertos'] as $campo => $label): ?>
            <div class="col-md-6">
                <div class="border rounded p-3 h-100">
                    <h5><?= h($label) ?></h5>
                    <?php if (empty($convenio->get($campo))): ?>
                        <p class="text-muted mb-0">Nenhum vínculo cadastrado.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($convenio->get($campo) as $item): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between gap-2">
                                    <span class="text-break"><?= h($item->nome) ?></span>
                                    <?php if (!$item->ativar): ?><span class="badge bg-secondary align-self-center">Inativo</span><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="border rounded p-3">
        <h5>Programação de horários</h5>
        <p class="mb-2">Programação semanal: <strong><?= $convenio->habilitar_programacao ? 'Habilitada' : 'Desabilitada' ?></strong></p>
        <?php if (empty($convenio->periodos)): ?>
            <p class="text-muted mb-0">Nenhuma programação cadastrada.</p>
        <?php else: ?>
            <?php foreach ($grupos as $cadeia => $label): ?>
                <?php $linhas = array_filter($convenio->periodos, static fn ($p) => (int)$p->cadeia_id === $cadeia); ?>
                <?php if (!$linhas) { continue; } ?>
                <h6 class="mt-3"><?= h($label) ?></h6>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                    <thead><tr><th><?= $cadeia === 1 ? 'Dia da semana' : 'Data' ?></th><th>Início</th><th>Fim</th><th>Escopo</th></tr></thead>
                    <tbody>
                    <?php foreach ($linhas as $p): ?>
                        <tr><td><?= $texto($cadeia === 1 ? ($dias[(int)$p->dia_semana] ?? $p->dia_semana) : $data($p->data_personalizada)) ?></td>
                            <td><?= $texto($hora($p->data_hora_inicio)) ?></td><td><?= $texto($hora($p->data_hora_fim)) ?></td>
                            <td><?= $p->profissional_id || $p->servico_id || $p->local_id ? 'Combinada' : 'Convênio' ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
