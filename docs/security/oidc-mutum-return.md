# Retorno OIDC ao Mutum — Quati 0.1.30

Branch: `fix/quati-oidc-retorno-mutum`, criada da main `360d6dd` (0.1.29). Sem merge automático.

## Evidência e limites da investigação

O relato do servidor comprova aprovação e consumo do handoff. Não comprova recuperação do estado nativo nem conclusão de `Source::completeAuth()`. A revogação registrada após o usuário sair não é uma causa comprovada.

Reprodução local com o provedor SimpleSAMLphp real, PHP 8.3 e `APP_ENV=prod`: os três testes anteriores passaram; um novo cliente confidencial com callback HTTPS em outro host não retornou ao produto. A CSP da página de POST permitia somente `form-action 'self'`. O navegador aplica essa restrição também ao destino externo da cadeia de redirecionamentos iniciada pelo formulário. Os testes anteriores mantinham o callback no mesmo host e não revelavam o bloqueio. O cenário passa com a origem registrada incluída somente na resposta de retorno daquela autorização.

Essa reprodução identifica um defeito real de retorno entre hosts, mas não reproduz por si só a mensagem 400 específica do servidor. O `catch (Throwable)` antigo apagava a informação necessária para distinguir `NoState`, erro de estágio, falha de sessão e falha posterior à autenticação. Confirmar a causa desse 400 exige iniciar uma nova transação no Mutum e consultar os novos registros. Não atribuir automaticamente a cookies, expiração ou revogação.

## Comportamento conferido no runtime instalado

- `State::saveState()` serializa o estado na sessão SimpleSAMLphp e guarda o estágio. A opção `rawId=true` retorna somente o ID; o comportamento padrão pode acrescentar uma URL de reinício.
- `State::loadState()` lê e confere o estágio, mas não consome o estado. Com ID composto, a ausência ou o estágio incorreto pode provocar um redirecionamento à URL de reinício. O adaptador agora extrai e valida o ID nativo e usa `allowMissing=true`; ausência vira falha explícita e segura.
- `Source::completeAuth()` apaga o estado nativo e chama `LoginCompletedHandler`. O handler grava a autenticação e pode encerrar PHP com um redirecionamento. Não existe retorno normal garantido para executar um commit depois desse método.
- Com `store.type=phpsession`, o handler efetivo é `SessionHandlerPHP`, que usa `session.phpsession.cookiename` (`__Host-quati_op_php`) e o diretório privado configurado. A configuração `session.cookie.name` não implica que um segundo cookie OP precise existir nesse modo.
- A sessão Symfony do portal, o cookie do handoff e a sessão do provedor têm papéis distintos. O login convencional não foi substituído.

Fontes conferidas: `Auth/State.php`, `Auth/Source.php`, `Auth/Simple.php`, `Session.php`, `SessionHandlerPHP.php` e `Utils/HTTP.php` do SimpleSAMLphp instalado; autenticação, autorização e filtros do módulo OIDC instalado. As versões efetivamente instaladas são reportadas pelo diagnóstico, sem consulta de segredos.

## Transação e proteção contra replay

O consumo continua sendo uma atualização condicional atômica dentro de uma transação. Ela revalida expiração, usuário, versão, CPF e sessão revogável. O callback de restauração e validação do estado nativo executa antes do commit. Se ele falhar, inclusive por ausência da sessão OP, o rollback desfaz `consumed_at`. O ticket continua sujeito ao prazo original e a todos os vínculos existentes; não há extensão de validade.

O estado precisa corresponder à fonte `quati-portal` e ao handler esperado. Depois do commit, `completeAuth()` executa fora da transação, pois pode encerrar PHP. Se essa etapa falhar, o ticket **permanece consumido**: torná-lo reutilizável permitiria repetir uma autenticação parcialmente concluída. Nesse caso, iniciar novamente pelo produto.

Dois processos concorrentes usando o mesmo handoff não podem ambos concluir. O teste PHP abre conexões independentes, sincroniza a largada e verifica um único vencedor. Permanecem as verificações de origem, CSRF no consentimento, cookie de navegador, PKCE S256, cliente/callback registrado e validade/revogação dos artefatos.

## Política de retorno e diagnóstico

A CSP acrescenta somente a origem HTTPS do cliente obtido do registro validado e cifrado daquela transação. O atributo interno da resposta não vem de query/form. Páginas de conta, login e consentimento inicial continuam com `form-action 'self'`. Não se permite wildcard nem se amplia `trusted.url.domains`.

`OidcDiagnostics` registra eventos assinados no diário privado já existente, com referência HMAC de correlação, etapa, resultado, classe e localização do erro e indicadores booleanos de presença de cookies/estado. Não registra mensagens de exceção, stack traces com argumentos, request/ticket/estado brutos, cookies, senhas, CPF ou e-mail. O retorno público mostra somente uma referência. Falha do diagnóstico não deve substituir o erro original por outro erro.

Etapas: `state_saved`, `origin`, `ticket_validation`, `state_load`, `state_validation`, `ticket_committed`, `auth_complete`. `auth_complete: started` indica a chamada ao handler, não comprova emissão de código ou criação da sessão do produto.

## Operação

Esta versão não tem migração nova nem alteração de configuração do SimpleSAMLphp. O servidor deve já ter recebido a migração da 0.1.29. Não executar novamente o instalador do banco OIDC nem gerar chaves. Executar `php8.3 bin/install-oidc` para copiar o módulo corrigido ao runtime. O procedimento não substitui chaves, não recria bancos nem apaga sessões.

Diagnóstico de somente leitura:

```bash
sudo -u goootech -H bash <<'BASH'
set -Eeuo pipefail
cd /home/goootech/web/quati.goootech.net/public_html
php8.3 bin/diagnose-oidc --events
BASH
```

Ele consulta configuração, versões, correspondência entre módulo fonte/runtime, permissões e os últimos cinco handoffs por indicadores; `--events` acrescenta até vinte eventos OIDC seguros. Não inicializa sessão SimpleSAMLphp, não consulta valores de chaves nem imprime identificadores de usuário. A configuração CLI não comprova o PHP-FPM nem o recebimento real dos cookies.

Após atualizar, iniciar novamente pelo Mutum. Autorizar e conferir callback, sessão do produto e `/app`. Não reutilizar uma aba antiga com ticket consumido. Se falhar, executar o diagnóstico acima e compartilhar apenas essa saída. Até essa validação, não declarar resolvido o 400 específico do ambiente real. Não há alteração no código do Mutum nesta entrega.
