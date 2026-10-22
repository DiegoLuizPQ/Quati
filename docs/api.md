# Endpoints e contratos

## Portal

Todos os formulários de mutação usam POST e CSRF Symfony. Origin incompatível/Fetch Metadata cross-site é recusado. Origin `null` somente é tolerado com `Sec-Fetch-Site: same-origin` e o token CSRF obrigatório (navegações com política no-referrer podem gerar esse valor). Cookies não são compartilhados por Domain.

| Rota | Método | Responsabilidade |
|---|---|---|
| `/entrar` | GET/POST | Login first-party, senha e MFA quando ativado |
| `/cadastro` | GET/POST | Cadastro mínimo; resposta neutra |
| `/confirmar` | GET/POST | Confirmação de e-mail, consumo único no POST |
| `/recuperar` | GET/POST | Solicitação neutra de redefinição ou conclusão de cadastro pendente |
| `/concluir-cadastro` | GET/POST | Token activate: nova senha e confirmação de e-mail, sem login automático |
| `/reenviar-confirmacao` | GET/POST | Novo link de verificação |
| `/redefinir` | GET/POST | Alteração de senha; preserva MFA e invalida sessões |
| `/confirmar-email` | GET/POST | Confirmação no novo endereço |
| `/sair` | POST | Logout CSRF; revoga sessão antes da invalidação |
| `/conta` | GET | Perfil, segurança, sessões, dispositivos e atividades |
| `/conta/perfil` | POST | Nome opcional |
| `/conta/senha`, `/conta/email` | POST | Prova de senha + MFA, alteração protegida |
| `/conta/mfa/preparar` | POST | Prova atual e seed temporário cifrado |
| `/conta/mfa/configurar` | GET/POST | QR/seed controlados; confirma OTP antes de ativar |
| `/conta/mfa/codigos`, `/conta/mfa/desativar` | POST | Prova atual, invalidação e notificação |
| `/conta/sessao/{id}/revogar` | POST | Sessão do usuário autenticado; recurso alheio não alterado |
| `/conta/dispositivo/{id}/revogar` | POST | Revoga confiança e sessões associadas |
| `/conta/exportar` | POST | Prova atual; JSON sem hashes, seeds ou tokens |
| `/conta/exclusao` | POST | Solicitação para análise; não apaga contratos às cegas |
| `/sso/autorizar` | GET/POST | Handoff interno ligado ao navegador e à sessão |
| `/privacidade` | GET | Aviso provisório de homologação |
| `/saude` | GET | Liveness sem configuração/segredos; não é readiness do banco |

Links de verificação/recovery transportam o token no fragmento `#token=...`, que não é enviado ao servidor/proxy. O JS local transfere ao formulário e remove o fragmento do histórico. O POST de consumo exige CSRF. O token nunca é impresso em logs ou armazenado em localStorage.

## Motor OP

Rotas reais são obtidas de `https://<origem>/oidc/module.php/oidc/.well-known/openid-configuration`. Não codifique rotas supostas no consumidor. A entrada pública restringe autorização a Code+PKCE S256. Veja o perfil e os limites em `oidc.md`.

## Modelo de dados

- `users`: ID aleatório estável; e-mail/nome cifrados e HMAC de busca; hash Argon2id; seed TOTP cifrado; versão de segurança.
- `action_tokens`: finalidade, verificador, validade, consumo atômico; mudança de e-mail usa payload cifrado.
- `auth_sessions`, `trusted_devices`: verificadores, rótulo humano de navegador/OS, timestamps e revogação. Não guardam o User-Agent completo nem fingerprint.
- `recovery_codes`: verificadores de códigos aleatórios de 128 bits, cada um consumível uma vez.
- `mail_outbox`: destinatário/assunto/corpo cifrados; lease, tentativas e remoção do payload após envio.
- `audit_events`: ID opaco, ação, resultado e timestamp; sem senha, OTP, bearer ou CPF.
- `abuse_buckets`: chaves HMAC de conta/IP/ação e janela; sem IP bruto.
- `privacy_requests`: solicitações autenticadas aguardando análise operacional.
- `sso_handoffs`: estado SSP cifrado, vínculo do browser, aprovação/consumo e sessão; prazo de 10 min, ticket aprovado de 60 s.
- `oidc_session_bindings`: verificadores de códigos/JTI, versão da identidade e sessão central; sem token bruto.

O banco nativo do OP tem migrations próprias; não duplicar essas tabelas no domínio do Quati.

## Mutum e produtos

Não há endpoint genérico de login para o Nexora enviar senhas. Não há API administrativa pública ou API de convite nesta versão. Convites, eventos entre serviços e integração efetiva com Mutum serão implementados com autenticação de serviço, contratos versionados e testes de autorização. Um sub válido nunca significa que existe licença ou vínculo com uma empresa.

## Foto de perfil

`GET /conta/foto`: JPEG 384 × 384 da conta autenticada, 404 sem foto. `POST /conta/foto`: multipart com `photo`, CSRF `account`, campos opcionais `crop_x`/`crop_y` (0–1), `zoom` (1–3), `rotation` (0/90/180/270); `action=remove` remove. Redireciona para Dados pessoais com toast. A exportação inclui `profile_photo` como `{mime, base64}` ou `null`. Não há leitura pública ou por identificador de terceiro.

### CPF · 0.1.29

`POST /cadastro` exige etapa `cpf` antes de `password`. `GET/POST /conta/cpf` solicita CPF apenas a uma conta autenticada sem CPF; POST requer CSRF `account`, limita tentativas e não altera um CPF existente. Gate de sessão bloqueia demais rotas até concluir. Colunas `users.cpf_cipher` (AEAD por usuário) e `cpf_lookup` (HMAC contextual com índice único, nulo apenas para legado). Não há busca por CPF ou claim OIDC de CPF. O recurso privado do próprio sujeito e a foto para o backend Mutum são descritos em [integration-mutum-profile.md](integration-mutum-profile.md), com escopos exclusivos e autorização administrativa. Exportação autenticada inclui o CPF do próprio titular.
