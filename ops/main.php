<?php http_response_code(404); exit; __halt_compiler();
# Quati 0.2.3 | Concluir o ciclo do README aprovado.
# Padrão Muse: um comando SSH sem upload, com continuações curtas. O lançador busca o commit imutável, confere
# o SHA-256 deste arquivo inteiro e executa o Bash da linha 2 em systemd-run
# como goootech. Não executar via PHP. Verificar o journal e o retorno.
set -Eeuo pipefail
umask 077
export HOME=/home/goootech LC_ALL=C GIT_TERMINAL_PROMPT=0 GIT_NO_REPLACE_OBJECTS=1
export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes'
root=$HOME/web/quati.goootech.net/public_html
domain=quati.goootech.net
base=6984057f238c82c8b9617b92bf88450fe680fc06
approved=e526fcc5f49d289927dafd5d443f2ef6eafd72c7
feature=docs/readme-portfolio
target=$1
main=refs/heads/main
tracking=refs/remotes/origin/main
repo=DiegoLuizPQ/Quati.git
fail(){ echo "ERRO | $*" >&2; exit 1; }
trap 'echo "ERRO | linha $LINENO" >&2' ERR
[[ $target =~ ^[a-f0-9]{40}$ && $(id -un) == goootech ]] || fail "Commit ou usuario"
cd "$root"
[[ $(pwd -P) == "$root" && $(git rev-parse --show-toplevel) == "$root" ]] || fail "Raiz do clone"
[[ -d .git && ! -L .git ]] || fail "Diretorio Git"
exec 9>>.git/goootech-publish.lock
flock -n 9 || fail "Outro publicador ativo"
for op in MERGE_HEAD rebase-apply rebase-merge CHERRY_PICK_HEAD REVERT_HEAD sequencer index.lock BISECT_START; do
    [[ ! -e .git/$op ]] || fail "Git ocupado: $op"
done
origin=$(git config --get-all remote.origin.url)
canonical=git@github.com:$repo
host=github.com
case "$origin" in
    "$canonical") ;;
    ssh://git@ssh.github.com:443/"$repo") canonical=$origin; host=ssh.github.com ;;
    git@github-goootech:"$repo"|git@github-quati:"$repo")
        export GIT_CONFIG_COUNT=1
        export GIT_CONFIG_KEY_0="url.$canonical.insteadOf"
        export GIT_CONFIG_VALUE_0="$origin" ;;
    *) fail "Origem divergente" ;;
esac
[[ $(git remote get-url --all origin) == "$canonical" ]] || fail "URL de leitura"
[[ $(git remote get-url --push --all origin) == "$canonical" ]] || fail "URL de escrita"
cfg=$(ssh -G "git@$host")
grep -Exq 'hostname (github\.com|ssh\.github\.com)' <<< "$cfg" || fail "Host SSH"
echo "Destino efetivo | $canonical"

# Não remover diretórios de trabalho nem podar registros de worktrees.
worktrees(){
    git worktree list --porcelain -z > "$dir/trees"
    python3 -I - "$dir/trees" <<'PY'
import os, pathlib, subprocess, sys
data = pathlib.Path(sys.argv[1]).read_bytes()
rows = [dict(os.fsdecode(field).partition(' ')[::2] for field in row.split(b'\0'))
        for row in data.split(b'\0\0') if row]
if not rows or rows[0].get('worktree') != os.getcwd():
    sys.exit('WORKTREE | raiz divergente')
for row in rows[1:]:
    path = pathlib.Path(row['worktree'])
    print('WORKTREE |', ascii(str(path)), '|', ascii(row.get('branch','detached')), flush=True)
    if ('detached' not in row or {'locked','prunable','branch','bare'} & row.keys()
            or not (path/'.git').is_file() or path.resolve() != path):
        sys.exit('WORKTREE | registro divergente preservado')
    if subprocess.check_output(['git','-C',str(path),'status','--porcelain','-uall']):
        sys.exit('WORKTREE | alterações preservadas')
PY
    echo "WORKTREES OK | $1"
}
clean(){
    local changes
    changes=$(git status --porcelain -uall) || fail Status
    [[ -z $changes ]] || fail "Clone com alteracoes"
}
check(){
    clean
    [[ $(git symbolic-ref HEAD) == "$main" ]] || fail "Branch atual"
    [[ $(git rev-parse HEAD) == "$target" && $(git rev-parse "$tracking") == "$target" ]] || fail "HEAD ou origin/main"
}
clean
old=$(git rev-parse HEAD)
initial=$(git branch --show-current)
echo "HEAD_INICIAL=$old | BRANCH_INICIAL=${initial:-detached}"
case "$initial" in main|"$feature"|"") ;; *) fail "Branch inesperada" ;; esac
[[ $old == "$approved" || $old == "$target" ]] || fail "HEAD fora da publicacao aprovada"
dir=$(mktemp -d "$HOME/.muse-q-docs-main.XXXXXXXX")
echo "INVENTARIO=$dir"
trap 'rm -f -- "$dir/response" "$dir/body" "$dir/h" "$dir/answer" "$dir/headers"' EXIT
[[ $(git rev-list --parents -1 "$target") == "$target $approved" ]] || fail "Pai da main"
[[ $(git rev-list --parents -1 "$approved") == "$approved $base" ]] || fail "Base publicada"
[[ $(git diff --no-renames --name-status "$approved" "$target") == $'M\tops/main.php' ]] || fail "Mudanca fora do script"
git diff --check "$approved" "$target"
[[ $(git ls-tree "$target" ops/main.php) == "100644 blob "* ]] || fail "Modo do script"
git merge-base --is-ancestor "$approved" "$target" || fail "README fora da main"
echo "README INTEGRADO | $approved"
[[ $(git symbolic-ref -q "$main" || :) == "" ]] || fail "Main simbolica"
heads(){ git for-each-ref --format='%(objectname) %(refname) %(symref)' refs/heads/; }
remote(){ git ls-remote --heads origin | sort -k2; }
echo "LOCAIS ANTES"
heads | tee "$dir/locais"
echo "GITHUB ANTES"
remote | tee "$dir/remotas"
only="$target"$'\t'"$main"
grep -Fxq "$only" "$dir/remotas" || fail "Main remota divergente"
delete_remote=0
while read -r oid ref; do
    [[ $ref != "$main" ]] || continue
    [[ $ref == "refs/heads/$feature" && $oid == "$approved" ]] || fail "Ref remota preservada: $ref $oid"
    delete_remote=1
done < "$dir/remotas"
prior=''
while read -r oid ref sym; do
    [[ -z $sym ]] || fail "Ref simbolica preservada: $ref"
    case "$ref" in
        "$main") [[ $oid == "$base" || $oid == "$approved" || $oid == "$target" ]] || fail "Main local divergente"
                 prior=$oid ;;
        "refs/heads/$feature")
            [[ $oid == "$approved" ]] || fail "Commit local divergente: $ref $oid"
            echo "delete $ref $oid" >> "$dir/excluir" ;;
        *) fail "Branch local preservada: $ref $oid" ;;
    esac
done < "$dir/locais"
git for-each-ref --format='%(objectname) %(refname) %(symref)' refs/remotes/origin/ > "$dir/tracking"
while read -r oid ref sym; do
    case "$ref" in
        refs/remotes/origin/HEAD) [[ $sym == "$tracking" ]] || fail "origin/HEAD divergente" ;;
        "$tracking") [[ -z $sym && ( $oid == "$base" || $oid == "$approved" || $oid == "$target" ) ]] || fail "origin/main divergente" ;;
        "refs/remotes/origin/$feature")
            [[ -z $sym && $oid == "$approved" ]] || fail "Rastreamento preservado: $ref $oid" ;;
        *) fail "Rastreamento inesperado: $ref" ;;
    esac
done < "$dir/tracking"
worktrees antes
git fetch --no-auto-maintenance --no-tags --no-prune --no-recurse-submodules origin "$main:$tracking"
[[ $(git rev-parse "$tracking") == "$target" ]] || fail "Fetch divergente"
verify_runtime(){
    sha256sum -c - <<'HASHES'
d0e97c0bb447defdc413d3e6a4403c8d51820fc5eae99e789f7d96ec4739128a  README.md
b442e693dcd707a534cced668ddcbebdb50cd558a72627924e7298b0a4b1b113  ops/readme.php
HASHES
    echo "bbcd17f36cb598865e190fab99b9339449a0f83feeab4e56de1c779544e5c99f  ops/publicar.php" | sha256sum -c -
    grep -Fq "const VERSION = '0.2.3';" backend/src/Release.php || fail "Versao"
    cmp oidc/modules/quati/src/Continuity.php oidc/vendor/simplesamlphp/simplesamlphp/modules/quati/src/Continuity.php || fail "Modulo instalado"
    php8.3 bin/check-oidc-trust > "$dir/oidc.json" || fail "Confianca OIDC"
    grep -Fq '"goootech-web"' "$dir/oidc.json" || fail "Cliente do portal"
    echo "OIDC OK | modulo e clientes"
}
https(){
    local code
    code=$(curl -qfsS --proto '=https' --connect-timeout 6 --max-time 25 \
        -H 'Cache-Control: no-cache' "https://$domain$1" -o "$dir/body" -w '%{http_code}') || return 1
    [[ $code == 200 ]]
}
verify_page(){
    https "$1" || return 1
    BODY="$dir/body" PAGE="$1" php8.3 <<'PHP'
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
web(){
    https /saude && grep -Fq '0.2.3' "$dir/body" || fail "Saude 0.2.3"
    echo "HTTPS OK | /saude | 0.2.3"
    for url in /entrar /cadastro; do
        verify_page "$url" || fail "$url | Versao, botao Google, divisor ou formulario"
        echo "HTTPS OK | $url | Google > ou > formulário"
    done
    https '/assets/app.css?v=0.2.3' && cmp -s "$dir/body" public/assets/app.css || fail "CSS divergente"
    echo "HTTPS OK | CSS 0.2.3"
for ext in html css js; do
    path=assets/conta-v1/menu.$ext
    https "/$path" && cmp "$dir/body" "public/$path" || fail "Componente $ext"
done
code=$(curl -qfsS --max-time 15 -H 'Origin: https://goootech.net' -D "$dir/headers" \
    "https://$domain/sso/presenca" -o "$dir/answer" -w '%{http_code}')
[[ $code == 200 && $(cat "$dir/answer") == 0 ]] || fail "Sinal de sessão"
tr -d '\r' < "$dir/headers" > "$dir/h"
grep -Fixq 'access-control-allow-origin: https://goootech.net' "$dir/h"
grep -Fixq 'access-control-allow-credentials: true' "$dir/h"
grep -Eiq '^cache-control:.*no-store' "$dir/h"
echo "HTTPS OK | conta-v1 | presença anônima sem perfil"
    rm -f "$dir/body"
}
verify_runtime
web
worktrees pre-checkout
[[ $(git rev-parse HEAD) == "$old" && $(git branch --show-current) == "$initial" ]] || fail "Checkout mudou"
heads | cmp - "$dir/locais" || fail "Inventario local mudou"
clean
umask 022
if [[ $initial == main ]]; then
    git merge --ff-only --no-edit "$target"
else
    if [[ -n $prior ]]; then
        git merge-base --is-ancestor "$prior" "$target" || fail "Historico divergente"
        git update-ref --no-deref -m 'Quati README main' "$main" "$target" "$prior"
    else
        git branch main "$target"
    fi
    git switch main
fi
umask 077
git branch --set-upstream-to=origin/main main
check
git cat-file blob "$target:ops/main.php" | cmp - ops/main.php
php8.3 -l ops/main.php
verify_runtime
web
check
echo "MAIN ATIVA | $target"
remote | cmp - "$dir/remotas" || fail "Inventario remoto mudou"
worktrees pre-push
heads > "$dir/ativos"
grep -v ' refs/heads/main ' "$dir/ativos" > "$dir/outros" || [[ $? == 1 ]]
grep -v ' refs/heads/main ' "$dir/locais" > "$dir/esperados" || [[ $? == 1 ]]
cmp "$dir/outros" "$dir/esperados" || fail "Branches locais mudaram"
check
git merge-base --is-ancestor "$approved" refs/heads/main || fail "Branch nao integrada"
[[ $(git ls-remote --exit-code origin "$main") == "$only" ]] || fail "Main remota mudou"
if ((delete_remote)); then
    ref=refs/heads/$feature
    git -c remote.origin.mirror=false push --atomic --no-follow-tags "--force-with-lease=$ref:$approved" origin ":$ref" || fail "Limpeza remota recusada"
    echo "REMOVIDA NO GITHUB | $feature | $approved"
fi
echo "GITHUB DEPOIS"
remote | tee "$dir/final"
[[ $(cat "$dir/final") == "$only" ]] || fail "GitHub divergente"
check
worktrees pre-exclusao-local
if [[ -s $dir/excluir ]]; then
    { echo "verify $main $target"; cat "$dir/excluir"; } | git update-ref --no-deref --stdin
    sed 's/^delete /REMOVIDA LOCAL | /' "$dir/excluir"
fi
git remote set-head origin main
ref=refs/remotes/origin/$feature
if git show-ref --verify --quiet "$ref"; then
    [[ $(git for-each-ref --format='%(objectname):%(symref)' "$ref") == "$approved:" ]] || fail "Rastreamento divergente"
    git update-ref --no-deref -d "$ref" "$approved"
fi
git for-each-ref --format='%(refname)' refs/remotes/origin/ | sort > "$dir/rastreamento-final"
printf '%s\n' refs/remotes/origin/HEAD "$tracking" | cmp -s - "$dir/rastreamento-final" || fail "Rastreamento"
[[ $(git symbolic-ref refs/remotes/origin/HEAD) == "$tracking" ]] || fail "origin/HEAD"
echo "LOCAIS DEPOIS"
git show-ref --heads
[[ $(git for-each-ref --format='%(refname)' refs/heads/) == "$main" ]] || fail "Branches locais restantes"
git branch -r
worktrees final
verify_runtime
git ls-remote --heads origin | cmp -s - "$dir/final" || fail "Main mudou"
web
check
unset GIT_CONFIG_COUNT GIT_CONFIG_KEY_0 GIT_CONFIG_VALUE_0
[[ $(git config --get-all remote.origin.url) == "$origin" ]] || fail "Origin alterado"
echo "ORIGIN PRESERVADO"
echo "BRANCH=main"
echo "HEAD=$target"
echo "SOMENTE MAIN | local e GitHub"

echo "PUBLICAÇÃO VERIFICADA | Quati | $target | HTTPS OK | Git limpo"
