# Validar o estudo de refresh no servidor — sem ativar o recurso

Esta branch 0.1.36 é uma entrega de diagnóstico. Não fazer checkout dela na instalação ativa como se corrigisse os relogins. O grant continua bloqueado. Nenhuma migration, registro de cliente ou mudança em chaves/segredos foi criada.

O bloco completo da entrega usa o SHA remoto fixo e cria um worktree destacado fora da raiz web, em `/home/goootech/.local/share/quati-releases/refresh-study-<SHA>`. Compatível com clone --single-branch: verifica Git limpo, configura rastreamento remoto, faz fetch e confere SHA antes de preparar o worktree. A branch ativa do site não é trocada.

Na cópia privada:

1. Usar PHP 8.3 e Node 22 locais.
2. Instalar os dois locks Composer com `--no-scripts`, sem copiar `.env`, configuração local, chaves, certificados, sessões, fotos ou bancos do site.
3. `npm ci --ignore-scripts`, build e verificação dos assets gerados.
4. Validar sintaxe PHP e iniciar `npm run validate` em subprocesso com ambiente filtrado e valores exclusivamente sintéticos. O lint recebe DSN SQLite próprio da cópia, SMTP null e chaves aleatórias descartáveis.
5. O launcher E2E existente cria outra cópia temporária protegida e gera suas próprias chaves/bancos. Somente essa cópia sofre migrations e inicialização do OP. Nenhum comando `bin/migrate` ou instalador de banco é chamado na instalação ativa ou nos bancos reais.
6. O novo teste caracteriza as lacunas do motor real; não habilita refresh. Seus tokens não aparecem nos relatórios. Log de falha é privado.
7. Conferir Git limpo e SHA na cópia e na instalação ativa. HTTP público deve continuar atendendo pela instalação anterior.

A publicação no servidor desta pesquisa é opcional: seu propósito é reproduzir a evidência no ambiente real, não ativar a funcionalidade. Se Chromium não iniciar por bibliotecas ausentes, tratar como dependência de ambiente; não alterar HestiaCP ou serviços para contornar erro de aplicação. Os comandos de instalação de bibliotecas devem ser avaliados separadamente após diagnóstico.

## Rollback e segredos

Não há troca do site: nenhum rollback de aplicação/banco é necessário. O worktree pode permanecer privado para revisão; não remover automaticamente arquivos para corrigir Git sujo. Não usar reset --hard, git clean, push ou downgrade de schema.

Não atualizar a nota **Goootech — Quati — Chaves e Configuração**: nenhuma credencial, chave, SMTP, variável ou permissão OIDC de produção mudou. Não executar authorize-mutum-profile ou registrar novamente mutum-web para esta entrega. Nunca habilitar offline_access/refresh por conta própria como parte do teste.

O plano para rollout futuro com backup privado, schema compatível, kill switch e revogação de famílias antes de rollback está em [estudo e contrato](oidc-refresh-mutum.md).

O launcher `tests/run-refresh-study.mjs` exige worktree inativo com nome `refresh-study-<SHA>` e recusa `.env` e configurações locais. Gera a configuração de lint em memória, filtra o ambiente e chama os validadores existentes. Exige Node 22 e PHP 8.3 em UTC no runtime de teste (o motor persiste datetimes para leitura em UTC). Apenas diagnosticar um fuso diferente; não alterar configurações do pool/HestiaCP automaticamente. Uma falha local inicial foi causada pelo runtime de teste ter sido preparado com outro fuso; corrigido somente nesse runtime, sem ajuste de código para contornar validação.
