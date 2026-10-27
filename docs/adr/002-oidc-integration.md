# ADR-005 — Perfil OIDC restrito e adaptador de sessões

Data: 19/10/2026. Estado: implementado e testado localmente; homologação externa pendente.

A análise do código do módulo OIDC 6.4.6 mostrou que o motor habilita implicit e refresh e que seu discovery anuncia PKCE plain. O Quati publica exclusivamente uma entrada que restringe essa superfície a Code+S256, escopos mínimos e sem refresh. O discovery é produzido pelo motor e filtrado para corresponder ao que a entrada efetivamente expõe. Não há substituição dos validadores/algoritmos/emissão do motor.

A fonte de autenticação customizada usa os pontos de extensão oficiais do SimpleSAMLphp. Handoff de navegador é same-origin, tem estado SSP cifrado e consumo único; o retorno final usa POST. Esse adaptador não é um protocolo de SSO alternativo: o protocolo externo continua OIDC implementado pelo pacote mantido.

O motor persiste atributos de usuário. Para não duplicar PII em claro, a fonte fornece somente identificador opaco, e-mail confirmado e ponteiros internos de sessão. Os claims de e-mail/nome são enriquecidos na fronteira userinfo, depois da validação do access token por ResourceServer da biblioteca e da conferência da sessão central. São lidos do registro cifrado e não voltam para o banco nativo do OP.

Tokens ID e access não são intercambiáveis. A PoC encontrou erro de tipo no userinfo do upstream ao receber ID token válido sem scopes. O adaptador exige a saída de validação de ResourceServer correspondente a access token, escopos tipados e vínculo de sessão antes de chamar o handler, devolvendo invalid_token sem expor exceções.

Authorization codes e identificadores dos access tokens emitidos são associados à sessão central por verificadores no Quati. Isso permite bloquear troca de code/userinfo após revogação, mesmo enquanto existe cookie nativo SSP. Não se promete revogação instantânea de JWT validado offline nem de sessões próprias dos produtos.

Decisões de redução de escopo: prompt=login/max_age/ACR, request objects, refresh e federação upstream ficam bloqueados até testes de propagação de autenticação reforçada. Administração web OP desabilitada; registro por CLI. Secrets confidenciais seguem armazenamento nativo do OP e precisam de controles adicionais de banco/infraestrutura. Essas limitações são gates, não funcionalidades simuladas.

PoC executada com dois clientes locais e mesmo sub, incluindo navegador real, JWT validado por biblioteca, callback/PKCE inválidos, replay, userinfo e sessão revogada. Não equivale à suíte OpenID Foundation nem à integração em Nexora/Mutum.

## Revisão de 27/10/2026

O estudo de refresh com o motor real não liberou o grant: foram reproduzidas lacunas de concorrência, replay/família e vínculo central. A restrição anterior permanece. Consulte [nova decisão e critérios](003-refresh-mutum-gates.md). Nenhuma renovação transparente foi entregue na 0.1.36.
