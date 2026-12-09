<?php
/** @var \App\Model\Entity\Cliente $cliente */
$texto = static fn ($valor) => $valor === null || trim((string)$valor) === '' ? '—' : h((string)$valor);
$data = static fn ($valor) => $valor instanceof \Cake\I18n\Date || $valor instanceof \DateTimeInterface ? $valor->format('d/m/Y') : $valor;
$nascimento = $cliente->data_nascimento;
$hoje = new \DateTimeImmutable('today');
$nascimentoData = $nascimento instanceof \Cake\I18n\Date || $nascimento instanceof \DateTimeInterface
    ? new \DateTimeImmutable($nascimento->format('Y-m-d')) : null;
$idade = $nascimentoData !== null && $nascimentoData <= $hoje ? $nascimentoData->diff($hoje)->y : null;
$sexo = ['M' => 'Masculino', 'F' => 'Feminino', 'I' => 'Indefinido'];
$grupos = [
    'Dados pessoais' => ['CPF' => $cliente->documento, 'Nascimento' => $data($nascimento), 'Idade' => $idade === null ? null : $idade . ' anos', 'Sexo' => $sexo[$cliente->sexo] ?? $cliente->sexo],
    'Contato' => ['E-mail' => $cliente->email, 'Telefone' => $cliente->telefone, 'Celular' => $cliente->celular],
    'Endereço' => ['CEP' => $cliente->cep, 'Logradouro' => $cliente->logradouro, 'Número' => $cliente->numero, 'Complemento' => $cliente->complemento, 'Bairro' => $cliente->bairro, 'Cidade' => $cliente->cidade, 'UF' => $cliente->uf],
    'Responsável' => ['Nome' => $cliente->nome_responsavel, 'CPF' => $cliente->documento_responsavel, 'Telefone' => $cliente->telefone_responsavel, 'Parentesco' => $cliente->parentesco_responsavel],
];
// Uma inconsistência histórica de tenant não pode expor dados da outra clínica.
$carteiras = array_filter($cliente->clientes_convenios ?? [], static fn ($cc) => $cc->convenio !== null
    && (int)$cc->convenio->estabelecimento_id === (int)$cliente->estabelecimento_id);
?>
<section class="cliente-resumo">
    <div class="d-flex align-items-center gap-3 mb-3">
        <?php if ($cliente->foto): ?>
            <img src="<?= h($this->Url->build(['controller' => 'Clientes', 'action' => 'foto', $cliente->id])) ?>"
                 alt="Fotografia do paciente" width="80" height="80" class="rounded-circle object-fit-cover">
        <?php endif; ?>
        <div class="text-break">
            <h4 class="mb-1"><?= h($cliente->nome_exibicao) ?></h4>
            <?php if (trim((string)$cliente->nome_social) !== ''): ?>
                <div>Nome civil: <?= $texto($cliente->nome) ?></div>
            <?php endif; ?>
            <div class="text-muted"><?= $texto($cliente->estabelecimento->razao_social ?? null) ?></div>
        </div>
    </div>
    <div class="row g-3 mb-3">
        <?php foreach ($grupos as $titulo => $campos): ?>
            <div class="col-md-6">
                <div class="border rounded p-3 h-100">
                    <h5><?= h($titulo) ?></h5>
                    <dl class="row mb-0">
                        <?php foreach ($campos as $label => $valor): ?>
                            <dt class="col-sm-5"><?= h($label) ?></dt>
                            <dd class="col-sm-7 text-break"><?= $texto($valor) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="border rounded p-3">
        <h5>Carteiras de convênios</h5>
        <?php if (!$carteiras): ?>
            <p class="text-muted mb-0">Nenhuma carteira cadastrada.</p>
        <?php else: ?>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0">
                <thead><tr><th>Convênio</th><th>Carteirinha</th><th>Plano</th><th>Validade</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($carteiras as $cc): ?>
                        <tr>
                            <td class="text-break"><?= $texto($cc->convenio->nome) ?>
                                <?php if (!$cc->convenio->ativar): ?><span class="badge bg-secondary">Convênio inativo</span><?php endif; ?>
                            </td>
                            <td><?= $texto($cc->numero_carteirinha) ?></td>
                            <td><?= $texto($cc->plano) ?></td>
                            <td><?= $texto($data($cc->data_validade)) ?></td>
                            <td><span class="badge <?= $cc->status === 'ATIVO' ? 'bg-success' : ($cc->status === 'SUSPENSO' ? 'bg-warning text-dark' : 'bg-secondary') ?>"><?= $texto($cc->status) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>
</section>
