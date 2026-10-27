# Validação da versão 0.1.33

Goootech — Menu de Conta v1, na mesma branch `feature/quati-perfil-central-mutum`, a partir de `e975d0429586b34f0254209819a7c025b70a22e9`. Composição baseada no Mutum 0.2.0 (`9f648a3`), sem Atualizar dados: avatar de 76 px acima de nome, e-mail e CPF mascarado centralizados; cartão suave e ações Dados pessoais/Sair. Cabeçalho, Tema e demais páginas preservados. Documento reutilizável: [Menu de Conta v1](design-system/account-menu-v1.md).

Em 22/10/2026: **97 testes PHPUnit / 1.024 asserções**, PHP 8.3.6 e SQLite descartável; **50 cenários Chromium únicos com APP_ENV=prod, validados em dois lotes isolados (31 de menu/integração e 19 do portal)**; **5 testes de isolamento**; container, **31 templates Twig**, PSR-12, build local, scanner de segredos e `git diff --check` aprovados. Capturas do componente inspecionadas em desktop e celular, nos dois temas. Sem teste destrutivo em base real.

Regressão do menu inclui foto presente/ausente, ícone alternativo, nome/e-mail centralizados, CPF somente mascarado e ausente como número completo do HTML, ausência de Atualizar dados, dimensões e tokens, ESC com retorno de foco, Tab, clique externo e no próprio avatar, toque, foco e hover evidentes, textos extensos, largura de 320 px, viewport CSS equivalente a zoom desktop de 200% e altura insuficiente com rolagem interna. O caso de zoom é emulação por viewport CSS; não foi teste manual dos controles gráficos do navegador. POST/CSRF e revogação da sessão central são verificados em navegador e PHPUnit.

Dois testes existentes foram sincronizados com a conclusão do carregamento após retorno de formulário: o toast precisa ter seu botão de fechar inicializado antes de avançar o relógio simulado; a reabertura do editor após erro aguarda o novo documento carregar. Não há alteração do comportamento dos toasts ou do editor de foto na aplicação. O harness usa 60 segundos por cenário e até 15 segundos para condições esperadas em fluxos com vários retornos HTTP e capturas, evitando o limite genérico de 30/5 segundos em ambiente compartilhado; sem retries automáticos, sem retirar asserções e sem ampliar validade de tickets ou sessões. O teste do modal aguarda a chegada da requisição interceptada antes de liberar seu bloqueio de rede; a aplicação não foi alterada para isso. As execuções finais são separadas em dois lotes, com novo navegador/banco/cópia por lote. A fixture comum reinicia apenas os buckets de tentativas do banco sintético no início de cada cenário, como o portal já fazia: os demais cenários compartilhavam o mesmo IP e acumulavam 429 entre testes. Os limites continuam ativos dentro de cada cenário e todos os parâmetros de produção permanecem intactos.

A suíte completa preserva APIs privadas, isolamento por usuário, escopos, tokens, consentimento externo, PKCE, CSRF, revogação, MFA, SSO automático e perfis Chromium normal/anônimo. Os testes usam o provedor OIDC real com RP e dados sintéticos em cópia privada; não substituem a homologação do servidor Quati–Mutum. Backend de conta, módulo/configuração OIDC, cadastro de cliente, `.env`, chaves e esquema permanecem iguais à 0.1.32; somente a constante de versão muda no backend.

# Validação da versão 0.1.32

Perfil central privado Quati → Mutum, branch `feature/quati-perfil-central-mutum`, derivada de `main` em `c94b250`. CPF e foto autorizados separadamente por `goootech:cpf` e `goootech:avatar`, somente para `mutum-web` explicitamente autorizado. Nenhum dado adicional é persistido nos claims do provedor; sem migração ou troca de credenciais/chaves.

Validação em 22/10/2026: **97 testes PHPUnit / 1.004 asserções**, PHP 8.3.6, SQLite descartável; **48 cenários Chromium completos com APP_ENV=prod**, incluindo perfis normal e anônimo; **5 testes de isolamento**; container, **31 templates Twig**, PSR-12 (90 arquivos), build local, scanner de segredos e `git diff --check` aprovados. Capturas do novo item de navegação inspecionadas em desktop e celular; verificações de foco e overflow em 1440, 390 e 320 pixels.

Novos testes exercitam o provedor SimpleSAMLphp real com clientes, bancos, chaves, CPF e fotos sintéticos: perfil autorizado, escopos independentes, cliente externo indevidamente registrado com escopos privados, assinatura/issuer/audience/sujeito/expiração inválidos, ID token usado como bearer, escopos assinados que divergem do grant persistido, token e sessão revogados, binding expirado, cliente desabilitado, cookies sem bearer, Origin/Fetch Metadata de navegador, parâmetros de token/seletores, isolamento entre contas, troca e remoção da foto, resposta 404, cache no-store e ausência de CPF nos tokens, userinfo, URLs, cookies, logs de segurança e banco OIDC. O grant CLI é testado como leitura sem mutação, aplicação idempotente e preservação do segredo e dos demais campos/clientes. Serialização defensiva cobre CPF ausente; a política de elegibilidade mantém o gate de CPF no login.

SSO automático básico, MFA, consentimento externo/`prompt=consent`, PKCE, CSRF, expiração, recuperação da sessão nativa, retorno cross-host e replay continuam na suíte completa. Um teste antigo presumia `var/sessions/dev`; foi corrigido para verificar a sessão cifrada no ambiente executado, sem alterar o comportamento da aplicação.

Execução isolada por `npm test -- --quati-prod`; os dados e chaves da instalação real não são copiados. Não foi executado teste contra o banco MySQL de produção nem contra o Mutum real. A implementação do contrato no Mutum e a homologação dos dois produtos no servidor continuam necessárias. Ver [contrato de integração](integration-mutum-profile.md).

# Validação da versão 0.1.13

Hover e foco do dropdown passam a destacar toda a linha com fundo azul perceptível, com ajuste para o tema escuro e estado pressionado próprio. Validado em 20/10/2026: **48 testes PHPUnit / 405 assertions**, cenário Playwright do menu aprovado, container e 18 templates Twig válidos, build local gerado. Inspeção das capturas nos dois temas.

A regressão do menu compara o fundo antes/depois do hover, exige diferença perceptível de cor e confirma o mesmo destaque ao navegar com Tab em Dados pessoais e Sair, nos dois temas. Também mantém as verificações de teclado, fechamento, navegação e larguras de 1440, 390 e 320 pixels. Nesta rodada o Playwright foi executado de forma direcionada ao menu; os 15 cenários completos passaram na versão 0.1.12.

# Validação da versão 0.1.12

Menu de conta com foto/inicial maior, nome e e-mail em cartão superior e opções abaixo, seguindo o print fornecido. **48 testes PHPUnit / 405 assertions** aprovados em SQLite e **15 cenários Playwright** aprovados em 20/10/2026; container e 18 templates Twig válidos; build local gerado. Capturas do menu inspecionadas em 1440 e 320 pixels, com verificação automática também em 390 pixels.

Regressão confirma os dados de identidade e a presença da foto no cartão, largura dentro da tela, fluxo por teclado, saída, navegação e ausência do ciclo de sessões corrigido na 0.1.11. Sem dependências novas ou migração.

# Validação da versão 0.1.11

Reproduzido em 20/10/2026: sessão expirada causava novo 302 para `/entrar` em vez de formulário 200, mesmo após invalidar a sessão PHP. A autenticação em memória permanecia e era gravada novamente pelo firewall. O teste falhou na versão anterior e passou após limpar TokenStorage antes de invalidar a sessão.

**48 testes PHPUnit / 385 assertions** aprovados em SQLite, **15 cenários Playwright** aprovados, lint do container e dos 18 templates válido. A regressão nova cobre expiração absoluta, inatividade, revogação, acesso protegido após expiração, tela de login estável e novo login no mesmo navegador sem apagar cookies manualmente. O teste de navegador altera somente a base SQLite sintética apontada pelo harness em `var/e2e`.

Não altera os limites de sessão, MFA ou sessões válidas, nem apaga todas as sessões. Sem dependências novas ou migração. A versão passa a 0.1.11 para publicar a correção; aumentar só a versão de assets não resolveria a autenticação persistente.

# Validação da versão 0.1.10

Dropdown da foto com Dados pessoais e Sair; nenhuma das ações fica solta no cabeçalho ou na lateral. Início permanece na lateral e há retorno no celular. PHPUnit aprovado em SQLite: **47 testes / 359 assertions**; container e 18 templates Twig válidos. Build local gerado. **14 cenários Playwright aprovados** na rodada de 20/10/2026, com inspeção das capturas do menu em desktop e celular. Notificações da conta ficam abaixo do cabeçalho no desktop para manter a foto acessível, inclusive sem JavaScript.

Regressão de navegador verifica logout e entrada por Dados pessoais usando o dropdown, abertura por Enter, Tab para a primeira opção, Escape com retorno do foco, clique externo e limites de largura em 1440, 390 e 320 pixels. A foto também exercita o dropdown nativo sem JavaScript. As verificações de pouca quantidade de texto permanecem ativas.

# Validação da versão 0.1.9

Refinamento do modal: seleção com avatar ilustrado/foto atual e controle acessível próprio, prévia em superfície separada, botões e ícones coerentes, suporte aos dois temas e confirmação apenas com seleção válida. Referências oficiais em `ui-guidelines.md`. Não modifica o armazenamento nem a validação das fotos.

PHPUnit: **47 testes, 344 assertions**, aprovados em SQLite; **13 cenários Playwright** aprovados nesta rodada de 20/10/2026. Container e 18 templates Twig válidos; build gerado. Regressão do modal limita o estado inicial a 30 palavras, verifica o controle nativo discreto, seleção/cancelamento, erros, corte por teclado, giro, envio privado e remoção sem JavaScript. Capturas do editor em 320, 390 e 1440 pixels e no tema escuro.

# Validação da versão 0.1.8

Executada em 20/10/2026: PHPUnit em SQLite, **47 testes / 344 assertions**, aprovado; **13 cenários Playwright**, aprovados; lint do container e 18 templates Twig; Composer validate/update do lock sem mudança de versões de bibliotecas; build local e inspeção das capturas do editor móvel e avatar no resumo desktop.

Cobertura nova: armazenamento somente cifrado, permissões, substituição e remoção, descarte de conteúdo anexado/metadados, JPEG/PNG/WebP, oito orientações EXIF de JPEG, adulteração e vinculação criptográfica ao proprietário, arquivos/tamanhos/dimensões/cortes inválidos, CSRF e acesso anônimo/entre contas, cabeçalhos privados e exportação. Navegador cobre cancelar sem envio, rejeição local de SVG, ajuste por teclado, giro, confirmação, avatar carregado e remoção sem JavaScript. Os limites existentes de texto e largura continuam passando, sem aumento dos orçamentos.

As extensões GD/EXIF/Fileinfo foram exercitadas localmente em PHP 8.3.6. A implantação precisa verificar essas extensões no PHP 8.3 do servidor e recarregar o FPM. Não há migrações. Fontes, modelo de armazenamento e limites em `security/profile-photo.md`.

# Validação da versão 0.1.7

Menu principal limitado a Início e Dados pessoais no computador e celular. As quatro configurações ficam dentro de Dados pessoais, com seleção do grupo e retorno nas telas internas. Validado em 20/10/2026: PHPUnit em SQLite (42 testes, 279 assertions), 12 cenários Playwright aprovados, lint do container e 17 templates Twig, build local e inspeção das capturas de Dados pessoais em 1440 e 390 pixels. Regressão de texto e largura mantém os limites existentes nas seis telas em 1440, 390 e 320 pixels. O Chromium foi instalado nesta rodada; o teste de cadastro móvel com senha de 8 caracteres, antes pendente, também passou.

# Validação da versão 0.1.6

A política passa a aceitar 8 a 128 caracteres no cadastro, conclusão de cadastro, recuperação e troca de senha. Regressão cobre senha com exatamente 8 caracteres em cadastro, redefinição e troca, rejeição de 7 e 129 caracteres e normalização Unicode. O cenário móvel usa uma senha de 8 caracteres para exercitar a validação nativa do navegador.

Validação em 20/10/2026: PHPUnit aprovado em SQLite (42 testes, 255 assertions); lint do container e dos 17 templates aprovado. O cenário Playwright foi atualizado, mas sua execução nesta rodada foi bloqueada pela ausência do executável Chromium no ambiente; os resultados 0.1.5 abaixo são históricos.

# Evidências da versão 0.1.5

Validação executada em 19/10/2026, com dados sintéticos, nesta implementação. Não é certificação de segurança ou autorização para produção.

## Ambiente

PHP CLI 8.3.6 com patches da distribuição Ubuntu; Symfony 7.4.21 e versões exatas nos locks; MySQL local 8.0.46, SQLite e Chromium 141 pelo Playwright 1.56.1. O mínimo compatível é PHP 8.3; para a infraestrutura final, preferir PHP 8.5 corrigido após teste de compatibilidade e MySQL 8.4 LTS conforme especificação. A versão MySQL 8.4 e browsers adicionais ainda precisam de homologação.

## Resultados

- PHPUnit: **41 testes**, **245 assertions**, aprovados em SQLite na rodada 0.1.5; a rodada 0.1.4 (40 testes/215 assertions) também foi validada em MySQL local.
- Playwright: **12 cenários** em navegador real, incluindo login/tema/perfil/logout, layout móvel/cadastro, MFA completo, OIDC com dois RPs, tentativas inválidas e S256 com verifier errado.
- Lint PHP, container Symfony e templates Twig verificados; build npm gerado localmente.
- Auditorias Composer do portal, Composer do OP e npm: nenhum advisory/vulnerabilidade conhecida reportado nas versões instaladas na data da execução.
- Busca de segredos nos arquivos selecionados para o Git: sem chaves privadas, tokens reconhecíveis ou arquivos de runtime selecionados.
- Inspeção visual de login desktop, cadastro móvel e portal escuro: sem overflow horizontal nos tamanhos exercitados.
- Verificação sintética dos bancos do portal e do OP: e-mail do fixture ausente em texto simples nos arquivos de banco.

A rodada final foi concluída com os resultados acima. Os testes são reproduzíveis; os logs locais não são versionados porque podem conter dados de fixture, metadados e detalhes de runtime.

## Conta com visual limpo (0.1.5)

Painel baseado na referência visual enviada pelo proprietário, com marca e cores do Quati, cabeçalho compacto, menu lateral, resumo e seis seções independentes. Sem slogans e parágrafos introdutórios; detalhes de uma ação são mostrados ao abrir o controle. Menu expansível em celular, navegação SSR e retornos direcionados à seção relevante.

PHPUnit: 41 testes/245 assertions, com cobertura adicional de renderização das seções, formulários relevantes e rejeição de seção desconhecida. Playwright: 12 cenários. O novo cenário exercita 18 combinações de seção/largura (1440, 390 e 320 pixels), limites de palavras, parágrafos, rolagem horizontal, navegação móvel e tema escuro. Lints de container e 17 templates válidos; CSS compilado. Capturas de desktop claro, mobile e segurança escura revisadas visualmente.

As métricas são limites objetivos de densidade textual; não substituem revisão visual. Critérios em `docs/ui-guidelines.md`.

## Recuperação de cadastro pendente (0.1.4)

`/recuperar` emite token de conclusão para contas ainda não confirmadas. Só a conclusão por POST com CSRF, token correto, dentro do prazo e senhas válidas confirma o e-mail e troca a senha atomicamente. Pedido e GET não modificam credenciais. Token aleatório de 32 bytes, verificador SHA-256, validade de 30 minutos, finalidade separada e invalidação dos links anteriores após sucesso. MFA é preservado; não há login automático.

Cinco testes PHP adicionais cobrem: emissão sem alteração da conta; fluxo após confirmação antiga expirada; troca de senha e invalidação/replay; finalidade incorreta, expiração e CSRF; senhas divergentes/fracas; resposta neutra para contas pendentes, confirmadas e inexistentes. A regressão usa 40 testes/215 assertions em SQLite e MySQL local.

O cenário Chromium adicional percorre o pedido, link sintético do e-mail, nova senha, confirmação, entrada posterior, escolha de MFA e rejeição da reutilização. O SMTP real e a tarefa já configurada no servidor do proprietário não são modificados nem usados pelos testes locais.

## Toasts e tela de senha (0.1.3)

Mensagens de erro e sucesso passam a notificações sobrepostas, sem deslocar o formulário, com botão de fechar e anúncios `alert`/`status`. Sucesso desaparece após 6 segundos e erro após 10; o tempo pausa durante hover, foco de teclado e aba oculta. Fechar pelo teclado devolve foco ao formulário. Sem JavaScript, as mensagens continuam visíveis. Em celular, os toasts aparecem na parte inferior, respeitando a área segura.

Removida a seta decorativa ao lado do e-mail na etapa de senha, preservando troca de e-mail e Voltar. Versão elevada a 0.1.3 e assets compilados entregues no Git. PHPUnit: 35 testes/164 assertions. Playwright: 10 cenários, com pausa, expiração, fechamento por teclado, ausência de deslocamento do cartão e tela móvel.

## Versionamento de arquivos (0.1.2)

Versão central em `Release::VERSION`. Templates de login, conta e erro adicionam a versão às URLs de CSS, JavaScript, logos e ícones. `/saude`, meta tag e header usam a mesma versão. Teste PHPUnit confere as URLs de assets, cabeçalhos e resposta de saúde. O cenário adicional no Chromium móvel verifica respostas HTTP 200 dos assets versionados, CSS e funcionamento do JavaScript de troca de tema. Páginas dinâmicas continuam com `no-store` e não há limpeza de cookies ou recarga forçada durante preenchimento.

A rodada 0.1.2 executou PHPUnit em SQLite e oito cenários Playwright; a rodada anterior (34 testes/150 assertions) também passou no MySQL local. Não houve mudanças de banco nesta atualização.

## Fluxos sequenciais (0.1.1)

- Login em telas de e-mail, senha e código MFA quando ativo; a primeira etapa não consulta nem revela se a conta existe.
- Cadastro em nome, e-mail e senha/confirmar senha; confirmação de e-mail e primeira autenticação antecedem a escolha opcional de ativar MFA.
- Etapas públicas validadas no servidor, CSRF preservado e nenhuma senha guardada entre telas. Cadastro parcial expira em 30 minutos.
- Prova de senha para MFA vinculada à sessão do navegador e à versão das credenciais, válida por 5 minutos; nenhum acesso à conta antes do segundo fator. Alteração de credenciais, troca de e-mail da jornada e conclusão removem a prova.
- Escolha de MFA permite continuar sem ativar ou seguir para QR code e códigos de recuperação; início do cadastro e configuração preservam a continuidade SSO.
- Chromium: desktop, temas claro/escuro, telas de 390 e 320 pixels, foco inicial, voltar/trocar e-mail e erros de confirmação de senha. Inspeção visual das capturas de login desktop e cadastro móvel.
- Nenhuma migration ou alteração de dependência nesta atualização.

## Cobertura da matriz SEC da especificação

| ID | Estado e evidência |
|---|---|
| SEC-01 | Login correto/incorreto, conta não confirmada e inexistente; respostas genéricas |
| SEC-02 | Limites persistentes/IP/conta testados; carga de 1.000 tentativas e capacidade concorrente ainda pendentes |
| SEC-03 | Sessão revogada, ociosa e logout não mantêm acesso; tokens userinfo vinculados também bloqueados |
| SEC-04 | ID token verificado por biblioteca; issuer/audience/expiração/alg none recusados; ID token não aceito como access token |
| SEC-05 | S256 com verifier errado, plain, callback indevido, replay e vínculo de browser recusados; state/nonce conferidos no harness RP |
| SEC-06 | POST sem CSRF/origem indevida recusado; Origin null só com same-origin e CSRF; HTTP não aceita credenciais |
| SEC-07 | Serviço de revogação não altera sessão alheia; handlers usam o mesmo dono autenticado |
| SEC-08 | Saída XSS escapada, SQLi não autentica e consultas parametrizadas |
| SEC-09 | Argon2id, AEAD/AAD, HMAC separado, tokens verificadores e ausência sintética de PII em claro no OP/portal |
| SEC-10 | Recovery preserva MFA; código reserva e passo TOTP de uso único; confiança não dispensa step-up; recuperação total ainda manual/política pendente |
| SEC-11 | Sem concessão de tenant/licença no Quati; teste ponta a ponta real com Mutum/Nexora não executado |
| SEC-12 | Falhas seguras nos limites implementados; indisponibilidade dos consumidores/Mutum reais ainda não exercitada |
| SEC-13 | Envelope lê chave antiga e escreve na nova; recriptografia em massa e rollover OP operacional pendentes |
| SEC-14 | Runbook documentado; backup/restauração em infraestrutura final não executados |
| SEC-15 | CSP sem unsafe-inline no portal, anti-frame, no-store, TLS e cookies verificados |
| SEC-16 | Chromium local exercitado; WebAuthn não implementado, conformance OpenID e outros browsers pendentes |

## Gates que impedem considerar pronto para produção

1. Conformance OpenID, prompt/max_age/step-up federado e perfil definitivo aprovados; refresh continuará bloqueado até seu ciclo de revogação estar implementado.
2. Integração real Nexora/Mutum, callbacks, vínculo pessoal/empresarial, múltiplos tenants e negação por licença sem invalidar identidade.
3. Passkeys para administradores e contas privilegiadas, política de recuperação total de fatores e autenticação operacional dos administradores.
4. SMTP real, avaliação de fornecedores/região, aviso definitivo de privacidade e processo de atendimento aos titulares.
5. PHP alvo/MySQL 8.4, capacidade/latência Argon2, observabilidade, TLS/segredos, restauração de backup e RPO/RTO.
6. Pentest independente e correção dos achados aplicáveis antes do piloto com dados reais.

## Fontes primárias e revisão de dependências

- https://symfony.com/releases/7.4
- https://symfony.com/doc/7.4/security.html
- https://simplesamlphp.org/security/
- https://simplesamlphp.org/docs/contrib_modules/oidc/2-oidc-installation.html
- https://simplesamlphp.org/docs/contrib_modules/oidc/3-oidc-configuration.html
- https://simplesamlphp.org/docs/stable/simplesamlphp-customauth.html
- https://github.com/Spomky-Labs/otphp
- https://www.php.net/supported-versions.php

Código instalado e locks foram inspecionados. Em especial, a existência de implicit/plain e a persistência nativa de atributos motivaram as restrições e a minimização descritas no ADR-005. Consulte `sbom.json` para inventário exato de versões/licenças. Uma auditoria de pacotes sem advisories não comprova que a integração inteira está livre de vulnerabilidades.


## Revisão de segurança 0.1.14

Branch `fix/quati-seguranca`, base main `84bed5b`. Decisões e limites por achado em `security/review-2026-10.md`.

- PHPUnit: **56 testes / 482 asserções** aprovados em SQLite. Inclui sessões nativas cifradas em processos PHP separados, ID/AAD, adulteração, legado, keyring, eventos de login/MFA/bloqueio e limiar, trilha assinada/retida e identificação do cliente no SSO.
- Playwright: **15 cenários aprovados** na suíte completa, incluindo verificação do arquivo real de sessão, nome/origem/escopos do aplicativo no OP real, login/logout, expiração/revogação sem ciclo, MFA, recuperação, upload privado, menus e orçamento visual/responsividade. Captura local da autorização inspecionada.
- Lint do container e 18 Twig válidos; build dos assets, PHP-CS-Fixer, `git diff --check` e verificação de segredos aprovados.
- Consultas `composer audit --locked` dos dois lockfiles e `npm audit` concluídas, sem advisories de segurança retornados e sem pacotes abandonados listados. Isso é resultado da consulta, não garantia de ausência de vulnerabilidades.
- Runtime local PHP 8.3.6; PHP de produção relatado pelo proprietário é 8.3.35. Não executado MySQL nesta rodada, nem teste de servidor, FPM, restauração, pentest ou consumidores Nexora/Mutum.

Registros de desenvolvimento e testes têm diretórios separados do diário de produção. O harness usa dados/chaves sintéticos e não deve ser executado no servidor público com dados reais. No servidor, usar os testes PHPUnit isolados e `unset QUATI_TEST_MYSQL_URL` conforme o procedimento de atualização.


## Referência gerada 0.1.15

Removido `config/reference.php` do controle do Git e incluído no `.gitignore`. Verificação concreta: a limpeza do cache de testes recompila o container e regenera o arquivo; `git check-ignore` confirma a exclusão e ele não aparece entre alterações de trabalho. PHPUnit permanece em 56 testes/482 asserções, container e 18 templates Twig válidos. Não há mudança funcional de interface que exija repetir Playwright nesta correção.


## QSEC-008 — isolamento E2E 0.1.16

- PHPUnit: **57 testes / 498 asserções**, aprovados em SQLite, incluindo a recusa dos quatro auxiliares PHP fora do workspace antes de carregar dependências ou abrir conexões.
- Node nativo: **5 cenários aprovados**, cobrindo preservação de instalação simulada, exclusão de .env/configuração local e dados reais da cópia, descarte de variáveis de banco/SMTP, tokens inválidos, execução direta recusada, links externos recusados e limpeza de chaves temporárias em falha do executor.
- Playwright: **15 cenários completos aprovados** pelo novo `npm test`, com portal, MFA, recuperação, foto e OP real dentro da cópia privada. Conferência adicional de fingerprints de **1.199 arquivos** nos caminhos originais (.env, oidc/var, fotos/registros privados, sessões e cache dev): conteúdo e conjunto preservados antes/depois da suíte. A cópia da aplicação foi removida ao terminar; somente relatórios ficaram no workspace privado informado pelo launcher.
- O mínimo de 8 caracteres permanece e a mudança para 15 foi retirada do backlog. O envio real de foto após o ajuste PHP-FPM foi confirmado pelo proprietário. Isso não substitui auditoria de backups, infraestrutura ou integrações de outros produtos.

Detalhes de execução e limites em `security/test-isolation.md`. Os resultados das rodadas anteriores com harness compartilhado são históricos; a partir desta entrega, chamar somente o launcher seguro.

## QUI-001 — navegação visível na rolagem · 0.1.17

- PHPUnit: **57 testes / 498 asserções** aprovados em SQLite (PHP local 8.3.6); Node de isolamento: **5 cenários aprovados**.
- Playwright: **16 cenários aprovados** pelo launcher isolado, incluindo o novo cenário de rolagem real com os três formulários de segurança abertos, sem inserir espaçadores artificiais. Tamanhos: 1440×600, 1024×360, 390×600 e 320×480, com temas claro/escuro.
- A regressão confere deslocamento do conteúdo, cabeçalho no topo, lateral abaixo dele e dentro da altura disponível, lateral oculta no celular, ausência de rolagem horizontal, limites e acesso ao dropdown, foco por teclado, toast de perfil e diálogo de foto acessível acima da página. Screenshots revisados em computador, janela baixa e celular.
- Controle negativo: executado o mesmo cenário com o CSS compilado da 0.1.16, mantendo o teste novo. Reproduziu a falha: após rolar, o cabeçalho ficou em y = -748 px em vez de 0. Restaurado o CSS corrigido, a suíte completa passou.
- Container e **18 templates Twig válidos**, assets compilados, `git diff --check` e verificação de segredos aprovados. Esta rodada não executou teste no servidor público, MySQL real ou auditoria de infraestrutura; nenhuma dependência ou migração foi adicionada.

## Foto: indicação de edição e alvo circular · 0.1.18

- PHPUnit: **57 testes / 498 asserções** aprovados em SQLite (PHP local 8.3.6). Container e **18 templates Twig válidos**; assets compilados, `git diff --check` e verificação de segredos aprovados.
- Playwright: **16 cenários completos aprovados** pelo launcher E2E isolado. A regressão da foto verifica lápis na página de perfil, ícone de lápis no modal com foto salva e “+” sem foto, ausência do botão redundante e abertura de arquivos por clique real na imagem, no aro e no ícone em 320, 390 e 1440 pixels.
- Cliques nos cantos da caixa e nas áreas vazias dos dois lados não disparam seleção. O campo acessível continua focável e abre com Enter/Espaço. São exercitados também cancelamento sem upload, arquivo inválido recusado, corte/zoom/giro, envio, foto privada, remoção e fallback sem JavaScript. Regressão de cabeçalho/lateral aderentes continua aprovada.
- Capturas revisadas: modal com foto salva e lápis e editor móvel compacto. Não há alteração do formato cifrado, dependências ou migrações; não foi executado teste no servidor público nesta rodada.

## Espera durante o envio de foto · 0.1.19

- PHPUnit: **57 testes / 498 asserções** aprovados (PHP local 8.3.6, SQLite). Container e **18 templates Twig válidos**; assets compilados, `git diff --check` e verificação de segredos aprovados.
- Playwright: **17 cenários completos aprovados** pelo launcher isolado. O novo cenário retém a requisição real de upload para observar o estado de espera, em 1440 px/tema claro e 320 px/tema escuro. Verifica spinner, mensagem, foco, estado ocupado, controles ocultos/inertes, segundo submit cancelado e Escape sem encerrar o modal ocupado.
- Movimento reduzido mantém texto e indicador estático; capturas de computador e celular foram revisadas. Não há porcentagem nem atraso artificial.
- A requisição é liberada para o servidor real: sucesso mantém o toast após a navegação; ajuste inválido é recusado pelo backend e permite nova tentativa. Outra tentativa simula falha de rede, verifica restauração dos controles e repete o envio do mesmo arquivo com sucesso. Upload, recorte e alternativa sem JavaScript continuam cobertos pela regressão anterior.
- Sem dependências ou migrações novas; a rodada não executou teste no servidor público ou MySQL real. A branch própria permanece separada da main.

## Marca Goootech · 0.1.20 — validação de execução pendente

Alteração preparada pelo acesso ao GitHub, pois o ambiente de execução local estava indisponível. Não foram executados PHPUnit, lint Twig ou Playwright nesta rodada. Foram conferidos estaticamente: mesma versão no PHP/package/lock/README, CSS fonte e publicado idênticos, substituição das referências visuais nos quatro templates e preservação dos arquivos originais do símbolo por ausência de mudanças em seus blobs.

Adicionada regressão Playwright para preservar os hashes dos símbolos claro/escuro, servir lettering SVG sem fonte/recurso externo, carregar as duas partes da marca, remover a assinatura redundante e verificar limites de largura em 320/390/1440 px nos temas claro/escuro, em login, cadastro, página pública, conta e página de erro. O teste deve gerar capturas para revisão visual. A implementação não deve ser considerada aprovada em navegador até executar a suíte isolada e revisar essas capturas.

## Correção visual da marca Goootech · 0.1.21 — verificação de navegador pendente

Os SVGs do nome foram corrigidos para um G maiúsculo e letras geométricas legíveis, com as três letras “o” certas. As duas versões usam o mesmo desenho e somente mudam a cor. Foi acrescida regressão estática no Playwright para a presença dos oito glifos esperados. A arte vetorial foi renderizada e inspecionada localmente, mas PHP, Twig, PHPUnit e Playwright devem ser reexecutados no ambiente disponível; preservar o símbolo original.

## E-mails transacionais · 0.1.22

- **64 testes PHP / 648 asserções aprovados**, em PHP local 8.3.6 e SQLite. Sete novos testes cobrem os quatro assuntos e finalidades, HTML/texto, origem/fragmento do link, validade absoluta igual ao banco, marca, escape, leitura de mensagens antigas, remetente, MIME multipart, Message-ID estável, transporte capturado, não reenvio de itens concluídos, lease, falhas/retry, limite de tentativas e payload corrompido sem vazamento na saída.
- **19 cenários Playwright completos aprovados**, incluindo a regressão nova de e-mail com nove mensagens reais do catálogo em 1440/390/320 px, tema escuro, imagens bloqueadas, CTA de pelo menos 44 px, links oficiais, ausência de scripts/fontes remotas e rolagem horizontal. Capturas representativas revisadas e versionadas em `docs/email-previews`. A suíte continua usando a cópia privada, sem dados/chaves do servidor.
- **5 testes Node de isolamento aprovados**, container e **28 templates Twig válidos**, PHP-CS-Fixer sem alterações pendentes, verificação de segredos e `git diff --check` aprovados. Nenhuma mensagem real foi enviada.
- O harness passou a servir SVGs públicos da marca e a fornecer o renderer ao fixture de AccountService. Não altera rotas públicas de produção.
- Sem migration ou nova dependência de aplicação. A logo PNG já está pronta para publicação; o helper de rasterização usa ferramentas opcionais de desenvolvimento. Não foram executados SMTP Brevo, Outlook Word/Gmail/Apple Mail reais, MySQL nesta rodada, DNS, pentest ou testes no servidor público. Uma prévia de navegador não comprova renderização idêntica em clientes de e-mail nem mudança de SCL/reputação.

Arquitetura, catálogo e operação em `transactional-email.md`.

## Perfil padronizado · 0.1.23

A listagem de Dados pessoais passou a conter links uniformes para nome e e-mail, sem formulário de edição aberto. As rotas GET `/conta/perfil/nome` e `/conta/perfil/email` reutilizam a estrutura autenticada da conta; os POST existentes preservam CSRF, prova de senha/MFA e confirmação do novo e-mail. Erro retorna à edição correspondente; sucesso retorna à listagem com toast.

Regressão PHP cobre acesso anônimo às novas páginas, ausência dos campos na listagem, recusa da senha errada sem emissão de token, emissão após prova válida sem trocar o e-mail antecipadamente e recusa de CSRF inválido. Browser cobre linhas/alturas uniformes, hover, navegação por teclado, cancelar, formulário exclusivo por campo, salvar nome, erro de prova e retorno, orçamento de texto e ausência de overflow em 1440, 390 e 320 px. Os testes anteriores de perfil e rolagem foram adaptados à nova navegação.

Validação local: PHP 8.3.6/SQLite, **65 testes PHPUnit e 665 asserções**, container e **28 templates Twig** válidos; **20 cenários Playwright** aprovados em cópia temporária isolada; **5 testes de isolamento** aprovados. PHP-CS-Fixer sem alterações pendentes, assets reconstruídos e verificação de segredos/diff sem ocorrências. SMTP e banco de produção não foram usados nos testes.

## Modal de confirmação de identidade · 0.1.24

O POST autenticado `/conta/autenticar` aceita somente sete ações protegidas da conta, verifica CSRF, senha e MFA com o limitador existente e devolve uma autorização aleatória. A sessão cifrada guarda somente seu hash, ID de usuário, versão de segurança, ação, hash dos valores e validade de 90 segundos. O POST final verifica e remove a autorização sob o bloqueio nativo da sessão; não consome o mesmo OTP/código de recuperação novamente. A confirmação não aplica a alteração antecipadamente. Os endpoints anteriores mantêm a prova direta para a alternativa sem JavaScript.

Testes PHP cobrem senha incorreta, CSRF inválido, ação fora da lista, replay, mudança de valores, troca de ação, expiração, vinculação ao navegador, MFA obrigatório e consumo único de código de recuperação. Testes de navegador cobrem fluxo MFA existente, ausência de credenciais na página com JS, modal por teclado, cancelar e preservar o e-mail editado, falha de senha/rede, estado ocupado, confirmação verde real e exportação com download, em computador/celular e ambos os temas. O fallback sem JS mantém o campo de senha visível.

Validação local final: PHP 8.3.6/SQLite, **68 testes PHPUnit e 707 asserções**, container e **29 templates Twig** válidos. **21 cenários Playwright** aprovados em cópia temporária privada, incluindo download após o modal e o fallback sem JS. **5 testes de isolamento** aprovados; o helper de limpeza dos limites sintéticos também é recusado fora do harness. PHP-CS-Fixer sem correções pendentes, assets reconstruídos, verificação de segredos e diff sem ocorrências. Não foram usados SMTP, chaves ou dados reais do servidor.

## Confirmação em etapas · 0.1.25

`/conta/autenticar` diferencia senha e código no fluxo aprimorado. A primeira etapa nunca emite autorização final para usuário com MFA; grava apenas hash do desafio intermediário e vínculos, sem senha ou código. A segunda etapa valida desafio/vínculos/prazo antes de consumir o código e emitir o ticket final. Senha e MFA têm limitação de tentativas; erro de código permite repetir a etapa enquanto o desafio é válido. Desafio vencido ou valores alterados exigem nova senha. O POST nativo e a requisição anterior completa continuam exigindo todos os fatores.

Regressão cobre recusa de pular a senha, senha incorreta sem desafio, impossibilidade de executar uma ação usando o desafio intermediário, código errado, sucesso sem reenviar senha, uso único, payload alterado e expiração sem consumir código. O navegador verifica campos mutuamente exclusivos, foco e contador de etapa, retorno à senha, erro por etapa, MFA real e conclusão verde; mantém cenários sem MFA, cancelamento, rede e download.

Validação local: **70 testes PHPUnit e 742 asserções**, container e **29 templates Twig** válidos; **21 cenários Playwright** aprovados em cópia isolada, com conferência visual da segunda etapa em desktop/celular e nova execução do cenário MFA após simplificar os botões. **5 testes de isolamento** aprovados; PHP-CS-Fixer sem correções, assets reconstruídos e diff/segredos sem ocorrências. PHP 8.3.6 e SQLite sintético, sem SMTP ou dados de produção.

## Modal mais limpo · 0.1.26

Removida a repetição da ação no modal e seu código de preenchimento. O campo de senha perde a instrução redundante; a orientação do código e o contador de etapas permanecem. A regressão existente de modal verifica ausência de “Enviar confirmação” e da instrução da senha, com até 14 palavras na primeira etapa sem MFA em 1440, 390 e 320 px. O cenário MFA verifica a segunda etapa, erros e retorno. Não há alteração na autenticação do servidor.

Validação local: **70 testes PHPUnit, 742 asserções**, container e **29 templates Twig** válidos. Os **dois cenários de navegador relevantes** (MFA real e modal com cancelamento, erro/rede, loading, sucesso e download) passaram em cópia isolada, com verificação visual em celular e temas claro/escuro. Assets reconstruídos; diff e verificação de segredos sem ocorrências. A suíte completa de 21 cenários não foi repetida para esta alteração de apresentação.

## Aviso de troca de e-mail · 0.1.27

A consulta usa apenas os tokens de propósito `email`, não consumidos, do usuário autenticado. Decifra o destino com o contexto existente, indica expiração sem ocultar a pendência e não devolve token/verificador ao template. O endereço principal continua inalterado até o consumo válido. Solicitação substituída, consumida ou invalidada deixa de ser exibida.

Regressão PHP cobre ausência de vazamento de pendências de outro usuário, persistência em páginas distintas, endereço atual preservado, formulário preenchido com o destino, expiração, substituição e confirmação real seguida de invalidação da sessão e novo login sem faixa. Browser cobre solicitação pelo modal, aviso após reload/navegação, ausência de fechamento/temporizador, link de revisão, layout 1440/390/320 nos dois temas e fallback sem JavaScript.

Validação local: **71 testes PHPUnit e 788 asserções**, container e **29 templates Twig** válidos; **22 cenários Playwright** aprovados em cópia temporária isolada e **5 testes de isolamento** aprovados. Prévia conferida no desktop e celular, incluindo tema escuro. PHP-CS-Fixer sem correções pendentes, assets reconstruídos e diff/segredos sem ocorrências. PHP 8.3.6 e SQLite sintético; sem envio SMTP ou acesso ao banco de produção.

## Cancelamento confirmado · 0.1.28

GET `/conta/email/cancelar` apenas mostra a confirmação. POST exige CSRF, `confirm_cancel=yes` e o ID da solicitação exibida; a atualização atômica restringe usuário, propósito `email` e token ainda não consumido. Cancelamento repetido, ID alheio ou solicitação substituída não alteram outra pendência. O serviço registra `email.change_cancelled` somente quando cancela, sem mudar e-mail/versão de segurança ou revogar sessões.

Testes cobrem GET sem efeitos, POST sem confirmação, CSRF inválido, usuário alheio, tela obsoleta, sucesso, replay, auditoria única e link inválido após cancelar. Browser cobre foco inicial seguro, manter/Escape sem POST, confirmação única, retirada da faixa após recarga, celular/temas e página nativa sem JS.

Validação final local: **72 testes PHPUnit e 810 asserções**, container e **30 templates Twig** válidos; **23 cenários Playwright** aprovados em cópia temporária isolada e **5 testes de isolamento** aprovados. Conferidas as prévias do diálogo em desktop, celular e tema escuro. O teste de link inclui o token da solicitação efetivamente cancelada. Cache de testes limpo antes da execução final; PHP-CS-Fixer, diff e verificação de segredos sem ocorrências. PHP 8.3.6/SQLite sintético, sem SMTP/banco real.

## CPF único · 0.1.29

- PHPUnit: 80 testes, 899 asserções em PHP 8.3.6/SQLite. Casos de formato/dígitos/repetidos, obrigatoriedade no cadastro, duplicidade em ambos os caminhos, AEAD/HMAC, preservação de contas em migração incremental real, CSRF, restrição da sessão ativa, MFA anterior ao CPF, retomada de onboarding/SSO, máscara e bloqueio de aprovação/consumo OIDC.
- Navegador real: 24 cenários completos aprovados em cópia isolada, incluindo CPF de conta antiga em celular, foco, erro, bloqueio de atalho e máscara.
- Isolamento: 5 testes aprovados. Container, 31 Twig, PHP CS Fixer, build, diff e scanner de segredos validados.
- SQL de migração renderizado também para MySQL: duas colunas nulas e um índice UNIQUE; não executado em MySQL/MariaDB real neste ambiente. Executar migração e PHPUnit no servidor antes da validação funcional. CPF local não comprova titularidade ou situação cadastral.

## Retorno OIDC ao Mutum · 0.1.30

- PHPUnit: 85 testes, 930 asserções; inclui rollback quando a recuperação nativa falha, consumo único, dois consumidores em processos/conexões independentes, expiração, CSP limitada ao cliente registrado e ausência de segredos nos diagnósticos.
- Navegador: 28 cenários completos aprovados, preservando login convencional, MFA, perfil e CPF.
- Provedor SimpleSAMLphp real com `APP_ENV=prod`: 8 cenários aprovados em cópia privada. Discovery/JWKS, Code+PKCE, consentimento, cliente confidencial com callback em outro host, assinatura/audience/nonce, userinfo, sessão OP ausente/restaurada, CSRF, expiração, revogação e replay. Diagnóstico CLI validado sem criar sessão e sem imprimir o segredo sintético.
- Isolamento: 5 testes aprovados. Container, 31 templates Twig, PHP CS Fixer e scanner de segredos aprovados.
- PHP local 8.3.6 e SQLite. SQL e concorrência desta entrega não foram executados em MySQL/MariaDB real neste ambiente. Servidor e cliente Mutum reais ainda exigem validação operacional. O bloqueio CSP entre hosts foi reproduzido; a causa específica do 400 anterior depende dos novos eventos por etapa e não foi atribuída a uma revogação posterior.

## SSO oficial automático · 0.1.31

- PHPUnit: 92 testes, 968 asserções. Política por ID/callback/escopos, cliente confidencial, override por prompt=consent, configuração inválida, flag automática forjada, CSRF obrigatório, GET sem aprovação/ticket, sessão revogada e continuidade da jornada, vínculos nativos de uso único por finalidade/usuário/versão/sessão. Permanecem os testes de concorrência e replay da entrega anterior.
- Suíte completa Chromium: 38 cenários aprovados, incluindo login/MFA/conta/foto/perfil/CPF e os fluxos SSO. Os dois casos adicionais de prompt=none foram incluídos na execução de produção a seguir.
- Provedor real em cópia isolada com APP_ENV=prod: 19 cenários aprovados (8 OIDC e 11 SSO oficial). Primeiro login → RP confidencial → /app; sessão ativa; logout local do produto; MFA; normal com perfil persistente privado e contexto anônimo; prompt=consent repetido; externo com nome/endereço semelhantes; callback fora da política e escopos proibidos; expiração/revogação; ausência/restauração de cookie OP; CSRF; ticket consumido/replay; AuthProcId repetido; JavaScript bloqueado com recuperação manual; prompt=none sem consentimento e sem sessão válida. O RP troca código usando Basic, valida ID token e userinfo e mantém sessão própria.
- Isolamento: 5 testes aprovados. Container, 31 templates Twig, PHP CS Fixer, build local, diff e scanner de segredos validados.
- Ambiente local: PHP 8.3.6/SQLite/Chromium. A política é sobrescrita apenas dentro da cópia privada do harness para o cliente sintético e callback local; .env, chaves, dados e perfis reais não são copiados. Não houve teste com o banco MySQL/MariaDB ou com a instalação real do Mutum neste ambiente: validar registro por SELECT antes de ativar e testar no servidor.

## Transição SSO e saída dos testes · 0.1.34

A saída resumida preserva comandos, critérios e códigos de saída. Quatro testes
Node novos cobrem captura de logs, permissões 700/600, sucesso/falha do runner,
contagem final e interrupção do validador sem imprimir detalhes privados. Os
cinco testes de isolamento permanecem ativos.

Três cenários Chromium novos cobrem loading central de 80 px, ausência inicial
de botão, desktop/tablet/mobile (320/390/768/1440), temas, redução de movimento,
recuperação após oito segundos, JavaScript bloqueado/desativado e retorno por
POST. O cenário de navegação lenta cancela apenas o evento da aprovação no
navegador sintético e usa o módulo real para bloqueio/temporização; depois retoma
o POST real. Consentimento externo, MFA, expiração, revogação, CSRF, replay e
integração privada continuam nas suítes existentes. Não se utiliza produção.

Validação final local: **97 PHPUnit / 1.024 asserções**, **9 testes Node** e
**53 cenários Chromium** (lotes 34 + 19), sem falhas, ignorados ou instáveis:
**159 testes aprovados** no validador completo. Os três casos da transição também
passaram separadamente após sincronizar a espera pela nova página no teste sem JS.
PHP 8.3.6, Node 22.23.4, SQLite sintético, provedor SimpleSAMLphp real e RP local
confidencial em outro host. Container e 31 Twig válidos, 90 arquivos PHP sem
correções de estilo, assets reconstruídos, diff e scanner de segredos aprovados.
Prévias desktop clara e mobile escura conferidas. Não houve acesso ao banco de
produção nem teste direto na instalação real do Mutum: homologar Gerenciar
empresas no servidor antes do merge.

## Responsividade e navegação móvel · 0.1.35

Antes da implementação, um cenário diagnóstico mediu o documento e componentes
em 11 larguras. A sidebar transbordava internamente: 227/200 px em 801–1120 e
241/224 px em 1280/1440. Após a correção, nenhuma sidebar dessas larguras teve
`scrollWidth > clientWidth`; não foi necessário ocultar overflow no documento.
O diagnóstico temporário foi removido; medições e causa estão documentadas em
`docs/responsive-navigation.md`.

Dez cenários permanentes em `account-responsive.spec.mjs`: as seis seções da conta
em 15 dimensões e dois temas; editores e textos longos; drawer com foco inicial,
contenção por Tab/Shift+Tab, fundo inerte, ESC/clique externo, retorno do foco,
resize 800→801, avatar, tema e movimento reduzido; toque e SSO real para RP
sintético; navegação agrupada sem JS. Cenários anteriores da integração privada
foram adaptados para abrir o drawer, mantendo validação do href fixo e foco por
teclado. Não há produção envolvida. O teste de zoom combina reflow equivalente
640×400 e escala CSS 200%; não controla a interface de zoom do próprio Chrome.

Validação local aprovada: **97 PHPUnit / 1.024 asserções**, **9 testes Node**,
**63 cenários Chromium** (44 + 19), total **169 testes**, sem falhas, ignorados ou
instáveis. Após limitar o dropdown pela largura útil do cabeçalho, o cenário de
editores foi ampliado e repetido com Chromium exibindo barras de rolagem clássicas;
também passou. Container e **32 Twig** válidos; 90 arquivos PHP sem correções de
estilo; assets reconstruídos, diff e scanner de segredos aprovados. PHP 8.3.6,
Node 22.23.4 e SQLite descartável. Prévias desktop, mobile e drawer claro/escuro
conferidas. Provedor OIDC real e RP local em outro host no sandbox; sem teste
contra bancos ou contas de produção nem acesso direto ao Mutum instalado.

## Continuidade OIDC · 0.1.37 (desligada por padrão)

- Base: 97 testes PHP / 1.024 asserções, container/Twig e 63 Chromium aprovados com a funcionalidade desligada.
- Isolamento/apresentação: 11 aprovados, incluindo recusa dos helpers e do runner na instalação real.
- Continuidade: 17 Chromium aprovados com motor OIDC real, bancos SQLite descartáveis, concorrência entre dois PHP e relógio dos processos controlado por libfaketime. Total principal: **188 testes**. Mais 19 cenários existentes reexecutados com a flag ligada e relógio normal: **207 execuções aprovadas** (97 PHP, 11 Node e 99 Chromium), sem duplicar essa reexecução na contagem principal.
- Provas: TTL de 300s, rotação/escopo, replay/família, revogação/credenciais/bloqueio, isolamento de identidade, falhas de banco/commit/timeout, atividade 5/15/30/59, retorno após 59, expiração aos 60, limite absoluto de 12h e revogação pré-rollback.
- Build e sintaxe PHP aprovados; estilo verificado somente nos arquivos PHP alterados, preservando arquivos preexistentes fora do escopo.
- Não é validação do Mutum real, InnoDB, conformance nem pentest. A ativação fica bloqueada até revisão e homologação conjunta. Ver contrato e runner em `docs/oidc-continuity-mutum.md` e `docs/continuity-homologation.md`.

## Correção de homologação · 0.1.38

Corrida na observação do estado verde de 700 ms reproduzida com resposta real atrasada, já presente na main. Corrigido somente o controle do relógio no E2E; modal, autenticação, MFA, CSRF, OIDC e timeouts preservados. Ver docs/reauth-modal-regression.md.

Homologação completa executada pelo runner em worktree privada sem .env e com bancos/chaves sintéticos: **208 execuções aprovadas**, sem falhas, skips, retries ou instabilidade:

| Suíte | Resultado |
|---|---|
| Lint, container e Twig | Aprovados |
| PHPUnit | 97 testes / 1.024 asserções |
| Isolamento e apresentação | 11 aprovados |
| Chromium lote A | 44 aprovados |
| Chromium lote B | 20 aprovados, incluindo cenário original e nova regressão |
| Continuidade OIDC real | 17 aprovados |
| Compatibilidade de clientes com flag ligada | 19 aprovados |

A prova focada original + nova regressão também passou (2 cenários). Build Node 22.23.3, sintaxe PHP 8.3.6, sintaxe JavaScript, bash -n e git diff --check aprovados. A reprodução negativa do observador antigo falhou como esperado, com navegação e ação concluídas; não integra a contagem de aprovações.

Default verificado: continuidade false, refresh público recusado e inatividade central padrão 1.800 s. A política de 3.600 s continua somente no opt-in previamente documentado, com cap absoluto de 12h. As provas de rotação, concorrência, replay/família, revogação, credenciais, bloqueio, MFA, retorno aos 59/recusa aos 60 minutos e falhas parciais continuam aprovadas.

Esses resultados são da homologação local isolada com OP real e SQLite descartável, não do servidor de produção nem de MySQL/InnoDB ou Mutum real. Reexecutar o bloco privado no servidor com o SHA publicado. Não ativar continuidade nem fazer merge até aprovação.


## Correção InnoDB · 0.1.39

Reprodução negativa na 0.1.38, antes de alterar o código de produção: 20 corridas reais, 16 aprovadas e 4 respostas [200,503], com grafo InnoDB demonstrando inversão família/refresh. Esses ensaios não contam como aprovações. Ver docs/innodb-continuity-deadlock.md.

Provas InnoDB da correção, **MySQL 8.0.46**, REPEATABLE-READ, provider real, bancos descartáveis e PHP 8.3.6:

| Bateria | Resultado |
|---|---|
| 100 corridas independentes entre PHP, relógio real | 100/100; [200,400] em todas; zero duplicações, deadlocks, falhas, skips ou instáveis |
| Prazos, revogação e falhas parciais | 17/17; zero deadlocks |
| Clientes existentes, SSO, MFA, perfil privado e foto | 19/19; zero deadlocks |

As capturas das três baterias confirmam contador zero e ausência de LATEST DETECTED DEADLOCK. O gate também reprova captura indisponível; ausência de variável/contador não vira zero. Cada corrida cria login/Code+PKCE, sessão, família e token novos, e verifica recusa de refresh descendente e userinfo do vencedor após replay. Não houve retry de transação, alteração de isolamento ou tradução de 503 em 400.

Os 17 casos abrangem access de 300 s, 5/15/30/59 minutos, retorno aos 59 e recusa aos 60, 12 h absolutas, logout real POST/CSRF, credenciais, bloqueio, cliente/escopo, replay/família, bancos indisponíveis, timeout após commit e commit nativo sem publicação central. O Mutum não foi modificado: atualizar seus pins e executar homologação conjunta ainda é obrigatório.

O ensaio exploratório com relógio PHP congelado teve 99/100 e um timeout no POST inicial de authorization_code, antes da corrida; não é contado como aprovação. A primeira regressão MySQL de perfil revelou uma asserção SQLite que abria um arquivo inexistente: foi portada para verificar todas as tabelas nativas sem imprimir CPF nem remover a asserção; a bateria inteira de 19 passou depois.

Default conferido: continuidade false, escopos adicionais vazios, política central de 1.800 s. A política opt-in de 3.600 s e cap de 12 h permanecem; nenhuma ativação, migration real ou mudança de segredos/1Password. A correção não exige DDL. Rollout e rollback aprováveis continuam documentados no contrato.


### Recuperação da execução interrompida

Preservados os commits locais b17cf5b e f0f8544 e todos os relatórios, sem descartar alterações. Os três arquivos de produção do ledger/adapter/grant mantiveram os mesmos bytes usados na prova InnoDB de 100 casos: `git diff b17cf5b -- backend oidc` vazio.

A última execução geral havia concluído lint, 97 PHP / 1.024 asserções, 13 testes Node e 22 cenários Chromium do lote A quando o processo foi interrompido. Não havia resumo final dessa bateria; os 22 resultados individuais constam no runner.log. A retomada executou somente os demais: 23 cenários dos arquivos mail/oidc/sso-official/sso-transition e o último cenário de central-profile em uma bateria focada (1/1), completando os 46 casos atuais do lote A. O lote B foi executado integralmente: 20/20, incluindo modal, latência, rede, download, CPF, foto, CSRF e sessões.

Os três comportamentos do drawer foram preservados em cenários independentes, sem aumentar o limite de 60 s nem remover asserções, tamanhos ou estados de foco; 3/3 passaram na prova focada e novamente entre os 22 casos já concluídos. As execuções anteriores interrompidas ou reprovadas não foram convertidas em comprovante de aprovação.


A retomada concluiu também SQLite com o provider real: continuidade 17/17 e compatibilidade 19/19, sem falhas, skips ou instáveis. As 100 corridas InnoDB **não foram repetidas**: código de produção idêntico ao da prova, relatórios/contadores conferidos. Não houve alteração de timeout ou retry automático de refresh.

| Cobertura consolidada 0.1.39 | Aprovados |
|---|---:|
| PHP 8.3.6 / PHPUnit | 97 (1.024 asserções) |
| Isolamento/apresentação/guardas MySQL | 13 |
| Chromium A (22 recuperados + 23 restantes + 1 focado) | 46 |
| Chromium B | 20 |
| Continuidade SQLite | 17 |
| Compatibilidade SQLite com flag ligada | 19 |
| Continuidade InnoDB | 17 |
| Compatibilidade InnoDB | 19 |
| Concorrência InnoDB, famílias independentes | 100 |
| **Total em baterias isoladas** | **348** |

Não é um comprovante de uma única execução contínua do runner: a execução foi interrompida, e aproveitamos somente resultados individuais já concluídos e relatórios válidos, reexecutando os pendentes. Nenhum approved.json foi montado manualmente. As provas negativas/exploratórias documentadas não integram a soma. A modalidade completa do runner em um novo host é que produz seu próprio comprovante após todas as etapas.

Build Node 22.23.3, sintaxe PHP/JavaScript dos arquivos alterados, estilo PHP dos arquivos alterados, bash -n do procedimento e git diff --check aprovados. Nenhuma mudança no Mutum, main, .env, chaves ou banco real. A ativação continua bloqueada até homologação conjunta com os novos pins no runtime de destino.
