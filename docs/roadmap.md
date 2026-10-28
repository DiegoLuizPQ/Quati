# Plano de implementação

1. Arquitetura, inventário, ameaças, aceite e dependências — antes de schema/telas.
2. Portal funcional: cadastro, confirmação, login, antiabuso, recuperação, sessões, MFA, dispositivos e perfil.
3. Runtime OP e adaptador padrão: SimpleSAMLphp/OIDC, sem protocolo próprio; PoC/homologação obrigatórias.
4. Contratos dos consumidores/Mutum; nenhum acesso concedido por plano enviado no browser.
5. Passkeys, administradores resistentes a phishing, e-mail transacional contratado, incidentes e direitos.
6. Conformance OpenID/WebAuthn, teste MySQL/concorrência, pentest, restauração, monitoramento e piloto.

Cada entrega informa o que foi testado e o que ainda impede uso real. Instalação no GitHub não realiza deploy no servidor do usuário.

## Estado da entrega 0.1.0

| Fase | Estado |
|---|---|
| 0 · Motor | PoC local com dois RPs concluída; Nexora/Mutum reais e conformance pendentes |
| 1 · Base | Código, chaves, migrations e controles entregues; backup/restauração/infra final pendentes |
| 2 · Identidade | Cadastro, confirmação, login e recovery implementados/testados |
| 3 · Federação | Code+S256 local validado; perfil restrito e experimental |
| 4 · Conta/MFA | Portal, TOTP, reserva, sessões, confiança e step-up local implementados |
| 5 · Mutum | Separação e contratos documentados; API/consumidores reais não alterados |
| 6 · Passkeys/hardening | WebAuthn, pentest, recuperação total e canais operacionais pendentes |
| 7 · Produção | Bloqueada até completar gates, revisão e piloto controlado |

## Ajustes de interface solicitados

| ID | Ajuste | Estado |
|---|---|---|
| QUI-001 | Manter o cabeçalho superior e o menu lateral da conta visíveis durante a rolagem, seguindo o comportamento de referência do Google. | Implementado com regressão de rolagem na 0.1.17; solicitado em 20/10/2026. |

Critérios de aceite do QUI-001:

- No computador, o cabeçalho permanece no topo e a lateral permanece abaixo dele enquanto o conteúdo principal rola.
- Reservar espaço para as duas áreas sem encobrir títulos, campos ou elementos que recebem foco pelo teclado.
- Manter o menu da foto, toasts e modais acessíveis e com sobreposição correta nos temas claro e escuro.
- No celular, manter o cabeçalho visível e preservar a navegação compacta atual, sem adicionar uma lateral que ocupe a tela nem criar rolagem horizontal.
- Acrescentar regressão de navegador com página suficientemente longa e rolagem real: conferir a posição do cabeçalho/lateral antes e depois de rolar, os limites de sobreposição e o acesso ao menu da foto em computador e celular.

QUI-001 entregue na 0.1.17, nesta mesma branch por solicitação do proprietário. Cabeçalho aderente ao topo e lateral abaixo dele; lateral com rolagem própria quando a altura disponível for pequena.


## Controle de segurança atualizado em 20/10/2026

| ID | Situação | Próximo passo |
|---|---|---|
| QSEC-001 | Decisão encerrada: mínimo de 8 caracteres | Manter proteções complementares; aumento do mínimo retirado do backlog. |
| QSEC-002 | Pendente nos consumidores | Homologar encerramento das sessões próprias do Nexora e demais produtos. |
| QSEC-003 | Detecção e registros locais implementados | Destino externo protegido, alertas recebidos pelo responsável e monitoramento de disco/serviço. |
| QSEC-004 | Sessões do portal cifradas e testadas | Manutenção e monitoramento operacional. |
| QSEC-005 | Identificação do aplicativo no SSO implementada | Homologação com consumidores reais. |
| QSEC-006 | Passkeys e recuperação completa pendentes | Planejar WebAuthn e recuperação segura, especialmente antes de criar administração web. |
| QSEC-007 | Temporário privado no FPM e envio real confirmados | Proteção dos backups e restauração seguem no plano operacional. |
| QSEC-008 | Isolamento E2E implementado na 0.1.16 | Regressões Node/PHP e suíte de navegador na cópia privada. |

Sequência após QSEC-008: armazenamento/backups/restauração; coleta externa e alertas; logout e integração dos produtos; passkeys/recuperação; auditoria final. Capacidade ampliada pelo proprietário: raiz ext4 de 29 GiB, 21 GiB livres e 29% de uso, conforme saída enviada em 20/10/2026. Backups e restauração seguem pendentes. QUI-001 foi implementado nesta branch a pedido do proprietário. Não realizar merge com main sem autorização.

## Continuidade de sessões OIDC · 0.1.37

Implementação opt-in na branch `feature/quati-renovacao-oidc-sessoes`, baseada na main 0.1.35. Extensão sobre o motor real, rotação atômica por família, replay e vínculo central; política 60 minutos / 12 horas comprovada em sandbox. Não habilitada em produção e Mutum não alterado. Próximos gates: revisão da extensão, MySQL/InnoDB descartável, contrato implementado e homologação conjunta do Mutum, depois aprovação específica de migration/flag/cliente e piloto. [Contrato e limites](oidc-continuity-mutum.md).
