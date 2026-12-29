<?php http_response_code(404); exit; __halt_compiler();
# O lançador confere o SHA-256 do arquivo inteiro e executa a partir da segunda linha.
set +x
set -Eeuo pipefail
umask 077
export HOME=/home/goootech GIT_TERMINAL_PROMPT=0 GIT_NO_REPLACE_OBJECTS=1
export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes'
repo=Quati
branch=feature/menu-quati-compartilhado
base=071b0b92f60bcfa9ac7c83a531a11005ae3b38fe
root=$HOME/web/quati.goootech.net/public_html
domain=quati.goootech.net
target=${1:?Informe o commit aprovado}
fail(){ echo "INTERROMPIDO | $*" >&2; exit 1; }
[[ $(id -un) == goootech && $target =~ ^[0-9a-f]{40}$ ]] || fail "Usuário ou commit incorreto."
cd "$root"
[[ $(pwd -P) == "$root" && $(git rev-parse --show-toplevel) == "$root" && -d .git && ! -L .git ]] || fail "Clone incorreto."
original=$(git config --get-all remote.origin.url)
url=git@github.com:DiegoLuizPQ/$repo.git
case "$original" in
    "$url") ;;
    ssh://git@ssh.github.com:443/DiegoLuizPQ/"$repo".git) url=$original ;;
    git@github-goootech:DiegoLuizPQ/"$repo".git|git@github-quati:DiegoLuizPQ/Quati.git)
        [[ $original == *"/$repo.git" ]] || fail Origem
        export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0="url.$url.insteadOf" GIT_CONFIG_VALUE_0="$original" ;;
    *) fail "Origem incorreta." ;;
esac
[[ $(git remote get-url --all origin) == "$url" ]] || fail URL
host=github.com
[[ $url != ssh:* ]] || host=ssh.github.com
cfg=$(ssh -G "git@$host")
grep -Exq 'hostname (github\.com|ssh\.github\.com)' <<< "$cfg" || fail SSH
echo "Destino efetivo | $url"
exec 9>>.git/goootech-publish.lock
flock -n 9 || fail "Outro publicador está ativo."
clean(){
    local changes
    changes=$(git status --porcelain --untracked-files=normal) || fail "Falha ao consultar o Git."
    [[ -z $changes ]] || fail "Há arquivos locais. Preservados."
    for op in rebase-apply rebase-merge MERGE_HEAD CHERRY_PICK_HEAD REVERT_HEAD sequencer index.lock; do
        [[ ! -e .git/$op ]] || fail "Operação Git pendente."
    done
}
clean
old=$(git rev-parse HEAD)
previous=$(git branch --show-current)
echo "INÍCIO | $repo | $old | ${previous:-destacado}"
[[ $old == "$base" || $old == "$target" ]] || fail "HEAD diferente da base prevista."
ref=refs/heads/$branch
[[ $(git ls-remote --exit-code origin "$ref") == "$target"$'\t'"$ref" ]] || fail "Branch divergente"
git fetch --no-auto-maintenance --no-tags --no-prune origin "$ref:refs/remotes/origin/$branch"
[[ $(git rev-parse "$target^") == "$base" &&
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
    local code
    code=$(curl -qfsS --proto '=https' --connect-timeout 6 --max-time 25 -H 'Cache-Control: no-cache' "https://$domain$1" -o "$stage/body" -w '%{http_code}') || return 1
    [[ $code == 200 ]]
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
sourcePath=oidc/modules/quati/src/Continuity.php
runtime=$root/oidc/vendor/simplesamlphp/simplesamlphp/modules/quati/src/Continuity.php
[[ -f $runtime && $(realpath "$runtime") == "$runtime" ]] || fail "Confira o módulo instalado"
git show "$base:$sourcePath" > "$stage/base"
git show "$target:$sourcePath" > "$stage/new"
cmp -s "$runtime" "$stage/base" || cmp -s "$runtime" "$stage/new" || fail "Runtime fora das versões conhecidas"
cp -p "$runtime" "$stage/before"
swap_module(){
    local temp
    temp=$(mktemp "$(dirname "$runtime")/.portal-XXXXXXXX")
    cat "$1" > "$temp"
    chmod --reference="$runtime" "$temp"
    cmp "$temp" "$1"
    cmp "$runtime" "$2"
    mv -T "$temp" "$runtime"
}
recover(){
    if ! cmp -s "$runtime" "$stage/before"; then swap_module "$stage/before" "$stage/new"; fi
    warm
}
# Esta versão não instala dependências na produção nem executa migrações.
git diff --quiet "$base" "$target" -- composer.json composer.lock migrations config ':(exclude)config/oidc-trusted-clients.php' || fail "Mudança fora do escopo."
mkdir "$stage/test"
git archive "$target" | tar -x -C "$stage/test"
(
    cd "$stage/test"
    unset APP_ENV APP_DEBUG GOOGLE_ENABLED GOOGLE_CLIENT_ID GOOGLE_CLIENT_SECRET
    php8.3 -l bin/portal.php
    php8.3 -l "$sourcePath"
    install_deps
    cmp frontend/styles/app.css public/assets/app.css
    php8.3 tests/google-button.php
    php8.3 tests/google-token.php
    php8.3 vendor/bin/phpunit --no-progress
)
echo "OK | Testes isolados do Quati 0.2.3"
activate
cmp "$sourcePath" "$stage/new"
if ! cmp -s "$runtime" "$stage/new"; then swap_module "$stage/new" "$stage/before"; fi
cmp "$runtime" "$sourcePath"
warm
php8.3 bin/console lint:container --env=prod --no-debug
php8.3 bin/console lint:twig frontend/templates --env=prod --no-debug
php8.3 bin/console router:match /google/retorno --method=GET --env=prod --no-debug
verify_page(){
    https "$1" || return 1
    BODY="$stage/body" PAGE="$1" php8.3 <<'PHP'
<?php
$html = file_get_contents(getenv('BODY'));
$order = [
    'name="quati-version" content="0.2.3"',
    '/assets/app.css?v=0.2.3',
    'class="button auth-google"',
    'href="/google/iniciar"',
    'Continuar com Google',
    'class="auth-divider">ou</p>',
    '<form method="post" action="'.getenv('PAGE').'"',
];
$start = 0;
foreach ($order as $needle) {
    $pos = strpos($html, $needle, $start);
    if ($pos === false || substr_count($html, $needle) !== 1) exit(1);
    $start = $pos + strlen($needle);
}
PHP
}
for attempt in 1 2 3 4; do
    if https /saude && grep -Fq '0.2.3' "$stage/body"; then break; fi
    if ((attempt == 4)); then fail "Saúde da versão 0.2.3"; fi
    sleep 3
done
for url in /entrar /cadastro; do
    verify_page "$url" || fail "$url | Versão, botão, divisor ou formulário divergente."
    echo "HTTPS OK | $url | Google > ou > formulário"
done
https '/assets/app.css?v=0.2.3' && cmp -s "$stage/body" public/assets/app.css || fail "CSS divergente."
echo "HTTPS OK | CSS 0.2.3"
for ext in html css js; do
    path=assets/conta-v1/menu.$ext
    https "/$path" && cmp "$stage/body" "public/$path" || fail "Componente $ext"
done
code=$(curl -qfsS --max-time 15 -H 'Origin: https://goootech.net' -D "$stage/headers" \
    "https://$domain/sso/presenca" -o "$stage/answer" -w '%{http_code}')
[[ $code == 200 && $(cat "$stage/answer") == 0 ]] || fail "Sinal de sessão"
tr -d '\r' < "$stage/headers" > "$stage/h"
grep -Fixq 'access-control-allow-origin: https://goootech.net' "$stage/h"
grep -Fixq 'access-control-allow-credentials: true' "$stage/h"
grep -Eiq '^cache-control:.*no-store' "$stage/h"
echo "HTTPS OK | conta-v1 | presença anônima sem perfil"
php8.3 bin/portal.php
php8.3 bin/check-oidc-trust
clean
[[ $(git rev-parse HEAD) == "$target" ]] || fail "HEAD mudou durante a verificação."
[[ $(git config --get-all remote.origin.url) == "$original" ]] || fail Origin
echo "ORIGIN PRESERVADO | HEAD=$target | sem merge"
echo "PUBLICAÇÃO VERIFICADA | $repo | $target | HTTPS OK | Git limpo"
