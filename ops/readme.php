<?php http_response_code(404); exit; __halt_compiler();
# O lançador confere o SHA-256 do arquivo inteiro e executa a partir da segunda linha.
set +x
set -Eeuo pipefail
umask 077
export HOME=/home/goootech GIT_TERMINAL_PROMPT=0 GIT_NO_REPLACE_OBJECTS=1
export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes'
repo=Quati
branch=docs/readme-portfolio
base=6984057f238c82c8b9617b92bf88450fe680fc06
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
[[ ($old == "$base" && $previous == main) || ($old == "$target" && -z $previous) ]] || fail "Checkout inesperado."
verify_main(){
    [[ $(git rev-parse refs/heads/main) == "$base" ]] || fail "Main local divergente."
    [[ $(git ls-remote --exit-code origin refs/heads/main) == "$base"$'\trefs/heads/main' ]] || fail "Main remota divergente."
}
verify_main
ref=refs/heads/$branch
[[ $(git ls-remote --exit-code origin "$ref") == "$target"$'\t'"$ref" ]] || fail "Branch divergente"
git fetch --no-recurse-submodules --no-auto-maintenance --no-tags --no-prune origin "$ref:refs/remotes/origin/$branch"
[[ $(git rev-parse "$target^") == "$base" &&
   $(git rev-parse "refs/remotes/origin/$branch") == "$target" ]] || fail "Destino divergente."
[[ $(git rev-list --parents -1 "$target") == "$target $base" ]] || fail "Historico divergente."
[[ $(git diff --no-renames --name-status "$base" "$target") == $'M\tREADME.md\nA\tops/readme.php' ]] || fail "Mudanca fora do escopo."
git diff --check "$base" "$target"
readme=d0e97c0bb447defdc413d3e6a4403c8d51820fc5eae99e789f7d96ec4739128a
git cat-file blob "$target:README.md" | sha256sum -c <(echo "$readme  -") || fail "README divergente."
[[ $(git ls-tree "$target" README.md ops/readme.php | grep -c '^100644 blob ') == 2 ]] || fail "Modo invalido."
stage=$(mktemp -d "$HOME/.publish-$repo.XXXXXXXX")
active=0
finish(){
    local rc=$?
    trap - EXIT
    if ((rc && active)); then
        echo "FALHA | Voltando ao código $old"
        if [[ $(git rev-parse HEAD) == "$target" && $(git rev-parse refs/heads/main) == "$base" && -z $(git branch --show-current) ]] && git diff --quiet && git diff --cached --quiet; then
            if [[ -n $previous ]]; then git switch -q "$previous"; else git switch -q --detach "$old"; fi
            [[ $(git rev-parse HEAD) == "$old" ]] || fail "Revise o HEAD anterior."
            echo "CÓDIGO RESTAURADO | $old"
        else echo "ATENÇÃO | Mudança concorrente. Confira o clone." >&2; fi
    fi
    rm -rf -- "$stage"
    exit "$rc"
}
trap finish EXIT
activate(){
    clean
    [[ $(git rev-parse HEAD) == "$old" && $(git branch --show-current) == "$previous" ]] || fail "HEAD mudou."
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
verify_site(){
    https /saude && grep -Fq '0.2.3' "$stage/body" || fail "Saude do Quati."
    echo "HTTPS OK | /saude | 0.2.3"
    local url ext path
    for url in /entrar /cadastro; do
        verify_page "$url" || fail "Pagina divergente: $url"
        echo "HTTPS OK | $url | Google > ou > formulário"
    done
    for ext in html css js; do
        path=assets/conta-v1/menu.$ext
        https "/$path" && cmp -s "$stage/body" "public/$path" || fail "Componente $ext"
    done
    echo "HTTPS OK | menu compartilhado"
}
verify_site
activate
echo "$readme  README.md" | sha256sum -c -
git cat-file blob "$target:ops/readme.php" | cmp - ops/readme.php
verify_site
clean
verify_main
[[ $(git ls-remote --exit-code origin "$ref") == "$target"$'\t'"$ref" ]] || fail "Branch mudou."
[[ $(git rev-parse HEAD) == "$target" && -z $(git branch --show-current) ]] || fail "Checkout final divergente."
[[ $(git config --get-all remote.origin.url) == "$original" ]] || fail "Origem mudou."
echo "README VERIFICADO | $branch | main preservada"
echo "HEAD=$target | detached"
echo "PUBLICAÇÃO VERIFICADA | $repo | $target | HTTPS OK | Git limpo"
