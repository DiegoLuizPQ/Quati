# Atualização no servidor Goootech

O servidor somente recebe código do GitHub. Desenvolvimento, commits, publicação de branches e merges acontecem fora dele. Não executar `git add`, `git commit` ou `git push` no servidor. Não descartar arquivos com reset/clean para liberar uma atualização.

## Ambiente confirmado

- Repositório privado por SSH: `git@github.com:DiegoLuizPQ/Quati.git`.
- Usuário de Git, PHP e ferramentas: `goootech`, via `sudo -u goootech -H` quando o terminal estiver como root.
- Raiz Git: `/home/goootech/web/quati.goootech.net/public_html`.
- Raiz web: `/home/goootech/web/quati.goootech.net/public_html/public`.
- PHP 8.3; MariaDB 11.4; bancos `goootech_quati` e `goootech_quati_oidc`.
- Composer dedicado: `/home/goootech/.local/share/quati-tools/composer-2.10.3.phar`.
- Node dedicado: `/home/goootech/.local/share/quati-tools/node-v22.23.3/bin`.

## Branch nova ou existente

O clone original usa `--single-branch`. Buscar a branch explicitamente:

```bash
git fetch origin "refs/heads/$BRANCH:refs/remotes/origin/$BRANCH"
if git show-ref --verify --quiet "refs/heads/$BRANCH"; then
    git switch "$BRANCH"
else
    git switch --track -c "$BRANCH" "origin/$BRANCH"
fi
git merge --ff-only "origin/$BRANCH"
```

Antes, interromper se houver alterações locais. Os arquivos `/index.html` e `/robots.txt`, criados na raiz pelo ambiente de hospedagem e fora da raiz web, estão no `.gitignore`. Preservá-los. Isso não ignora arquivos de mesmo nome dentro de `public/`.

## Arquivos gerados e verificações

Logs, sessões, cache, bancos temporários, relatórios de testes, dependências e segredos ficam nos caminhos ignorados. Nunca exibir, sobrescrever ou versionar `.env`. Novos caminhos de runtime devem receber uma regra específica no `.gitignore` no desenvolvimento antes da publicação da alteração.

Os assets compilados de `public/assets/` são entregues versionados para que esta atualização não dependa de build no servidor. `gitignore` não deixa de rastrear arquivos já versionados. Quando uma mudança realmente exigir reinstalação/build, usar os locks e as ferramentas dedicadas, nunca commit/push dos resultados no servidor. Se um build modificar arquivo rastreado inesperadamente, interromper e investigar o resultado, sem descartá-lo automaticamente.

Para a atualização de interface 0.1.1, não há dependências novas nem migration. A mudança de `package-lock.json` apenas acompanha o número de versão do projeto; não exige `npm ci` nesta atualização.

Após atualizar, recriar o cache de produção e limpar o cache de testes antes de executar a regressão. Isso evita reutilizar o container de serviços de uma versão anterior:

```bash
php8.3 bin/console cache:clear --env=prod --no-debug
php8.3 bin/console cache:warmup --env=prod --no-debug
APP_ENV=test APP_DEBUG=1 php8.3 bin/console cache:clear --env=test --no-warmup
unset QUATI_TEST_MYSQL_URL
php8.3 bin/console lint:container
php8.3 bin/console lint:twig frontend/templates
php8.3 vendor/bin/phpunit --no-progress
php8.3 bin/console cache:clear --env=prod --no-debug
php8.3 bin/console cache:warmup --env=prod --no-debug
git status --short
```

Testes usam SQLite temporário. Nunca apontar testes destrutivos para bancos reais. Migrations futuras exigem avaliação do SQL, backup quando necessário e autorização do proprietário antes da execução. Não alterar o document root, as configurações globais ou outros domínios. Não fazer merge automático com `main`.

## Versão e cache do navegador (0.1.2)

A versão central fica em `backend/src/Release.php`, na constante `Release::VERSION`. Incrementar a cada publicação e acompanhar esse número em `package.json`, `package-lock.json` e README. Templates usam a variável Twig `quati_version` para adicionar `?v=VERSAO` às URLs de CSS, JavaScript, logos e ícones. Novos assets locais também devem utilizar essa variável. O cache compilado dos templates Twig também usa um diretório por versão, evitando misturar telas de publicações diferentes. A rota `/saude`, o header `X-Quati-Version` e a meta tag `quati-version` mostram a mesma versão.

Ao abrir, navegar ou atualizar a página após a publicação, o navegador recebe URLs novas e busca novamente os assets. Páginas já abertas não são recarregadas à força, preservando formulários em preenchimento. Páginas dinâmicas mantêm `Cache-Control: no-store, private`. Cookies de sessão, preferências de tema e dados locais não são apagados para atualizar assets.

A atualização 0.1.2 não adiciona dependências nem migrations e não exige build no servidor. A limpeza/recriação do cache Symfony faz parte da atualização de cada versão.

## Interface 0.1.3

Toasts substituem mensagens fixas de erro e sucesso; removida a seta ao lado do e-mail na tela de senha. Não há dependências novas ou migrations. CSS e JavaScript já estão compilados e versionados: basta atualizar a branch, limpar/recriar os caches e executar a regressão conforme acima. Não executar build ou commits no servidor para esta atualização.

## Recuperação de cadastro pendente 0.1.4

`/recuperar` passa a enviar um link de conclusão para contas cujo e-mail não foi confirmado. Esse link permite definir nova senha e confirmar o endereço no mesmo POST, após validação do token e CSRF. Não exige dependências, build ou migrations: a coluna existente de finalidade do token já comporta `activate`. Usar os comandos de atualização e cache acima. Não alterar `.env`, SMTP, cron, bancos existentes ou configurações de outros sistemas para esta atualização.

Depois de atualizar, testar com uma conta controlada ainda não confirmada: pedir recuperação, aguardar o worker SMTP já configurado e usar o novo link de conclusão, válido por 30 minutos. Links anteriores não são convertidos nesse novo fluxo; solicitar um novo pelo site após atualizar.

## Conta com visual limpo 0.1.5

Branch `feature/quati-conta-visual-limpo`, criada da main consolidada em `b937ad1`. Redesenha a conta com menu lateral, resumo e seções independentes, além de menu expansível em celular. A regressão passa a limitar texto visível e verificar responsividade. Sem dependências novas ou migrations; CSS já compilado e versionado. Atualizar pela branch explícita, recriar os caches e executar os testes; não fazer build/commit/push no servidor. Não mesclar com main sem autorização do proprietário.

## Ajustes da conta 0.1.7

Branch `feature/quati-ajustes-conta`. Menu principal reduzido a Início e Dados pessoais, com as demais configurações agrupadas dentro de Dados pessoais. Mantém a senha mínima de 8 caracteres da versão 0.1.6. Sem dependências novas ou migrações; assets compilados. Atualizar a branch e recriar os caches conforme o procedimento acima.

## Foto de perfil 0.1.8

Mesma branch `feature/quati-ajustes-conta`. Instalar `php8.3-gd` se faltar; validar GD/JPEG/PNG/WebP, EXIF e Fileinfo. Executar Composer install pelo Composer dedicado, recriar caches e rodar verificações. Recarregar `php8.3-fpm` para aplicar `public/.user.ini` e as extensões. Não há migration nem build no servidor. Fotos persistem criptografadas em `var/private/avatars`, já ignorado no Git; não remover essa pasta em limpezas. Detalhes e backups em `security/profile-photo.md`.

## Modal de foto 0.1.9

Mesma branch `feature/quati-ajustes-conta`. Refinamento visual do seletor/editor de foto; sem novas dependências ou migração em relação à 0.1.8. Assets compilados e versionados; atualizar a branch, recriar caches e executar os testes.

## Menu da conta 0.1.10

Mesma branch `feature/quati-ajustes-conta`. Dados pessoais e Sair no dropdown da foto; lateral reservada às áreas do sistema, com Início. Sem novas dependências ou migrações. Atualizar a branch, limpar/aquecer caches e executar os testes.

## Correção de redirecionamento 0.1.11

Mesma branch `feature/quati-ajustes-conta`. Corrige ciclo de `/entrar` após expiração, inatividade ou revogação da sessão. Reprodução automatizada falhava antes da correção. Atualizar código e recriar caches; não limpar todas as sessões nem trocar chaves ou cookies globalmente. Sem dependências novas, migrations ou build. Validar a janela normal já afetada após atualizar. A versão dos assets continua sendo atualizada, mas não substitui a invalidação correta de autenticação.

## Identidade no menu 0.1.12

Mesma branch `feature/quati-ajustes-conta`. Dropdown com foto, nome e e-mail acima das opções, conforme a referência enviada. Assets compilados. Sem novas dependências ou migrações: atualizar código, recriar caches e rodar os testes. Mantém a correção de sessão da 0.1.11.

## Destaque do menu 0.1.13

Mesma branch `feature/quati-ajustes-conta`. Destaque de fundo no hover/foco das opções do dropdown, nos dois temas. CSS compilado e versionado, sem dependências ou migrações. Atualizar a branch, recriar caches e executar os testes.


## Correções de segurança 0.1.14

Branch `fix/quati-seguranca`, a partir da main 0.1.13. Atualizar com refspec explícito, limpar/aquecer caches e executar testes. Não há migration, novas dependências ou build necessário no servidor. Não gerar chaves novas e não substituir `.env`. Se o runtime OIDC estiver instalado (`oidc/vendor/autoload.php`), executar também `php8.3 bin/install-oidc` para copiar o adaptador atualizado; isso não instala dependências nem registra clientes novos.

Sessões PHP antigas do portal serão descartadas na próxima navegação: entrar novamente e reiniciar formulários abertos. Não é necessário apagar diretórios de sessão ou fotos. Sessões novas são cifradas com o keyring atual de dados. Conservar as chaves antigas durante a rotação. Handoffs OIDC em andamento devem ser reiniciados pelo produto.

Registros de segurança ficam em `var/private/security`, já ignorado pelo Git; não serão enviados ao repositório. Executar `quati:security:verify` após testes controlados e `quati:security:check` como diagnóstico somente leitura. Este último pode retornar código 1 quando há configuração a revisar; a saída se refere ao CLI e não comprova a configuração FPM. Detalhes dos sete achados, limites e ajustes de temporários/alertas estão em `security/review-2026-10.md`. A publicação não resolve automaticamente integrações de outros produtos, passkeys, auditoria operacional ou gates de produção.


## Arquivo de referência gerado 0.1.15

Mesma branch `fix/quati-seguranca`. `config/reference.php` é gerado pelo Symfony durante a compilação do container em modo debug/teste. Removido do controle do Git e incluído no `.gitignore`; o aplicativo utiliza configuração YAML e não depende desse arquivo gerado para executar. Não há dependências novas, migration ou build.

Na primeira atualização, caso apenas esse arquivo esteja modificado no servidor, preservar uma cópia em `var/update-backups` com permissões restritas antes de restaurar **somente** `config/reference.php` para a revisão local atual. Isso permite baixar a correção que o retira do controle do Git. Interromper se houver qualquer outro arquivo alterado. Não fazer commit, push, reset geral ou limpeza de arquivos no servidor. Após atualizar, o Symfony pode regenerar a referência e o Git deve continuar limpo.

O diagnóstico do servidor na 0.1.14 aprovou 56 testes/482 asserções, mas apontou sessões em 0755, temporários de upload compartilhados e apenas 363 MiB livres. Preparar sessões e diretórios privados como 0700, mantendo o conteúdo. Criar `var/private/uploads` não configura o PHP-FPM: o pool exclusivo do site precisa apontar para esse caminho. Não apagar fotos, sessões ou backups para liberar espaço sem identificar antes o consumo. O diário de produção ausente precisa ser conferido após login/falha controlados, não interpretado como prova de registros já produzidos.


## Isolamento de navegador 0.1.16

Mesma branch `fix/quati-seguranca`. Sem migrations, bibliotecas novas, build no servidor ou mudança nas chaves existentes. Atualizar código, recriar caches e executar PHPUnit. A regressão passa a 57 testes/498 asserções; os auxiliares E2E PHP passam a recusar execução no checkout original antes de carregar dependências. Com Node 22 disponível, executar também `node --test tests/isolation.test.mjs`: cinco cenários rápidos, com instalação simulada e sem Chromium/bancos reais.

O comando completo `npm test` agora cria uma cópia temporária privada e executa tudo nela. Usar esse comando em desenvolvimento/staging com os dois vendors, node_modules e Chromium instalados; não chamar `tests/serve.mjs` ou o CLI Playwright diretamente. Não executar a suíte de navegador como parte do deploy no servidor apertado: ela demanda cópia de dependências, memória e navegador. Não é necessário reinstalar OIDC no servidor para esta atualização, pois o adaptador de produção não mudou.

Estado operacional informado pelo proprietário em 20/10/2026: envio de foto confirmado após aplicar template Hestia `quati-private-PHP-8_3`, temporário `/home/goootech/tmp/quati-uploads` 0700. Disco observado com 825 MiB livres (91% usado); capacidade, backups/restauração e coleta externa de alertas continuam pendentes. A senha mínima de 8 caracteres é decisão encerrada, retirada da lista de mudanças. QUI-001 permanece registrado para uma rodada visual própria.

## QUI-001 · 0.1.17

Nesta mesma branch `fix/quati-seguranca`, cabeçalho e lateral permanecem visíveis durante a rolagem da conta. Não há novas dependências ou migrações. O CSS compilado está versionado; baixar por fast-forward, limpar/aquecer o cache de produção e executar lint/PHPUnit conforme o procedimento acima. A versão dos assets passa para 0.1.17, invalidando as URLs anteriores no navegador. A regressão com rolagem real é executada pelo launcher E2E isolado em desenvolvimento/homologação.

## Foto de perfil · 0.1.18

Ajuste na mesma branch `fix/quati-seguranca`: lápis na foto de Dados pessoais, lápis no modal com foto salva e seleção restrita ao círculo, sem botão redundante. CSS e JavaScript compilados estão versionados, com URLs de assets na versão 0.1.18. Atualizar por fast-forward, limpar/aquecer cache e executar lint/PHPUnit. Não há dependências ou migrações novas; preservar as fotos cifradas existentes.

## Modal de espera da foto · 0.1.19

Branch própria `fix/quati-loading-foto`, criada da main 0.1.18. Ao salvar foto, o modal exibe indicador de espera e bloqueia interação até a resposta. Os assets compilados estão versionados e usam a versão 0.1.19; não há dependências ou migrações novas. Atualizar a branch por fast-forward, limpar/aquecer cache e executar lint/PHPUnit. A main permanece separada até autorização de merge.

## Marca Goootech · 0.1.20

Branch `feature/quati-marca-goootech`, criada da main 0.1.19. Símbolo original preservado e nome visível Goootech em lettering SVG, com variantes clara/escura. Os SVGs e o CSS compilado estão versionados. Não há novas dependências ou migrações; atualizar por fast-forward, limpar/aquecer cache e rodar lint/PHPUnit. A marca é visual: não mudar domínios, issuer OIDC, banco ou segredos.

Nesta rodada o terminal de desenvolvimento ficou indisponível. A regressão de marca foi adicionada, mas PHPUnit, Twig e Playwright não foram executados pelo autor; validar no servidor com o procedimento acima e executar a suíte de navegador somente por `npm test` no ambiente isolado de desenvolvimento/homologação. Não interpretar resultados anteriores como validação desta versão.

## Correção do lettering Goootech · 0.1.21

Na branch `feature/quati-marca-goootech`, o lettering foi redesenhado em caminhos vetoriais com G maiúsculo, três letras “o” e “e” legível; o animal original, a paleta e as variantes claro/escuro foram preservados. A versão 0.1.21 invalida o cache dos SVGs; não há alterações em banco, rotas, identidade OIDC ou dependências. Testar telas de login, cadastro e conta em desktop/mobile e ambos os temas antes do merge.

## E-mails transacionais · 0.1.22

Branch `feature/quati-emails-transacionais`, criada da main 0.1.21 (`6ad4a05`). Templates HTML/texto, marca PNG e classe de apresentação estão versionados. Não há nova dependência PHP/NPM, migration, alteração de DNS/SMTP ou exigência de rasterizar imagens no servidor. Preservar .env, chaves, outbox e o cron existente de `quati:mail:deliver`.

Após fast-forward, limpar/aquecer cache de produção, limpar cache test e executar lint/container/Twig/PHPUnit. Conferir que `https://quati.goootech.net/assets/brand/email-goootech-v1.png` abre sem autenticação. O comando `php8.3 tests/preview-mails.php` gera prévias sintéticas e não envia e-mails. Não executar o worker real como teste automatizado: ele entrega os itens reais da fila. Após validação, o proprietário pode solicitar uma confirmação/recuperação com sua própria conta e conferir o cliente de e-mail.

Mensagens antigas continuam legíveis; links mantêm os fragmentos e prazos originais, sem renovação automática. Nenhuma restrição de rastreamento/List-Unsubscribe da Brevo foi contornada. Não mesclar com main sem autorização.

## Perfil padronizado · 0.1.23

Branch `feature/quati-perfil-padronizado`, criada da main 0.1.22 (`374a8f9`). Nome/e-mail passam a ter linhas uniformes e páginas de edição próprias, incluindo o atalho em Segurança. CSS compilado versionado; sem dependências ou migrations novas. Atualizar somente por fast-forward, limpar/aquecer cache de produção, limpar cache test, executar lint/container/Twig/PHPUnit. Conferir navegação, cancelar, salvar nome e solicitação de troca de e-mail, com toast e preservação das verificações de segurança. Executar regressão de navegador por `npm test` no ambiente isolado de desenvolvimento/homologação. A main permanece separada até autorização de merge.

## Modal de confirmação de identidade · 0.1.24

Na mesma branch `feature/quati-perfil-padronizado`. Assets JS/CSS compilados versionados, sem dependências ou migrations novas. Atualizar por fast-forward e executar o procedimento normal de caches, lint e PHPUnit. A confirmação utiliza sessão cifrada existente com bloqueio nativo, CSRF, limitação de tentativas e senha/MFA; não alterar configurações do servidor. Autorizações são de uso único, expiram em 90 segundos e não podem migrar entre navegador, usuário, versão de segurança, ação ou valores editados. Solicitações já abertas antes da atualização podem precisar de recarga para obter os assets novos.

Conferir troca de e-mail, senha, MFA, códigos de recuperação, exportação e exclusão: cancelar não executa a ação; senha/código incorretos não produzem confirmação verde; download continua funcionando. O login permanece no fluxo anterior. Sem JavaScript, a confirmação nativa continua disponível. A branch permanece separada da main.

## Confirmação em etapas · 0.1.25

Mesma branch `feature/quati-perfil-padronizado`. Atualização normal por fast-forward, caches, lint e PHPUnit; sem dependências, migrations ou alterações operacionais. Com MFA ativo, testar senha → código, voltar, código incorreto e cancelamento; sem MFA, testar confirmação só com senha. O desafio intermediário expira em três minutos e é vinculado à sessão, usuário, versão de segurança, ação e valores editados. Ele não autoriza alterações antes do segundo fator. O ticket final continua de uso único, com validade de 90 segundos. A alternativa nativa sem JavaScript e a compatibilidade dos formulários anteriores são preservadas.

## Modal mais limpo · 0.1.26

Mesma branch `feature/quati-perfil-padronizado`. Removidos o contexto repetido da ação e a instrução redundante da senha. Sem mudança na validação de identidade, dependências ou banco. JS/CSS compilados versionados; seguir atualização normal, caches, lint e PHPUnit. Conferir abertura do modal e sequência senha/código no celular.

## Aviso de troca de e-mail · 0.1.27

Mesma branch `feature/quati-perfil-padronizado`. Faixa persistente baseada no token de troca já existente no banco; não precisa de migration, dependência ou alteração no envio de e-mail. Atualizar por fast-forward e executar caches/lint/PHPUnit. Conferir solicitação, F5, navegação e nova entrada na conta: manter endereço atual e aviso com endereço pendente. Link vencido continua sinalizado para solicitar outro; confirmação bem-sucedida encerra sessões como antes, e após novo login a faixa desaparece. Endereço pendente é mostrado apenas ao dono autenticado da conta, com escape do Twig; não expor tokens/verificadores.

## Cancelamento confirmado · 0.1.28

Mesma branch `feature/quati-perfil-padronizado`. Sem migrations/dependências novas; JS/CSS compilados versionados. Executar o procedimento usual de atualização, cache, lint e PHPUnit. Testar abrir/cancelar o diálogo sem efeito, confirmar cancelamento, F5 sem faixa e link antigo recusado. Uma confirmação de tela antiga não pode cancelar a solicitação substituta. O e-mail atual e a sessão permanecem; a ação exige sessão autenticada, CSRF e confirmação explícita. Sem JS, usar a página nativa de confirmação.

## CPF único · 0.1.29

Branch `feature/quati-perfil-padronizado`. **Esta versão exige migração de banco** antes de limpar caches e reinstalação do módulo OIDC se o runtime estiver instalado. A migração `Version20261021000100` adiciona dois campos nulos a `users` e um índice único, sem preencher CPFs, apagar ou recriar contas. Contas antigas serão encaminhadas ao CPF após autenticação. Preserve as cópias de segurança existentes do banco e das chaves.

```bash
php8.3 bin/migrate migrations:migrate --dry-run --no-interaction
php8.3 bin/migrate migrations:migrate --no-interaction
if [ -f oidc/vendor/autoload.php ]; then
    php8.3 bin/install-oidc
fi
```

Não reverter a migração em produção: o `down` elimina os CPFs coletados. Executar cache, lint e PHPUnit depois. Verificar login da conta antiga → CPF, F5/atalhos bloqueados antes de concluir, CPF inválido, CPF em uso, retorno ao perfil mascarado e cadastro novo em quatro etapas. Sem alteração do mínimo de oito caracteres de senha. O servidor continua apenas recebendo o Git.

## Retorno SSO ao Mutum · 0.1.30

Branch `fix/quati-oidc-retorno-mutum`, derivada da main 0.1.29. Sem migração nova, dependências novas, alteração de chaves ou configuração de sessão. Após fast-forward, executar `php8.3 bin/install-oidc` para copiar o adaptador atualizado, cache Symfony, lint e PHPUnit. Não executar instalador de banco OIDC, gerador de chaves ou limpeza de sessões OP.

`php8.3 bin/diagnose-oidc --events` é somente leitura e exibe configuração efetiva CLI, versões, correspondência fonte/runtime e eventos OIDC seguros. O diagnóstico não equivale à configuração efetiva FPM. Iniciar uma transação nova no Mutum e validar a chegada a `/app`; tickets anteriores consumidos não podem ser reutilizados. Detalhes e limites da causa identificada: [retorno OIDC](security/oidc-mutum-return.md).

## Produtos oficiais sem etapas manuais · 0.1.31

Branch `feature/quati-sso-oficial-automatico`, derivada da main 0.1.30. Sem migração nova nem dependências novas. Antes do merge local no servidor, validar por SELECT o cliente `mutum-web`: habilitado, confidencial, não expirado, callback exato `https://mutum.goootech.net/oidc/callback` e escopos `openid email profile`. Divergência interrompe a atualização; não ajustar registro/segredo automaticamente.

Após fast-forward, executar `php8.3 bin/install-oidc`, `php8.3 bin/check-oidc-trust`, cache Symfony, lint e PHPUnit. Não limpar sessões OP nem instalar/recriar banco ou chaves. Testar uma nova entrada pelo Mutum até `/app`, sessão Quati ativa, logout apenas do Mutum e MFA. Política versionada, fallback e plano de testes: [SSO oficial](security/official-sso.md).

## 0.1.32 — perfil central Mutum

Branch `feature/quati-perfil-central-mutum`, derivada da main 0.1.31 com SSO automático. Não mesclar main sem homologação. Conferir Git limpo e SHA esperado do release após fetch e antes do switch/merge fast-forward. Nunca reset/clean/push no servidor. Dependências e esquema não mudam.

Após selecionar a branch: `php8.3 bin/install-oidc`; `php8.3 bin/authorize-mutum-profile --check` (somente leitura); revisar o relatório; `php8.3 bin/authorize-mutum-profile --apply` (somente scopes do Mutum); `php8.3 bin/check-oidc-trust`; limpar/aquecer cache prod; limpar cache test sem warmup; lint container/Twig e PHPUnit sem `QUATI_TEST_MYSQL_URL`. Assets já compilados e versionados.

A alteração do cadastro OIDC é necessária e explícita: apenas dois escopos, sem selecionar segredo ou alterar callback, auth source, validade ou outros clientes. `.env`, chaves, CPF/fotos cifrados e sessões permanecem preservados. Não rodar instalador de banco OIDC. Para a nota do 1Password: `sed -n '1,100p' config/oidc-trusted-clients.php`; registrar novos escopos/endpoints conforme [contrato](integration-mutum-profile.md), preservando credenciais atuais.

PHPUnit usa banco descartável. Chromium somente por `npm test -- --quati-prod`, que cria a cópia isolada e não usa dados/chaves reais. É necessário Node 22, dependências NPM e Chromium com bibliotecas do sistema; não instalar pacotes por conta do usuário do site nem apontar Playwright diretamente para produção. O Mutum precisa implementar o contrato para começar a exibir CPF/foto.

## 0.1.33 — Goootech Menu de Conta v1

Continuar na branch `feature/quati-perfil-central-mutum`, derivando do commit `e975d0429586b34f0254209819a7c025b70a22e9` (0.1.32). Não partir da main antiga nem executar merge sem homologação. Mudança limitada ao dropdown, seus estilos/comportamento, regressões e documentação. Backend funcional, cadastro OIDC, `.env`, chaves e esquema não mudam; nenhuma atualização de segredo no 1Password.

Conferir Git limpo e SHA esperado após fetch; selecionar a branch e atualizar exclusivamente por fast-forward. Limpar/aquecer cache Symfony prod, limpar cache test sem warmup, executar lint e PHPUnit com `QUATI_TEST_MYSQL_URL` removida. Assets compilados já versionados. Node 22: `npm ci`, `npx --no-install playwright install chromium`, `npm run test:isolation`, `npm test -- --quati-prod account-menu-v1 brand central-profile mail oidc sso-official` (31 cenários) e `npm test -- --quati-prod portal` (19 cenários). Não rodar testes diretamente contra o servidor público nem bases reais. Para a instalação já em 0.1.32, não reaplicar o grant de escopos ou instalador de banco OIDC.

### 0.1.34 — transição e testes resumidos

Branch `feature/quati-transicao-testes-limpos`, baseada na 0.1.33 de
`feature/quati-perfil-central-mutum`. Não instalar/reconfigurar OIDC por essa
alteração. Nenhuma mudança de .env, chaves, clientes, banco ou nota do 1Password.
Assets compilados e versão estão no Git. Após cache clear/warmup, Node 22,
`npm ci --no-audit --no-fund` e Chromium disponível, use `npm run validate`.
Consulte [saída dos testes](testing-output.md) para logs privados e lotes.
Não efetuar merge na main antes da homologação visual e SSO no servidor.

### 0.1.35 — sidebar e navegação móvel

Branch `fix/quati-responsividade-navegacao-mobile`, baseada na main 0.1.34.
Somente frontend, versão e testes/documentação; não reinstalar/reconfigurar OIDC,
executar migrações ou alterar .env/chaves para esta entrega. Nada muda no 1Password.
Use Node 22 em `/home/goootech/.local/share/quati-tools/node-v22.23.3/bin` e PHP 8.3
nos processos do harness. Após cache de produção, `npm run validate` inclui os dez
cenários de responsividade no lote A e preserva logs privados e saída resumida.

Clones feitos com `--single-branch` precisam de fetch com refspec explícito:
`refs/heads/<branch>:refs/remotes/origin/<branch>`. Para criar a branch local sem
alterar a configuração limitada de rastreamento, usar `git switch --no-track -c
<branch> refs/remotes/origin/<branch>` e depois merge explícito `--ff-only`.
Conferir SHA remoto antes de selecionar e SHA local depois do fast-forward.

Ver [navegação responsiva](responsive-navigation.md) para causa medida, componente,
breakpoints e limites dos testes de zoom. Não fazer merge na main antes da
homologação no computador e celular.

## Continuidade 0.1.37

Não atualizar o site ativo para habilitar refresh. Executar a [homologação em worktree privada](continuity-homologation.md). O plano de migration, configuração, cliente e rollback está no [contrato](oidc-continuity-mutum.md); depende de aprovação específica.

## InnoDB · 0.1.39

Correção de ordem de locks, sem migration ou nova permissão/credencial. Não ativar nem trocar o site automaticamente. Usar docs/continuity-homologation.md com --with-innodb em worktree privada: o servidor MySQL é descartável, não o serviço existente. Ver causa, diagnóstico e limites em docs/innodb-continuity-deadlock.md.
