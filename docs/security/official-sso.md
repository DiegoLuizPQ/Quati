> Escopo histórico da 0.1.31. Na 0.1.32, a política do Mutum também admite os dois escopos privados com grant administrativo explícito. Ver [contrato atualizado](../integration-mutum-profile.md); consentimento, MFA e tickets permanecem preservados.

# SSO oficial Goootech — 0.1.31

Branch `feature/quati-sso-oficial-automatico`, criada da main `cf5aaa4`. Não fazer merge antes de validar no servidor.

## Política administrativa explícita

`config/oidc-trusted-clients.php` contém a autorização administrativa versionada. Inicialmente há somente:

| Cliente | Callback exato | Escopos máximos |
|---|---|---|
| `mutum-web` | `https://mutum.goootech.net/oidc/callback` | `openid email profile` |

O callback foi conferido no código do Mutum (`Integration/Oidc::begin`), mas o registro efetivo no servidor deve ser validado antes do deploy. O cliente precisa existir, estar habilitado, não expirado, ser confidencial e possuir os callbacks/escopos registrados. O verificador não consulta nem imprime o segredo.

Não se usa domínio, nome, prefixo de ID nem parâmetro do navegador para conceder confiança. Um cliente chamado Mutum, ou registrado em goootech.net, continua externo se não estiver na política. Callback adicional registrado no OP mas ausente da política oficial é recusado; escopos acima da política também. `prompt=consent` sempre exige confirmação, inclusive com sessão do OP já ativa. Sem interação permitida (`prompt=none`), falta de sessão ou consentimento resulta em erro OIDC e não em acesso ao painel.

Futuros produtos, como Nexora, precisam de registro OIDC próprio e inclusão administrativa explícita de ID, callbacks exatos e escopos mínimos. Não adicionar URLs presumidas. Se um produto deixar de ser autorizado administrativamente, novas solicitações passam a exigir consentimento; uma aprovação automática em andamento não pode ser concluída contra a política atualizada.

## Fluxo e integridade

Oficial: produto → Quati → senha/MFA quando necessários → aprovação POST com CSRF → retorno POST com ticket → produto. Os POSTs são enviados pelo JavaScript local e não exigem cliques no fluxo normal. O estado de espera contém somente marca, indicador de progresso, título curto e botão de recuperação; sem outra etapa de decisão.

Externos: permanecem na tela de consentimento explícito. Após clicar, o retorno POST é automático. Sem JavaScript, os botões permitem concluir manualmente ambos os POSTs. O formulário de aprovação nunca recebe ticket em GET e continua exigindo CSRF. O retorno conserva Origin/Sec-Fetch-Site, cookie de navegador, prazo e ticket de uso único. Não há `unsafe-inline`, ticket na URL nem chamada a CDN. A CSP do retorno continua permitindo apenas self e a origem do callback validado daquela transação.

O snapshot cifrado do handoff inclui callback, escopos, prompt e um HMAC do contexto OIDC completo, incluindo cliente, state, nonce e PKCE. A forma de aprovação (explícita/automática) também fica cifrada. O adaptador revalida registro e política antes de concluir o estado nativo. A política não substitui as validações nativas de redirect URI, PKCE, state, nonce, assinatura, audience ou expiração no produto.

A sessão OP em cache não é consentimento genérico: o filtro nativo confere a aprovação daquela solicitação. Quando precisa passar novamente pelo portal, usa `ProcessingChain::resumeProcessing`, preservando o processamento OIDC nativo. Aprovações da fonte e continuações `AuthProcId` têm vínculos próprios, prazos curtos e consumo condicional atômico na tabela existente `oidc_session_bindings`, com finalidades distintas de code/access. São ligadas a usuário, versão e sessão revogável. Não dependem de lock de arquivos de sessão para impedir uso duplicado. Retornos nativos repetidos, misturados com parâmetros arbitrários ou pertencentes a outra sessão são recusados.

Se a sessão Quati expirar ou for revogada durante a jornada, o portal preserva somente um handoff pendente válido e associado ao cookie do navegador; depois da nova autenticação retoma o produto. Não se preserva uma query arbitrária como destino. MFA, CPF pendente e onboarding continuam seguindo as verificações anteriores.

## Validação e operação

Sem alteração de `.env`, chaves, credenciais ou esquema de banco. Os novos vínculos são registros de autenticação nas tabelas já existentes. Não executar instalador de banco OIDC, gerar chaves nem apagar sessões. Reinstalar somente o módulo adaptador com `php8.3 bin/install-oidc` e limpar/aquecer o cache Symfony. Assets compilados já estão versionados.

Antes de ativar o código, conferir por SELECT no registro OIDC do servidor a compatibilidade do Mutum com a tabela acima. Se houver divergência, interromper e revisar o cadastro, sem alterá-lo automaticamente. Depois da atualização:

```bash
php8.3 bin/check-oidc-trust
php8.3 bin/diagnose-oidc --events
```

Ambos são diagnósticos de somente leitura. `check-oidc-trust` retorna status não zero se a política não corresponder ao registro, sem expor o segredo. Não habilitar outros clientes sem essa conferência.

Testar no Mutum real: primeiro login, sessão Quati ativa, sair apenas do Mutum e entrar novamente, e MFA quando habilitado. O resultado esperado é `/app`, sem cliques em consentimento/retorno. Este repositório não altera o Mutum; o RP usado nos testes é sintético e a homologação real continua necessária.

Os testes Chromium usam um perfil normal persistente em diretório privado temporário e um contexto anônimo novo, ambos isolados da instalação e de perfis reais. O RP sintético troca o código com autenticação Basic, valida assinatura/issuer/audience/nonce e userinfo, cria sessão própria, oferece logout local com CSRF e só então abre `/app`.

## CasaPlanejada · 0.1.41

O cliente confidencial `casaplanejada-web` usa `openid email profile goootech:avatar` e o retorno exato
`https://casaplanejada.goootech.net/oidc/callback.php`. O servidor solicita apenas a foto do próprio usuário pela rota privada. CPF e renovação continuam indisponíveis.
O login automático dispensa a tela comum de consentimento. O Quati continua a exigir autenticação,
MFA quando aplicável e confirmação explícita se o cliente enviar `prompt=consent`.

Antes de ativar esta versão, execute o instalador do CasaPlanejada como proprietário dos dois projetos.
Ele usa `bin/register-oidc-client` com segredo exclusivo gerado no servidor e recusa divergências.
Depois de ativar, confira `php bin/check-oidc-trust` e teste a entrada com e sem sessão Quati.
Para suspender a confiança, volte ao commit anterior. O cadastro permanece no provedor e a confirmação
volta a ser explícita. Para bloquear o login por completo, desabilite o cliente no provedor.
