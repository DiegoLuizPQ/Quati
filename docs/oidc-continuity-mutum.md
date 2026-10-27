# Continuidade OIDC Quati–Mutum · 0.1.37

Estado: implementação funcional em ambiente isolado, desligada por padrão. Sem merge, sem ativação em produção, sem alteração no Mutum. A PR de pesquisa #2 permanece diagnóstico, não autorização para habilitar o refresh nativo.

## Base e decisão sobre o motor

Conferidos em 27/10/2026:

- Quati main `cd15354993c4f7d493ecc687597e68e4784789c6`, 0.1.35; estudo #2 `0f33ccf3c718c4f747abbe56514756f9b8f4d044`, 0.1.36, draft.
- Mutum main `8abfbbe48e77a6fc7fca2894ebdeea6c9a591012`, 0.6.4; PR #12 `5dc67d82fc6e5316bb17010c1f3d03e7eee2d20c`, draft. Essa PR não é presumida instalada.

A alternativa A é viável como **extensão mantida pelo Quati**, usando APIs de composição do servidor e o grant nativo. Não é uma correção upstream nem uma garantia de suporte do fornecedor a esta extensão. Não alteramos vendor nem criamos formato, criptografia ou servidor OAuth próprio.

Versões efetivamente verificadas: SimpleSAMLphp 2.5.3.1, módulo OIDC 6.4.6, League OAuth2 Server 8.5.5, PHP 8.3. O módulo 6.4.6 exige PHP ^8.3 e League ^8.5.3. League 9.4.1 existe, mas não satisfaz a dependência declarada do módulo: `composer update` não é solução demonstrada. O adaptador recusa versões do módulo/League diferentes das testadas, exigindo nova revisão e provas antes de atualizar. A API de composição `enableGrantType()` é pública; a subclasse usa também um método protegido do grant instalado, portanto a compatibilidade precisa desses testes e do bloqueio por versão.

Fontes primárias:

- https://github.com/simplesamlphp/simplesamlphp/releases/tag/v2.5.3.1
- https://github.com/simplesamlphp/simplesamlphp-module-oidc/releases/tag/v6.4.6
- https://github.com/simplesamlphp/simplesamlphp-module-oidc/blob/v6.4.6/composer.json
- https://github.com/thephpleague/oauth2-server/releases/tag/8.5.5
- https://oauth2.thephpleague.com/authorization-server/refresh-token-grant/
- https://github.com/thephpleague/oauth2-server/blob/8.5.5/src/Grant/RefreshTokenGrant.php
- https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14

Não foi necessário substituir o OP. Uma migração para outro provedor não foi implementada nem autorizada. Issuer, chaves, `iss`+`sub`, PKCE S256, autenticação/MFA, consentimento externo, escopos privados e contratos existentes continuam no mesmo motor.

## Arquitetura e fronteira de confiança

`public/oidc/module.php` mantém os grants atuais; somente quando `QUATI_OIDC_CONTINUITY=1` delega refresh e atividade a `oidc/modules/quati/src/Continuity.php`.

- Emissão inicial: o motor faz Code+PKCE normalmente. Após o vínculo central do access token, a extensão cria a família e usa `RefreshTokenIssuer` e `BearerTokenResponse` nativos para emitir/serializar o refresh. Não há refresh para clientes sem o novo escopo.
- Renovação: `AuthorizationServer`, repositórios e `RefreshTokenGrant` nativos validam cliente, criptografia, expiração e escopos. `ContinuityGrant` acrescenta autorização central e consumo atômico antes da emissão.
- `OidcContinuityLedger` registra somente hashes dos refresh tokens, IDs de acesso e desafios. Não guarda o refresh em texto claro.
- Uma família vincula cliente, usuário, versão de segurança, sessão central e escopos originais. Não aceita `sub`, CPF, e-mail, session ID ou horário informados pelo solicitante.
- Somente `mutum-web`, confidencial, habilitado, não expirado, registrado, com escopo concedido administrativamente. A política de callback exato e preautorização existente continua sendo aplicada no fluxo inicial. Domínio ou nome não concedem confiança.
- A permissão é revalidada também contra a política administrativa atual, o auth source Quati e os callbacks registrados; retirar o escopo da política impede renovar. Cliente autentica com `client_secret_basic` sobre HTTPS. Rotas de continuidade recusam query string e cabeçalhos de navegador Origin/Sec-Fetch-Mode; isso é defesa adicional, não substitui autenticação.
- Tokens nunca passam pelo JavaScript consumidor. Respostas usam `no-store`. Logs operacionais registram etapa, classe e resultado fixos, sem mensagens de exceção, argumentos ou credenciais.
- Sem `offline_access`, refresh para clientes externos, autenticação reforçada ou MFA recente concedida por renovação. Refresh não emite novo ID token.

### Consumo, replay e dois bancos

Na 0.1.39, uma consulta por PRIMARY(verifier), fora de transação, localiza somente family_id. Esse indicativo não autoriza o token. Dentro da transação, uma escrita por PRIMARY(id) bloqueia primeiro a família, sem subselect; família e token são relidos com SELECT FOR UPDATE no InnoDB, verificando novamente sua associação. SQLite mantém a serialização por escrita. A verificação central bloqueia também usuário/sessão no MySQL. O consumo é uma atualização condicional `consumed_at IS NULL` na mesma transação. Não há retry de refresh ou de transação; ver o grafo e a prova em docs/innodb-continuity-deadlock.md.

Com o cliente já autenticado e o hash de um token efetivamente emitido encontrado, reutilização de token consumido revoga a família e todos os vínculos de access tokens dessa família. Essa revogação é confirmada mesmo quando a resposta é `invalid_grant`. Alterar bytes ou apresentar segredo incorreto não revoga a família de outra pessoa. Não existe janela de tolerância para renovação duplicada.

Ordem: lock/transação central → transação nativa → emissão nativa → publicação dos hashes/vínculos → commit nativo → commit central → resposta. **Não é commit distribuído/2PC.** Se o commit central falhar depois do nativo, nenhum token novo é devolvido nem publicado no registro central. Tokens nativos órfãos não têm autorização central; as rotas Quati de userinfo/CPF/foto exigem esse vínculo. O token antigo pode já estar inutilizado no banco nativo: nesse caso é necessário reiniciar o SSO, nunca relaxar a validação para recuperar disponibilidade.

Réplicas de leitura são recusadas pelo adaptador (`database.secondaries`/`database.slaves`). Cache de protocolo é desligado na configuração opt-in e os repositórios de continuidade são explicitamente não cacheados. O adaptador aceita SQLite e MySQL/MariaDB; no MySQL exige InnoDB em cada tabela usada nos locks/publicação, consultando information_schema e recusando engines não transacionais. Isso não substitui homologar a concorrência no MySQL real antes da ativação.

Timeout depois do commit é ambíguo. O consumidor não deve repetir cegamente o refresh antigo: uma repetição confirmada fecha a família, inclusive o descendente que chegou a ser emitido. Não há recuperação idempotente de credenciais em resposta perdida.

## Política temporal adotada

| Limite | Continuidade desligada | Homologação com continuidade ligada |
|---|---|---|
| Access token | 300 s | até 300 s; renovação limitada ao prazo absoluto restante |
| Inatividade central | 1.800 s | 3.600 s, em todos os guardas centrais |
| Inatividade da família Mutum | sem família | 3.600 s desde atividade humana aceita |
| Refresh individual | bloqueado | até 3.600 s; nunca além da sessão absoluta |
| Sessão absoluta | 43.200 s | 43.200 s desde a criação da sessão central, sem reinício |
| SSP session.duration | 1.800 s | 3.600 s |

A decisão é **aumentar explicitamente a inatividade central para 60 minutos durante a habilitação**, não fingir que refresh resolve o limite de 30 minutos. Isso também muda a inatividade do portal Quati; deve ser aprovado com a habilitação. As rotas de recursos/refresh não passam a tocar `last_seen`. SecuritySubscriber continua usando SessionService; SessionService, OidcSessionGuard, OidcSessionBindings e OidcBridge usam a mesma política. SSP não é a autoridade para estender famílias: os limites centrais e da família continuam sendo exigidos em cada renovação/recurso.

A família tem `human_at` próprio. Atividade em outro produto ou no portal não prolonga uma família Mutum abandonada. `idle_deadline` é um limite da família; revogação ou sessão central encerrada podem invalidar antes. Exatamente no limite, `last_seen/human_at > agora-3600` deixa de ser verdadeiro. Retornar aos 59 minutos funciona; aos 60 falha mesmo que um access token ainda tenha segundos de validade criptográfica.

Login anterior à habilitação não recebe refresh retroativamente. É preciso novo fluxo Code+PKCE com o escopo. Não se estende a sessão absoluta já existente.

## Contrato para o backend do Mutum

**Mutum não foi modificado nesta entrega. Seus relogins reais só ficam resolvidos depois de implementar e homologar este contrato e a política local da PR #12.**

### 1. Login inicial

Solicitar `openid email profile goootech:session`, mantendo `goootech:cpf` e `goootech:avatar` somente se o produto precisar e já possuir autorização. Preservar state, nonce, callback exato, Code+PKCE e validação completa do ID token (`iss`, `aud`, `sub`, assinatura, tempos e nonce). `offline_access` é proibido.

Trocar o code pelo token endpoint atual usando Basic e PKCE. Resposta mantém os campos atuais e acrescenta:

```json
{"refresh_token":"<somente backend>","session_expires_at":1793100000,"idle_deadline":1793060400}
```

Os números são exemplos de epoch em segundos. O access token continua com `expires_in` até 300. Guardar refresh e access criptografados no backend; nunca em cookies de conteúdo legível, localStorage, HTML, JavaScript, URLs ou logs. O vínculo de identidade continua `iss`+`sub`, nunca CPF.

### 2. Renovação

`POST https://quati.goootech.net/oidc/module.php/oidc/token`

- HTTPS; `Authorization: Basic <client_secret_basic>`; formulário `application/x-www-form-urlencoded`.
- Corpo: `grant_type=refresh_token&refresh_token=<opaco>`.
- Omitir `scope` para preservar os escopos atuais; se informado, somente redução. Não é possível readicionar um escopo removido do token anterior.
- Resposta 200: novos access/refresh, token_type, expires_in, escopos nativos e os dois prazos acima; nenhum novo ID token. Persistir a dupla nova atomicamente antes de liberar requisições aguardando.

**Uma renovação por sessão de produto por vez, entre todos os workers**, usando lock em banco e comparação de versão do registro consumidor. Lock apenas em memória de um processo não basta. Recarregar o token dentro do lock; não reutilizar cópia antiga que uma requisição já carregou. Nenhuma operação de negócio deve ser repetida automaticamente só porque uma renovação sofreu timeout.

Não renovar continuamente em background para simular atividade. Em uma requisição operacional autenticada, renovar se o access expirou/está próximo de expirar; depois validar o recurso e, quando houver atividade humana legítima, sinalizar como abaixo. Ao voltar após 59 minutos, renovar primeiro, depois sinalizar a atividade — o access antigo já expirou, o refresh individual ainda pode estar válido.

### 3. Atividade humana autenticada

Dois POSTs backend, ambos com o mesmo Basic e access token no **corpo**, não na URL nem em cabeçalho concorrente com Basic:

1. `/oidc/module.php/quati/activity-challenge` com `access_token=<atual>` → 200 `{"challenge":"<nonce>","expires_in":30}`.
2. `/oidc/module.php/quati/activity` com `access_token=<mesmo>&challenge=<nonce>` → 200 `{"idle_deadline":<epoch>}`.

Desafio único, vinculado à família e ao access, 30 segundos; no máximo um desafio por família a cada 30 segundos. Não criar desafio em timer. O próprio desafio não conta atividade. O backend deve agregar sinais, por exemplo no máximo um a cada 60 segundos, sempre após requisição de usuário com sessão local válida e controles CSRF/Origin adequados. Reenvio local de nonce é recusado. Não enviar timestamps, sub ou sid. Se houver falha ao confirmar atividade, não atualizar a confirmação central localmente como se tivesse sido aceita.

**Limite de confiança:** o Quati autentica a declaração do backend Mutum; não consegue provar criptograficamente que houve um humano. O consumidor é responsável por distinguir operação humana de polling, healthcheck, prefetch, refresh ou heartbeat. Um cliente confidencial comprometido pode mentir até o limite absoluto: esse risco exige proteção e auditoria do consumidor, não um campo de horário no navegador.

### 4. Sessão local, revogação e falhas

- A sessão Mutum expira com 60 minutos de inatividade local validada, ou no prazo absoluto central, o que ocorrer primeiro. Não confundir expiração de access com expiração da sessão de produto. Ajustar o comportamento atual do frontend para não deslogar aos cinco minutos.
- Refresh e sinal de atividade só funcionam com usuário ativo/verificado, CPF cadastrado, versão de credenciais igual, sessão central viva e não revogada. Troca de senha/bloqueio/logout invalidam via os controles centrais existentes.
- Access JWT validado só offline não oferece revogação central imediata. Usar os recursos Quati protegidos e checagem central periódica já contratada; ações sensíveis exigem checagem ao executar. Não autorizar enquanto o provedor estiver indisponível só porque há sessão local.
- Recursos privados de CPF/foto mantêm seus endpoints/escopos/revogação. Atualizar cache da foto conforme contrato existente, sem tokens no navegador.
- 400 `invalid_grant`: encerrar a credencial local e reiniciar SSO; não ficar tentando o mesmo refresh. 401 `invalid_client`: erro de configuração/credencial; alertar operação sem imprimir segredo. 400 `invalid_scope`: erro de contrato; não consumir sessão por suposição. 503 `temporarily_unavailable`: indisponibilidade/falha parcial, não autorizar operação; se a entrega foi ambígua, recomeçar SSO. Atividade: 400 `invalid_request/invalid_grant`, 429 `slow_down`, 401 cliente, 503 falha. Access inválido pode falhar na camada de verificação antes da classificação detalhada: tratar qualquer não-200 como atividade não confirmada, sem prolongamento local.
- MFA recente/step-up continua sendo solicitado pelo fluxo de ações sensíveis. Renovação não atualiza auth_time nem amr/acr para representar novo MFA.

### Pontos concretos conferidos no Mutum PR #12

- `backend/src/Integration/Oidc.php`: `begin()` ainda solicita somente os escopos anteriores; `callback()` não persiste refresh/deadlines. Acrescentar o novo escopo apenas quando a integração estiver habilitada e guardar a resposta no backend cifrado. A função `json()` atual transforma 400 do provedor em 503: o novo caminho de refresh precisa distinguir `invalid_grant`/`invalid_scope` sem divulgar a resposta sensível.
- `backend/src/Http/App.php::authenticate()`: atualmente recusa `auth.expires <= time()` antes de qualquer renovação. Introduzir a renovação protegida por lock depois de validar inatividade/absoluto/local e antes de userinfo ou operação. `central()` e `userinfo()` do cliente devem receber a credencial já renovada, nunca aceitar bearer expirado.
- `POST /api/session/activity`: manter CSRF/Origin e o sinal local da PR #12, mas confirmar a atividade central pelo desafio antes de anunciar um novo prazo confirmado. Agregar sinais sem criar heartbeat.
- `frontend/src/session.js`: hoje `const token` causa expiração visual aos cinco minutos. Esse prazo não pode continuar encerrando a sessão de produto; usar os limites local/absoluto confirmados e as respostas de autenticação do backend. O navegador não deve receber refresh/access token nem renovar sozinho.
- A persistência de payload cifrado da PR #12 não resolve concorrência de tokens por si só: adicionar armazenamento versionado/CAS e lock entre workers para impedir que uma gravação tardia restaure o refresh antigo. Logout deve vencer uma renovação em andamento, sem ressuscitar a sessão local.

Esses pontos foram lidos no commit `5dc67d82fc6e5316bb17010c1f3d03e7eee2d20c`, não alterados. Nenhum patch foi enviado ao Mutum.

## Schema, administração e rollback

Migration central aditiva `Version20261027000100`: quatro tabelas `oidc_continuity_families/refresh/access/activity`. Nenhuma migration no banco OIDC; ele mantém as tabelas nativas. Nenhuma mudança de chaves ou segredos. `down` aborta de propósito: tombstones de segurança não devem desaparecer por downgrade.

`php8.3 bin/oidc-continuity --check` é somente leitura: informa flag, existência das quatro tabelas e concessão do escopo no cliente. Nunca seleciona o segredo.

**Plano de mudanças futuras, exige aprovação antes de executar no ambiente real:**

1. Backups/restauração e homologação InnoDB com concorrência; rever riscos da extensão e do consumidor.
2. Com flag ainda desligada, executar somente a migration aditiva central, depois instalar módulo com `php8.3 bin/install-oidc`; preservar chaves/sessões.
3. Em homologação, configurar `QUATI_OIDC_CONTINUITY=1`, reconstruir cache e confirmar diagnóstico. A flag altera a política central de 30 para 60 minutos; não habilitar silenciosamente.
4. `php8.3 bin/oidc-continuity --authorize-mutum` acrescenta somente `goootech:session` ao cliente existente por comparação de versão. Exige flag, schema, cliente válido e callback aprovado presente; não altera segredo nem callbacks. Registro pode conter outros callbacks, mas cada pedido continua exigindo o callback exato da política. Executar `bin/check-oidc-trust` e `--check` após aprovação. Não usar register-client para recriar credenciais.
5. Implementar contrato no Mutum, validar as duas PRs em ambiente descartável conjunto, depois piloto restrito e observação.

Rollback: primeiro interromper renovações/sinais no consumidor e executar, sob aprovação operacional, `php8.3 bin/oidc-continuity --revoke-all` **com o código novo ainda instalado**. A transação revoga famílias e grava `consumed_at` nos vínculos existentes, que continuam negados mesmo após desabilitar a flag. Desabilitar `QUATI_OIDC_CONTINUITY`, reconstruir cache e instalar o módulo da versão de rollback. Manter tabelas/tombstones e obrigar novo Code+PKCE. Não habilitar o refresh nativo, restaurar tokens antigos ou remover tabelas para recuperar acesso. Flag desligada volta à política central de 30 minutos; sessões além desse prazo podem exigir login novamente.

Retenção: hashes consumidos precisam permanecer enquanto a família e seus descendentes puderem ser válidos. Não foi adicionada exclusão automática. Antes de uso amplo, definir rotina auditada de remoção somente após expiração absoluta + margem operacional; nunca limpar tokens consumidos de famílias vivas.

1Password: a homologação privada não muda a nota. **Se a ativação for aprovada**, atualizar “Goootech — Quati — Chaves e Configuração” com flag, política 60 min, escopo/cliente, migration aplicada e rollback. Não há novo segredo nem necessidade de trocar chaves. Para editar a configuração sem imprimi-la em logs, usar `sudo -u goootech -H nano /home/goootech/web/quati.goootech.net/public_html/.env`; isso não faz parte do script de homologação e não deve ser executado agora.

## Provas e limites de homologação

A suíte dedicada usa o OP e as bibliotecas instaladas, dois bancos SQLite descartáveis e processos PHP independentes na concorrência. `libfaketime` controla somente o relógio dos PHP do sandbox, inclusive `DateTimeImmutable` do motor, sem alterar relógio do host, browser ou serviços. Assim, não simulamos apenas os guardas do Quati nem esperamos 12 horas de relógio real. O proxy privado pode atrasar uma resposta depois do commit para provar timeout ambíguo.

`node tests/run-e2e.mjs --quati-prod --quati-continuity continuity` liga a flag **somente na cópia privada**. Não herda a flag, LD_PRELOAD ou credenciais de produção. As ferramentas de fault injection recusam execução fora do sandbox autenticado. Logs detalhados privados; terminal mostra apenas contagens e local do diagnóstico. Na prova de falha parcial, identificamos os IDs nativos criados por aquela renovação e verificamos que o guarda central real nega cada um por ausência de publicação. Isso não é uma transação distribuída.

Cenários: access 300s; rotação; dois workers; replay/descendentes; logout/revogação central; versão de senha; bloqueio; isolamento de identidade entre logins; MFA antes da emissão inicial; logout real por POST/CSRF; cliente indevido; redução e tentativa de ampliação de escopo; desafio único; bancos indisponíveis; falha do último commit; timeout; trabalho aos 5/15/30/59 minutos; retorno aos 59; recusa aos 60; limite absoluto de 12h; revogação para rollback. Regressão com flag desligada mantém login, MFA, consentimento externo, SSO automático, CPF/foto e UI.

Limites explícitos: a 0.1.39 foi provada com MySQL 8.0.46/InnoDB descartável, incluindo 100 corridas novas entre PHP independentes. MariaDB e a integração conjunta no ambiente do Mutum ainda precisam de homologação com os novos pins. Os testes usam clientes/RPs sintéticos, não o banco ou o site de produção do Mutum. A suíte não é conformance OAuth/OpenID nem pentest independente. São gates antes de ativar, não motivo para habilitar refresh nativo inseguro.

O runner `tests/run-continuity-study.mjs` exige worktree privada/inativa `continuity-study-<SHA>`, sem `.env` e Git limpo. Ele cria configuração sintética para lint e chama as suítes isoladas. PHP 8.3 UTC, Node 22, Chromium e libfaketime são pré-requisitos; o runner não instala serviços nem muda PHP-FPM. Ver `docs/continuity-homologation.md`.

A regressão adicional `--quati-continuity-compatibility sso-official central-profile` usa flag ligada e relógio normal para os helpers preexistentes. Ela confirma que clientes sem o novo escopo mantêm o comportamento atual, com consentimento externo, MFA, retorno automático e recursos privados. Não misturar esses helpers de fault injection com o relógio controlado da suíte temporal. O runner executa as duas modalidades separadamente.
