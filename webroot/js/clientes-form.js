(function () {
    'use strict';

    function iniciar() {
        const form = document.getElementById('cliente-form');
        if (!form) return;

        function configurar(toggleId, containerId, nomes) {
            const toggle = form.querySelector('#' + toggleId);
            const container = form.querySelector('#' + containerId);
            if (!toggle || !container) return;
            const campos = nomes.map(nome => container.querySelector('[name="' + nome + '"]'));
            if (campos.some(campo => !campo)) return;
            let rascunho = null;

            function atualizar() {
                container.classList.toggle('d-none', !toggle.checked);
                toggle.setAttribute('aria-expanded', String(toggle.checked));
            }

            // Preserva dados parciais e valores reexibidos apos erro de validacao.
            if (campos.some(campo => campo.value.trim() !== '')) toggle.checked = true;
            atualizar();

            toggle.addEventListener('change', function () {
                if (!toggle.checked) {
                    rascunho = campos.map(campo => campo.value);
                    // Enviar vazios, nao desabilitar: omitir manteria os dados antigos.
                    campos.forEach(campo => { campo.value = ''; });
                } else if (rascunho !== null) {
                    campos.forEach((campo, i) => { campo.value = rascunho[i]; });
                    rascunho = null;
                }
                atualizar();
            });
        }

        configurar('toggleNomeSocial', 'nomeSocialContainer', ['nome_social']);
        configurar('toggleResponsavel', 'responsavelContainer', [
            'nome_responsavel', 'documento_responsavel',
            'telefone_responsavel', 'parentesco_responsavel'
        ]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar, { once: true });
    } else {
        iniciar();
    }
})();
