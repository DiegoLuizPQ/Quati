# QSEC-008 — isolamento dos testes de navegador

## Risco confirmado e correção 0.1.16

O antigo `tests/serve.mjs` escrevia diretamente em `oidc/var/cert/oidc_module.key` e `.crt`, instalava módulos no vendor OIDC da instalação e usava caminhos compartilhados para sessões, fotos e cache. Não executar uma versão antiga desse harness em uma instalação com dados reais. A correção não restaura retroativamente uma chave que já tenha sido substituída: se alguém executou o harness antigo em outro ambiente, conferir as chaves com backups/fingerprints antes de tomar decisões de recuperação. Os testes PHPUnit isolados do servidor não executam esse harness.

O comando `npm test` agora chama `tests/run-e2e.mjs`. O launcher:

1. Cria um workspace aleatório `quati-e2e-*` no temporário do sistema, fora do repositório, com modo 0700; a aplicação copiada fica em `app`.
2. Copia uma lista explícita de código e dependências instaladas. Não copia `.env`, `.env.local*`, diretórios `var`, `oidc/var`, Git ou configurações locais de ambiente. Escreve somente um `.env` sintético mínimo na cópia.
3. Copia dependências para arquivos próprios, usando reflink quando disponível. Não usa hardlinks nem symlinks de volta à instalação. Links de origem que apontam para fora da instalação são recusados.
4. Passa apenas variáveis necessárias do runtime do sistema e a identificação privada do workspace ao executor. Configuração de banco, e-mail e identidade herdada do ambiente é descartada. O harness cria suas próprias chaves aleatórias, bancos SQLite, salt, segredo, certificados TLS e transporte de e-mail nulo.
5. Executa o Playwright e o servidor PHP com a cópia como diretório de trabalho. O Kernel, o runtime OIDC e os auxiliares resolvem seus caminhos dentro dela. O PHP usa também um temporário de upload local da cópia. HTTP e HTTPS de teste escutam somente em 127.0.0.1; o issuer continua `https://localhost:18443`.
6. Remove a aplicação temporária, incluindo chaves e bancos, após o executor terminar, inclusive em falha. Preserva somente os relatórios em `results`, sob o workspace privado; o caminho aparece no terminal.

`tests/serve.mjs` valida caminho, marcador e token privado antes de qualquer escrita ou processo PHP. `seed.php`, `router.php`, `verify-id-token.php` e `token-constraints.php` validam o marcador antes de carregar dependências, ler chaves ou conectar ao banco. Não é suficiente definir apenas APP_ENV=dev ou APP_ORIGIN=localhost. Execução direta fora da cópia é recusada.

Esse isolamento protege contra uso acidental dos caminhos/configurações da instalação. Não é uma prisão de processos, container ou barreira contra código malicioso executado pelo mesmo usuário do sistema. Usar checkout e máquina/usuário de CI dedicados para homologação; não executar navegadores e cópias de dependências no servidor público com pouco espaço ou memória.

## Como executar

Instalar as dependências dos dois Composers e do npm em um checkout de desenvolvimento. Instalar o Chromium do Playwright nesse ambiente. Então:

```bash
npm run test:isolation
npm test
# Filtro também passa pelo launcher seguro:
npm test -- -g 'OIDC real:'
```

Não usar `node tests/serve.mjs` ou chamar o CLI Playwright diretamente no checkout original: o início do servidor será recusado. O launcher não instala dependências, modifica o .env real, troca chaves reais ou faz migrações no banco configurado na instalação.

Relatórios ficam fora do repositório e não são enviados ao Git. Após revisar, remover apenas o workspace de relatórios cujo caminho foi informado. Se o processo inteiro receber SIGKILL ou houver queda do SO, a limpeza não pode ser garantida; poderá sobrar um workspace privado no temporário. Revisar processo em uso e o caminho exato antes de removê-lo. Não aplicar limpeza ampla de `/tmp` nem das pastas de sessões/fotos.

## Regressões

- Fixture simulando instalação real tem `.env`, chaves OIDC, banco, fotos, sessões, cache e módulo instalado. Escritas na cópia não alteram esses arquivos; dependências têm inodes próprios.
- Variáveis de banco/SMTP herdadas não chegam ao executor.
- Marcador ausente, token incorreto e execução direta são recusados antes de escrever ou iniciar PHP.
- Symlink de dependência para arquivo externo é recusado.
- Executor com falha mantém código de saída não zero, elimina as chaves sintéticas e preserva os arquivos da instalação e os relatórios de teste.
- PHPUnit verifica a recusa dos quatro auxiliares PHP fora da cópia.
- Os fluxos completos de autenticação, recuperação, upload, MFA e OIDC continuam sendo exercitados pela suíte de navegador.

Na versão 0.1.24, cada cenário do portal começa com contadores de tentativas novos no SQLite sintético, evitando que a bateria inteira esgote o orçamento de login/MFA do cenário seguinte. `tests/reset-scenario-limits.php` exige o mesmo marcador/token privado antes de ler caminhos e restringe o banco a `var/e2e/db-<run>.sqlite` na cópia temporária. Não muda os limites da aplicação ou apaga contadores do servidor. O teste PHP de isolamento inclui a recusa desse helper quando chamado na instalação original.
