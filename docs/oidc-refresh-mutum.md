# Renovação OIDC do Mutum — estudo bloqueado, 0.1.36

## Decisão desta entrega

**Refresh NÃO habilitado. Meta de uma hora contínua ainda NÃO entregue.** A condição de parada solicitada pelo proprietário foi aplicada: o motor instalado não fornece, no fluxo nativo utilizado, consumo atômico de refresh, revogação de família por replay e vínculo da renovação com a sessão central. Não foi criado um protocolo OAuth próprio para contornar essas lacunas.

Base verificada no GitHub: main `cd15354993c4f7d493ecc687597e68e4784789c6`, versão 0.1.35. Branch nova `research/quati-refresh-mutum`. Mutum permanece intocado; a referência analisada foi sua PR #12, `5dc67d82fc6e5316bb17010c1f3d03e7eee2d20c`.

Esta versão acrescenta diagnóstico reproduzível e planejamento. Não altera entrada pública, discovery, grants, escopos autorizados, clientes, chaves, sessões, migrations ou TTLs de produção. Nenhum registro do 1Password precisa mudar.

## Motor e evidência

Lock instalado: SimpleSAMLphp 2.5.3.1, módulo OIDC 6.4.6 e League OAuth2 Server 8.5.5. A autorização, autenticação do cliente, criptografia, assinatura, emissão e renovação da prova são executadas pelas classes dessas bibliotecas.

| Requisito | Código nativo observado | Resultado |
|---|---|---|
| Rotação básica | `League/.../Grant/RefreshTokenGrant.php::respondToAccessTokenRequest` | Revoga token anterior e emite novo |
| Consumo único atômico | `validateOldRefreshToken` consulta revogação; só depois o grant revoga/emite | Duas requisições podem passar na consulta antes do consumo |
| Replay revoga família | `RefreshTokenRepository` mantém id, expiração, access token, revogação e auth_code_id | Replay antigo recusado, mas descendente continua renovando |
| Família preservada entre rotações | `RefreshTokenGrant::issueRefreshToken` recebe auth_code_id opcional; renovação não o propaga | Não existe família transacional de descendentes |
| Revogação central | Guard/bindings do Quati protegem code e access; motor não os conhece | Renovação nativa ainda funciona após revogar sessão central |
| Grant por cliente | `ClientRepository::validateClient` não usa seu parâmetro grantType | A autenticação confidencial não constitui allowlist de grants |
| Extensão do fluxo HTTP | Container possui serviços privados e constrói diretamente grants/repositórios; controladores o instanciam | Não há configuração existente no Quati que instale as três garantias faltantes |

Isso não afirma que toda extensão do motor é impossível, nem que o fluxo hoje publicado esteja vulnerável: **a entrada Quati continua bloqueando refresh**. Afirma que habilitar o grant existente não satisfaz o contrato solicitado. Construir uma camada de coordenação de segurança própria ou manter um fork exige outra decisão, revisão e homologação, não foi disfarçado como simples configuração.

Fontes primárias pinadas:

- [League RefreshTokenGrant](https://github.com/thephpleague/oauth2-server/blob/cc8778350f905667e796b3c2364a9d3bd7a73518/src/Grant/RefreshTokenGrant.php).
- [Módulo RefreshTokenGrant](https://github.com/simplesamlphp/simplesamlphp-module-oidc/blob/869eea6b56475a97f1cdb9c970310259d0944000/src/Server/Grants/RefreshTokenGrant.php).
- [Repositório de refresh](https://github.com/simplesamlphp/simplesamlphp-module-oidc/blob/869eea6b56475a97f1cdb9c970310259d0944000/src/Repositories/RefreshTokenRepository.php).
- [Container](https://github.com/simplesamlphp/simplesamlphp-module-oidc/blob/869eea6b56475a97f1cdb9c970310259d0944000/src/Services/Container.php).
- [RFC 9700 §4.14.2](https://www.rfc-editor.org/rfc/rfc9700.html#section-4.14.2): rotação e tratamento de replay. Os requisitos desta entrega são mais específicos que uma alegação genérica de suporte a OAuth.

## Prova com motor real, sem mocks

`tests/e2e/refresh-capabilities.spec.mjs` realiza login real no portal, SSO oficial, Code+PKCE e troca de code pelo endpoint público com cliente confidencial. A resposta pública continua sem refresh token.

Somente no sandbox, o router de testes chama `tests/refresh-native-probe.php`. Após validar o access token pelo ResourceServer real, a prova emite um refresh sintético usando o issuer e a resposta criptográfica nativos e chama o AuthorizationServer nativo. **Não é o fluxo público de refresh do Quati, que permanece recusado.** O token inicial de laboratório não passa por uma autorização offline_access publicada: essa emissão serve exclusivamente para exercitar o motor que está atrás da política.

Resultado esperado desta caracterização:

- Rotação nativa ocorre; token anterior é recusado.
- Descendente continua válido após replay do anterior — lacuna confirmada.
- Duas renovações retornam sucesso para o mesmo token — lacuna confirmada.
- Binding central fica inválido após revogação real no SQLite descartável, mas refresh nativo continua aceito — lacuna confirmada.
- Entrada pública recusa refresh para mutum-web e demais clientes; discovery anuncia somente authorization_code.

A corrida usa dois processos PHP e repositórios/SQLite reais, com uma subclasse de teste que apenas sincroniza a execução **depois da leitura nativa de revogação**, para reproduzir deterministicamente a intercalação. Não simula o resultado do banco, não substitui validação nem altera vendor. Isso comprova essa intercalação; não constitui homologação de MySQL ou de um serviço de refresh novo.

Tokens e secrets circulam só no backend da prova e pipes privados, nunca em URL, console ou relatório. O relatório expõe somente booleanos e contagem. Antes de autoload/conexão, o gate exige sandbox aleatório, diretórios privados e marcador autenticado. Invocação direta é recusada; há regressão de isolamento específica. A rota `/_test/refresh-capabilities` existe apenas em `tests/router.php`, nunca no front controller de produção.

**Teste de caracterização aprovado significa que as lacunas foram reproduzidas, não que refresh seguro está aprovado.** As garantias futuras abaixo continuam bloqueadas.

## Outro limite: atividade central

`SessionService`, `OidcSessionGuard` e `OidcSessionBindings` exigem `last_seen > agora - 1800`; a sessão central tem expiração absoluta de 43.200 s. A sessão SSP também tem duração configurada de 1.800 s. A política local do Mutum de 3.600 s não supera esses limites.

Refresh sozinho não deve atualizar last_seen. Assim, mesmo com rotação corrigida, trabalhar somente no Mutum não garante manter o Quati válido por uma hora sem uma decisão sobre atividade federada. Não ampliamos esses prazos nesta entrega.

Alternativas de produto, separadas da emissão OAuth:

1. Preservar 30 min centrais e deixar claro que a sessão central pode encerrar antes do prazo local do Mutum.
2. Definir um contrato autenticado de propagação de **atividade humana já validada no backend do Mutum**, vinculado à mesma sessão central e com limitação de frequência, idade, replay e concorrência. Renovação e tarefas de fundo jamais produzem esse sinal. Não confiar em sid/sub ou timestamp arbitrários do navegador. Isso exige especificação própria e testes contra sobrevivência indevida da sessão.

Simplesmente mudar 30 para 60 min no Quati tampouco define como o trabalho em outro produto renova sua atividade central.

## Alternativas técnicas

**A — Evolução upstream ou extensão de primeira classe do motor (preferida para investigação seguinte).** Obter suporte explícito a repositórios/grants substituíveis e uma unidade transacional de emissão; introduzir família, consumo condicional e revogação de descendentes no componente que mantém o protocolo. Validar versão candidata em paralelo, com o mesmo conjunto de provas. Não presumir que apenas atualizar a dependência resolve.

**B — Trocar o componente provedor OIDC por implementação mantida que demonstre essas garantias.** PoC paralela antes de qualquer migração, preservando issuer/sub ou definindo migração explícita, perfis privados, consentimento, MFA, cadastros confidenciais e logout. Não trocar chaves ou banco atual como parte de um deploy comum. A escolha do componente depende da prova, não de uma promessa por nome de produto.

**C — Coordenador próprio sobre os grants nativos.** Exigiria assumir e revisar uma camada crítica de segurança: transação/lock, lineage, autenticação antes do replay, relação entre os dois bancos, cache, falhas parciais e revogação. Não é apenas ligar um grant. Não implementado em respeito à restrição contra solução improvisada.

**D — Nova autorização Code+PKCE usando SSO atual.** Continua disponível como recuperação explícita. Uma navegação pode perder formulários; popup depende de gesto e bloqueadores. Não é renovação transparente backend e não substitui A/B.

## Contrato proposto — NÃO ATIVO

| Item | Proposta sujeita à solução A/B e homologação |
|---|---|
| Token endpoint | Endpoint HTTPS anunciado no discovery; atualmente `https://quati.goootech.net/oidc/module.php/oidc/token` |
| Grant | `refresh_token`, somente backend, autenticação confidencial obrigatória |
| Cliente inicial | `mutum-web`; allowlist server-side de grant, confidencialidade, callbacks e escopos conferida no registro |
| Emissão inicial | Code+PKCE S256; consentimento/permissão explícita de refresh. O motor atual exige offline_access para emitir no code grant; sua eventual liberação deve ser exclusiva e não significará sobreviver ao logout central |
| Scopes | Mesmos ou subconjunto dos concedidos; nunca ampliar. CPF/avatar preservam autorização específica. Não incluir novos scopes automaticamente |
| Access token | 300 s, conservando userinfo e recursos privados revogáveis |
| Refresh individual | Rotativo, uso único; limite proposto de 1.800 s, sempre limitado pela sessão/família central |
| Família | Expiração fixa no máximo na expiração da sessão central original, nunca além de 12 h; não reiniciar em cada rotação |
| Sessão central | Conta ativa, security_version igual, sessão não revogada, prazo absoluto e inatividade válidos; falha impede renovação |
| Replay | Consumo atômico por CAS/lock; replay confirmado após autenticação e validação revoga família e seus direitos/descendentes |
| Concorrência | No máximo uma renovação consome o token; repetição concorrente é replay estrito. Mutum deve usar single-flight por sessão/família, inclusive entre workers/abas |
| Expirado/revogado/replay | Erro OAuth invalid_grant sem detalhes privados; limpar autenticação local e iniciar recuperação explícita |
| Cliente inválido | Erro OAuth próprio, sem revelar existência de família nem provocar revogação de terceiros antes de autenticar |
| Indisponibilidade | 503/erro temporário, negar operação protegida; não aceitar access token vencido nem repetir cegamente refresh com resultado ambíguo |
| Logout Quati/credenciais/bloqueio | Invalidar renovação e acesso ligado à família sem depender apenas da expiração do JWT |
| Logout Mutum | Encerrar sessão local e apagar credenciais locais; não encerrar a sessão global automaticamente |
| MFA/step-up | Refresh não produz MFA recente, não eleva ACR nem desbloqueia operações administrativas com gate pendente |

Armazenamento futuro: hash de identificadores no provedor e payload de tokens somente cifrado no backend Mutum. Sem refresh em browser, analytics, localStorage/sessionStorage, URL, mensagens de erro ou logs. Preservar sempre issuer+subject; identidade divergente não é renovação.

## Modelo alvo e falhas

Família deve registrar cliente, usuário, vínculo de sessão/verificador, versão de credenciais, escopos autorizados, criação, limite absoluto, estado e motivo de revogação. Cada rotação deve registrar identificador/verificador, predecessor, família, expiração e consumo. Não armazenar token bruto como índice de busca. IDs por si só não autorizam.

Consumo, validação central e publicação do novo direito devem formar uma unidade consistente. Não há transação distribuída implícita entre banco do Quati e banco OIDC: escolher estratégia explícita ou suporte nativo antes da migration. Queda entre revogar antigo e persistir novo não pode deixar token órfão aceito ou permitir reuso. Cache de protocolo não pode contradizer revogação. Cleanup deve preservar os verificadores consumidos durante toda a janela em que replay pode ter efeito.

## Gates de aceitação ainda pendentes

- Renovar e manter operação aos 5/15/30/59 min, com relógio controlado e access token de 300 s; expirar aos 60 min sem atividade local.
- Expiração e atividade central, 12 h absolutas e ausência de heartbeat que conte como pessoa.
- Replay e concorrência em processos distintos com MySQL/MariaDB isolado e crash nos pontos de consumo/emissão.
- Logout, bloqueio, recuperação/troca de credenciais e revogação de conta/sessão/família.
- Cliente não autorizado, secret incorreto, scope ampliado, tokens expirados, mistura de usuário/cliente e perfil/avatar.
- Timeout ambíguo e indisponibilidade antes/depois do commit, cache e rollback.
- Fluxos Code-only, consentimento, SSO, MFA/step-up e sigilo em resposta/log.

A suíte atual cobre o comportamento publicado e reproduz as lacunas nativas; não declarar esses gates aprovados para uma funcionalidade que continua desabilitada.

## Implantação e rollback

Não instalar esta etapa como correção dos relogins. O procedimento em [refresh no servidor](server-refresh-study.md) prepara um worktree privado e executa testes sintéticos, mantendo checkout, chaves e bancos ativos intactos.

Nenhuma migration, grant novo ou alteração sensível nesta branch. Rollback desta pesquisa consiste em não ativar o worktree; o site não foi trocado. A main continua 0.1.35. Em uma evolução futura, expandir schema apenas por comando explícito após backup privado, manter leitura antiga e disponibilizar kill switch que feche emissão e renovação. Antes de rollback de um recurso ativo, revogar famílias e impedir que código antigo aceite descendentes; preservar chaves e dados necessários para recusa e auditoria. Não fazer downgrade destrutivo nem restaurar sessões/tokens de backup.
