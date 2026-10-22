# Contrato Quati → Mutum: perfil central privado (0.1.32)

Quati é a fonte de nome, e-mail, CPF cadastrado e foto; Mutum mantém empresas e suas próprias permissões. Esta entrega altera somente o Quati. O Mutum ainda precisa implementar este contrato. Identidade sempre vinculada a `(iss, sub)`, nunca por CPF, e-mail ou nome.

## Cadastro e escopos

| Item | Valor autorizado |
| --- | --- |
| Issuer | `https://quati.goootech.net` |
| Cliente confidencial | `mutum-web` |
| Callback exato | `https://mutum.goootech.net/oidc/callback` |
| Fluxo | Authorization Code + PKCE S256; state e nonce obrigatórios |
| Escopos básicos | `openid email profile` |
| CPF, opcional e independente | `goootech:cpf` |
| Foto, opcional e independente | `goootech:avatar` |
| Autenticação da troca de código | Credencial confidencial atual; preferir `client_secret_basic` |
| Autenticação dos recursos | `Authorization: Bearer <access_token>` emitido para esse cliente e usuário |

O Mutum deverá solicitar `openid email profile goootech:cpf goootech:avatar` no início de uma nova autorização. Não basta acrescentar escopos no pedido ao token endpoint: o grant original precisa incluí-los. Tokens antigos sem os novos escopos continuam servindo ao login básico, mas recebem 403 nos recursos privados. Não trocar o segredo existente.

As permissões precisam coincidir em três lugares: solicitação do RP, registro OIDC e `config/oidc-trusted-clients.php`. A política administrativa só autoriza o Mutum inicialmente. Nome, domínio e parâmetros do navegador não autorizam outro cliente. Escopos privados solicitados por cliente fora da política falham mesmo que tenham sido indevidamente incluídos no seu registro OIDC. `prompt=consent` continua exigindo confirmação, inclusive para os novos escopos. Clientes externos mantêm consentimento explícito para nome/e-mail e não podem obter CPF/foto com estes escopos internos.

## Recursos consumidos exclusivamente pelo backend

| Recurso | URL fixa | Permissão |
| --- | --- | --- |
| CPF | `GET https://quati.goootech.net/oidc/module.php/quati/profile` | `goootech:cpf` |
| Foto | `GET https://quati.goootech.net/oidc/module.php/quati/avatar` | `goootech:avatar` |

Sem parâmetros de consulta, corpo, CPF, e-mail, ID ou seletor de usuário. O sujeito vem exclusivamente do token assinado. Não encaminhar cookies do portal, `Origin`, `Sec-Fetch-*` ou outros cabeçalhos do navegador. Não há CORS para estes recursos. Enviar somente o bearer pelo backend HTTPS, validando certificado/hostname e sem seguir redirecionamentos. Não usar o ID token como bearer. Não enviar tokens em URLs, HTML, cookies, localStorage, JavaScript, telemetria ou logs.

Exemplo de resposta de CPF (valores ilustrativos; não registrar o corpo):

```json
{
  "iss": "https://quati.goootech.net",
  "sub": "<identificador-estavel-da-conta>",
  "cpf": "<11-digitos-com-zero-inicial-preservado>",
  "cpf_verified": false
}
```

CPF é uma string; nunca número. Comparar `iss` e `sub` com a identidade validada no login antes de usar os dados. `cpf_verified` é sempre `false`: validação de dígitos e unicidade de cadastro não comprovam titularidade/documento. Não usar como prova de identidade documental ou chave de vinculação. Nome e e-mail continuam no `userinfo`; CPF e foto não são acrescentados ao `userinfo`, ID token ou access token. Os escopos nativos têm `claims: []`, evitando persistência de CPF ou pixels no provedor.

Foto presente: 200, `Content-Type: image/jpeg`, 384 × 384, até 1 MiB, somente pixels reprocessados. Foto ausente/removida: 404, `{"error":"avatar_not_found"}`. Exibir avatar alternativo. Não criar cópia pública. A rota `/conta/foto` é apenas do portal e não é o endpoint do produto.

O campo CPF é anulável por contrato. A política atual exige CPF para sessões elegíveis ao SSO: uma conta legada sem CPF precisa completar o cadastro no Quati; tokens vinculados a uma conta que perdeu essa elegibilidade retornam 401, sem liberar dados. O serializador também aceita ausência defensivamente (`cpf: null`, `cpf_verified: false`), sem inventar documento.

## Erros, revogação e cache

| Status | Resposta | Tratamento no Mutum |
| --- | --- | --- |
| 200 | JSON do perfil ou JPEG | Validar contrato; manter somente o necessário |
| 400 | `invalid_request` | Corrigir método, parâmetros ou cabeçalhos; não repetir em loop |
| 401 | `invalid_token` | Descartar acesso aos dados; iniciar nova autorização segura quando necessário |
| 403 | `insufficient_scope` | Conferir client/grant/política; não ampliar permissões automaticamente |
| 404 | `avatar_not_found` | Remover imagem anterior e usar avatar alternativo |
| 503 | `temporarily_unavailable` | Falha fechada; avatar alternativo e repetição limitada |

Todas as respostas destes recursos usam `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `Vary: Authorization`, `nosniff` e proteção contra incorporação cross-origin. Não há ETag, Last-Modified ou 304. Cada GET autorizado lê a foto atual cifrada do próprio usuário; troca e remoção aparecem no próximo GET. Condicionais não pulam autenticação/revogação.

No Mutum, criar uma rota própria de imagem protegida pela sessão local. O navegador pede essa rota sem token; o backend busca o JPEG no Quati e devolve apenas os pixels com `private, no-store`. Não redirecionar o navegador ao recurso Quati. Não armazenar arquivo público nem servir a última foto indefinidamente após 401/403/404. A estratégia inicial recomendada é buscar a cada pedido, sem cache de pixels. Se houver decisão posterior por cache, ele precisa ser privado, por `(iss, sub)`, com expiração curta e invalidação por mudança/remoção/revogação; isso não está implementado nesta entrega.

Tokens de acesso e bindings continuam limitados a aproximadamente cinco minutos, sem refresh grant habilitado. Quati valida assinatura RSA, tempo, issuer exato, audience/client registrado, token nativo persistido e revogação, escopos atuais, sujeito do binding, sessão central não revogada/não expirada e versão da conta. Desabilitar o cliente ou remover permissões também fecha o acesso. A autorização dos dados privados exige ainda cliente confidencial, callbacks registrados compatíveis e política administrativa atual. Essas verificações não concedem nem alteram permissões de empresas do Mutum.

O backend Mutum deverá guardar o access token de forma protegida e associada à sessão, com expiração. Em 401, não fazer loop servidor→login nem encaminhar HTML do Quati como imagem. Uma nova navegação segura pelo fluxo OIDC pode obter novo grant; sessão Quati válida permite SSO automático, mantendo MFA e políticas existentes. Revogação central protege novas chamadas; o Mutum continua responsável por verificar/encerrar sua sessão local conforme sua política.

## Configuração administrativa e implantação

Sem migração, troca de chaves, `.env`, credencial ou regravação de CPF/fotos. Necessário acrescentar somente os dois escopos no cadastro existente de `mutum-web`:

```bash
php8.3 bin/authorize-mutum-profile --check
php8.3 bin/authorize-mutum-profile --apply
php8.3 bin/check-oidc-trust
```

`--check` faz SELECT, sem modificar registros. `--apply` é explícito, transacional, idempotente e compara os campos revisados antes do UPDATE; muda exclusivamente `scopes` desse cliente. Não seleciona nem reescreve o segredo; preserva callbacks, habilitação, validade, auth source e outros clientes. Recusa cliente público, desabilitado, expirado, auth source diferente ou cadastro incompatível. Não cria cliente/banco nem roda instalador de esquema. Reinstalar apenas o módulo adaptador com `bin/install-oidc`.

Para atualizar a nota do 1Password, registrar os dois escopos e endpoints sem substituir os segredos atuais. Visualizar a política versionada, sem imprimir credenciais:

```bash
sed -n '1,100p' config/oidc-trusted-clients.php
```

O JSON de `--check` também é sanitizado e não contém o segredo. Conferir no Mutum quais variáveis existentes configuram escopos; este repositório não presume seus nomes nem altera a configuração dele.

## Finalidade e privacidade

Finalidade do CPF: identificação cadastral da pessoa no gerenciamento de empresas, sem comprovação documental. Foto: apresentação da pessoa autenticada. Coleta e edição permanecem centralizadas no Quati; Mutum não deve criar outra fonte de edição para esses dados. Solicitar apenas os escopos necessários, limitar acesso de operadores, não registrar corpos/headers de autenticação e não copiar documentos para relatórios, erros ou URLs. Evitar retenção de CPF se puder ser consultado sob demanda; se precisar persistir, definir proteção, finalidade, acesso e descarte. Base legal, prazos e papéis dos responsáveis pelo tratamento continuam como decisões operacionais a formalizar antes do uso com clientes reais.

## Navegação

`Gerenciar empresas` aponta exatamente para `https://mutum.goootech.net/entrar`, sem dados pessoais/parâmetros. Ícone de organização, navegação arredondada e foco/hover visíveis; atalho também no celular. Não altera permissões Mutum.

Uma otimização futura no Mutum é fazer `/entrar` verificar sua própria sessão e responder 303 para `/app` se ela continuar válida; caso contrário, iniciar o OIDC atual. O destino deve ser fixo ou validado localmente. Isso depende de alteração no Mutum e não foi presumido aqui.

## Referências e validação

- Bearer por Authorization/HTTPS e proteção contra divulgação: https://www.rfc-editor.org/rfc/rfc6750.html
- Identidade por iss/sub, validação do sub no UserInfo: https://openid.net/specs/openid-connect-core-1_0.html
- Revisados no runtime instalado: `ModuleConfig::OPTION_AUTH_CUSTOM_SCOPES`, `ScopeRepository`, `ResourceServer`, `BearerTokenValidator`, entidades/repositórios nativos e adapter Quati. CPF não entra no mapa de claims nativo.

Regressão deve usar `npm test` (cópia privada com bancos, clientes, fotos e chaves sintéticos) e PHPUnit com SQLite temporário ou MySQL descartável autorizado. Nunca apontar testes para os bancos de produção.
