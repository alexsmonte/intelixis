<?php
use Cake\I18n\FrozenTime;

$this->BreadcrumbsPlus->add([['title' => 'Agendamentos']]);
$segundos = ($estabelecimento->intervalo_atendimento ?? 30) * 60;
$retornoAtendimento = $this->request->getSession()
    ->read('Auth.Estabelecimento.retorno_atendimento');

?>
<meta name="csrfToken" content="<?= $this->request->getAttribute('csrfToken') ?>">

<?php
$conveniosOpcoes = [];
if (!empty($convenios)) {
    foreach ($convenios as $id => $nome) {
        $conveniosOpcoes[] = ['id' => $id, 'text' => $nome];
    }
}
$conveniosStr = json_encode($conveniosOpcoes);
?>
<div data-vue="generic-modal" data-title="Cadastrar Cliente"
    data-submit-url="<?= $this->Url->build(['controller' => 'Clientes', 'action' => 'novo'], ['fullBase' => true]) ?>"
    data-reset-on-success="true" data-trigger-btn="#btnAbrirCadastroCliente" data-modal-size="modal-xl" data-fields='[
        {"name":"toggle_nome_social", "label":"Incluir Nome Social", "type":"switch", "col": 12},
        {"name":"nome","label":"Nome Completo","type":"text","id":"nome","col":6,"placeholder":"Digite o nome","mask":"nome"},
        {"name":"nome_social","label":"Nome Social","type":"text","id":"nome_social","col":6,"dependsOn":"toggle_nome_social"},
        {"name":"data_nascimento","label":"Nascimento","type":"date","id":"data_nascimento","col":3},
        {"name":"sexo","label":"Sexo","type":"select","id":"sexo","col":3,"options":{"M":"Masculino","F":"Feminino","I":"Indefinido"},"empty":"Selecione"},
        {"name":"documento","label":"CPF","type":"text","id":"documento","col":3,"mask":"cpf"},
        {"name":"email","label":"Email","type":"email","id":"email","col":3},
        {"name":"telefone","label":"Telefone","type":"text","id":"telefone","col":4,"mask":"telefone"},
        {"name":"celular","label":"Celular","type":"text","id":"celular","col":4,"mask":"celular"},
        {"name":"cep","label":"CEP","vueComponent":"cep-autocomplete","id":"cep","col":4},
        {"name":"logradouro","label":"Logradouro","type":"text","id":"logradouro","col":7,"autocompleteField":true},
        {"name":"numero","label":"Número","type":"text","id":"numero", "col":2},
        {"name":"complemento","label":"Complemento","type":"text","id":"complemento","col":3},
        {"name":"bairro","label":"Bairro","type":"text","id":"bairro","col":5,"autocompleteField":true},
        {"name":"cidade","label":"Cidade","type":"text","id":"cidade","col":5,"autocompleteField":true},
        {"name":"uf","label":"UF","type":"text","id":"uf","col":2,"autocompleteField":true},
        {"name":"toggle_responsavel", "label":"Cadastrar Responsável Legal", "type":"switch", "col": 12},
        {"type":"html", "content":"<div class=\"col-md-12 mt-2 mb-2\"><h6 class=\"border-bottom pb-2\">Responsável Legal:</h6></div>", "dependsOn":"toggle_responsavel"},
        {"name":"nome_responsavel","label":"Nome do Responsável","type":"text","id":"nome_responsavel","col":4, "dependsOn":"toggle_responsavel"},
        {"name":"documento_responsavel","label":"CPF","type":"text","id":"documento_responsavel","col":3,"mask":"cpf", "dependsOn":"toggle_responsavel"},
        {"name":"telefone_responsavel","label":"Telefone/Celular","type":"text","id":"telefone_responsavel","col":3,"mask":"celular", "dependsOn":"toggle_responsavel"},
        {"name":"parentesco_responsavel","label":"Parentesco","type":"text","id":"parentesco_responsavel","col":2, "dependsOn":"toggle_responsavel"},
        {"type":"html", "content":"<div class=\"col-md-12 mt-4 mb-2\"><h6 class=\"border-bottom pb-2\">Convênios / Planos de Saúde:</h6></div>"},
        {"name":"convenios", "vueComponent":"convenios-cliente", "col": 12, "dataAttributes": { "data-convenios-opcoes": <?= h(json_encode($conveniosStr, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_TAG | JSON_HEX_QUOT)) ?> } }
     ]'>
</div>

<!-- INTELIXIS-INT03-CLIENTE-CRIADO -->
<script>
// Preenche a selecao do cliente no agendamento apos cadastramento rapido.
document.addEventListener('intelixis:cliente-criado', function (event) {
    const cliente = event.detail || {};
    const id = Number(cliente.id);
    const nomeExibicao = typeof cliente.nome_exibicao === 'string' ? cliente.nome_exibicao.trim() : '';
    const nome = nomeExibicao || (typeof cliente.nome === 'string' ? cliente.nome.trim() : '');
    if (!Number.isSafeInteger(id) || id < 1 || !nome) return;

    const idCampo = document.querySelector('#frmAgendarConsulta input[name="cliente_id"]');
    const nomeCampo = document.getElementById('titulo');
    if (!idCampo || !nomeCampo) return;

    idCampo.value = String(id);
    nomeCampo.value = nome;
    nomeCampo.dispatchEvent(new Event('change', { bubbles: true }));

    for (const elementoId of ['lista-sugestoes', 'lista-retorno']) {
        const el = document.getElementById(elementoId);
        if (el) el.textContent = '';
    }
    for (const elementoId of ['box-sugestoes', 'box-retorno']) {
        const el = document.getElementById(elementoId);
        if (el) el.style.display = 'none';
    }
    if (window.jQuery) {
        const $campo = window.jQuery(nomeCampo);
        if ($campo.data('ui-autocomplete')) $campo.autocomplete('close');
    }
});
</script>
<!-- FIM INTELIXIS-INT03-CLIENTE-CRIADO -->

<div class="card">
    <div class="card-body calender-sidebar app-calendar">
        <div id="calendar"></div>
    </div>
</div>
<!-- BEGIN MODAL BUSCAR -->
<div class="modal fade" id="mdlBusca" tabindex="-1" aria-labelledby="eventModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="eventModalLabel">
                    Buscar por
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-12 mb-1">
                        <?= $this->Form->control('buscar_titulo', ['label' => 'Buscar por nome do cliente, cpf, telefone', 'class' => 'form-control']); ?>
                    </div>
                    <div class="col-md-12 mb-1">
                        <?= $this->Form->control('buscar_profissional', ['label' => 'Buscar por profissional', 'class' => 'selectpicker', 'multiple' => true, 'data-live-search' => true, 'data-none-selected-text' => 'Meus profissionais', 'options' => $profissionais, 'empty' => true]); ?>
                    </div>
                    <div class="col-md-12 mb-1">
                        <?= $this->Form->control('buscar_servicos', ['label' => 'Buscar por serviços', 'class' => 'selectpicker', 'multiple' => true, 'data-live-search' => true, 'data-none-selected-text' => 'Meus serviços', 'options' => $servicos, 'empty' => true]); ?>
                    </div>
                    <div class="col-md-12 mb-1">
                        <?= $this->Form->control('buscar_convenios', ['label' => 'Buscar por convénios', 'class' => 'selectpicker', 'multiple' => true, 'data-live-search' => true, 'data-none-selected-text' => 'Meus convénios', 'options' => $convenios, 'empty' => true]); ?>
                    </div>
                    <div class="col-md-12 mb-1">
                        <?= $this->Form->control('buscar_local', ['label' => 'Buscar por local', 'class' => 'selectpicker', 'multiple' => true, 'data-live-search' => true, 'data-none-selected-text' => 'Meus locais', 'options' => $locais, 'empty' => true]); ?>
                    </div>
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn bg-danger-subtle text-danger" data-bs-dismiss="modal">Fechar</button>
                <button type="button" class="btn bg-primary-subtle text-primary" id="limpar">Limpar</button>
                <button type="button" class="btn btn-success" id="buscar">Buscar</button>
            </div>
        </div>
    </div>
</div>
<!-- BEGIN MODAL FILTRAR -->
<div class="modal fade" id="mdlFiltrar" tabindex="-1" aria-labelledby="eventModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title" id="eventModalLabel">Encontrar horários disponíveis por</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <form id="filtrosForm2" class="row g-3">

                    <div class="col-md-12">
                        <label class="form-label">Profissional</label>
                        <select class="form-select" id="filtrar-profissional">
                            <option value="">Todos os profissionais</option>
                            <?php foreach ($profissionais as $id => $nome): ?>
                                <option value="<?= $id ?>"><?= h($nome) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Serviço</label>
                        <select class="form-select" id="filtrar-servico">
                            <option value="">Todos os serviços</option>
                            <?php foreach ($servicos as $id => $nome): ?>
                                <option value="<?= $id ?>"><?= h($nome) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Local</label>
                        <select class="form-select" id="filtrar-local">
                            <option value="">Todos os locais</option>
                            <?php foreach ($locais as $id => $nome): ?>
                                <option value="<?= $id ?>"><?= h($nome) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Convênio</label>
                        <select class="form-select" id="filtrar-convenio">
                            <option value="">Todos os convênios</option>
                            <?php foreach ($convenios as $id => $nome): ?>
                                <option value="<?= h($id) ?>"><?= h($nome) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 mt-12">



                        <div id="loading2" class="spinner-border spinner-border-sm text-primary ms-2 d-none"
                            role="status"><span class="visually-hidden">Carregando...</span></div>
                    </div>

                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn bg-danger-subtle text-danger" data-bs-dismiss="modal">
                    Fechar
                </button>

                <button type="button" class="btn bg-primary-subtle text-primary" id="btnLimparFiltros"
                    class="btn btn-secondary ms-2">
                    <i class="bi bi-x-circle"></i> Limpar
                </button>

                <button type="button" class="btn bg-success-subtle text-success" id="btnAplicarFiltros"
                    class="btn btn-primary">
                    <i class="bi bi-filter"></i> Filtrar
                </button>

            </div>

        </div>
    </div>
</div>
<!-- BEGIN MODAL AGENDAMENTO -->
<div class="modal fade" id="mdlAgendamento" tabindex="-1" aria-labelledby="eventModalLabel" aria-hidden="true">
    <?= $this->Form->create(null, ['url' => ['controller' => 'Agendamentos', 'action' => 'novo'], 'id' => 'frmAgendarConsulta']) ?>
    <?= $this->Form->control('id', ['type' => 'hidden', 'value' => '']); ?>
    <div class="modal-dialog modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="eventModalLabel">
                    Agendamento
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <?= $this->Form->control('cliente_id', ['type' => 'hidden', 'value' => '']); ?>
                        <label for="titulo">Nome do cliente</label>
                        <div class="input-group text">
                            <input type="text" name="titulo" class="form-control form-control-lg" id="titulo"
                                autocomplete="off" aria-label="" aria-describedby="basic-addon1">
                            <button class="btn btn-primary" type="button" id="btnAbrirCadastroCliente"
                                data-bs-toggle="tooltip" data-bs-placement="top" title="Adicionar cliente">
                                <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round"
                                    class="icon icon-tabler icons-tabler-outline icon-tabler-user-plus">
                                    <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                                    <path d="M8 7a4 4 0 1 0 8 0a4 4 0 0 0 -8 0" />
                                    <path d="M16 19h6" />
                                    <path d="M19 16v6" />
                                    <path d="M6 21v-2a4 4 0 0 1 4 -4h4" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <?= $this->Form->control('profissional_id', ['label' => 'Profissional', 'data-live-search' => '1', 'data-none-selected-text' => 'Meus profissionais', 'class' => 'form-select form-control-lg', 'options' => $profissionais, 'empty' => true]); ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('servico_id', ['label' => 'Serviço', 'class' => 'form-select', 'options' => $servicos, 'empty' => true]); ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('local_id', ['label' => 'Local', 'class' => 'form-select', 'options' => $locais, 'empty' => true]); ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('convenio_id', ['label' => 'Convênio', 'class' => 'form-select', 'options' => $convenios, 'empty' => true]); ?>
                    </div>
                    <div class="col-md-12">
                        <div class="row" id="status-agendamento-opcoes">
                            <?php foreach ($status as $dadosStatus) { ?>
                                <div class="col-md-3 mb-4">
                                    <div class="form-check form-check-outline">
                                        <input
                                            class="form-check-input form-check-status-<?= (int)$dadosStatus->id ?>"
                                            type="radio"
                                            id="check-status-<?= (int)$dadosStatus->id ?>"
                                            name="statu_id" value="<?= (int)$dadosStatus->id ?>">
                                        <label class="form-check-label"
                                            for="check-status-<?= (int)$dadosStatus->id ?>"><?= h($dadosStatus->nome) ?></label>
                                    </div>
                                </div>
                            <?php } ?>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <?= $this->Form->control('data_inicio', ['label' => 'Data', 'class' => 'form-control', 'type' => 'date']); ?>
                    </div>
                    <div class="col-md-3">
                        <?= $this->Form->control('hora_inicio', ['label' => 'Hora início', 'class' => 'form-control', 'type' => 'time', 'step' => 60]); ?>
                    </div>
                    <?= $this->Form->control('data_fim', ['type' => 'hidden', 'disabled' => true, 'value' => '']); ?>
                    <?= $this->Form->control('hora_fim', ['type' => 'hidden', 'disabled' => true, 'value' => '']); ?>
                    <div class="col-md-3">
                        <?= $this->Form->control('recorrencia', ['label' => 'Recorrência', 'class' => 'form-control', 'placeholder' => 'Exemplo: 4']); ?>
                    </div>
                    <div class="col-md-3">
                        <?= $this->Form->control('peridos', ['label' => 'Períodos', 'class' => 'form-select', 'options' => ['semanal' => 'Semanal', 'quinzenal' => 'Quinzenal', 'mensal' => 'Mensal', 'trimestral' => 'Trimestral', 'semestral' => 'Semestral',  'anual' => 'Anual'], 'empty' => true]); ?>
                    </div>

                    <?php if ($retornoAtendimento > 0): ?>
                        <div class="col-md-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="chkRetorno">
                                <label class="form-check-label" for="chkRetorno">
                                    Retorno em <?= $retornoAtendimento ?> dias:
                                    : <br><br>
                                </label>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="col-md-12 mb-3" id="box-retorno" style="display:none;">
                        <label style="color:#6c757d; font-weight:400;">Sugestão de Retorno:</label>
                        <div id="lista-retorno"></div>
                    </div>

                    <div class="col-md-12 mb-3" id="box-sugestoes" style="display:none;">
                        <label style="color:#6c757d; font-weight:400;">Sugestão de Recorrência:</label>
                        <div id="lista-sugestoes"></div>
                    </div>

                    <div class="col-md-12">
                        <?= $this->Form->control('descricao', ['label' => 'Observações', 'class' => 'form-control']); ?>
                    </div>
                    <div class="col-md-12">
                        <?= $this->Form->control('liberado', ['type' => 'hidden', 'class' => 'form-control']); ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn bg-danger-subtle text-danger" data-bs-dismiss="modal">
                    Fechar
                </button>
                <button type="button" class="btn btn-success btn-salvar-agendamento"
                    data-fc-event-public-id="">Salvar</button>
            </div>
        </div>
    </div>
    <?= $this->Form->end() ?>
</div>
<!-- END MODAL -->


<script src="https://unpkg.com/vue@3/dist/vue.global.prod.js"></script>
<?= $this->Html->script('vue/vue-masks.js?v=' . filemtime(WWW_ROOT . 'js/vue/vue-masks.js')) ?>
<?= $this->Html->script('vue/generic-modal.js?v=' . filemtime(WWW_ROOT . 'js/vue/generic-modal.js')) ?>
<?= $this->Html->script('vue/form-cadastrar.js') ?>
<?= $this->Html->script('vue/cep-autocomplete.js?v=' . filemtime(WWW_ROOT . 'js/vue/cep-autocomplete.js')) ?>
<?= $this->Html->script('vue/convenios-cliente.js?v=' . filemtime(WWW_ROOT . 'js/vue/convenios-cliente.js')) ?>

<?= $this->Html->script([
    'https://cdnjs.cloudflare.com/ajax/libs/moment.js/2.30.1/moment.min.js',
    'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.19/index.global.min.js',
    'https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.19/locales-all.global.min.js',
    'https://code.jquery.com/ui/1.14.1/jquery-ui.min.js',
    'jquery.form.min.js',
    'ui.datepicker-pt-BR.js',
    'plugins/bootstrap-select-min.js'
]); ?>

<?= $this->Html->css(['https://cdnjs.cloudflare.com/ajax/libs/jqueryui/1.14.1/themes/base/jquery-ui.min.css', 'plugins/bootstrap-select.css']); ?>

<script>
    function toNullInt(value) {
        return value === "" || value === undefined || value === null
            ? null
            : Number(value);
    }
    document.addEventListener("DOMContentLoaded", function () {
        /*========Calender Js=========*/

        var newDate = new Date();

        function getDynamicMonth() {
            let getMonthValue = newDate.getMonth();
            let _getUpdatedMonthValue = getMonthValue + 1;
            return _getUpdatedMonthValue < 10 ? `0${_getUpdatedMonthValue}` : `${_getUpdatedMonthValue}`;
        }

        var salvarAgendamento = document.querySelector(".btn-salvar-agendamento");

        var calendarEl = document.querySelector("#calendar");

        var checkWidowWidth = function () {
            return window.innerWidth <= 1199;
        };

        var calendarHeaderToolbar = {
            left: "prev next today filtro buscar calendario",
            center: "title",
            right: "dayGridMonth,timeGridWeek,timeGridDay,listDay",
        };


        // HOM-006-H2: apenas eventos persistidos podem ser movimentados.
        function idPersistido(evento) {
            const id = String(evento?.id ?? '');
            return evento?.extendedProps?.tipo !== 'disponivel' && /^[1-9][0-9]*$/.test(id) ? id : '';
        }

        function intervaloCalendario(info) {
            const inicio = moment(info.event?.start || info.startStr);
            const fim = moment(info.event?.end || info.endStr);
            return {
                data_inicio: inicio.format('YYYY-MM-DD'), hora_inicio: inicio.format('HH:mm'),
                data_fim: fim.format('YYYY-MM-DD'), hora_fim: fim.format('HH:mm')
            };
        }

        // Datas civis: UTC somente para calcular a duracao sem conversao de fuso.
        function prepararTerminoEdicao(form) {
            const campos = form.elements;
            const existente = /^[1-9][0-9]*$/.test(campos.id.value);
            campos.data_fim.disabled = campos.hora_fim.disabled = !existente;
            if (!existente) return true;
            const inicio = moment.utc(campos.data_inicio.value + 'T' + campos.hora_inicio.value, 'YYYY-MM-DDTHH:mm', true);
            const minutos = Number(form.dataset.duracaoOriginal);
            if (!inicio.isValid() || !Number.isSafeInteger(minutos) || minutos <= 0) return false;
            const fim = inicio.add(minutos, 'minutes');
            campos.data_fim.value = fim.format('YYYY-MM-DD');
            campos.hora_fim.value = fim.format('HH:mm');
            return true;
        }

        // Opcoes temporarias apenas para o registro historico aberto.
        function prepararVinculosHistoricos(form, historicos) {
            form.querySelectorAll('[data-vinculo-historico]').forEach(el => el.remove());
            if (!historicos) return;
            for (const campo of ['profissional_id', 'servico_id', 'local_id', 'convenio_id', 'statu_id']) {
                const vinculo = historicos[campo];
                if (!vinculo || !/^[1-9][0-9]*$/.test(String(vinculo.id))) continue;
                const id = String(vinculo.id);
                const nome = String(vinculo.nome ?? '') + ' (histórico)';
                if (campo === 'statu_id') {
                    if (Array.from(form.querySelectorAll('input[name="statu_id"]')).some(el => el.value === id)) continue;
                    const coluna = document.createElement('div');
                    coluna.className = 'col-md-3 mb-4';
                    coluna.setAttribute('data-vinculo-historico', '');
                    const grupo = document.createElement('div');
                    grupo.className = 'form-check form-check-outline';
                    const radio = document.createElement('input');
                    radio.type = 'radio';
                    radio.name = campo;
                    radio.value = id;
                    radio.id = 'status-historico-' + id;
                    radio.className = 'form-check-input';
                    const label = document.createElement('label');
                    label.className = 'form-check-label';
                    label.htmlFor = radio.id;
                    label.textContent = nome;
                    grupo.append(radio, label);
                    coluna.append(grupo);
                    form.querySelector('#status-agendamento-opcoes').append(coluna);
                } else {
                    const select = form.elements[campo];
                    if (Array.from(select.options).some(el => el.value === id)) continue;
                    const opcao = document.createElement('option');
                    opcao.value = id;
                    opcao.textContent = nome;
                    opcao.setAttribute('data-vinculo-historico', '');
                    select.append(opcao);
                }
            }
        }

        var calendarSelect = function (evento, info) {
            $('.btn-salvar-agendamento').prop('disabled', false);
            document.getElementById("frmAgendarConsulta").reset();
            $('#frmAgendarConsulta').trigger('intelixis:sugestoes-reset');
            // limpa sugestões e retorno
            $("#lista-sugestoes").html("");
            $("#lista-retorno").html("");

            // esconde as caixas
            $("#box-sugestoes").hide();
            $("#box-retorno").hide();

            // desmarca checkbox de retorno (se existir)
            $("#chkRetorno").prop("checked", false);

            let formAgendar = document.getElementById("frmAgendarConsulta");

            const intervalo = intervaloCalendario(info);
            const id = idPersistido(info.event);
            prepararVinculosHistoricos(formAgendar, id ? info.event?.extendedProps?.vinculos_historicos : null);
            const inicio = moment.utc(intervalo.data_inicio + 'T' + intervalo.hora_inicio, 'YYYY-MM-DDTHH:mm', true);
            const fim = moment.utc(intervalo.data_fim + 'T' + intervalo.hora_fim, 'YYYY-MM-DDTHH:mm', true);
            formAgendar.dataset.duracaoOriginal = id ? String(fim.diff(inicio, 'minutes')) : '';
            formAgendar.elements.data_fim.disabled = formAgendar.elements.hora_fim.disabled = !id;

            let dados = {
                id: id,
                titulo: info.event?.title || '',
                data_inicio: intervalo.data_inicio,
                hora_inicio: intervalo.hora_inicio,
                data_fim: id ? intervalo.data_fim : '',
                hora_fim: id ? intervalo.hora_fim : '',
                cliente_id: info.event?.extendedProps?.cliente_id || '',
                profissional_id: info.event?.extendedProps?.profissional_id || '',
                servico_id: info.event?.extendedProps?.servico_id || '',
                local_id: info.event?.extendedProps?.local_id || '',
                convenio_id: info.event?.extendedProps?.convenio_id || '',
                statu_id: info.event?.extendedProps?.statu_id || 1,
                descricao: info.event?.extendedProps?.descricao || '',
            };

            for (let campo in dados) {
                if (campo === 'statu_id') {
                    // marcar o radio correspondente
                    let radios = formAgendar.querySelectorAll(`input[name="statu_id"]`);
                    radios.forEach(radio => {
                        radio.checked = (radio.value == dados[campo]);
                    });
                } else if (formAgendar.elements[campo]) {
                    formAgendar.elements[campo].value = dados[campo];
                }
            }

            formAgendar.dataset.pacienteOriginal = String(dados.cliente_id || '');

            if (evento === 'eventClick' || evento === 'select')
                mdlAgendamento.show();
        };

        var calendarBuscar = function () {
            mdlBusca.show();
        };

        var calendarFiltrar = function () {
            mdlFiltrar.show();
        };

        var calendarAbrir = function () {

            $('#dataPickerHidden').datepicker('show');
        };

        var calendarEventClick = function (info) {
            mdlAgendamento.show();
        };



        // HOM-006-H4: mensagens como texto, sem HTML vindo da resposta.
        function respostaAgenda(raw) {
            try {
                const r = typeof raw === 'string' ? JSON.parse(raw) : raw;
                return r && typeof r === 'object' && typeof r.success === 'boolean' ? r : null;
            } catch (_) { return null; }
        }

        function mensagensAgenda(erros) {
            if (typeof erros === 'string') return [erros];
            return erros && typeof erros === 'object'
                ? Object.values(erros).flatMap(mensagensAgenda) : [];
        }

        function mensagemAgenda(result, padrao) {
            const mensagens = mensagensAgenda(result?.errors);
            return mensagens.length ? mensagens.join('\n')
                : (typeof result?.message === 'string' && result.message ? result.message : padrao);
        }

        function avisoAgenda(titulo, texto, icon = 'error') {
            return Swal.fire({ title: titulo, text: texto, icon });
        }

        function confirmarLiberacao(result) {
            return Swal.fire({
                title: 'Horário Indisponível',
                text: mensagemAgenda(result, 'Horário indisponível.'),
                icon: 'warning', showCancelButton: true,
                confirmButtonText: 'Agendar Mesmo Assim', cancelButtonText: 'Cancelar'
            });
        }

        function erroHttpAgenda(xhr) {
            // Respostas 5xx, HTML e falhas de transporte nao sao mensagens de interface.
            if (xhr.status === 422 || xhr.status === 404 || xhr.status === 403) {
                const r = respostaAgenda(xhr.responseJSON);
                if (r?.success === false) return r;
            }
            return { success: false, message: 'Não foi possível confirmar a gravação. Confira a agenda antes de tentar novamente.' };
        }

        var salvarEventAgendamento = function (info) {

            const id = idPersistido(info.event);
            if (!id) {
                if (info.revert) info.revert();
                return;
            }
            const intervalo = intervaloCalendario(info);

            let dados = {
                id: id,
                titulo: info.event?.title || '',
                ...intervalo,

                cliente_id: toNullInt(info.event?.extendedProps?.cliente_id),
                profissional_id: toNullInt(info.event?.extendedProps?.profissional_id),
                servico_id: toNullInt(info.event?.extendedProps?.servico_id),
                local_id: toNullInt(info.event?.extendedProps?.local_id),
                convenio_id: toNullInt(info.event?.extendedProps?.convenio_id),
                statu_id: toNullInt(info.event?.extendedProps?.statu_id) ?? 1,

                descricao: info.event?.extendedProps?.descricao || '',
                liberado: false,
                _csrfToken: "<?= $this->request->getAttribute('csrfToken') ?>"
            };

            const falhar = result => {
                if (info.revert) info.revert();
                avisoAgenda('Agendamento', mensagemAgenda(result, 'Não foi possível confirmar a gravação. Confira a agenda.'));
            };
            const enviar = liberado => $.ajax({
                url: "<?= $this->Url->build(['controller' => 'Agendamentos', 'action' => 'novo'], ['fullBase' => true]); ?>",
                type: 'POST', dataType: 'json',
                data: { ...dados, liberado: liberado ? 'true' : false },
                beforeSend: xhr => xhr.setRequestHeader('X-CSRF-Token', '<?= $this->request->getAttribute('csrfToken') ?>'),
                success: raw => {
                    const result = respostaAgenda(raw);
                    if (result?.success === true) {
                        calendar.refetchEvents();
                        avisoAgenda('Agendamento', mensagemAgenda(result, 'Agendamento realizado com sucesso!'), 'success');
                    } else if (!liberado && result?.error_code === 2 && result.success === false) {
                        confirmarLiberacao(result).then(dialog => {
                            if (dialog.isConfirmed) enviar(true);
                            else if (info.revert) info.revert();
                        }, () => falhar(null));
                    } else falhar(result);
                },
                error: xhr => falhar(erroHttpAgenda(xhr))
            });
            enviar(false);
        };


        function carregarEventos(fetchInfo, successCallback, failureCallback) {

            var url = '<?= $this->Url->build(["controller" => "Agendamentos", "action" => "view"], ["fullBase" => true]); ?>';

            let params = {
                start: fetchInfo.startStr,
                end: fetchInfo.endStr,
                ...buscaAplicada,
                _ts: Date.now() // evita cache
            };

            fetch(url + '?' + new URLSearchParams(params))
                .then(response => response.json())
                .then(json => {
                    // Se a API retorna { agenda: [...] }
                    successCallback(json || []);
                })
                .catch(error => {
                    failureCallback(error);
                });
        }

        // DEC-099: busca de eventos e disponibilidade possuem estados independentes.
        const camposBusca = {
            profissional: 'buscar-profissional', servico: 'buscar-servicos',
            convenio: 'buscar-convenios', local: 'buscar-local', titulo: 'buscar-titulo'
        };
        const camposDisponibilidade = {
            profissional: 'filtrar-profissional', servico: 'filtrar-servico',
            convenio: 'filtrar-convenio', local: 'filtrar-local'
        };
        function lerFiltros(campos) {
            return Object.fromEntries(Object.entries(campos).map(([campo, id]) => {
                const valor = $('#' + id).val();
                return [campo, Array.isArray(valor) ? valor.filter(Boolean).join(',') : (valor || '')];
            }));
        }
        function limparCamposFiltros(campos) {
            for (const id of Object.values(campos)) {
                const el = document.getElementById(id);
                if (!el) continue;
                if (typeof el._bsSelect?.clear === 'function') el._bsSelect.clear();
                const $el = $(el);
                $el.val(el.multiple ? [] : '');
                if (el.classList.contains('selectpicker') && typeof $el.selectpicker === 'function') {
                    $el.selectpicker('refresh');
                }
            }
        }
        let buscaAplicada = lerFiltros(camposBusca);
        let disponibilidadeAplicada = lerFiltros(camposDisponibilidade);

        function aplicarBusca(limpar = false) {
            if (limpar) limparCamposFiltros(camposBusca);
            buscaAplicada = lerFiltros(camposBusca);
            calendar.refetchEvents();
            mdlBusca.hide();
        }
        function aplicarDisponibilidade(limpar = false) {
            if (limpar) limparCamposFiltros(camposDisponibilidade);
            disponibilidadeAplicada = lerFiltros(camposDisponibilidade);
            calendar.refetchEvents();
            mdlFiltrar.hide();
        }

        var calendar = new FullCalendar.Calendar(calendarEl, {
            selectable: true,
            locale: 'pt-br',
            timeZone: 'local',
            displayEventTime: true,
            slotLabelFormat: { hour: 'numeric', minute: '2-digit', meridiem: false, hour12: false },
            slotDuration: '<?= gmdate("H:i:s", $segundos); ?>',
            snapDuration: '<?= gmdate("H:i:s", $segundos); ?>',
            slotLabelInterval: '<?= gmdate("H:i:s", $segundos); ?>',
            <?php
            $slotMin = '23:59:59';
            $slotMax = '00:00:00';
            
            if (!empty($estabelecimento->periodos)) {
                foreach ($estabelecimento->periodos as $periodo) {
                    if ($periodo->data_hora_inicio) {
                        $inicio = $periodo->data_hora_inicio->format("H:i:s");
                        if ($inicio < $slotMin) {
                            $slotMin = $inicio;
                        }
                    }
                    if ($periodo->data_hora_fim) {
                        $fim = $periodo->data_hora_fim->format("H:i:s");
                        if ($fim > $slotMax) {
                            $slotMax = $fim;
                        }
                    }
                }
                
                // Se por algum erro de cadastro max <= min, usamos valores padrão
                if ($slotMax <= $slotMin) {
                    $slotMin = '07:00:00';
                    $slotMax = '18:00:00';
                }
            } else {
                $slotMin = '07:00:00';
                $slotMax = '18:00:00';
            }
            
            // MARGEM DE SEGURANÇA: 
            // Para não cortar eventos de profissionais que chegam mais cedo ou saem mais tarde
            // que o horário padrão do estabelecimento, forçamos um limite mais amplo.
            if ($slotMin > '06:00:00') {
                $slotMin = '06:00:00';
            }
            if ($slotMax < '22:00:00') {
                $slotMax = '22:00:00';
            }
            ?>
            slotMinTime: '<?= $slotMin; ?>',
            slotMaxTime: '<?= $slotMax; ?>',
            //slotMinTime:'07:00',
            //slotMaxTime:'18:00',
            height: checkWidowWidth() ? 900 : 1052,
            initialView: checkWidowWidth() ? "listWeek" : "timeGridDay",
            nowIndicator: true,
            now: new Date(),
            navLinks: true,
            editable: true,
            allDaySlot: false,
            dayMaxEvents: 4,
            weekNumbers: false,
            selectLongPressDelay: 700,
            eventDisplay: 'block',
            headerToolbar: calendarHeaderToolbar,
            events: function (fetchInfo, successCallback, failureCallback) {
                carregarEventos(fetchInfo, successCallback, failureCallback);
            },
            customButtons: {
                buscar: {
                    text: "",
                    click: calendarBuscar,
                },
                calendario: {
                    text: '',
                    click: calendarAbrir
                },
                filtro: {
                    text: "",
                    click: calendarFiltrar,
                }
            },
            // Classe exclusivamente visual; preserva o renderizador e as cores do FullCalendar.
            eventClassNames: ({ event }) => event.extendedProps.aniversario === true
                ? ['agenda-aniversario'] : [],
            eventClick: (info) => calendarSelect("eventClick", info),
            select: (info) => calendarSelect("select", info),
            eventResize: (info) => salvarEventAgendamento(info),
            eventDrop: (info) => salvarEventAgendamento(info),
            windowResize: function () {
                if (checkWidowWidth()) {
                    calendar.changeView("listWeek");
                    calendar.setOption("height", 900);
                } else {
                    calendar.changeView("dayGridMonth");
                    calendar.setOption("height", 1052);
                }
            },
        });

        //varcalendar


        /* ========== Event Source ADICIONAL para carregar os horários disponíveis corretamente ========== */
        // Mantém sua arquitetura (events.url é o principal) — aqui adicionamos separadamente os "disponiveis"
        calendar.addEventSource(function (fetchInfo, successCallback, failureCallback) {
            // montar filtros iguais aos que você já usa
            try {
                var { profissional, servico, convenio, local } = disponibilidadeAplicada;

                // garantir datas em formato YYYY-MM-DD
                var dataInicio = fetchInfo.startStr ? fetchInfo.startStr.split('T')[0] : new Date().toISOString().split('T')[0];
                // FullCalendar termina no dia seguinte (exclusivo); a consulta usa fim inclusivo.
                // UTC apenas para aritmetica da data civil, sem converter o fuso do calendario.
                var dataFim = dataInicio;
                if (fetchInfo.endStr) {
                    const fimExclusivo = new Date(fetchInfo.endStr.split('T')[0] + 'T00:00:00Z');
                    fimExclusivo.setUTCDate(fimExclusivo.getUTCDate() - 1);
                    dataFim = fimExclusivo.toISOString().split('T')[0];
                }

                var fd = new FormData();
                fd.append('profissional_id', profissional);
                fd.append('servico_id', servico);
                fd.append('convenio_id', convenio);
                fd.append('local_id', local);
                fd.append('data_inicio', dataInicio);
                fd.append('data_fim', dataFim);

                // Uma mensagem por calendario, sem interromper o agendamento manual.
                const aviso = document.getElementById('aviso-disponibilidade-agenda') || document.createElement('div');
                if (!aviso.id) {
                    aviso.id = 'aviso-disponibilidade-agenda';
                    aviso.className = 'alert alert-warning mb-2';
                    aviso.setAttribute('role', 'status');
                    aviso.hidden = true;
                    calendar.el.before(aviso);
                }
                const requisicao = String(Number(aviso.dataset.requisicao || 0) + 1);
                aviso.dataset.requisicao = requisicao;
                const mostrarAviso = mensagem => {
                    if (aviso.dataset.requisicao !== requisicao) return;
                    aviso.textContent = mensagem;
                    aviso.hidden = mensagem === '';
                };

                fetch('<?= $this->Url->build(["controller" => "Agendamentos", "action" => "getDisponiveis"], ["fullBase" => true]) ?>', {
                    method: 'POST',
                    body: fd,
                    headers: { 'X-CSRF-Token': $('meta[name="csrfToken"]').attr('content') }
                })
                    .then(async function (resposta) {
                        const dados = await resposta.json();
                        if (!resposta.ok || !dados || dados.success !== true || !Array.isArray(dados.horarios)) {
                            const mensagem = resposta.status === 422 && dados && dados.success === false
                                && typeof dados.error === 'string' && dados.error.length > 0
                                ? dados.error : 'Não foi possível consultar os horários.';
                            mostrarAviso(mensagem);
                            return { success: false, horarios: [] };
                        }
                        mostrarAviso('');
                        return dados;
                    })
                    .then(function (data) {
                        var eventosDisponiveis = [];
                        if (data && data.success && Array.isArray(data.horarios)) {

                            eventosDisponiveis = data.horarios.map(function (h, idx) {

                                // Datas civis calculadas pelo servidor; nao inferir a virada do dia.
                                return {
                                    id: 'disp-' + (h.id || idx) + '-' + h.dia + '-' + h.horario_inicio,
                                    title: '', // você usava title vazio
                                    start: (h.dia + 'T' + (h.horario_inicio.length === 5 ? h.horario_inicio : h.horario_inicio.substring(0, 5)) + ':00'),
                                    end: (h.data_fim + 'T' + (h.horario_fim.length === 5 ? h.horario_fim : h.horario_fim.substring(0, 5)) + ':00'),


                                    editable: false,
                                    startEditable: false,
                                    durationEditable: false,
                                    className: 'fc-event-disponivel',
                                    extendedProps: Object.assign({}, h, data.vinculos, { tipo: 'disponivel' })
                                };
                            });

                        }
                        // retorna apenas os disponíveis — o FullCalendar juntará com a outra fonte (events.url)
                        successCallback(eventosDisponiveis);
                    })
                    .catch(function (err) {
                        mostrarAviso('Não foi possível consultar os horários.');
                        failureCallback(err);
                    });
            } catch (e) {
                failureCallback(e);
            }
        }); //carregar disponiveis

        //DEFININDO O MODAL
        var mdlAgendamento = new bootstrap.Modal(document.getElementById("mdlAgendamento"));
        var mdlBusca = new bootstrap.Modal(document.getElementById("mdlBusca"));
        var mdlFiltrar = new bootstrap.Modal(document.getElementById("mdlFiltrar"));

        //        var limpar      = new bootstrap.Modal(document.getElementById("limpar"));
        //        var buscar      = new bootstrap.Modal(document.getElementById("buscar"));

        var modalToggle = document.querySelector(".fc-calendario-button");
        document.getElementById("mdlAgendamento").addEventListener("hidden.bs.modal", function (event) { });

        calendar.render();

        const $input = $('<input>', { type: 'hidden', id: 'dataPickerHidden' }).appendTo('.fc-calendario-button');

        $('.fc-filtro-button').append('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.36 20.213L9 21v-8.5L4.52 7.572A2 2 0 0 1 4 6.227V4h16v2.172a2 2 0 0 1-.586 1.414L15 12m0 6a3 3 0 1 0 6 0a3 3 0 1 0-6 0m5.2 2.2L22 22"/></svg>');
        $('.fc-buscar-button').append('<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><path fill="currentColor" d="m19.6 21l-6.3-6.3q-.75.6-1.725.95T9.5 16q-2.725 0-4.612-1.888T3 9.5t1.888-4.612T9.5 3t4.613 1.888T16 9.5q0 1.1-.35 2.075T14.7 13.3l6.3 6.3zM9.5 14q1.875 0 3.188-1.312T14 9.5t-1.312-3.187T9.5 5T6.313 6.313T5 9.5t1.313 3.188T9.5 14"/></svg>');
        $('.fc-calendario-button').append('<svg id="calendario" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 128 128"><path fill="#fafafa" stroke="#bdbdbd" stroke-miterlimit="10" stroke-width="3" d="M111.42 113.34H16.58a4.88 4.88 0 0 1-4.88-4.88V42.03c0-7.27 5.65-13.16 12.62-13.16h79.37c6.97 0 12.62 5.89 12.62 13.16v66.43c0 2.7-2.19 4.88-4.89 4.88z"/><path fill="#f44336" d="M112.11 4h-4.8c-1 0-1.81.81-1.81 1.81V9.9c0 .67.38 1.25.95 1.6c2.01 1.2 3.24 3.57 2.71 6.17c-.45 2.2-2.21 3.98-4.41 4.44a5.788 5.788 0 0 1-7.03-5.65c0-2.12 1.14-3.97 2.85-4.97c.57-.34.94-.92.94-1.58v-4.1c0-1-.81-1.81-1.81-1.81H28.27c-.98 0-1.77.79-1.77 1.77v4.16c0 .65.37 1.22.93 1.55a5.78 5.78 0 0 1 2.73 6.18c-.45 2.2-2.21 3.98-4.41 4.44a5.788 5.788 0 0 1-7.03-5.65c0-2.13 1.16-3.98 2.87-4.99c.55-.32.91-.9.91-1.54V5.77c0-.98-.79-1.77-1.77-1.77h-4.85a5.75 5.75 0 0 0-5.75 5.75v37.52H117.7l.16-37.49A5.745 5.745 0 0 0 112.11 4"/><text id="calendar-day" fill="#333" font-weight="700" font-family="Roboto, Arial, sans-serif" font-size="50" text-anchor="middle" y="99" x="62.99506" id="calendar-day">31</text><text id="calendar-month" dominant-baseline="middle" fill="#fff" font-weight="700" font-family="Roboto, Arial, sans-serif" font-size="30" text-anchor="middle" y="30" x="62.99505" id="calendar-month">OUT</text></svg>');

        $('#buscar').click(() => aplicarBusca());
        $('#limpar').click(() => aplicarBusca(true));

        $('#dataPickerHidden').datepicker({
            changeMonth: true,
            changeYear: true,
            dateFormat: 'yy-mm-dd',
            numberOfMonths: 1,

            onSelect: function (dateText) { calendar.gotoDate(dateText); }
        });

        // HOM-006-H4: uma gravacao por vez; manter o formulario em caso de falha.
        let gravandoAgenda = false;
        function estadoGravacao(ativo) {
            gravandoAgenda = ativo;
            $('.btn-salvar-agendamento').prop('disabled', ativo);
        }

        function exibirFalhaAgenda(result, $form) {
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.invalid-feedback').remove();
            for (const [campo, erros] of Object.entries(result?.errors || {})) {
                // Nomes vindos da API nunca sao interpolados em seletores ou HTML.
                const input = $form.find(':input').filter(function () { return this.name === campo; });
                const mensagens = mensagensAgenda(erros);
                if (!input.length || !mensagens.length) continue;
                input.addClass('is-invalid');
                const group = input.closest('.input-group');
                const feedback = $('<div>').addClass('invalid-feedback d-block').text(mensagens.join(' '));
                (group.length ? group.last() : input.last()).after(feedback);
            }
            estadoGravacao(false);
            avisoAgenda('Agendamento', mensagemAgenda(result, 'Não foi possível confirmar a gravação. Confira a agenda antes de tentar novamente.'));
        }

        function finalizarSalvamento() {
            estadoGravacao(false);
            mdlAgendamento.hide();
            calendar.refetchEvents();
        }

        function enviarFormularioAgenda($form, dados, liberado = false) {
            const payload = dados.filter(campo => campo.name !== 'liberado');
            payload.push({ name: 'liberado', value: liberado ? 'true' : 'false' });
            $.ajax({
                type: 'POST', dataType: 'json',
                url: '<?= $this->Url->build(["controller" => "Agendamentos", "action" => "novo"], ["fullBase" => true]); ?>',
                data: payload,
                success: raw => {
                    const result = respostaAgenda(raw);
                    if (result?.success === true) {
                        finalizarSalvamento();
                        avisoAgenda('Agendamento', mensagemAgenda(result, 'Agendamento realizado com sucesso!'), 'success');
                    } else if (!liberado && result?.error_code === 2 && result.success === false) {
                        confirmarLiberacao(result).then(dialog => {
                            // Reenviar o mesmo lote, nunca serializar novamente o formulario.
                            if (dialog.isConfirmed) enviarFormularioAgenda($form, dados, true);
                            else estadoGravacao(false);
                        }, () => estadoGravacao(false));
                    } else exibirFalhaAgenda(result, $form);
                },
                error: xhr => exibirFalhaAgenda(erroHttpAgenda(xhr), $form)
            });
        }

        $('#mdlAgendamento').on('hide.bs.modal', function (e) {
            if (gravandoAgenda) e.preventDefault();
        });
        $('#frmAgendarConsulta').on('submit', function (e) {
            e.preventDefault();
            if (gravandoAgenda) return false;
            const $form = $(this);
            const validarPaciente = $form.data('intelixisPacienteValidar');
            if (typeof validarPaciente === 'function' && !validarPaciente()) return false;
            const validarSugestoes = $form.data('intelixisSugestoesValidar');
            if (typeof validarSugestoes === 'function' && !validarSugestoes()) return false;
            if (!prepararTerminoEdicao(this)) {
                avisoAgenda('Atenção', 'Informe uma data e hora válidas.', 'warning');
                return false;
            }
            $form.find('.is-invalid').removeClass('is-invalid');
            $form.find('.invalid-feedback').remove();
            const dados = $form.serializeArray();
            estadoGravacao(true);
            enviarFormularioAgenda($form, dados);
            return false;
        });

        salvarAgendamento.addEventListener('click', function () {
            $('#frmAgendarConsulta').submit();
        });

        (function () {
            const hoje = new Date();
            const dia = hoje.getDate();

            // abreviações em português: primeira letra maiúscula (Ex: Out)
            const meses = ["Jan", "Fev", "Mar", "Abr", "Mai", "Jun", "Jul", "Ago", "Set", "Out", "Nov", "Dez"];
            const mes = meses[hoje.getMonth()];

            // atualiza o dia (se você já tem o elemento, só atualiza; se não, o snippet cria acima)
            const dayEl = document.getElementById("calendar-day");
            if (dayEl) dayEl.textContent = dia;

            // atualiza o mês no cabeçalho vermelho
            const monthEl = document.getElementById("calendar-month");
            if (monthEl) monthEl.textContent = mes;
        })();

        document.getElementById("btnAplicarFiltros")?.addEventListener("click", () => aplicarDisponibilidade());
        document.getElementById("btnLimparFiltros")?.addEventListener("click", () => aplicarDisponibilidade(true));

    });




</script>


<script>
    $.datepicker.setDefaults($.datepicker.regional['pt-BR']);
    $(function () {

        // HOM-006-I3: texto digitado nao equivale a um paciente selecionado.
        const $tituloPaciente = $('#titulo');
        const $idPaciente = $('#cliente-id');
        const $formPaciente = $('#frmAgendarConsulta');
        let versaoPaciente = 0;

        function invalidarBuscaPaciente() {
            ++versaoPaciente;
            $tituloPaciente.autocomplete('close');
        }

        function idPacienteValido(id) {
            return (typeof id === 'number' && Number.isSafeInteger(id) && id > 0)
                || (typeof id === 'string' && /^[1-9][0-9]*$/.test(id));
        }

        var ac_config_cliente = {
            source: function (request, response) {
                const versao = ++versaoPaciente;
                $.ajax({
                    url: "<?= $this->Url->build(['controller' => 'Clientes', 'action' => 'localizar'], ['fullBase' => true]); ?>",
                    type: 'GET', dataType: 'json', data: { termo: request.term },
                    success: function (data) {
                        if (versao !== versaoPaciente || !Array.isArray(data)) {
                            response([]);
                            return;
                        }
                        response(data.filter(item => item && idPacienteValido(item.id)
                            && typeof item.label === 'string' && item.label.trim() !== '')
                            .map(item => ({ id: String(item.id), value: item.label,
                                aniversario: item.aniversario === true, foto: item.foto === true })));
                    },
                    error: function () { response([]); }
                });
            },
            // A navegacao por teclado nao pode trocar o texto sem selecionar o ID.
            focus: function () { return false; },
            select: function (event, ui) {
                if (!idPacienteValido(ui.item?.id) || typeof ui.item?.value !== 'string') return false;
                ++versaoPaciente;
                $idPaciente.val(String(ui.item.id));
                $tituloPaciente.val(ui.item.value);
                return false;
            },
            autoFocus: true,
            minLength: 1
        };

        $.ui.autocomplete.prototype._renderMenu = function (ul, items) {
            var self = this;
            //table definitions
            $.each(items, function (index, item) {
                self._renderItemData(ul, item);
            });
        };

        $.ui.autocomplete.prototype._renderItemData = function (ul, item) {
            return this._renderItem(ul, item).data("ui-autocomplete-item", item);
        };

        $.ui.autocomplete.prototype._renderItem = function (ul, item) {
            const avatarPadrao = '<?= $this->Url->build('/img/profile/', ['fullBase' => true]); ?>usuario-padrao.png';
            const id = String(item.id ?? '');
            const idValido = (typeof item.id === 'string' || Number.isSafeInteger(item.id))
                && /^[1-9][0-9]*$/.test(id);
            const temFoto = item.foto === true && idValido;
            const rotaFoto = '<?= $this->Url->build(['controller' => 'Clientes', 'action' => 'foto']); ?>';
            const avatar = temFoto ? rotaFoto.replace(/\/$/, '') + '/' + id : avatarPadrao;

            var $imagem = $('<img>').addClass('rounded-circle');
            if (temFoto) {
                // Uma tentativa de fallback; nao repetir se o avatar padrao tambem falhar.
                $imagem.one('error', function () { this.src = avatarPadrao; });
            }
            $imagem.attr({
                width: 64, height: 64, src: avatar, alt: 'Foto do paciente'
            });
            var $tdImagem = $('<td>').css({
                width: '20%', 'padding-left': '5px', 'padding-top': '5px', 'padding-bottom': '5px'
            }).append($imagem);
            var $tdNome = $('<td>').css('text-align', 'left').text(String(item.value ?? ''));
            if (item.aniversario) {
                $tdNome.append($('<br>')).append(document.createTextNode('Feliz aniversário!!!'));
            }
            var $tabela = $('<table>').css('width', '100%')
                .append($('<tr>').append($tdImagem, $tdNome));
            if (item.aniversario) $tabela.addClass('aniversario');

            return $('<li>').data('item.autocomplete', item).append($tabela).appendTo(ul);
        };


        $tituloPaciente.autocomplete(ac_config_cliente);
        $tituloPaciente.on('input', function () {
            $idPaciente.val('');
            invalidarBuscaPaciente();
        });
        $formPaciente.on('intelixis:sugestoes-reset', invalidarBuscaPaciente);
        $('#mdlAgendamento').on('hidden.bs.modal', invalidarBuscaPaciente);
        document.addEventListener('intelixis:cliente-criado', invalidarBuscaPaciente);

        $formPaciente.data('intelixisPacienteValidar', function () {
            const form = $formPaciente[0];
            // Inclusao avulsa permanece permitida. Nao desvincular um registro
            // existente por digitacao: selecione novamente o paciente.
            if (form.dataset.pacienteOriginal && !$idPaciente.val()) {
                Swal.fire({ title: 'Atenção', text: 'Selecione o paciente antes de salvar.', icon: 'warning' });
                return false;
            }
            return true;
        });
    });

    document.addEventListener("show.bs.modal", function (event) {
        const opened = document.querySelectorAll('.modal.show').length;

        if (opened > 0) {
            event.target.classList.add('modal-stack');

            setTimeout(() => {
                const backdrops = document.querySelectorAll('.modal-backdrop');
                const lastBackdrop = backdrops[backdrops.length - 1]; // pega o último
                if (lastBackdrop) {
                    lastBackdrop.classList.add('modal-stack');
                }
            }, 10);
        }
    });


    $(document).ready(function () {
        // HOM-006-G5: cada consulta pertence aos filtros atuais do formulario.
        const $form = $('#frmAgendarConsulta');
        const $quantidade = $form.find('input[name="recorrencia"]');
        $quantidade.attr({ min: 1, max: 52, step: 1 });
        let versao = 0;
        let assinatura = null;
        let estados = {};

        function filtrosSugestoes() {
            return {
                p_data_agendamento: $form.find('input[name="data_inicio"]').val(),
                p_hora_agendamento: $form.find('input[name="hora_inicio"]').val(),
                p_profissional_id: $form.find('select[name="profissional_id"]').val(),
                p_servico_id: $form.find('select[name="servico_id"]').val(),
                p_local_id: $form.find('select[name="local_id"]').val(),
                p_convenio_id: $form.find('select[name="convenio_id"]').val(),
                retorno: $form.find('#chkRetorno').is(':checked'),
                periodo: $form.find('select[name="peridos"]').val() || '',
                quantidade: String($quantidade.val() ?? '')
            };
        }

        function limparSugestoes() {
            ++versao;
            assinatura = null;
            estados = {};
            $('#lista-retorno, #lista-sugestoes').empty();
            $('#box-retorno, #box-sugestoes').hide();
        }

        function consultar(tipo, filtros, atual) {
            const isRetorno = tipo === 'retorno';
            const $lista = $(isRetorno ? '#lista-retorno' : '#lista-sugestoes');
            const $box = $(isRetorno ? '#box-retorno' : '#box-sugestoes');
            const solicitadas = isRetorno ? 1 : Number(filtros.quantidade);
            estados[tipo] = { status: 'pendente', solicitadas };
            $box.show();
            $lista.text('Carregando...');
            const vigente = () => atual === versao && assinatura === JSON.stringify(filtrosSugestoes());
            const falhar = mensagem => {
                estados[tipo].status = 'erro';
                $lista.text(mensagem);
            };
            if (!isRetorno && (!/^[1-9][0-9]?$/.test(filtros.quantidade) || solicitadas > 52)) {
                falhar('Informe de 1 a 52 recorrências.');
                return;
            }
            if (!isRetorno && !filtros.periodo) {
                falhar('Selecione uma periodicidade válida.');
                return;
            }
            if (!filtros.p_data_agendamento) {
                falhar('Informe uma data válida.');
                return;
            }
            const { retorno, periodo, quantidade, ...vinculos } = filtros;
            $.ajax({
                url: '<?= $this->Url->build(['controller' => 'Agendamentos', 'action' => 'sugestoes']) ?>',
                method: 'GET',
                dataType: 'json',
                data: { ...vinculos, p_tipo: tipo, p_periodo: isRetorno ? null : periodo,
                    p_qtd_recorrencia: isRetorno ? null : solicitadas },
                success: function (res) {
                    if (!vigente()) return;
                    const horarios = res && res.horarios;
                    if (!res || res.success !== true || !Array.isArray(horarios) || horarios.length > solicitadas
                        || !horarios.every(item => item && typeof item.dia === 'string'
                            && /^\d{4}-\d{2}-\d{2}$/.test(item.dia)
                            && typeof item.horario_inicio === 'string'
                            && /^(?:[01]\d|2[0-3]):[0-5]\d$/.test(item.horario_inicio))) {
                        falhar('Não foi possível consultar os horários.');
                        return;
                    }
                    estados[tipo] = { status: horarios.length ? 'pronto' : 'vazio', solicitadas, encontradas: horarios.length };
                    $lista.empty();
                    if (!horarios.length) {
                        $lista.text('Nenhum horário disponível.');
                        return;
                    }
                    if (horarios.length < solicitadas) {
                        $lista.append($('<div>').addClass('alert alert-warning py-2').text(
                            `Foram encontrados horários para ${horarios.length} das ${solicitadas} recorrências solicitadas.`));
                    }
                    const $tabela = $('<table>').addClass('table table-sm w-100 spike-table');
                    const $cabecalho = $('<tr>').addClass('text-center');
                    for (const titulo of ['Dia da Semana', 'Atendimento', 'Data', 'Hora']) {
                        $cabecalho.append($('<th>').text(titulo));
                    }
                    $tabela.append($('<thead>').append($cabecalho));
                    const $corpo = $('<tbody>').addClass('spike-body');
                    horarios.forEach((item, index) => {
                        const data = item.dia.split('-').reverse().join('/');
                        const $linha = $('<tr>').addClass('text-center spike-row');
                        for (const valor of [item.dia_semana_nome ?? '', isRetorno ? 'Retorno' : 'Sugestão', data, item.horario_inicio]) {
                            $linha.append($('<td>').text(String(valor)));
                        }
                        $corpo.append($linha);
                        const prefixo = isRetorno ? 'retorno' : `agenda_recorrente[${index}]`;
                        // O contrato retorna apenas HH:MI do fim. Nao inferir data final:
                        // fn_agendamento calcula o termino real, inclusive em outro dia.
                        for (const [campo, valor] of Object.entries({ data_inicio: item.dia, hora_inicio: item.horario_inicio })) {
                            $lista.append($('<input>').attr({ type: 'hidden', name: `${prefixo}[${campo}]`, value: valor }));
                        }
                    });
                    $lista.append($('<div>').addClass('table-responsive').append($tabela.append($corpo)));
                },
                error: function (xhr) {
                    if (!vigente()) return;
                    const resposta = xhr.responseJSON;
                    falhar(xhr.status === 422 && resposta && resposta.success === false
                        && typeof resposta.error === 'string' && resposta.error.length > 0
                        ? resposta.error
                        : (isRetorno ? 'Erro ao obter sugestão de retorno.' : 'Erro ao obter sugestões.'));
                }
            });
        }

        function carregarSugestoes() {
            limparSugestoes();
            const filtros = filtrosSugestoes();
            assinatura = JSON.stringify(filtros);
            const atual = versao;
            // O lote existente permite retorno e recorrencias juntos.
            if (filtros.retorno) consultar('retorno', filtros, atual);
            if (filtros.quantidade !== '') consultar('recorrencia', filtros, atual);
        }

        $form.data('intelixisSugestoesValidar', function () {
            const filtros = filtrosSugestoes();
            if (!filtros.retorno && filtros.quantidade === '') {
                limparSugestoes();
                return true;
            }
            if (assinatura !== JSON.stringify(filtros)) {
                carregarSugestoes();
                window.alert('Aguarde a atualização das sugestões antes de salvar.');
                return false;
            }
            for (const estado of Object.values(estados)) {
                if (estado.status !== 'pronto') {
                    window.alert(estado.status === 'pendente' ? 'Aguarde a consulta dos horários.'
                        : 'Revise as sugestões ou desmarque o retorno e limpe a quantidade de recorrências para salvar sem elas.');
                    return false;
                }
            }
            const rec = estados.recorrencia;
            return !rec || rec.encontradas === rec.solicitadas || window.confirm(
                `Foram encontrados horários para ${rec.encontradas} das ${rec.solicitadas} recorrências solicitadas. Confirma somente as encontradas?`);
        });

        document.addEventListener('intelixis:cliente-criado', limparSugestoes);
        $form.on('intelixis:sugestoes-reset', limparSugestoes);
        $('#mdlAgendamento').on('hidden.bs.modal', limparSugestoes);
        $form.find(
            "input[name='recorrencia'], select[name='peridos'], input[name='data_inicio'], " +
            "input[name='hora_inicio'], select[name='profissional_id'], select[name='servico_id'], " +
            "select[name='local_id'], select[name='convenio_id'], #chkRetorno"
        ).on('change', carregarSugestoes);
    });


</script>


<style>
    /* Tabler Icons ja carregado pelo tema. Sem alterar fundo, borda ou interacao. */
    #calendar .agenda-aniversario .fc-event-title::before,
    #calendar .agenda-aniversario .fc-list-event-title::before {
        content: "\f00f";
        content: "\f00f" / "Aniversário do paciente";
        font-family: tabler-icons;
        font-weight: 400;
        font-style: normal;
        margin-inline-end: .35em;
    }

    .fc-today-button {
        background-color: var(--bs-primary);
        border-color: var(--bs-primary);
        color: var(--bs-white);
        font-weight: 500;
    }

    .fc-time-grid-event.fc-short .fc-title {
        font-size: 12px;
    }

    .fc-time-grid-event .fc-time {
        font-size: 12px;
    }

    .fc .fc-event {
        font-size: 12px;
        border-left: 5px solid;
        border-top: none;
        border-right: none;
        border-bottom: none;
    }

    .fc .fc-event {
        padding: .2rem;
    }

    .fc-ltr .fc-time-grid .fc-event-container {
        margin-top: -5px;
    }

    .fc .fc-event .fc-title,
    .fc .fc-event .fc-time {
        color: #000000;
    }

    .fc-event,
    .fc-event:hover {
        color: #000000;
    }

    .fc-future,
    .fc-today {
        background-color: #ffffff;
    }

    .fc-event-main-frame {
        color: #000000;
    }

    .fc-h-event .fc-event-main-frame {
        display: block;
    }

    .fc .fc-non-business {
        background: rgba(128, 128, 128, .6);
        background: var(--fc-non-business-color, rgba(128, 128, 128, .6));
    }

    .app-calendar .fc-event-title {
        font-weight: 400;
    }

    .modal-stack {
        z-index: 1060 !important;
        /* acima do modal normal */
    }

    .modal-backdrop.modal-stack {
        z-index: 1055 !important;
        /* fica logo abaixo do modal-stack */
    }

    .ui-widget-content {
        background-color: var(--bs-gray-300);
    }

    .ui-autocomplete {
        z-index: 1070;
        /* Or a higher value if needed */
    }

    .form-check-input {
        width: 1.525em;
        height: 1.525em;
    }

    .form-check-label {
        padding-top: 3px;
        padding-left: 5px;
    }

    .fc table {
        font-family: arial;
    }

    <?php foreach ($status as $dadosStatus) {
        $corStatus = (string)$dadosStatus->cor;
        if (!preg_match('/\A#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})\z/', $corStatus)) {
            $corStatus = '#6c757d';
        }
    ?>
        .form-check-status-<?= (int)$dadosStatus->id ?> {
            border: 4px solid <?= h($corStatus) ?> !important;
        }
        .form-check-status-<?= (int)$dadosStatus->id ?>:checked {
            background-color: <?= h($corStatus) ?>;
            border-color: <?= h($corStatus) ?>;
        }
    <?php } ?>
    #genericModal {
        z-index: 1200;
    }

    .swal2-container {
        z-index: 1100;
    }

    .form-control-lg {
        border-radius: .5rem;
        padding: 9px 16px !important;
        font-size: 1.125rem !important;
    }

    .form-control::placeholder {
        color: #d0d0d0;
        /* cinza bem claro */
        opacity: 1;
        /* força a cor */
    }

    .ui-state-highlight {
        height: auto !important;
        margin-bottom: auto !important;
        ;
        border-radius: 0 !important;
        ;
    }


    /* Estilo slot livre calendar */

    #calendar .fc-event-disponivel,
    #calendar .fc-event-disponivel .fc-event-main-frame,
    #calendar .fc-event-disponivel .fc-event-main,
    #calendar .fc-event-disponivel .fc-event-title,
    #calendar .fc-event-disponivel .fc-event-time,
    #calendar .fc-event-disponivel .fc-event-title-container {
        background-color: #DEFCF3 !important;
        border-color: #69D18B !important;
        /* força o texto em TODAS as peças internas possíveis */
        color: #69D18B !important;
        fill: #69D18B !important;
        /* caso haja ícones/SVGs internos */
        -webkit-text-fill-color: #69D18B !important;
        /* Safari */
    }

    /* hover só altera o fundo */
    #calendar .fc-event-disponivel:hover,
    #calendar .fc-event-disponivel:hover .fc-event-main-frame,
    #calendar .fc-event-disponivel:hover .fc-event-main {
        background-color: #F1F5F9 !important;
    }
</style>