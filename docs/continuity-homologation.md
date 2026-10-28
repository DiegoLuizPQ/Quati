# Homologação privada da continuidade OIDC

Não trocar o site ativo de branch. Não executar migration real, alterar `.env`, chaves ou clientes. O script usa worktree destacada e dependências próprias; as suítes criam bancos, usuários, chaves e configuração sintéticos. O módulo OIDC é instalado somente dentro dessas cópias. Não é um script de ativação.

Pré-requisitos: PHP 8.3 com timezone UTC, extensões já exigidas pelo Quati, Node 22 e Composer local. Para a prova temporal, `libfaketime` precisa estar disponível em `/usr/lib/x86_64-linux-gnu/faketime/libfaketime.so.1` ou caminho informado por `QUATI_TEST_FAKETIME_LIBRARY`. Conferência de somente leitura como root:

```bash
php8.3 -r 'echo PHP_VERSION," ",date_default_timezone_get(),"\n";'
dpkg-query -W -f='${Status}\n' libfaketime
ls -l /usr/lib/x86_64-linux-gnu/faketime/libfaketime.so.1
```

Se ausente, o bloco abaixo baixa o pacote Ubuntu pelo APT e o extrai somente na worktree privada, sem instalar pacote no sistema. Não é preciso alterar serviços ou carregar a biblioteca no site. O runner injeta a biblioteca apenas nos processos de teste. Não executar globalmente `export LD_PRELOAD=...`.

Bloco para root: substituir `EXPECTED` pelo SHA completo publicado na entrega. O nome privado é validado pelo runner. Os logs completos de instalação ficam em `var/continuity-setup.log`, permissão 600. Composer usa `--no-scripts` e o cache de produção real não é alterado. As etapas de lint/cache acontecem com configuração sintética; o navegador usa o servidor isolado.

```bash
sudo -u goootech -H bash <<'BASH'
set -Eeuo pipefail
umask 077
LIVE='/home/goootech/web/quati.goootech.net/public_html'
BRANCH='feature/quati-renovacao-oidc-sessoes'
EXPECTED='SUBSTITUIR_PELO_SHA_COMPLETO_DA_ENTREGA'
RELEASES='/home/goootech/.local/share/quati-releases'
NODE_DIR='/home/goootech/.local/share/quati-tools/node-v22.23.3/bin'
COMPOSER_PHAR='/home/goootech/.local/share/quati-tools/composer-2.10.3.phar'
LIB='/usr/lib/x86_64-linux-gnu/faketime/libfaketime.so.1'
MYSQLD=$(command -v mysqld || command -v mariadbd || true)
if [ -z "$MYSQLD" ]; then
    echo "ERRO: mysqld/mariadbd não encontrado; nenhuma instalação automática será feita." >&2
    exit 1
fi
trap 'echo "ERRO: homologação interrompida. Instalação ativa não foi trocada; consulte os logs privados da etapa." >&2' ERR
[[ "$EXPECTED" =~ ^[a-f0-9]{40}$ ]]
cd "$LIVE"
test -z "$(git status --porcelain)"
LIVE_BEFORE=$(git rev-parse HEAD)
git fetch origin "refs/heads/$BRANCH:refs/remotes/origin/$BRANCH"
test "$(git rev-parse "refs/remotes/origin/$BRANCH^{commit}")" = "$EXPECTED"
install -d -m 0700 "$RELEASES"
STAGE="$RELEASES/continuity-study-$EXPECTED"
test ! -L "$STAGE"
if [ -e "$STAGE" ]; then
    test -f "$STAGE/.git"
    test "$(git -C "$STAGE" rev-parse --show-toplevel)" = "$STAGE"
    test "$(git -C "$STAGE" rev-parse HEAD)" = "$EXPECTED"
    test -z "$(git -C "$STAGE" status --porcelain)"
else
    git worktree add --detach "$STAGE" "$EXPECTED"
fi
chmod 0700 "$STAGE"
cd "$STAGE"
test ! -e .env
test -r "$COMPOSER_PHAR"
export PATH="$NODE_DIR:$PATH"
hash -r
test "$(command -v node)" = "$NODE_DIR/node"
test "$(node -p 'process.versions.node.split(".")[0]')" = '22'
PHP83=$(command -v php8.3)
install -d -m 0700 var/study-tools
if [ -e var/study-tools/php ] || [ -L var/study-tools/php ]; then
    test "$(readlink -f var/study-tools/php)" = "$(readlink -f "$PHP83")"
else
    ln -s "$PHP83" var/study-tools/php
fi
export PATH="$STAGE/var/study-tools:$NODE_DIR:$PATH"
hash -r
test "$(php -r 'echo PHP_MAJOR_VERSION,".",PHP_MINOR_VERSION," ",date_default_timezone_get();')" = '8.3 UTC'
node --version
php --version
LOG="$STAGE/var/continuity-setup.log"
: > "$LOG"
chmod 0600 "$LOG"
setup() {
    if [ ! -r "$LIB" ]; then
        install -d -m 0700 var/study-tools/faketime
        if [ ! -d var/study-tools/faketime/runtime ]; then
            (cd var/study-tools/faketime && apt-get download libfaketime) || return $?
            mapfile -t PACKAGES < <(find var/study-tools/faketime -maxdepth 1 -type f -name 'libfaketime_*.deb')
            test "${#PACKAGES[@]}" -eq 1 || return 1
            dpkg-deb -x "${PACKAGES[0]}" var/study-tools/faketime/runtime || return $?
        fi
        mapfile -t LIBRARIES < <(find var/study-tools/faketime/runtime -type f -name libfaketime.so.1)
        test "${#LIBRARIES[@]}" -eq 1 || return 1
        LIB="$STAGE/${LIBRARIES[0]}"
        test -r "$LIB" || return 1
    fi
    php "$COMPOSER_PHAR" install --no-interaction --prefer-dist --no-scripts || return $?
    php "$COMPOSER_PHAR" install --working-dir=oidc --no-interaction --prefer-dist --no-scripts || return $?
    npm ci --ignore-scripts || return $?
    npm run build || return $?
    npx playwright install --only-shell chromium
}
if setup > "$LOG" 2>&1; then
    echo "Dependências/build/Chromium preparados. Log privado: $LOG"
else
    echo "ERRO: preparação falhou. Log privado: $LOG" >&2
    exit 1
fi
# Sem migrations reais: o runner usa configuração filtrada e bancos descartáveis.
QUATI_TEST_MYSQLD="$MYSQLD" QUATI_TEST_FAKETIME_LIBRARY="$LIB" node tests/run-continuity-study.mjs --with-innodb
test "$(git rev-parse HEAD)" = "$EXPECTED"
test -z "$(git status --porcelain)"
test "$(git -C "$LIVE" rev-parse HEAD)" = "$LIVE_BEFORE"
test -z "$(git -C "$LIVE" status --porcelain)"
echo "SUCESSO: homologação privada 0.1.39 em $STAGE"
echo "Site ativo preservado no commit $LIVE_BEFORE. Nenhum refresh ativado em produção."
BASH
```

Importante no Bash: `setup` testa explicitamente cada retorno no script entregue; não depender apenas de errexit dentro de uma função executada em condição. Nenhum descarte automático de artefatos é realizado no servidor. Logs detalhados de browser contêm apenas dados sintéticos, mas devem continuar privados e sujeitos a retenção.

## InnoDB na 0.1.39

O bloco acima agora exige mysqld (ou mariadbd com mariadb-install-db) já instalado e permitido pelo ambiente. O runner inicia seu próprio processo com `--no-defaults`, porta aleatória somente em 127.0.0.1 e datadir privado em /tmp. Verifica @@datadir antes de criar bancos sintéticos, define senha aleatória própria e não aceita DATABASE_URL/DSN de fora. Não acessa o serviço existente nem modifica configurações, usuários, chaves ou bancos reais. Se o binário ou a política do host impedir esse uso, interromper e revisar a dependência; não desabilitar AppArmor ou alterar serviços para contornar.

`--with-innodb` acrescenta: 17 cenários temporais no motor real, 19 regressões de clientes e 100 corridas independentes entre workers. A prova longa de concorrência usa relógio real; libfaketime fica somente nas provas temporais. Cada bateria inicia outro servidor e remove somente seu próprio datadir após encerrar o processo. Conserva evidências sanitizadas em diretório privado informado no terminal; nenhum comprovante é criado se uma etapa falhar. A captura consulta o contador InnoDB e a presença de grafo, reprovando diagnóstico indisponível ou qualquer deadlock, mesmo se os testes retornarem 200/400.

Para repetir somente a corrida em uma cópia privada preparada: `node tests/run-e2e.mjs --quati-prod --quati-continuity-compatibility --quati-innodb continuity --grep 'independent PHP workers' --repeat-each=100`. Isso não é retry automático: são 100 casos novos, cada um com login/Code+PKCE, sessão, família e token próprios. Uma falha reprova a bateria. Os stdout/stderr detalhados continuam privados.


## Retomada 0.1.39 sem repetir o stress

A recuperação local preservou as 100 corridas já concluídas e os resumos InnoDB. Não é necessário repeti-las para alterações posteriores limitadas à documentação e à divisão de um teste de drawer. A implementação de produção manteve os mesmos bytes daquela prova.

Para validar novamente os prazos e regressões no host sem repetir o stress de 100 casos, substituir somente a linha com `--with-innodb` do bloco acima por estas três linhas, mantendo todos os outros guardas:

```bash
QUATI_TEST_FAKETIME_LIBRARY="$LIB" node tests/run-continuity-study.mjs
QUATI_TEST_MYSQLD="$MYSQLD" QUATI_TEST_FAKETIME_LIBRARY="$LIB" node tests/run-e2e.mjs --quati-prod --quati-continuity --quati-innodb continuity
QUATI_TEST_MYSQLD="$MYSQLD" node tests/run-e2e.mjs --quati-prod --quati-continuity-compatibility --quati-innodb sso-official central-profile
```

Essa modalidade não cria um comprovante de stress no host: o marcador do runner continua `innodb:false`; as duas baterias MySQL têm seus próprios relatórios e capturas. Não editar esse marcador para simular a execução completa. Antes de ativar, a homologação conjunta Quati/Mutum ainda deve validar o runtime/engine de destino com os pins atualizados e as corridas exigidas. A modalidade completa `--with-innodb` continua disponível para esse gate, sem ativação automática.
