<?php http_response_code(404); exit; __halt_compiler();
# O lançador confere o SHA-256 do arquivo inteiro e executa a partir da segunda linha.
set +x
set -Eeuo pipefail
umask 077
export HOME=/home/goootech GIT_TERMINAL_PROMPT=0 GIT_NO_REPLACE_OBJECTS=1
export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes'
repo=Quati
branch=feature/google-navegador-confiavel
base=6f68618183f8f3c7eb927a986ef580ee28b9a7bd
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
recover(){ warm; }
# Esta versão não instala dependências na produção nem executa migrações.
git diff --quiet "$base" "$target" -- composer.json composer.lock migrations config || fail "Mudança fora do escopo."
mkdir "$stage/test"
git archive "$target" | tar -x -C "$stage/test"
(
    cd "$stage/test"
    unset APP_ENV APP_DEBUG GOOGLE_ENABLED GOOGLE_CLIENT_ID GOOGLE_CLIENT_SECRET
    install_deps
    cmp frontend/styles/app.css public/assets/app.css
    php8.3 tests/google-button.php
    php8.3 tests/google-token.php
    php8.3 vendor/bin/phpunit --no-progress
)
echo "OK | Testes isolados do Quati 0.2.2"
activate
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
    'name="quati-version" content="0.2.2"',
    '/assets/app.css?v=0.2.2',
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
    if https /saude && grep -Fq '0.2.2' "$stage/body"; then break; fi
    if ((attempt == 4)); then fail "Saúde da versão 0.2.2"; fi
    sleep 3
done
for url in /entrar /cadastro; do
    verify_page "$url" || fail "$url | Versão, botão, divisor ou formulário divergente."
    echo "HTTPS OK | $url | Google > ou > formulário"
done
https '/assets/app.css?v=0.2.2' && cmp -s "$stage/body" public/assets/app.css || fail "CSS divergente."
echo "HTTPS OK | CSS 0.2.2"
clean
[[ $(git rev-parse HEAD) == "$target" ]] || fail "HEAD mudou durante a verificação."
echo "PUBLICAÇÃO VERIFICADA | $repo | $target | HTTPS OK | Git limpo"
