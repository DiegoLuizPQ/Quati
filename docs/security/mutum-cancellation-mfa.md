# Verificação do autenticador para cancelamento no Mutum

A branch `feature/quati-mutum-cancelamento-mfa` acrescenta **apenas** um recurso de confirmação TOTP já configurado no Quati. Ela não muda login, cadastro, sessão, QR de onboarding, MFA de usuários, fluxo de consentimento OIDC ou política de senha.

## Contrato protegido

- `POST /oidc/module.php/quati/cancellation-mfa`, somente comunicação backend → backend.
- Bearer: access token OIDC Quati verificado por `AccessTokenVerifier` (assinatura, expiração, revogação, vínculo com sessão central e cliente registrado).
- Cliente: `mutum-web` confidencial com callback HTTPS confiável exato.
- JSON: `{"purpose":"mutum_license_cancellation","code":"123456"}`. Código de seis dígitos, nunca em query string, URL, sessão ou log.
- Resposta válida: `{"verified":true,"sub":"<id-opaco-quati>","verified_at":<unix>}`; o Mutum confirma `sub` e a validade de 15 segundos.
- Reutilização do mesmo período de TOTP é recusada: `totp_last_step` é atualizado de forma condicional no banco. No máximo cinco tentativas por identidade por intervalo de 15 minutos, e sem mensagem que revele se outro usuário existe.
- Código de recuperação **não** é aceito nessa rota: somente TOTP de seis dígitos.
- HTTP `Origin` e `Sec-Fetch-Mode` de navegador são recusados, assim como métodos diferentes de POST, parâmetros de query ou form e JSON com campos adicionais.
- Ausência de 2FA, código inválido, sessão expirada, indisponibilidade e excesso de tentativas não produzem prova de sucesso.
- O recurso não autoriza por si só qualquer alteração de assinatura. A autorização da licença, da organização e o CSRF continuam no Mutum; a comprovação é temporária e consumida ali.

## Implantação e limitações

1. Preparar e testar numa instalação isolada do Quati antes de qualquer rollout do Mutum.
2. Atualizar branch revisada do Quati sem modificar segredos, OIDC client registry, SSL, .env ou banco de produção.
3. Atualizar a cópia do módulo Quati dentro do SimpleSAMLphp pelo mecanismo versionado `php8.3 bin/install-oidc`; confirmar que o novo controller está presente no runtime.
4. Testar autenticador correto, errado, expirado, usado uma vez, sem MFA, acesso de cliente OAuth diferente, token revogado, limites de tentativas e consentimento. Não registrar códigos ou tokens no relatório.
5. Só depois ativar a parte do Mutum que utiliza essa confirmação. Se Quati não oferecer o endpoint, Mutum recusa o cancelamento self-service de forma segura.

Não há deploy, alteração de produção, migração ou efeito sobre Pix nesta branch. Esta entrega **não** disponibiliza reembolso automático.

## Testes

`tests/OidcPolicyTest.php` inclui verificação de restrição de métodos e parâmetros da rota. Os testes de integração de TOTP e navegador com Quati real ainda devem ser executados em ambiente isolado antes de deploy e merge.
