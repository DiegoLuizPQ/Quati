# Quati

Central de identidade da **Goootech**: uma conta para entrar nos produtos integrados, com um portal próprio para cadastro, segurança e privacidade.

**Versão 0.2.2 · homologação.** [Cadastro, vínculo e acesso com Google e 2FA obrigatório](docs/google.md). [SSO do CasaPlanejada](docs/security/official-sso.md) com nome, e-mail confirmado e foto privada. [Sidebar sem rolagem horizontal e navegação móvel acessível](docs/responsive-navigation.md). Transição SSO com loading central e recuperação manual contextual; [validação com saída resumida](docs/testing-output.md). [Goootech — Menu de Conta v1](docs/design-system/account-menu-v1.md), alinhado ao dropdown aprovado do Mutum e preservando a integração privada. [Contrato de perfil privado Quati → Mutum](docs/integration-mutum-profile.md): CPF/foto por escopos específicos e endpoints backend, sem expor dados em tokens. O portal funciona e o fluxo OIDC Code + PKCE foi exercitado com dois aplicativos de teste. A integração real com Nexora/Mutum, conformance OpenID, passkeys e a liberação operacional de produção permanecem como gates explícitos. Este repositório não implanta nem altera seus servidores automaticamente.

## O que esta versão entrega

- Cadastro mínimo com e-mail, nome opcional e senha; confirmação do endereço por link de uso único.
- Login pelo Symfony Security, Argon2id, limite de tentativas por IP/conta, respostas neutras e verificação de senhas comprometidas.
- Recuperação que preserva MFA; troca de e-mail só depois de confirmar o novo endereço; mudanças críticas exigem senha e segundo fator quando ativo.
- TOTP com QR code local, códigos de reserva de uso único, revogação e notificações cifradas em outbox.
- Foto de perfil opcional com corte/rotação, armazenamento criptografado e acesso privado.
- Sessões com 30 minutos de inatividade e 12 horas absolutas; encerramento remoto.
- A mesma confiança opcional vale por 30 dias fixos no login com senha e com Google. É revogável e vinculada à conta e ao navegador. Ações sensíveis continuam exigindo nova confirmação.
- Portal responsivo em português, temas claro/escuro, logos, ícones, favicon e cores do Quati.
- Exportação autenticada de dados, registro de solicitação de exclusão e histórico de segurança.
- Motor SimpleSAMLphp/OIDC isolado, adaptador de autenticação e perfil externo restrito a Code + PKCE S256. Access tokens de 5 minutos, sem refresh na V1.
- E-mail/nome cifrados, índice HMAC separado, segredos TOTP com chave própria, trilhas sem credenciais e migrations versionadas.

Quati autentica a pessoa. **Mutum** mantém empresas, contratos, vínculos e licenças. **Nexora e os demais produtos** aplicam permissões internas. Não há tabelas de licenciamento ou compartilhamento de senhas entre esses sistemas.

## Organização

```text
backend/src/          aplicação, serviços, segurança e controllers
frontend/             templates Twig, CSS e JavaScript
public/               único document root; assets compilados e entrada OIDC protegida
config/               configuração versionada, sem credenciais reais
migrations/           schema próprio do Quati
oidc/                composer independente, configuração e módulo adaptador do OP
tests/               integração, negativos de segurança e navegador real
docs/                arquitetura, privacidade, aceite, OIDC, instalação e operação
```

## Instalação em homologação

PHP **8.3+** corrigido, Composer **2.9+**, Node **22+**, MySQL **8.4 LTS** para implantação. Extensões: PDO/MySQL, Sodium, OpenSSL, cURL, intl, mbstring, XML, GMP e BCMath. SQLite é necessário para os testes rápidos. O motor OIDC tem requisitos próprios fixados no seu lockfile.

```bash
git clone https://github.com/DiegoLuizPQ/Quati.git
cd Quati
git switch feature/quati-identity-foundation
composer install --no-interaction --prefer-dist
composer install --working-dir=oidc --no-interaction --prefer-dist
npm ci --ignore-scripts
npm run build
php bin/generate-secrets
```

Edite **`.env` fora do Git**: origem HTTPS, URL de um banco vazio do Quati, SMTP real, remetente e banco próprio do OP. O gerador cria chaves aleatórias diferentes e não as imprime. Ele se recusa a sobrescrever um arquivo existente. `SSO_ENABLED=0` é o padrão até configurar e validar o OP. Não há senha administrativa ou conta de cliente predefinida.

```bash
php bin/migrate migrations:migrate --no-interaction
php bin/console cache:clear --env=prod
php bin/console cache:warmup --env=prod
```

Aponte o servidor web para **`public/`**, mantenha HTTPS e configure PHP-FPM. Exemplos e permissões em [docs/install.md](docs/install.md). Para habilitar SSO, siga [docs/oidc.md](docs/oidc.md), gere chaves próprias e registre os callbacks reais. Não exponha o diretório `oidc/vendor` por alias: use exclusivamente a entrada controlada `public/oidc/module.php`.

Execute o worker a cada minuto e a limpeza diariamente, com o usuário da aplicação:

```bash
php bin/console quati:mail:deliver
php bin/console quati:cleanup
```

`null://null` descarta mensagens e existe apenas no harness automatizado. Use SMTP com TLS em homologação real e valide SPF/DKIM/DMARC antes do piloto.

## Testes pelo terminal

```bash
composer validate --strict
composer validate --working-dir=oidc --strict
composer audit
composer audit --working-dir=oidc
php bin/console lint:container
php bin/console lint:twig frontend/templates
vendor/bin/phpunit
npm audit --audit-level=high
npm run build
npx playwright install chromium
npm test
```

`npm test` cria uma infraestrutura **local e sintética** com HTTPS, bancos SQLite descartáveis, dois RPs, chaves temporárias e uma conta de fixture. Nunca deve ser apontado a produção. O harness MySQL separado é `node tests/mysql-harness.mjs`; exige `mysqld` e diretório local descartável. Alternativamente, execute `QUATI_TEST_MYSQL_URL=... vendor/bin/phpunit` exclusivamente em um banco de teste cujo nome comece com `quati_test`: as tabelas desse banco são recriadas.

Os testes não dependem do GitHub Actions. [Evidências e limites](docs/validation.md).

## Documentação

- [Instalação e permissões](docs/install.md)
- [Perfil OIDC e integração dos produtos](docs/oidc.md)
- [Endpoints e modelo de dados](docs/api.md)
- [ADRs](docs/adr/001-architecture.md)
- [Modelo de ameaças](docs/security/threat-model.md)
- [Inventário de dados](docs/security/data-inventory.md)
- [Operação, chaves, backup e rollback](docs/operations.md)
- [Roadmap e gates](docs/roadmap.md)
- [Validação](docs/validation.md)
- [Guia da identidade visual](docs/Quati_Guia_Identidade_Visual.pdf)

## Limites desta entrega

Passkeys/WebAuthn, Microsoft, administração web privilegiada, convites de serviço, gestão automática de exclusão e integrações comerciais Mutum ainda não foram entregues. Não existem botões que simulem essas funções. `prompt=login`, `max_age`, ACR e refresh são rejeitados pelo perfil experimental até implementar e testar a propagação de step-up e o ciclo completo de revogação correspondente. Logout central não encerra magicamente uma sessão local de produto: o consumidor precisa aplicar sua política de expiração/consulta.

O teste local não substitui conformance oficial, testes reais nos consumidores, SMTP contratado, MySQL 8.4 na infraestrutura final, restauração de backup, revisão legal, acessibilidade completa e pentest independente. Veja o checklist de liberação antes de utilizar dados de clientes reais.

Revisão dos apontamentos de segurança e pendências operacionais: [docs/security/review-2026-10.md](docs/security/review-2026-10.md).

Testes de navegador isolados: [docs/security/test-isolation.md](docs/security/test-isolation.md). Executar `npm test`; o launcher cria uma cópia privada sem configurações ou dados reais.

## E-mails transacionais

HTML e texto puro com identidade Goootech/Quati, ações de uso único, validade exata e outbox cifrada compatível com mensagens anteriores. Arquitetura, prévias sintéticas, operação e limites em [docs/transactional-email.md](docs/transactional-email.md).

## Continuidade OIDC (opt-in, homologação)

A versão 0.1.37 acrescenta uma extensão sobre o motor OIDC para rotação e revogação de famílias, com política central/federada de 60 minutos e limite absoluto de 12 horas. Desligada por padrão; não ativa refresh em produção. [Arquitetura e contrato Mutum](docs/oidc-continuity-mutum.md) · [Homologação privada](docs/continuity-homologation.md). O Mutum precisa de implementação própria; não foi alterado nesta entrega.

A versão 0.1.38 corrige a observação do estado transitório de confirmação no E2E, sem alterar o modal em produção. [Diagnóstico e regressão](docs/reauth-modal-regression.md). Continuidade permanece desligada por padrão.

A 0.1.39 corrige a ordem de locks da rotação InnoDB, preservando replay, revogação e publicação com falha fechada. A homologação MySQL inicia seu próprio servidor descartável, nunca aceita DSN de produção e não ativa continuidade. Ver [diagnóstico InnoDB](docs/innodb-continuity-deadlock.md).
