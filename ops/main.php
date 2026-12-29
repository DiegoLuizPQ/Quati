<?php http_response_code(404); exit; __halt_compiler();
# Quati 0.2.2 | Ativar a main já aprovada e encerrar branches.
# Padrão Muse: um comando SSH sem upload, com continuações curtas. O lançador busca o commit imutável, confere
# o SHA-256 deste arquivo inteiro e executa o Bash da linha 2 em systemd-run
# como goootech. Não executar via PHP. Verificar o journal e o retorno.
set -Eeuo pipefail
umask 077
export HOME=/home/goootech LC_ALL=C GIT_TERMINAL_PROMPT=0 GIT_NO_REPLACE_OBJECTS=1
export GIT_SSH_COMMAND='ssh -o BatchMode=yes -o StrictHostKeyChecking=yes'
root=$HOME/web/quati.goootech.net/public_html
domain=quati.goootech.net
previous=9e044ae386966741e4c5aba23e848861adb1b259
revision=5b71d826cb23bcaf14eff49d4c46e3d61cedb8ff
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

# A lista NUL preserva espaços. Nunca usar worktree remove, unlock ou reset.
# Prévia exata e cópia privada antes de podar apenas os registros ausentes.
worktrees(){
    command -v python3 >/dev/null || fail "WORKTREE | Python 3 indisponivel"
    python3 -I - "$dir" "$1" <<'PY'
import os, shutil, subprocess as sp, sys
from pathlib import Path

out, phase = Path(sys.argv[1]), sys.argv[2]
root = Path.cwd()
registry = root / '.git' / 'worktrees'
first = phase == 'antes'
def need(ok, msg):
    if not ok:
        sys.exit('ERRO | WORKTREE | ' + msg)
def git(*args):
    p = sp.run(['git','--no-optional-locks',*map(str,args)], stdout=sp.PIPE, stderr=sp.STDOUT)
    need(p.returncode == 0, 'consulta Git falhou: ' + ascii(os.fsdecode(p.stdout[:300])))
    return p.stdout
def exists(path):
    try:
        path.lstat()
    except FileNotFoundError:
        return False
    return True
def inventory():
    return git('worktree','list','--porcelain','-z','--expire=now')
def fields(block):
    return dict(os.fsdecode(x).partition(' ')[::2] for x in block.split(b'\0'))
def preview():
    return git('worktree','prune','--dry-run','--verbose','--expire=now')
def inspect(report=False):
    data = inventory()
    (out / ('worktrees-' + phase + '.nul')).write_bytes(data)
    rows = [fields(block) for block in data.split(b'\0\0') if block]
    need(rows and rows[0].get('worktree') == str(root), 'raiz divergente')
    if report:
        print('WORKTREES ANTES | total=' + str(len(rows)), flush=True)
        for row in rows:
            print('WORKTREE |', ascii(row.get('worktree')), '|', row.get('HEAD','?'),
                  '|', ascii(row.get('branch','detached')),
                  '|', ','.join(k for k in ('locked','prunable','bare') if k in row) or 'registrada', flush=True)
    admins = {}
    if exists(registry):
        need(registry.is_dir() and not registry.is_symlink(), 'registro invalido')
        for admin in registry.iterdir():
            need(admin.is_dir() and not admin.is_symlink(), 'entrada invalida ' + ascii(admin.name))
            meta = admin / 'gitdir'
            need(meta.is_file() and not meta.is_symlink(), 'gitdir invalido ' + ascii(admin.name))
            loc = Path(os.fsdecode(meta.read_bytes().rstrip(b'\n')))
            need(loc.is_absolute() and loc.name == '.git' and loc.parent not in admins,
                 'destino ambiguo ' + ascii(loc))
            admins[loc.parent] = admin
    stale = {}
    for row in rows[1:]:
        path = Path(row['worktree'])
        label = ascii(str(path)) + ' | ' + ascii(row.get('branch','detached'))
        admin = admins.pop(path, None)
        need(admin and 'HEAD' in row and 'bare' not in row, 'registro inconsistente: ' + label)
        need('locked' not in row and not exists(admin/'locked'), 'bloqueada, preservada: ' + label)
        busy = ('MERGE_HEAD','rebase-apply','rebase-merge','CHERRY_PICK_HEAD','REVERT_HEAD',
                'sequencer','BISECT_START','BISECT_LOG','index.lock','HEAD.lock','AUTO_MERGE')
        need(not any(exists(admin/k) for k in busy), 'operacao pendente: ' + label)
        need(path.resolve() == path, 'link ou caminho ambiguo: ' + label)
        if exists(path):
            need('prunable' not in row and (path/'.git').is_file() and not (path/'.git').is_symlink(),
                 'diretorio existente com vinculo incompleto: ' + label)
            need(git('-C',path,'rev-parse','--absolute-git-dir').rstrip(b'\n') == os.fsencode(admin),
                 'vinculo divergente: ' + label)
            need('detached' in row and 'branch' not in row, 'branch em uso, preservada: ' + label)
            need(not git('-C',path,'status','--porcelain','-uall'), 'alteracoes locais, preservada: ' + label)
            if report:
                print('WORKTREE | detached limpa preservada |', ascii(str(path)), flush=True)
            continue
        need(first and 'prunable' in row, 'ausente sem autorizacao de prune: ' + label)
        need((admin/'index').is_file() and not (admin/'index').is_symlink(),
             'indice ausente ou invalido: ' + label)
        staged = sp.run(['git','--no-optional-locks','--git-dir='+str(admin),'--work-tree='+str(root),
                         'diff','--no-ext-diff','--quiet','--cached','HEAD','--'])
        need(staged.returncode == 0, 'indice divergente ou com alteracoes: ' + label)
        stale[admin] = path
    need(not admins, 'registros ocultos ou incompletos: ' + ascii(list(admins)))
    plan = preview()
    expected = [b'Removing worktrees/' + os.fsencode(a.name) +
                b': gitdir file points to non-existent location' for a in stale]
    need(sorted(plan.splitlines()) == sorted(expected), 'previa do prune inesperada: ' + ascii(plan))
    return data, stale, plan
data, stale, plan = inspect(first)
if stale:
    saved = out / 'metadados-worktrees'
    saved.mkdir(mode=0o700)
    for admin, path in stale.items():
        shutil.copytree(admin, saved/admin.name, symlinks=True)
        print('WORKTREE | registro obsoleto |', ascii(str(path)), flush=True)
    print('BACKUP_WORKTREES=' + str(saved), flush=True)
    need(inspect() == (data,stale,plan), 'inventario mudou antes do prune')
    result = git('worktree','prune','--verbose','--expire=now')
    need(sorted(result.splitlines()) == sorted(plan.splitlines()), 'prune divergente')
    need(all(not exists(a) for a in stale) and not preview(), 'prune incompleto')
if first:
    print('WORKTREES | registros obsoletos removidos=' + str(len(stale)), flush=True)
else:
    print('WORKTREES OK | ' + phase, flush=True)
PY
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
echo "HEAD_INICIAL=$old"
[[ $old == "$previous" || $old == "$revision" || $old == "$target" ]] || fail "HEAD inesperado"
dir=$(mktemp -d "$HOME/.muse-quati-022.XXXXXXXX")
echo "INVENTARIO=$dir"
echo "LOCAIS ANTES"
git for-each-ref --format='%(objectname) %(refname)' refs/heads/ | tee "$dir/locais"
echo "GITHUB ANTES"
git ls-remote --heads origin | sort -k2 | tee "$dir/remotas"
only="$target"$'\t'"$main"
grep -Fxq "$only" "$dir/remotas" || fail "Main remota divergente"
# Aceita também a repetição após uma limpeza já concluída.
lease=()
drop=()
while read -r oid ref; do
    [[ $ref != "$main" ]] || continue
    # Cada exclusão exige correspondência de nome e commit no inventário aprovado.
    case "$ref@$oid" in
        refs/heads/feature/google-com-2fa@cc174ea05d4d99cd793440d9755325b8e191888b) ;;
        refs/heads/feature/google-em-destaque@6f68618183f8f3c7eb927a986ef580ee28b9a7bd) ;;
        refs/heads/feature/google-navegador-confiavel@9e044ae386966741e4c5aba23e848861adb1b259) ;;
        refs/heads/feature/quati-ajustes-conta@84bed5bab8ac6d7bb24c5e287394d0aa88042090) ;;
        refs/heads/feature/quati-auth-sequencial@b937ad185d6fefb471d8d1fa2cac592948c21960) ;;
        refs/heads/feature/quati-casaplanejada-sso@122dc70bae67889cf3e91b9decbb7ab60aabdd04) ;;
        refs/heads/feature/quati-conta-visual-limpo@bbed294285bb0c5910a8bf394c9f34fa846e8e4e) ;;
        refs/heads/feature/quati-emails-transacionais@374a8f9271284b026e7e3b28835f1be5b91028f8) ;;
        refs/heads/feature/quati-identity-foundation@12388f45b5d5753e43d269f72dacae7c6237dcdc) ;;
        refs/heads/feature/quati-marca-goootech@6ad4a051f38107b9bab7abd739f073381904c7fd) ;;
        refs/heads/feature/quati-mutum-cancelamento-mfa@8b35a1f5fbe1cb04aabe44aae24d146b4eaf1175) ;;
        refs/heads/feature/quati-perfil-central-mutum@aee5f6baf36012b1742e71a6ef8299c6fe4ace46) ;;
        refs/heads/feature/quati-perfil-padronizado@360d6ddf3551b64141276ae52c56882cdcc623ff) ;;
        refs/heads/feature/quati-renovacao-oidc-sessoes@922e098306f6da76d16aa1b251be7b5307084ae7) ;;
        refs/heads/feature/quati-sso-oficial-automatico@c94b2503e0e8cb0544370b3fc5cd9d9dcf9cff87) ;;
        refs/heads/feature/quati-transicao-testes-limpos@adf232133ae8b5c650bc739ab2df0dee12417a09) ;;
        refs/heads/fix/quati-loading-foto@50d7f2f0b657d35a37f9a399d88e7f0dec21fd2e) ;;
        refs/heads/fix/quati-oidc-retorno-mutum@cf5aaa42dc4c527fa5d58cc0daeb7ff50bbb8892) ;;
        refs/heads/fix/quati-responsividade-navegacao-mobile@cd15354993c4f7d493ecc687597e68e4784789c6) ;;
        refs/heads/fix/quati-seguranca@1cf4906e31a931a728362d24b540b81550a5c338) ;;
        refs/heads/research/quati-refresh-mutum@0f33ccf3c718c4f747abbe56514756f9b8f4d044) ;;
        *) fail "GitHub mudou desde o inventario: $ref $oid" ;;
    esac
    lease+=("--force-with-lease=$ref:$oid")
    drop+=(":$ref")
done < "$dir/remotas"

[[ ${#drop[@]} == 21 || ${#drop[@]} == 0 ]] || fail "Inventario parcial"
echo "BRANCHES REMOTAS PARA EXCLUIR=${#drop[@]}"
git fetch --no-auto-maintenance --no-tags --no-prune --no-recurse-submodules origin "$main:$tracking"
[[ $(git rev-parse "$tracking") == "$target" ]] || fail "Fetch divergente"
[[ $(git rev-list --parents -1 "$revision") == "$revision $previous" ]] || fail "Base da revisao"
[[ $(git rev-list --parents -1 "$target") == "$target $revision" ]] || fail "Commit pai"
[[ $(git diff --no-renames --name-status "$revision" "$target") == $'M\tops/main.php' ]] || fail "Revisao fora do script"
[[ $(git diff --no-renames --name-status "$previous" "$target") == $'A\tops/main.php' ]] || fail "Mudanca fora do script"
git diff --check "$previous" "$target"
while read -r oid ref; do
    case "$ref" in
        refs/heads/main) continue ;;
        refs/heads/research/quati-refresh-mutum) echo "DESCARTE AUTORIZADO | $ref | $oid" ;;
        *) git merge-base --is-ancestor "$oid" "$target" || fail "Branch remota fora da main: $ref"
           echo "MESCLADA | $ref" ;;
    esac
done < "$dir/remotas"
worktrees antes
worktrees pre-checkout
[[ $(git rev-parse HEAD) == "$old" ]] || fail "HEAD mudou"
clean
# Evitar checkout intermediário da antiga versão de main.
umask 022
if [[ $(git branch --show-current) == main ]]; then
    git merge --ff-only --no-edit "$target"
else
    if git show-ref --verify --quiet "$main"; then
        prior=$(git rev-parse "$main")
        git merge-base --is-ancestor "$prior" "$target" || fail "Main local divergente"
        git update-ref -m 'Quati 0.2.2 main' "$main" "$target" "$prior"
    else
        git branch main "$target"
    fi
    git switch main
fi
umask 077
if ! git branch --set-upstream-to=origin/main main; then
    # Um clone --single-branch pode rastrear apenas a antiga feature.
    git remote set-branches --add origin main
    git branch --set-upstream-to=origin/main main
fi
check
git cat-file blob "$target:ops/main.php" | cmp -s - ops/main.php || fail "Script no disco"
php8.3 -l ops/main.php
echo "c34f91022ea13369533d95c44409cdede4a55507ee40ce3c347cac96a85fd97d  ops/publicar.php" | sha256sum -c -
grep -Fq "const VERSION = '0.2.2';" backend/src/Release.php || fail "Versao Quati"
trap 'rm -f -- "$dir/body"' EXIT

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
web(){
    https /saude && grep -Fq '0.2.2' "$dir/body" || fail "Saude 0.2.2"
    echo "HTTPS OK | /saude | 0.2.2"
    for url in /entrar /cadastro; do
        verify_page "$url" || fail "$url | Versao, botao Google, divisor ou formulario"
        echo "HTTPS OK | $url | Google > ou > formulário"
    done
    https '/assets/app.css?v=0.2.2' && cmp -s "$dir/body" public/assets/app.css || fail "CSS divergente"
    echo "HTTPS OK | CSS 0.2.2"
    rm -f "$dir/body"
}
web
check
echo "MAIN ATIVA | $target"
# Descarte local autorizado, inclusive branches exclusivas, só se o ID ainda coincidir.
while read -r oid ref; do
    [[ $ref != "$main" ]] || continue
    if git merge-base --is-ancestor "$oid" "$target"; then
        echo "MESCLADA | $ref"
    else
        rc=$?
        [[ $rc == 1 ]] || fail "Historico local"
        echo "DESCARTE AUTORIZADO | $ref | $oid"
    fi
    echo "delete $ref $oid" >> "$dir/excluir"
done < "$dir/locais"
check
git ls-remote --heads origin | sort -k2 | cmp -s - "$dir/remotas" || fail "Inventario remoto mudou"
worktrees pre-push
if (( ${#drop[@]} )); then
    git push --atomic --no-follow-tags "${lease[@]}" origin "${drop[@]}" || fail "Limpeza remota recusada"
fi
echo "GITHUB DEPOIS"
git ls-remote --heads origin | tee "$dir/final"
[[ $(cat "$dir/final") == "$only" ]] || fail "GitHub divergente"
check
worktrees pre-exclusao-local
if [[ -s $dir/excluir ]]; then
    git update-ref --no-deref --stdin < "$dir/excluir"
fi
# Prune normal não vê refs antigas fora do refspec de um clone restrito.
git remote set-head origin main
git for-each-ref --format='%(objectname) %(refname)' refs/remotes/origin/ > "$dir/rastreamento"
while read -r oid ref; do
    [[ $ref != "$tracking" && $ref != refs/remotes/origin/HEAD ]] || continue
    git update-ref --no-deref -d "$ref" "$oid"
    echo "RASTREAMENTO OBSOLETO REMOVIDO | $ref"
done < "$dir/rastreamento"
git for-each-ref --format='%(refname)' refs/remotes/origin/ | sort > "$dir/rastreamento-final"
printf '%s\n' refs/remotes/origin/HEAD "$tracking" | cmp -s - "$dir/rastreamento-final" || fail "Rastreamento"
[[ $(git symbolic-ref refs/remotes/origin/HEAD) == "$tracking" ]] || fail "origin/HEAD"
echo "LOCAIS DEPOIS"
git show-ref --heads
[[ $(git for-each-ref --format='%(refname)' refs/heads/) == "$main" ]] || fail "Branches locais restantes"
git branch -r
worktrees final
git ls-remote --heads origin | cmp -s - "$dir/final" || fail "Main mudou"
web
check
unset GIT_CONFIG_COUNT GIT_CONFIG_KEY_0 GIT_CONFIG_VALUE_0
[[ $(git config --get-all remote.origin.url) == "$origin" ]] || fail "Origin alterado"
echo "ORIGIN PRESERVADO"
echo "BRANCH=main"
echo "HEAD=$target"
echo "SOMENTE MAIN | local e GitHub"

# CasaPlanejada: unicamente o ponteiro obsoleto. Nenhum checkout, push ou prune.
(
    casa=$HOME/web/casaplanejada.goootech.net/private/casaplanejada
    pinned=fe0b9d2b7e1753f1fa1d979933a59cb9304e7c6d
    stale=refs/remotes/origin/feature/inicio-planta-terreno
    cd "$casa"
    [[ $(pwd -P) == "$casa" && -d .git && ! -L .git ]] || fail "CasaPlanejada: destino"
    [[ $(git rev-parse --show-toplevel) == "$casa" ]] || fail "CasaPlanejada: raiz"
    exec 8>>.git/goootech-publish.lock
    flock -n 8 || fail "CasaPlanejada: publicador ocupado"
    exec 7>>../.casa-install.lock
    flock -n 7 || fail "CasaPlanejada: instalacao ocupada"
    repo=DiegoLuizPQ/CasaPlanejada.git
    case "$(git remote get-url --all origin)" in
        git@github.com:"$repo") host=github.com ;;
        ssh://git@ssh.github.com:443/"$repo") host=ssh.github.com ;;
        *) fail "CasaPlanejada: origem" ;;
    esac
    cfg=$(ssh -G "git@$host")
    grep -Exq 'hostname (github\.com|ssh\.github\.com)' <<< "$cfg" || fail "CasaPlanejada: SSH"
    target=$pinned
    check
    heads=$(git ls-remote --heads origin)
    [[ $heads == "$pinned"$'\t'"$main" ]] || fail "CasaPlanejada: GitHub divergiu, referencia preservada"
    if git show-ref --verify --quiet "$stale"; then
        [[ $(git for-each-ref --format='%(objectname):%(symref)' "$stale") == "$pinned:" ]] ||
            fail "CasaPlanejada: referencia diferente, preservada"
        git update-ref --no-deref -d "$stale" "$pinned"
        echo "CasaPlanejada | REMOVIDA | origin/feature/inicio-planta-terreno"
    else
        [[ $? == 1 ]] || fail "CasaPlanejada: consulta"
        echo "CasaPlanejada | referencia ja ausente"
    fi
    refs=$(git for-each-ref --format='%(refname)' "$stale")
    [[ -z $refs ]] || fail "CasaPlanejada: referencia ainda presente"
    check
    git branch -r
    echo "CasaPlanejada | main preservada | $pinned"
)
check
echo "PUBLICAÇÃO VERIFICADA | Quati | $target | HTTPS OK | Git limpo"
