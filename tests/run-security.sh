#!/usr/bin/env bash
set -euo pipefail
umask 077
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
command -v python3 >/dev/null || { echo 'Python 3 necessário para o relatório.' >&2; exit 1; }
# Fora do Git e do webroot, pois relatórios podem conter diagnósticos internos.
base="${XDG_STATE_HOME:-$HOME/.local/state}/intelixis/test-reports"
mkdir -p -- "$base"
report=$(mktemp -d "$base/security-$(date +%Y%m%d-%H%M%S)-XXXXXX")

set +e
php8.4 vendor/bin/phpunit tests/TestCase/Security/ \
    --testdox --colors=never --fail-on-warning --fail-on-risky --fail-on-deprecation \
    --log-junit "$report/junit.xml" --testdox-text "$report/testdox.txt" \
    2>&1 | tee "$report/execucao.log"
statuses=("${PIPESTATUS[@]}")
set -e
status=${statuses[0]}
if [[ ${statuses[1]} -ne 0 && $status -eq 0 ]]; then status=${statuses[1]}; fi

python3 - "$report" "$status" <<'PY'
import sys, re
from pathlib import Path
from datetime import datetime
from collections import defaultdict
import xml.etree.ElementTree as ET
p = Path(sys.argv[1]); status = int(sys.argv[2])
labels = [
    'Acesso sem autenticacao', 'Login valido', 'Senha incorreta',
    'Usuario inexistente', 'Usuario desativado', 'Logout e reutilizacao de sessao',
    'Expiracao da sessao', 'Desativacao de usuario conectado',
    'Usuario sem estabelecimento', 'Usuario com um estabelecimento',
    'Usuario com varios estabelecimentos', 'Regeneracao da sessao',
    'Seguranca dos redirecionamentos', 'Protecao CSRF',
]
# Casos esperados nesta revisão; atualizar ao ampliar a cobertura.
expected = {1: 16, 2: 2, 3: 1, 4: 1, 5: 1, 6: 2, 7: 1, 8: 1, 9: 1, 10: 3, 11: 2, 12: 1, 13: 6, 14: 2}
results = defaultdict(list); other = 0; xml_ok = False
try:
    root = ET.parse(p / 'junit.xml').getroot()
    xml_ok = True
    for case in root.iter('testcase'):
        match = re.match(r'testAuth(\d{3})', case.get('name', ''))
        if not match or not 1 <= int(match.group(1)) <= len(labels):
            other += 1
            continue
        tags = {child.tag for child in case}
        state = ('fail' if tags & {'failure', 'error'} else
                 'skip' if tags & {'skipped', 'incomplete'} else 'pass')
        results[int(match.group(1))].append(state)
except (OSError, ET.ParseError):
    pass
# Uma falha em um cenário não invalida automaticamente os outros.
# Só reconhece aprovação independente se todos os casos previstos estiverem
# presentes, sem casos desconhecidos ou ignorados, e houver falha registrada.
execucao_com_falhas_registradas = (
    xml_ok and status == 1 and other == 0
    and all(len(results[n]) == expected.get(n, 0) for n in range(1, len(labels) + 1))
    and any('fail' in cases for cases in results.values())
    and not any('skip' in cases for cases in results.values())
)
lines = ['# Intelixis — Relatório de testes de segurança', '',
         f'Execução: {datetime.now().astimezone().isoformat(timespec="seconds")}',
         f'Código de saída do executor: {status}',
         f'Resultado global: {"SEM FALHAS (executor)" if status == 0 else "NÃO APROVADO — verificar log"}',
         f'JUnit XML válido: {"sim" if xml_ok else "não"}', '',
         '| Código | Cenário | Resultado automatizado | Casos aprovados / executados |',
         '|---|---|---|---:|']
for n, label in enumerate(labels, 1):
    cases = results[n]
    if not xml_ok: result = 'Sem resultado'
    elif 'fail' in cases: result = 'REPROVADO'
    elif 'skip' in cases: result = 'INCOMPLETO'
    elif not cases: result = 'Não executado' if n in expected else 'Pendente'
    elif status != 0 and not execucao_com_falhas_registradas: result = 'Verificar execução'
    elif len(cases) != expected.get(n): result = 'Cobertura a conferir'
    else: result = 'APROVADO'
    lines.append(f'| AUTH-{n:03} | {label} | {result} | {cases.count("pass")} / {len(cases)} |')
lines += ['', f'Casos sem código AUTH reconhecido: {other}.',
          'Este relatório registra apenas resultados automatizados desta execução; não comprova homologação manual.',
          'AUTH-001 não cobre Produtos, mantido fora do Git. AUTH-004 não testa usuário existente.',
          'AUTH-006 inclui replay HTTP do cookie apos logout; POST/CSRF do logout ainda depende de validacao adicional.',
          'AUTH-008: correção adiada para a integração AclManager; permanece ativo e é bloqueador da versão comercial enquanto reprovado.',
          'AUTH-009/011: cobertura inicial de bloqueio operacional e redirecionamento; fluxo de zero vinculos, tela de selecao e troca autorizada serao homologados na F03.',
          'AUTH-009/011: falhas de bloqueio operacional registradas; tratar na F02/F03 antes da versao comercial.',
          'AUTH-013: verifica destino interno e cinco destinos inseguros, incluindo codificacao; nao segue redirecionamentos nem realiza chamadas externas.',
          'A aprovação por cenário descreve seus casos JUnit; avisos e o resultado global devem ser avaliados separadamente.',
          'AUTH-007/012: HTTP loopback com cookie real e timeout de 1 minuto apenas no teste; nao homologa timeout nem flags de producao.',
          'Verifique execucao.log para avisos, falhas e detalhes. Novos códigos exigem revisão da cobertura esperada.', '']
(p / 'homologacao.md').write_text('\n'.join(lines), encoding='utf-8')
PY
printf '\nRelatórios: %s\n' "$report"
cat "$report/homologacao.md"
exit "$status"
