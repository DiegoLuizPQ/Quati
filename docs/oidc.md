# Integração OIDC — perfil experimental V1

## Motor e limites

SimpleSAMLphp 2.5 + módulo OIDC 6.4, com versões exatas no lock independente. Não há parser JWT, assinatura, verificação de PKCE ou emissão OAuth implementados pelo Quati. O adaptador liga o portal Symfony à fonte oficial de autenticação do SimpleSAMLphp, limita a superfície exposta e vincula artefatos emitidos pela biblioteca à sessão central revogável.

A biblioteca nativa anuncia/aceita recursos mais amplos que a política Quati. Por isso **somente `public/oidc/module.php` deve ser publicado**. A entrada restringe authorization a `code`, PKCE S256, escopos básicos `openid email profile` e escopos privados `goootech:cpf`/`goootech:avatar` somente para cliente explicitamente autorizado, state/nonce, callbacks validados pelo OP; bloqueia implicit, refresh, request objects/URIs e administração web. O discovery é obtido do motor e filtrado para refletir esse perfil real. Não publicar o front controller nativo por uma segunda URL.

`prompt=login`, `max_age`, ACR/step-up federado, offline_access e refresh são rejeitados até um incremento com testes específicos. Passkeys não estão implementadas. Os testes locais são uma PoC e não certificação OpenID.

## Habilitação em homologação

1. Instale as dependências dos dois Composers e execute as migrations do Quati.
2. `php bin/install-oidc` copia o módulo adaptador para a instalação gerenciada pelo Composer, sem editar arquivos de terceiros. Repita após reinstalar vendor.
3. Configure os valores `OIDC_DATABASE_*`, salt do OP e origem. Gere chaves RSA de pelo menos 3072 bits **no servidor**, em `oidc/var/cert/oidc_module.key` e `oidc_module.crt` (esta última contém a chave pública). Permissões 0600/0640 conforme o usuário do PHP-FPM. A chave privada não deve ser versionada.

```bash
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -out oidc/var/cert/oidc_module.key
openssl pkey -in oidc/var/cert/oidc_module.key -pubout -out oidc/var/cert/oidc_module.crt
chmod 600 oidc/var/cert/oidc_module.key oidc/var/cert/oidc_module.crt
```

4. Apenas para o ambiente de PoC, ative `SSO_ENABLED=1` e defina o diretório de configuração antes de migrar o banco **nativo** do OP:

```bash
SIMPLESAMLPHP_CONFIG_DIR="$(pwd)/oidc/config" php oidc/vendor/simplesamlphp/simplesamlphp/modules/oidc/bin/install.php
```

5. Prepare um JSON de cliente com `client_id`, `name` e `redirect_uris` HTTPS exatas. Exemplos de Nexora e Mutum são modelos; callbacks precisam existir nos produtos. O comando de registro não configura esses produtos.

```bash
php bin/register-oidc-client docs/clients/nexora.example.json
```

Se usar `secret_env`, forneça o segredo forte somente no ambiente/cofre. Não o passe em argumentos nem no JSON versionado. **Limite do upstream:** client secrets confidenciais são mantidos pelo OP em sua representação nativa; um dump desse banco exige proteção de infraestrutura (criptografia/segregação) e revisão adicional. O teste local usa clientes públicos com PKCE, trocando tokens exclusivamente no backend do harness. Não presumir hash de client secret onde o motor não o fornece.

6. Valide discovery, JWKS e o fluxo completo pelo endereço HTTPS real. Bloqueie a área administrativa do OP também no servidor. `SSO_ENABLED=0` retorna indisponibilidade sem inventar discovery ou sessão.

## Fluxo e minimização

Produto gera `state`, `nonce` e `code_verifier` em seu backend, persiste a transação server-side e redireciona o navegador ao Quati. O usuário digita credenciais só no Quati. A fonte SSP cria um handoff de 10 minutos, vinculado a um cookie de navegador e estado SSP cifrado. O portal autentica e confirma com CSRF. A prova de retorno usa POST, ticket único de 60 segundos e sessão central ainda válida; não coloca ticket de autenticação em query string.

O OP recebe ID opaco, confirmação do e-mail e metadados internos de sessão. **Não recebe e-mail/nome em texto simples para persistir em suas tabelas.** Quando userinfo é chamado com access token validado pela biblioteca, o adaptador adiciona e-mail/nome somente se os escopos respectivos estiverem autorizados, lendo os campos cifrados do Quati na fronteira de resposta. Esses claims não são gravados novamente no banco do OP.

O adaptador guarda verificadores de authorization codes e identificadores de access tokens, vinculados à sessão e à versão de credenciais. O token endpoint recusa code associado a sessão revogada; userinfo recusa access token cujo vínculo central perdeu validade. ID token usado como bearer em userinfo é recusado. Nenhum JWT é validado apenas por decode.

## Consumidor web / BFF

- Callback compara o state com a transação de uso único guardada no backend.
- Token exchange via HTTPS usa code_verifier e, se cadastrado, autenticação do cliente.
- Biblioteca OIDC/JWT mantida valida assinatura/JWKS e alg permitido, issuer exato, audience, expiração/iat/nbf e nonce.
- `sub` é a chave imutável. Nunca CPF/e-mail como identidade ou tenant_id informado pelo browser como autorização.
- Tokens ficam no backend; o navegador recebe cookie próprio de sessão do produto.
- Produto consulta Mutum para vínculo da pessoa com a organização e direitos contratados, e aplica suas permissões internas. Falha do Mutum não cria autorização artificial.

## Logout e revogação

Logout do portal revoga a sessão central. Novas autorizações e chamadas userinfo vinculadas a ela falham. Um access token previamente validado de forma offline pode permanecer utilizável por até 5 minutos; uma sessão local do produto tem política própria. O consumidor deve usar TTL curto e revalidação apropriada; não anunciar logout global imediato até implementar/testar back-channel em todos os produtos. A V1 não aceita refresh e não promete rotação de refresh ainda não implementada.

## PoC reproduzível

`npm test` inicializa um OP real local, dois clientes de teste, chaves temporárias e HTTPS. Testa login inicial, Code+PKCE, validação de ID token com biblioteca, segundo aplicativo sem nova senha, mesma identidade, userinfo com escopo, rejeição de ID token como access token, revogação e replay. Testes adicionais recusam implicit, PKCE plain, callback indevido e refresh. Ainda faltam a suíte oficial OpenID e os consumidores reais.

Fontes primárias consultadas em 19/10/2026: documentação oficial SimpleSAMLphp (OIDC instalação/configuração e custom auth sources); código instalado do módulo OIDC; documentação Symfony Security 7.4; biblioteca OTPHP. Uma instalação sem advisories conhecidos não equivale a conformidade ou pentest.


## Contrato de revogação para consumidores (QSEC-002)

Antes de ligar Nexora/Mutum a usuários reais, implementar e testar no backend de cada produto:

1. Vincular a sessão local ao `iss`/`sub` validado e ao access token guardado no backend. Não usar ID token como bearer nem guardar tokens em localStorage.
2. Revalidar o vínculo central em `userinfo` antes de operações sensíveis e, para navegação comum, em no máximo 60 segundos desde a última confirmação. Essa é a política exigida para a integração, não uma funcionalidade já implantada nos produtos.
3. Em 401/403 ou token expirado, destruir a sessão local e redirecionar ao início do login; não autorizar pela cópia antiga das claims. Como não há refresh, uma nova autorização Code+PKCE é necessária. Em indisponibilidade do provedor, bloquear operações protegidas sem fabricar autorização; exibir uma mensagem curta de indisponibilidade.
4. Testar saída do portal, troca/recuperação de senha, remoção de MFA, revogação de sessão/dispositivo e bloqueio da conta contra uma sessão já aberta no produto. Medir a janela residual real.
5. Para encerramento imediato sem polling, implementar o back-channel do OP mantido e endpoints de recepção nos consumidores. Exigir logout token assinado, `iss`, `aud`, `iat`, evento correto, ausência de `nonce`, `sid`/`sub` e rejeição de replay, além de fila/retry e idempotência. Não enviar notificações a URLs fornecidas pelo navegador. Homologar falhas e retries antes de anunciar logout global.

O teste local comprova que userinfo retorna 401 após revogação central. Não comprova que o Nexora/Mutum já encerram sessões, porque seus repositórios e ambientes não fazem parte desta entrega.

## Identificação na autorização (0.1.14)

Quando o fluxo apresenta a tela Quati, ela mostra nome cadastrado, origem HTTPS do callback exato e dados dos escopos `openid`/`email`/`profile`. O adaptador obtém o cadastro pelo ClientRepository do OP e cifra essa descrição no handoff. Campos extras na URL ou no POST não escolhem nome/origem/permissões. Handoffs antigos em andamento devem ser reiniciados pelo produto após atualizar. O SSO existente com sessão OP válida não passa a exigir uma nova aprovação em cada acesso.

## Retorno a produto em outro host · 0.1.30

O formulário de retorno permite na CSP somente a origem do cliente registrado naquela transação. A restauração do estado nativo integra a transação do handoff antes do commit; falhas nessa restauração desfazem o consumo. `Source::completeAuth()` executa depois do commit, pois pode terminar PHP. Falha após esse ponto mantém o ticket consumido. Logs seguros e investigação: [retorno ao Mutum](security/oidc-mutum-return.md).

E2E do provedor real, em cópia privada com ambiente Symfony de produção e credenciais sintéticas:

```bash
npm test -- --quati-prod tests/e2e/oidc.spec.mjs
```

A opção `--quati-prod` seleciona o ambiente **apenas da cópia isolada**; não usa sessões, chaves ou bancos da instalação real. Não confundir a execução desses testes com validação do cliente Mutum real.

## SSO automático de produtos oficiais · 0.1.31

Política explícita em `config/oidc-trusted-clients.php`; inicialmente apenas `mutum-web`, callback `https://mutum.goootech.net/oidc/callback` e escopos básicos `openid email profile`; na 0.1.32, `goootech:cpf` e `goootech:avatar` também são autorizáveis exclusivamente para esse cliente, conforme o contrato de perfil privado. Validar o registro antes de ativar e executar `php8.3 bin/check-oidc-trust` após atualizar. Não há confiança por domínio/nome ou parâmetros do navegador. Externos e `prompt=consent` mantêm confirmação. Os dois POSTs do fluxo oficial são automáticos, com CSRF preservado e botão de recuperação sem JavaScript. Detalhes de fluxo, revalidação e continuações nativas de uso único: [SSO oficial](security/official-sso.md).

## Perfil privado Mutum — 0.1.32

[Contrato completo](integration-mutum-profile.md): escopos independentes `goootech:cpf` e `goootech:avatar`, cliente confidencial `mutum-web` e recursos backend `/quati/profile` e `/quati/avatar` sob `/oidc/module.php`. Não há CPF nos tokens/userinfo, nem URLs públicas de foto. Discovery publica `goootech_profile_endpoint` e `goootech_avatar_endpoint` como extensões; não são claims padrão. Permissão depende da política local e do registro, não apenas do discovery. Grant explícito por `bin/authorize-mutum-profile --check|--apply`; sem mudanças de chave ou esquema.

## Renovação Mutum — estudo 0.1.36, não habilitada

A prova com o motor real confirmou que rotação simples não fornece, nesta integração, consumo atômico, revogação de família por replay ou vínculo nativo à sessão central. Refresh continua bloqueado para todos os clientes, inclusive mutum-web. [Evidências, alternativas e contrato proposto](oidc-refresh-mutum.md); [ADR](adr/003-refresh-mutum-gates.md). A sessão central exige atividade nos últimos 30 minutos, independentemente da política local de uma hora do Mutum.
