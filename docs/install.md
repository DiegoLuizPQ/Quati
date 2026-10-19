# Instalação do Quati

## Requisitos e dependências
PHP 8.3+ com patches de segurança, Composer 2.9+ (necessário ao instalador de módulos do SimpleSAMLphp), Node 22+, MySQL 8.4 LTS/InnoDB/utf8mb4 e HTTPS. O lock do portal está separado do lock do motor OIDC. Use sempre `composer install` nos dois diretórios e `npm ci --ignore-scripts`; não rode update durante o deploy. O build utiliza esbuild e QRCode, todos servidos localmente.

Composer plugins permitidos no OP: somente os instaladores `simplesamlphp/composer-module-installer` e `simplesamlphp/composer-xmlprovider-installer`, usados pelo pacote oficial. Portal: nenhum plugin permitido. Nenhuma biblioteca é instalada via CDN no browser.

## Segredos e bancos

1. Crie banco **Quati** para usuários, sessões, verificadores, auditoria e outbox; banco **Quati OP** para tabelas nativas do motor OIDC. Não execute migrations nas bases de Nexora/Mutum.
2. Use credenciais separadas: aplicação com SELECT/INSERT/UPDATE/DELETE, migrador com DDL, OP com seu banco e acesso estritamente necessário ao adaptador, backup e auditoria com contas próprias. O adaptador OP necessita consultar identidades e sessões do Quati e consumir handoffs/bindings, nunca fornecer esses acessos aos produtos.
3. `php bin/generate-secrets` cria `.env` com permissões 0600; configure MySQL, origem, remetente e SMTP. Segredos não são copiados para public, Git ou imagens de container.
4. `DATA_KEYS` e `MFA_KEYS` são JSON entre aspas simples, contendo chaves aleatórias de 32 bytes em base64. `EMAIL_INDEX_KEY` usa outro segredo de 32 bytes. `APP_SECRET`, salt do OP e chaves RSA são diferentes.
5. Use `MYSQL_SSL_CA` com uma CA confiável para MySQL remoto. O portal recusa um host remoto sem essa configuração. OP também exige proteção equivalente. Para bancos no mesmo host, prefira comunicação local e acesso não exposto externamente.
6. Ajuste `APP_ORIGIN` à origem HTTPS completa, sem barra final, query ou fragmento. Não confie em Host/X-Forwarded-* arbitrários; configure proxies confiáveis antes de adicioná-los ao framework.

## Publicação

Document root **sempre** em `/caminho/Quati/public`. `.env`, vendor, var, frontend, docs, backups e código PHP de domínio ficam fora dessa raiz. Não execute a aplicação como root. Dê escrita somente em `var/` e `oidc/var/`; código/assets devem ficar sem escrita pelo processo web. `tests/router.php` e `tests/serve.mjs` não são servidores de produção.

Configuração Nginx ilustrativa em `docs/nginx.conf.example`. Adapte caminho PHP-FPM, domínio e certificado. Evite publicar o OP com alias direto para vendor, pois isso contorna a política Code+PKCE da entrada controlada. A raiz `/.well-known/openid-configuration` deve apontar para a entrada OIDC protegida, preservando issuer e endpoints reais.

Apache: `public/.htaccess` inclui regras básicas, mas a configuração TLS/FPM, controle de logs e PATH_INFO continua sendo responsabilidade do virtual host. Não exponha PHP arbitrário por upload. Os únicos scripts públicos são os front controllers.

## E-mail
SMTP autenticado com TLS e certificado validado. Credenciais em `.env`/cofre. O Quati não testa nem envia para clientes reais durante o setup. Configure um cron/serviço para `quati:mail:deliver` a cada minuto. A outbox cifra destinatário, assunto, texto e link; o payload é removido após envio. Mensagens podem ser reenviadas se houver falha entre SMTP e confirmação; o token continua de uso único. Monitore tentativas/fila sem registrar payload.

## Checagem após instalar
Abrir `/entrar`, cadastrar um e-mail controlado, executar o worker, confirmar o link, entrar e configurar TOTP. Testar recuperação, sessão encerrada, cookie Secure/HttpOnly/SameSite, CSP, bloqueio por iframe e troca de senha. Não desative CSRF, TLS ou verificação de certificado para passar em um teste.

`CHECK_BREACHED_PASSWORDS=1` habilita a consulta k-anônima do validator Symfony ao serviço Pwned Passwords: envia somente prefixo de hash e recebe sufixos; não envia senha completa. A indisponibilidade bloqueia a aprovação de uma nova senha, preservando logins existentes. Avalie esse fornecedor no inventário de privacidade; uma lista local abrangente e atualizada é uma evolução possível. `0` é exclusivo do harness local ou de decisão documentada com controle equivalente.
