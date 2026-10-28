# Confirmação de identidade · observação E2E · 0.1.38

## Evidência e causa reproduzida

O servidor executou o commit ce9f662821ee71fbb107e0663c0658fe53226c37 e falhou em portal.spec.mjs:291:167, na espera por “Identidade confirmada”. O cenário durou 25.020 ms; os estados verdes de 1440 e 390 px foram capturados, mas o de 320 px não. O relatório compartilhado não inclui status HTTP nem o DOM final desse servidor: não atribuímos a ele uma resposta HTTP que não observamos.

O teste, frontend/scripts/reauth.js, seu template e o CSS são idênticos à main cd15354993c4f7d493ecc687597e68e4784789c6. A aplicação mostra sucesso por 700 ms e então envia o formulário e fecha o modal. O polling do Playwright instalado usa intervalos [100, 250, 500, 1000] ms. Portanto, uma resposta entre verificações pode criar e remover o sucesso antes da próxima observação. Aumentar o timeout não recupera um estado que já desapareceu.

Reprodução isolada com o backend real: resposta legítima de autenticação retida e entregue aproximadamente 950 ms depois da liberação da requisição. Com o teste antigo, a mesma asserção falhou na mesma coluna 167. A captura final mostrou Dados pessoais e o aviso persistente de novo e-mail, sem o modal: a ação havia sido concluída, mas o observador perdeu o sucesso. O teste original também passou sem o atraso controlado, demonstrando dependência do agendamento/latência, não uma falha determinística da autenticação.

Essa prova identifica uma corrida real no teste anterior e é compatível com a evidência recebida do servidor. A confirmação final nesse ambiente depende de executar novamente a homologação privada; não classificamos toda falha futura do cenário como essa mesma corrida.

## Correção

Somente no cenário E2E, instalar o relógio de página antes da navegação e pausá-lo antes de liberar a resposta bloqueada. Isso conserva o estado verde enquanto são verificados texto, classe, check e captura. O relógio é retomado em finally; depois o formulário nativo deve executar, navegar e produzir exatamente uma ação.

O servidor PHP, suas sessões, MFA, CSRF, tickets, relógio OIDC e prazos de segurança não são alterados. Não há flag/hook de teste no frontend, mudança dos 700 ms, aumento de timeouts, retries ou remoção de asserções. O relógio de página do Playwright não é a biblioteca libfaketime da suíte OIDC: esta última continua restrita aos PHP do sandbox temporal.

Nova regressão: viewport de 320 px, resposta real com atraso controlado, HTTP 200, estado verde, botão de fechar bloqueado, nenhuma mutação antes de retomar o relógio, exatamente um POST da ação depois e aviso persistente no destino. O atraso de 950 ms é uma injeção de latência na resposta real para reproduzir a janela problemática, não um prazo maior para esconder falhas.

## Validação

- Reprodução anterior: falha esperada com ação concluída, em sandbox privado.
- Cenário original e nova regressão: 2 aprovados, sem mudanças na autenticação.
- Runner privado completo: 208 execuções aprovadas (97 PHP, 11 isolamento/apresentação, 44 Chromium A, 20 Chromium B, 17 continuidade e 19 compatibilidade). Resultados e limites em docs/validation.md.

A PR #3 permanece em rascunho. Produção, .env, chaves, cadastro de clientes, bancos reais e HestiaCP não são alterados. O contrato de continuidade da 0.1.37 é preservado; a versão 0.1.38 identifica a correção dos testes e sua homologação.
