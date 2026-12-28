<?php http_response_code(404); exit; __halt_compiler();
# O lançador confere o SHA-256 do arquivo inteiro e executa a partir da segunda linha.
set +x
set -Eeuo pipefail
umask 077
export HOME=/home/goootech GIT_TERMINAL_PROMPT=0 GIT_NO_REPLACE_OBJECTS=1
export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes'
repo=Quati
branch=feature/google-com-2fa
previous_target=0f253e353a6547797c877d5b20712af64961c278
candidate=968bc6b19dcf17e77d1bd451b050f17ed29b734c
base=0834cf679cb9de3f42c3a5b64d2be5be7aea1cb4
root=$HOME/web/quati.goootech.net/public_html
domain=quati.goootech.net
target=${1:?Informe o commit aprovado}
fail(){ echo "INTERROMPIDO | $*" >&2; exit 1; }
[[ $(id -un) == goootech && $target =~ ^[0-9a-f]{40}$ ]] || fail "Usuário ou commit incorreto."
cd "$root"
[[ $(pwd -P) == "$root" && $(git rev-parse --show-toplevel) == "$root" && -d .git && ! -L .git ]] || fail "Clone incorreto."
case "$(git remote get-url origin)" in
    git@github.com:DiegoLuizPQ/"$repo".git|ssh://git@ssh.github.com:443/DiegoLuizPQ/"$repo".git) ;;
    *) fail "Origem incorreta." ;;
esac
exec 9>>.git/goootech-publish.lock
flock -n 9 || fail "Outro publicador está ativo."
clean(){
    [[ -z $(git status --porcelain --untracked-files=normal) ]] || fail "Há arquivos locais. Preservados."
    for op in rebase-apply rebase-merge MERGE_HEAD CHERRY_PICK_HEAD REVERT_HEAD sequencer index.lock; do
        [[ ! -e .git/$op ]] || fail "Operação Git pendente."
    done
}
clean
old=$(git rev-parse HEAD)
previous=$(git branch --show-current)
echo "INÍCIO | $repo | $old | ${previous:-destacado}"
[[ $old == "$base" || $old == "$target" ]] || fail "HEAD diferente da base prevista."
[[ $(git rev-parse "$target^") == "$previous_target" &&
   $(git rev-parse "$previous_target^") == "$candidate" &&
   $(git rev-parse "$candidate^") == "$base" &&
   $(git rev-parse "refs/remotes/origin/$branch") == "$target" ]] || fail "Destino divergente."
git diff --check "$base" "$target"
stage=$(mktemp -d "$HOME/.publish-$repo.XXXXXXXX")
active=0
recover(){ :; }
finish(){
    local rc=$?
    trap - EXIT
    if ((rc && active)); then
        echo "FALHA | Voltando ao código $old"
        if [[ $(git rev-parse HEAD) == "$target" ]] && git diff --quiet && git diff --cached --quiet; then
            if [[ -n $previous ]]; then git switch -q "$previous"; else git switch -q --detach "$old"; fi
            [[ $(git rev-parse HEAD) == "$old" ]] || fail "Revise o HEAD anterior."
            recover
            echo "CÓDIGO RESTAURADO | $old"
        else echo "ATENÇÃO | Mudança concorrente. Confira o clone." >&2; fi
    fi
    rm -rf -- "$stage"
    exit "$rc"
}
trap finish EXIT
activate(){
    clean
    [[ $(git rev-parse HEAD) == "$old" ]] || fail "HEAD mudou."
    if [[ $old != "$target" ]]; then
        umask 022
        git switch -q --detach "$target"
        active=1
        umask 077
    fi
    [[ $(git rev-parse HEAD) == "$target" ]] || fail "Checkout divergente."
}
https(){
    curl -fsS --proto '=https' --connect-timeout 6 --max-time 25 -H 'Cache-Control: no-cache' "https://$domain$1" -o "$stage/body"
}
composer=$HOME/.local/share/quati-tools/composer-2.10.3.phar
[[ -f $composer && -f .env && -f vendor/autoload.php ]] || fail "Verifique Composer e a instalação."
export APP_ENV=prod APP_DEBUG=0
unset QUATI_TEST_MYSQL_URL
install_deps(){
    php8.3 "$composer" install --no-interaction --prefer-dist --no-progress --no-plugins --no-scripts --optimize-autoloader "$@"
}
warm(){
    php8.3 bin/console cache:clear --env=prod --no-debug
    php8.3 bin/console cache:warmup --env=prod --no-debug
}
recover(){
    install_deps "${options[@]}"
    warm
    echo "Migração aditiva preservada."
}
options=()
[[ -f vendor/bin/phpunit ]] || options+=(--no-dev)
mkdir "$stage/test"
git archive "$target" | tar -x -C "$stage/test"
(
    cd "$stage/test"
    unset APP_ENV APP_DEBUG GOOGLE_ENABLED GOOGLE_CLIENT_ID GOOGLE_CLIENT_SECRET
    install_deps
    php8.3 tests/google-token.php
    php8.3 vendor/bin/phpunit --no-progress
)
echo "OK | Testes isolados"
# Pré-verificação e backup em diretório privado, sem URL/senha na linha de comando.
export PUBLISH_TMP=$stage
php8.3 <<'PHP'
<?php
require 'vendor/autoload.php';
require 'config/environment.php';
$db = App\Service\DatabaseFactory::connect($_SERVER['DATABASE_URL']);
$p = $db->getParams();
if ($db->fetchOne('SELECT DATABASE()') !== 'goootech_quati' || !in_array($p['host'] ?? 'localhost', ['localhost','127.0.0.1'],true)) exit(1);
$cfg = "[client]\n";
foreach (['host'=>'host','user'=>'user','password'=>'password','port'=>'port'] as $key=>$field) {
    if (isset($p[$key])) $cfg .= $field.'="'.addcslashes((string)$p[$key],"\\\"\r\n")."\"\n";
}
$d = getenv('PUBLISH_TMP');
if (!file_put_contents($d.'/client.cnf',$cfg)) exit(1);
$done = (bool)$db->fetchOne("SELECT COUNT(*) FROM doctrine_migration_versions WHERE version = ?", ['QuatiMigrations\\Version20261228000100']);
$col = (bool)$db->fetchOne("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='google_lookup'");
if ($done !== $col) exit(1);
if (rtrim($_SERVER['APP_ORIGIN'], '/') !== 'https://quati.goootech.net') exit(1);
if (!$done && !touch($d.'/migrate')) exit(1);
PHP
if [[ -f $stage/migrate ]]; then
    backups=$HOME/web/quati.goootech.net/private
    [[ -d $backups && $(realpath "$backups") == "$backups" ]] || fail "Raiz de backup indisponível."
    backup=$(mktemp "$backups/quati-google-XXXXXXXX.sql.gz")
    mariadb-dump --defaults-extra-file="$stage/client.cnf" --single-transaction --skip-lock-tables --no-tablespaces --quick goootech_quati | gzip > "$backup"
    gzip -t "$backup"
    echo "BACKUP | $backup"
    # Somente a nova migration, usando a cópia testada antes de trocar o código ativo.
    [[ ! -f .env.local.php ]] || fail 'Ambiente compilado. Verifique antes de migrar.'
    cp .env "$stage/test/.env"
    if [[ -f .env.local ]]; then cp .env.local "$stage/test/.env.local"; fi
    (cd "$stage/test"; php8.3 -r 'require "vendor/autoload.php"; require "config/environment.php"; exit(App\Service\DatabaseFactory::connect($_SERVER["DATABASE_URL"])->fetchOne("SELECT DATABASE()") === "goootech_quati" ? 0 : 1);')
    (cd "$stage/test"; php8.3 bin/migrate migrations:execute 'QuatiMigrations\Version20261228000100' --up --no-interaction)
fi
rm -f -- "$stage/client.cnf"
php8.3 <<'PHP'
<?php
require 'vendor/autoload.php';
require 'config/environment.php';
$db = App\Service\DatabaseFactory::connect($_SERVER['DATABASE_URL']);
if (!$db->fetchOne("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND INDEX_NAME='uniq_users_google_lookup' AND NON_UNIQUE=0")) exit(1);
PHP
activate
install_deps "${options[@]}"
warm
php8.3 bin/console lint:container --env=prod --no-debug
php8.3 bin/console lint:twig frontend/templates --env=prod --no-debug
php8.3 bin/console router:match /google/retorno --method=GET --env=prod --no-debug
for attempt in 1 2 3 4; do
    https /saude
    if grep -Fq '0.2.0' "$stage/body"; then break; fi
    sleep 3
done
grep -Fq '0.2.0' "$stage/body"
for url in /entrar /cadastro; do
    https "$url"
    grep -Fq 'quati-version" content="0.2.0' "$stage/body"
    if grep -Fq '/google/iniciar' "$stage/body"; then echo "$url | Google habilitado"; else echo "$url | Google desligado"; fi
done
clean
[[ $(git rev-parse HEAD) == "$target" ]] || fail "HEAD mudou durante a verificação."
echo "PUBLICAÇÃO VERIFICADA | $repo | $target | HTTPS OK | Git limpo"
