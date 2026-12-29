<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="public/assets/brand/symbol-dark.webp">
    <img src="public/assets/brand/symbol-light.webp" width="96" height="96" alt="Símbolo do Quati">
  </picture>
</p>

<h1 align="center">Quati</h1>
<p align="center"><strong>Uma conta para os sistemas da Goootech.</strong></p>
<p align="center">
  <a href="https://quati.goootech.net/entrar">Abrir o Quati</a> ·
  <a href="https://quati.goootech.net/cadastro">Criar conta</a> ·
  <a href="#arquitetura">Arquitetura</a> ·
  <a href="#execução-local">Execução local</a>
</p>

O **Quati** é o serviço de identidade e login único (SSO) da Goootech. Centraliza o cadastro, a autenticação em dois fatores e a gestão de sessões. Os aplicativos usam **OpenID Connect (OIDC)** para reconhecer a pessoa sem receber a senha dela.

Por exemplo, quem já entrou no Quati pode abrir a vitrine da Goootech e ver sua foto no lugar do botão de login. Ao acessar o CasaPlanejada, a pessoa usa a mesma identidade. O CasaPlanejada decide quais projetos ela pode abrir.

## Como os três sistemas se conectam

| Sistema | Responsabilidade |
| --- | --- |
| [Quati](https://quati.goootech.net/entrar) | Autentica a pessoa, valida o acesso solicitado pelo aplicativo e fornece o modelo do menu de conta. |
| [Goootech](https://goootech.net/) | Apresenta o CasaPlanejada. Para visitantes, exibe **Entrar com Quati**. Para usuários autenticados, exibe o menu de conta. |
| [CasaPlanejada](https://casaplanejada.goootech.net/) | Usa a identidade confirmada pelo Quati e mantém o controle de acesso aos projetos, terrenos e plantas. |

### Um menu, sessões independentes

O [componente compartilhado](public/assets/conta-v1/) reúne HTML, CSS e JavaScript. Na publicação, cada aplicativo importa uma versão verificada desses arquivos. Ao renderizar a página, o servidor do aplicativo preenche o nome e o e-mail da sessão local e serve a foto por uma rota autenticada. O modelo público não contém dados de usuários.

## Funcionalidades

- Cadastro e login por e-mail ou Google, com recuperação de acesso por link de uso único.
- Segundo fator por aplicativo autenticador (TOTP), QR code gerado localmente e códigos de reserva de uso único.
- Revogação de dispositivos confiáveis e encerramento remoto de sessões.
- Edição de perfil e foto, histórico de segurança, exportação de dados e solicitação de exclusão.

## Arquitetura

O Quati exerce dois papéis. No login com Google, atua como **cliente** de um provedor externo. Para os aplicativos da Goootech, atua como **provedor de identidade**. O [portal](composer.json) e o [motor OIDC](oidc/composer.json) têm dependências separadas.

| Camada | Tecnologias e decisões |
| --- | --- |
| [Portal](backend/src/) | PHP 8.3+, Symfony 7.4, Symfony Security, controladores HTTP e serviços de domínio. |
| [Identidade federada](oidc/) | SimpleSAMLphp e módulo OpenID Connect. O adaptador do Quati liga a sessão central ao fluxo Authorization Code com PKCE. |
| [Persistência](migrations/) | Doctrine DBAL e Migrations sobre MySQL/MariaDB. O portal e o provedor OIDC usam bancos separados. |
| [Interface](frontend/) | Twig, CSS e JavaScript com esbuild. A aplicação serve os recursos localmente, sem CDN. |
| [E-mail transacional](docs/transactional-email.md) | O portal grava mensagens em uma fila cifrada no banco. O [processo de entrega](backend/src/Command/DeliverMailCommand.php) usa Symfony Mailer. |

### Decisões de segurança

- O **vínculo de uma conta existente** com o Google exige a senha do Quati e o segundo fator. Quem se cadastra pelo Google precisa configurar o autenticador.
- A **confiança no navegador** vale por 30 dias fixos e funciona tanto com senha quanto com Google. Ações sensíveis continuam exigindo nova confirmação.
- O Quati protege senhas com **Argon2id** e cifra dados pessoais com **Sodium**. Os segredos do autenticador usam chaves separadas.
- Cada aplicativo tem permissões e endereços de retorno definidos. A consulta de presença da vitrine só informa se há sessão. O fluxo OIDC confirma a identidade.

## Por onde começar no código

| Pergunta | Implementação | Testes |
| --- | --- | --- |
| Como distinguir cadastro, vínculo e login com Google? | [GoogleAccounts](backend/src/Service/GoogleAccounts.php) | [Vínculo e segundo fator](tests/IdentityTest.php#L120) |
| Como o portal controla a confiança de um navegador? | [SessionService](backend/src/Service/SessionService.php) | [Prazo de confiança](tests/IdentityTest.php#L254) |
| Como o Quati limita o que cada aplicativo pode solicitar? | [TrustedOidcClients](backend/src/Service/TrustedOidcClients.php) | [Política por cliente](tests/TrustedOidcClientsTest.php#L29) |

A configuração fica em [config/](config/), os comandos em [bin/](bin/) e os arquivos servidos pelo servidor web em [public/](public/). Em [tests/](tests/) ficam os testes PHP e os cenários de navegador com Playwright.

## Execução local

### Validar o portal com PHPUnit

Use PHP 8.3+, Composer 2.9+, as extensões do [composer.json](composer.json), XML e PDO SQLite. Execute os comandos na raiz de um clone limpo, sem apontar a suíte para um banco externo.

```bash
composer install --no-interaction --prefer-dist
composer test
```

Por padrão, a suíte cria um banco SQLite temporário e usa um transporte de e-mail que descarta as mensagens. Esse teste dispensa Google, SMTP e um servidor OIDC ativo.

<details>
<summary><strong>Abrir o portal no navegador e configurar o SSO local</strong></summary>

Após instalar as dependências PHP, prepare Node.js 22+, PDO MySQL, um banco de desenvolvimento vazio, um servidor HTTPS com PHP-FPM e um serviço de e-mail de desenvolvimento.

1. Na raiz do clone, compile a interface e gere a configuração da primeira instalação.

   ```bash
   npm ci --ignore-scripts
   npm run build
   php bin/generate-secrets
   ```

2. Configure no `.env` local a origem HTTPS, o banco, o remetente e o transporte de e-mail. Use valores exclusivos de desenvolvimento. Mantenha o arquivo fora do Git e o SSO desativado até configurar o provedor.

3. Aplique as migrações no banco de desenvolvimento.

   ```bash
   php bin/migrate migrations:migrate --no-interaction
   ```

4. Configure **somente [public/](public/)** como raiz web. Abra `/entrar` na origem HTTPS escolhida. Para entregar os e-mails pendentes ao serviço de desenvolvimento, execute `php bin/console quati:mail:deliver`.

Para testar o login entre aplicativos, instale também as dependências do provedor e o adaptador local.

```bash
composer install --working-dir=oidc --no-interaction --prefer-dist
php bin/install-oidc
```

Conclua a configuração do segundo banco, das chaves de desenvolvimento e dos clientes conforme o [guia OIDC](docs/oidc.md). O login com Google tem [configuração própria](docs/google.md).

</details>

## Documentação

[Instalação e requisitos](docs/install.md) · [Testes isolados de navegador](docs/security/test-isolation.md) · [Decisões de arquitetura](docs/adr/) · [Guia de identidade visual](docs/Quati_Guia_Identidade_Visual.pdf)
