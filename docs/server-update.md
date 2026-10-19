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

Após atualizar, executar os lints, PHPUnit isolado e cache:

```bash
unset QUATI_TEST_MYSQL_URL
php8.3 bin/console lint:container
php8.3 bin/console lint:twig frontend/templates
php8.3 vendor/bin/phpunit --no-progress
php8.3 bin/console cache:clear --env=prod --no-debug
php8.3 bin/console cache:warmup --env=prod --no-debug
git status --short
```

Testes usam SQLite temporário. Nunca apontar testes destrutivos para bancos reais. Migrations futuras exigem avaliação do SQL, backup quando necessário e autorização do proprietário antes da execução. Não alterar o document root, as configurações globais ou outros domínios. Não fazer merge automático com `main`.
