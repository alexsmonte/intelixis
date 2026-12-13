(function () {
    const { createApp, reactive } = Vue;

    const GenericModal = {
        name: "GenericModal",
        props: {
            title: { type: String, default: "Modal" },
            submitUrl: { type: String, required: true }, // ex: "/clientes/add"
            fields: { type: Array, default: () => [] },
            modalSize: { type: String, default: '' },
            resetOnSuccess: { type: Boolean, default: false }
        },
        setup(props) {
            const form = reactive({});
            props.fields.forEach(f => { if (f.name) form[f.name] = ""; });
            const estado = reactive({ enviando: false });

            let bsModal = null;

            const abrirModal = () => { 
                if (bsModal && !estado.enviando) bsModal.show();
            };
            const fecharModal = () => { if (bsModal && !estado.enviando) bsModal.hide(); };

            const limparCadastro = (formEl) => {
                // Somente o formulario rapido; nunca os campos da agenda.
                for (const f of props.fields) {
                    if (f.name) form[f.name] = "";
                    if (f.autocompleteField) {
                        const campo = formEl.elements.namedItem(f.name);
                        if (campo) campo.value = '';
                    }
                }
                for (const componente of formEl.querySelectorAll('[data-vue="cep-autocomplete"], [data-vue="convenios-cliente"]')) {
                    componente.dispatchEvent(new Event('intelixis:limpar-cadastro-rapido'));
                }
            };

            const submitForm = async () => {
                if (estado.enviando) return;
                estado.enviando = true;
                let concluir = false;
                try {
                    const formEl = document.getElementById("genericModalForm");
                    if (!formEl) return;
                    
                    const data = new FormData(formEl);
                    const csrfToken = document.querySelector('meta[name="csrfToken"]')?.getAttribute('content')
                        || document.querySelector('input[name="_csrfToken"]')?.value;
                    if (!csrfToken) throw new Error('Token CSRF não encontrado para o formulário.');

                    // 3️⃣ Envia o formulário
                    const resp = await fetch(props.submitUrl, {
                        method: "POST",
                        body: data,
                        headers: {
                            "X-Requested-With": "XMLHttpRequest",
                            "X-CSRF-Token": csrfToken
                        }
                    });

                    if (resp.status >= 500) throw new Error('Falha no cadastro.');
                    const result = await resp.json();
                    if (!result || typeof result.success !== 'boolean') throw new Error('Resposta inválida.');

                    if (result.success && resp.ok !== false) {
                        const cliente = result.data;
                        const clienteId = Number(cliente?.id);
                        if (Number.isSafeInteger(clienteId) && clienteId > 0
                            && typeof cliente?.nome === 'string' && cliente.nome.trim()) {
                            document.dispatchEvent(new CustomEvent('intelixis:cliente-criado', {
                                detail: {
                                    id: clienteId,
                                    nome: cliente.nome.trim(),
                                    nome_exibicao: typeof cliente.nome_exibicao === 'string'
                                        ? cliente.nome_exibicao.trim()
                                        : cliente.nome.trim()
                                }
                            }));
                        }
                        if (props.resetOnSuccess) limparCadastro(formEl);
                        concluir = true;
                        Swal.fire({ icon: "success", title: "Sucesso", text: result.message });
                    } else {
                        // Se houver erros de validação, exibe de forma amigável
                        let msg = typeof result.message === 'string' ? result.message : "Erro de validação.";
                        if (result.errors) {
                            // As mensagens vêm do servidor: apresentar como texto, nunca HTML executável.
                            const mensagens = (function listarErros(valor) {
                                if (Array.isArray(valor)) return valor.flatMap(listarErros);
                                if (valor !== null && typeof valor === 'object') {
                                    return Object.values(valor).flatMap(listarErros);
                                }
                                return valor == null ? [] : [String(valor)];
                            })(result.errors);
                            if (mensagens.length) msg = mensagens.join('\n');
                        }
                        Swal.fire({ icon: "error", title: "Erro", text: msg });
                    }

                } catch (e) {
                    Swal.fire({ icon: "error", title: "Erro", text: "Não foi possível enviar o formulário." });
                } finally {
                    estado.enviando = false;
                    if (concluir) fecharModal();
                }
            };



            const initBootstrap = () => {
                const modalEl = document.getElementById("genericModal");
                if (modalEl) {
                    bsModal = new bootstrap.Modal(modalEl, { backdrop: 'static' });
                    modalEl.addEventListener?.('hide.bs.modal', event => {
                        if (estado.enviando) event.preventDefault();
                    });
                }
            };

            return { form, estado, abrirModal, fecharModal, submitForm, initBootstrap };
        },
        mounted() { this.initBootstrap(); },
        template: `
        <div>
            <div class="modal fade" id="genericModal" tabindex="-1">
                <div class="modal-dialog" :class="modalSize">
                    <form id="genericModalForm" @submit.prevent="submitForm">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">{{ title }}</h5>
                            <button type="button" class="btn-close" :disabled="estado.enviando" @click="fecharModal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row">
                                <template v-for="f in fields" :key="f.name">
                                   <template v-if="!f.dependsOn || form[f.dependsOn]">
                                    <!-- Campos full width ou dividers (type == 'html') -->
                                    <div v-if="f.type === 'html'" :class="'col-md-'+(f.col||12)" v-html="f.content"></div>
                                    
                                    <!-- Switch -->
                                    <div v-else-if="f.type === 'switch'" :class="'col-md-'+(f.col||12)+' mb-3 mt-2'">
                                        <div class="form-check form-switch">
                                            <input type="hidden" :name="f.name" :value="form[f.name] ? '1' : '0'">
                                            <input class="form-check-input" type="checkbox" :id="f.id || f.name" v-model="form[f.name]">
                                            <label class="form-check-label fw-bold text-muted" :for="f.id || f.name">{{ f.label }}</label>
                                        </div>
                                    </div>

                                    <!-- Componente Vue customizado -->
                                    <div v-else-if="f.vueComponent" :class="'col-md-'+(f.col||3)" :data-vue="f.vueComponent" v-bind="f.dataAttributes || {}"></div>

                                    <!-- Campos normais -->
                                    <div v-else :class="'col-md-'+(f.col||3)+' mb-3'">
                                        <label v-if="f.label" :for="f.id || f.name" class="form-label">{{ f.label }}</label>

                                        <!-- Select -->
                                        <select v-if="f.type === 'select'"
                                            class="form-select"
                                            v-model="form[f.name]"
                                            :id="f.id || f.name"
                                            :name="f.name">
                                            <option v-if="f.empty" value="">{{ f.empty }}</option>
                                            <option v-for="(text, val) in f.options" :key="val" :value="val">{{ text }}</option>
                                        </select>
                                        
                                        <!-- Se for autocompleteField: sem v-model, apenas name e id -->
                                        <input v-else-if="f.autocompleteField"
                                            :type="f.type || 'text'"
                                            class="form-control"
                                            :id="f.id || f.name"
                                            :name="f.name"
                                            :placeholder="f.placeholder || ''"
                                            v-mask="f.mask" />

                                        <!-- Se não for autocompleteField nem select: usa v-model -->
                                        <input v-else
                                            :type="f.type || 'text'"
                                            class="form-control"
                                            v-model="form[f.name]"
                                            :id="f.id || f.name"
                                            :name="f.name"
                                            :placeholder="f.placeholder || ''"
                                            v-mask="f.mask" />
                                  </div>
                                 </template>
                                </template>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="submit" class="btn btn-primary" :disabled="estado.enviando">Salvar</button>
                            <button type="button" class="btn bg-danger-subtle text-danger" :disabled="estado.enviando" @click="fecharModal">Cancelar</button>
                        </div>
                    </div>
                    </form>
                </div>
            </div>
        </div>
        `
    };

    if (typeof document !== "undefined") {
        document.addEventListener("DOMContentLoaded", () => {
            const nodes = document.querySelectorAll('[data-vue="generic-modal"]');
            nodes.forEach((el) => {
                const modalSize = el.dataset.modalSize || '';
                const submitUrl = el.dataset.submitUrl; // aqui você passa algo como "/clientes/add"
                const fields = el.dataset.fields ? JSON.parse(el.dataset.fields) : [];
                const title = el.dataset.title || "Modal";

                const app = createApp(GenericModal, { title, submitUrl, fields, modalSize,
                    resetOnSuccess: el.dataset.resetOnSuccess === 'true' });
                
                // Registra a diretiva v-mask
                if (window.VueMasks && window.VueMasks.directive) {
                    app.directive('mask', window.VueMasks.directive);
                } else {
                    console.warn("window.VueMasks não encontrado. Certifique-se de importar vue-masks.js ANTES deste script ou que ele esteja rodando.");
                }

                const vm = app.mount(el);
                
                if (window.initConveniosCliente) {
                    window.initConveniosCliente();
                }

                // botão que abre o modal
                const btn = document.querySelector(el.dataset.triggerBtn);
                if (btn) btn.addEventListener("click", vm.abrirModal);
            });
        });
    }

    if (typeof module !== "undefined") module.exports = GenericModal;
})();

