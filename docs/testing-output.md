# Validação com saída resumida

`npm run validate` executa, em sequência, os comandos reais de lint/container/Twig,
PHPUnit, nove testes Node de isolamento/apresentação e dois lotes Chromium.
Lote A: conta, responsividade, marca, perfil privado, e-mail, OIDC, SSO e transição.
Lote B: portal. Nenhum cenário foi removido ou passou a ignorar falhas.

O terminal informa versões, etapa, contagens e status final. Uma falha interrompe
os próximos passos e retorna código diferente de zero. O script não altera cache
de produção; faça o cache clear/warmup na atualização antes da validação.
`QUATI_TEST_MYSQL_URL` é retirado do ambiente filho: PHPUnit usa SQLite descartável.
Os navegadores continuam usando cópias temporárias privadas com banco, chaves e
sessões sintéticos. Não executar Playwright ou `tests/serve.mjs` diretamente.

## Diagnóstico privado

Cada execução cria `/tmp/quati-validation-XXXXXXXX`, com permissão 700, e um log
600 por etapa. O script informa o caminho. Os lotes E2E mantêm seu próprio
`/tmp/quati-e2e-XXXXXXXX/runner.log` (600), `results/summary.json` e evidências,
protegidos pelo diretório 700. O log do lote aponta para esse diretório.
Logs do servidor PHP, setup e pilhas completas ficam nesses arquivos, sem
reaparecer como centenas de linhas Accepted/Closing no terminal. Falhas E2E
mostram contagem e arquivo/linha, sem imprimir parâmetros, URLs ou corpo de erro.

A aplicação real, .env, dados e chaves OIDC não são copiados para o E2E. As
evidências podem conter dados e tokens sintéticos da simulação; não publicar
logs completos sem revisão. Logs do lint/PHPUnit também são privados. A retenção
segue a política de temporários do sistema. Remover apenas o diretório informado
após a análise, pelo mesmo usuário; nenhuma limpeza global é executada.

`npm test -- --quati-prod <filtro>` também usa a saída resumida e preserva o código
de saída do Playwright, inclusive falhas antes de gerar o relatório. O reporter
JSON complementa o log detalhado. Sem retries novos e sem alterar os limites de
segurança da aplicação. `node --test tests/output.test.mjs` verifica sucesso,
falha, permissões e ausência dos detalhes privados na saída pública.
