<?php
/** @var \App\Model\Entity\Estabelecimento $estabelecimento */
$this->assign('title', 'Cadastrar primeira clínica');
?>
<div class="container py-5" style="max-width:850px">
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4 p-md-5">
            <h1 class="h3 mb-2">Cadastre sua primeira clínica</h1>
            <p class="text-muted mb-4">Você será vinculado automaticamente como responsável pelo estabelecimento.</p>
            <?= $this->Flash->render() ?>
            <?= $this->Form->create($estabelecimento, ['url' => ['controller' => 'Estabelecimentos', 'action' => 'primeiroCadastro']]) ?>
            <div class="row g-3">
                <div class="col-md-6"><?= $this->Form->control('razao_social', ['label' => 'Razão social', 'class' => 'form-control', 'required' => true]) ?></div>
                <div class="col-md-6"><?= $this->Form->control('nome_fantasia', ['label' => 'Nome da clínica', 'class' => 'form-control', 'required' => true]) ?></div>
                <div class="col-md-6"><?= $this->Form->control('cpf_cnpj', ['label' => 'CPF/CNPJ da clínica', 'class' => 'form-control', 'required' => true]) ?></div>
                <div class="col-md-6"><?= $this->Form->control('email', ['label' => 'E-mail da clínica', 'type' => 'email', 'class' => 'form-control', 'required' => true]) ?></div>
                <div class="col-md-6"><?= $this->Form->control('telefone', ['label' => 'Telefone', 'class' => 'form-control']) ?></div>
                <div class="col-md-6"><?= $this->Form->control('cep', ['label' => 'CEP', 'class' => 'form-control']) ?></div>
                <div class="col-md-8"><?= $this->Form->control('logradouro', ['label' => 'Endereço', 'class' => 'form-control']) ?></div>
                <div class="col-md-4"><?= $this->Form->control('numero', ['label' => 'Número', 'class' => 'form-control']) ?></div>
                <div class="col-md-6"><?= $this->Form->control('bairro', ['label' => 'Bairro', 'class' => 'form-control']) ?></div>
                <div class="col-md-4"><?= $this->Form->control('cidade', ['label' => 'Cidade', 'class' => 'form-control']) ?></div>
                <div class="col-md-2"><?= $this->Form->control('uf', ['label' => 'UF', 'class' => 'form-control', 'maxlength' => 2]) ?></div>
            </div>
            <div class="mt-4"><?= $this->Form->button('Criar minha clínica', ['class' => 'btn btn-primary w-100']) ?></div>
            <?= $this->Form->end() ?>
            <div class="mt-3"><?= $this->Html->link('Sair', ['controller' => 'Usuarios', 'action' => 'logout']) ?></div>
        </div>
    </div>
</div>
