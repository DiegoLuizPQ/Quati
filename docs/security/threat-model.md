# Modelo de ameaças e critérios de aceite

Ativos: hash de senha; chaves separadas; sementes MFA; e-mail; cookies; tokens de recuperação; vínculo de identidade nos produtos. Fronteiras: navegador/portal; portal/MySQL; portal/SMTP; OP OIDC/produtos; produto/Mutum. Produtos não leem banco de credenciais.

| Ameaça | Controle e prova esperada |
|---|---|
| Enumeração / spraying | Respostas equivalentes em cadastro/recovery/login; hash fictício; limites conta/IP e capacidade edge. |
| Roubo de cookie | Secure, HttpOnly, SameSite Lax, host-only, rotação, ociosidade, expiração e revogação persistida. |
| CSRF / clickjacking | Token Symfony e Origin/Fetch Metadata; mutações POST; frame-ancestors none. |
| XSS / SQLi | Twig autoescape, CSP sem inline, DBAL parametrizado, validação de tamanho. |
| Dump do banco | E-mail/TOTP AEAD, índice HMAC com chave distinta; tokens com verificador; chaves fora do banco. |
| Replay / corrida | Atualização condicional/transação para consumo único e último passo TOTP. |
| IDOR | Operação de sessão/dispositivo vinculada ao usuário do servidor. |
| Recovery contorna MFA | Reset só muda senha; MFA preservado; provas adicionais em operações críticas. |
| Queda SMTP/Mutum/OP | Falha segura; entrega em outbox transacional cifrada; SSO não inventa acesso. |
| Tenant adulterado | Nenhuma licença no Quati; produto consulta vínculo e direitos no Mutum. |
| Protocolo inválido | OIDC delegado ao OP; gate de conformance, PKCE, state, nonce, iss/aud/exp, replay. |

Critérios: cadastro verifica e-mail antes de login; sessão revogada não retorna; pessoa não altera sessão alheia; segredo bruto não aparece em auditoria; alterações críticas invalidam dispositivos; todos os testes e lacunas registrados em docs/validation.md.
