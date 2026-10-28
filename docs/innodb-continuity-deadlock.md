# Rotação OIDC e InnoDB · 0.1.39

## Base e escopo

Quati PR #3, branch feature/quati-renovacao-oidc-sessoes, base 0.1.38 `1b79690a67e16b8d412071449678738dce759b0e`, árvore `58e41ed79b3cf83543109db02653a70f4f4f0e3c`. Mutum PR #12 foi conferida em `ba1403c7bdc068d4fab77e80f80b8100bf2ad314`, 0.6.8. Seu diagnóstico docs/continuity-recovery-0.6.8.md foi usado como evidência inicial, não como suposição da causa. Nenhuma main ou arquivo do Mutum foi alterado.

## Reprodução anterior à correção

MySQL **8.0.46-0ubuntu0.24.04.3**, InnoDB, isolamento **REPEATABLE-READ**. Um servidor novo, próprio, porta aleatória em loopback e dois bancos descartáveis. Provider, Authorization Code+PKCE, emissor e criptografia OIDC reais. Cada caso obtém um refresh novo e inicia dois PHP independentes com barreira de agendamento; não há mock do grant nem alteração da ordem SQL.

Com os três arquivos de produção ainda exatamente na 0.1.38, 20 corridas: **16 aprovadas e 4 com [200,503]**, em vez de [200,400]. SHOW ENGINE INNODB STATUS capturou o ciclo e o log privado do servidor reteve quatro pares de transações. A evidência foi coletada antes de modificar o ledger/grant/adapter.

Trecho normalizado do grafo, sem hashes, IDs de usuário, payloads de registros ou literais SQL:

| Transação | Mantém | Aguarda | Consulta |
|---|---|---|---|
| T1 (vítima) | S no PRIMARY de oidc_continuity_refresh | X no PRIMARY de oidc_continuity_families | UPDATE famílias WHERE id IN (SELECT family_id FROM refresh WHERE verifier = ?) |
| T2 | X no PRIMARY de oidc_continuity_families | X no PRIMARY de oidc_continuity_refresh | UPDATE refresh SET consumed_at = ? WHERE verifier = ? AND consumed_at IS NULL |

O InnoDB registrou `WE ROLL BACK TRANSACTION (1)`. O perdedor adquiria S na origem do subselect e ficava esperando a família; o dono da família tentava promover o refresh para X, mas encontrava aquele S. Essa é a causa demonstrada, não uma dedução baseada apenas na aparência do subselect.

O grafo não envolve auth_sessions, users ou a consulta de revogação dos bindings. Essas partes foram revisadas, mas não foram reescritas sem evidência: a validação central continua depois da aquisição da família/token; os INSERTs com FK ocorrem com a família já serializada; replay revoga família e descendentes na mesma transação central. O UPDATE de tombstones ocorre após esse lock e após o commit do vencedor na corrida observada.

## Correção e ordem

1. Autenticar/revalidar cliente e política como antes.
2. Fora da transação central, localizar apenas family_id por SHA-256 do refresh, via PRIMARY(verifier), em autocommit. O método recusa execução com transação ativa. É só um indicativo de roteamento, nunca autorização.
3. Iniciar a transação e bloquear somente a família por igualdade no PRIMARY(id), sem subselect.
4. Relê-la e reler o refresh por PRIMARY com SELECT FOR UPDATE (leitura atual), conferindo novamente associação do token à família, cliente, prazos, status, versão e sessão. SQLite mantém sua serialização por escrita e omite FOR UPDATE.
5. Consumir por CAS `consumed_at IS NULL` ou reconhecer replay confirmado e revogar. Somente o vencedor chega à abertura da transação nativa/emissão.
6. Preservar commit nativo → publicação/commit central → resposta. Uma falha parcial continua negando publicação; um resultado ambíguo não autoriza reutilizar a credencial.

Não há retry da transação, alteração de isolamento, relaxamento de validação ou conversão de DeadlockException em invalid_grant. Erros reais continuam 503 e reprovam a bateria. A segunda resposta 400 decorre da releitura do token já consumido e da revogação confirmada, não de mascarar uma falha SQL.

O indicativo é conferido sob lock: uma linha removida, associação diferente, família revogada ou token desconhecido falha fechada. O snapshot da localização não é reutilizado para decidir consumo. Não se confia em family_id enviado pelo cliente; esse campo nem integra o contrato HTTP.

## Índices e schema

Os índices já existentes bastam: PRIMARY(id) em famílias, PRIMARY(verifier) em refresh/access/activity e os índices family_id criados para as FKs. Nenhuma migration ou índice novo. A captura privada inclui SHOW INDEX das quatro tabelas; os acessos críticos novos usam igualdade nas PKs, não varredura de UPDATE com semijoin. O lock_version continua sendo atualizado sob a mesma transação.

## Harness, diagnóstico e privacidade

`--quati-innodb` inicia sempre outro processo mysqld/mariadbd com --no-defaults, datadir novo e senha aleatória de teste. Confere @@datadir antes de criar os dois bancos e antes de operações dos helpers. Não aceita DSN de fora, não lê .env real e não abre o serviço de produção. O ambiente de testes não herda os marcadores/credenciais MySQL do chamador: só o runner injeta o marcador que acabou de gerar.

SHOW ENGINE INNODB STATUS e innodb_print_all_deadlocks são usados somente nessa instância descartável. Os arquivos são privados (diretório 700, arquivos 600). Literais SQL e payloads físicos são removidos das evidências retidas; preservam-se queries, índices, modos de lock, transações e heap/page para análise. Dados e senha da instância são removidos depois de encerrar somente o processo iniciado pelo runner.

O contador MySQL 8 é obtido de INNODB_METRICS.lock_deadlocks; MariaDB pode oferecer Innodb_deadlocks em SHOW GLOBAL STATUS. Ausência de contador não é interpretada como zero. A captura também confere a presença de LATEST DETECTED DEADLOCK e reprova a execução se houver qualquer deadlock ou se o diagnóstico não puder ser obtido. No primeiro ensaio de instrumentação, a variável SHOW STATUS não existia no MySQL 8; o resumo inicial desse contador não foi usado para concluir a reprodução, que foi comprovada pelas quatro falhas e pelos quatro pares de transações. O coletor foi corrigido.

A prova longa de 100 casos usa relógio real. Uma bateria exploratória com relógio PHP congelado terminou 99/100 com um timeout no POST inicial de authorization_code, antes da corrida; não houve grafo/deadlock nessa bateria e ela **não é uma aprovação**. Não atribuímos esse timeout ao deadlock nem o contamos como estabilidade. A bateria completa posterior de 100 casos em relógio real é o gate; os testes temporais continuam separados, com libfaketime somente nos processos PHP.

## Homologação e limites

Executar `node tests/run-continuity-study.mjs --with-innodb` em worktree privada preparada conforme docs/continuity-homologation.md. A sequência cobre regressão PHP/Node/Chromium, prazos com SQLite, clientes existentes, 17 cenários InnoDB temporais/falhas, clientes existentes em InnoDB e 100 corridas novas em InnoDB. Cada bateria usa bancos descartáveis. Nenhum retry automático ou comprovante montado manualmente a partir de partes aprovadas.

Resultados finais estão em docs/validation.md. As provas temporais cobrem 5/15/30/59 minutos, retorno aos 59, recusa aos 60, 12 horas absolutas, replay, concorrência, revogação, bloqueio, credenciais, MFA, timeout pós-commit e perda de publicação. Não são pentest ou conformance oficial, nem uma garantia de ausência de qualquer deadlock em todos os workloads possíveis; demonstram a correção desse ciclo e os fluxos contratados.

Na primeira execução das regressões de perfil em MySQL, uma asserção tentava abrir o arquivo SQLite inexistente (ENOENT), embora os endpoints tivessem passado. Ela foi portada sem remover a proteção: em MySQL o helper privado varre os valores de todas as tabelas nativas e retorna somente um booleano de presença de CPF; SQLite conserva a verificação dos bytes do arquivo. Não se imprime CPF, dumps ou conteúdo das linhas.

Durante a regressão geral houve duas interrupções adicionais, fora da renovação: uma checagem inicial do servidor temporário sem resposta em 30 s (nenhum caso executado no lote B), e o cenário composto do drawer atingindo seu limite global de 60 s na última etapa de foco. Não contamos essas execuções como aprovação e não aumentamos timeouts. O cenário de drawer preexistente foi dividido em três comportamentos independentes, preservando todas as asserções, tamanhos, temas e limite de 60 s por caso; os três passaram isoladamente. A aplicação e a política de foco não foram alteradas. A regressão geral foi iniciada novamente depois dessa divisão; interrompida externamente após 22 casos aprovados, foi retomada somente nos casos pendentes. A recuperação e as contagens estão discriminadas em docs/validation.md, sem fabricar um comprovante de execução contínua.

## Evidências retidas nesta execução

Os caminhos abaixo são locais e privados, não são artefatos públicos nem requisitos do servidor do consumidor:

| Bateria | Evidência | Resultado |
|---|---|---|
| Base 0.1.38, antes do patch | /tmp/quati-innodb-EOXFX4/innodb-status.txt e server-redacted.log | 4 ciclos; 4 respostas 503 em 20 corridas |
| 100 corridas novas, relógio real | /tmp/quati-innodb-FpQVNc/summary.json | deadlocks=0, latest_deadlock_present=false; 100/100 |
| Prazos e falhas, motor real | /tmp/quati-innodb-Fu04v7/summary.json | deadlocks=0, latest_deadlock_present=false; 17/17 |
| SSO e perfil no MySQL | /tmp/quati-innodb-cFLB57/summary.json | deadlocks=0, latest_deadlock_present=false; 19/19 |

O servidor de homologação produzirá seus próprios caminhos e comprovantes; não copiar estes resumos para simular uma aprovação. A prova executada foi MySQL 8.0.46, não MariaDB. O runner aceita o binário MariaDB quando disponível, mas essa compatibilidade precisa ser conferida no host de destino.

## Integração, configuração e rollback

O Mutum deve atualizar apenas seus pins para o novo commit/árvore publicados, preservando o contrato da 0.1.37/0.1.38. Endpoints, escopos, issuer/sub, prazos, PKCE, cliente e chaves permanecem iguais. Não editar pins neste repositório nem presumir que o consumidor já foi atualizado.

Continuidade permanece desligada por padrão. Nenhuma .env, chave, credencial, cadastro de cliente ou migration real mudou. Nada a atualizar no 1Password nesta entrega. O plano de futura ativação e rollback de famílias continua em docs/oidc-continuity-mutum.md; não restaurar refresh nativo inseguro, tokens antigos ou tombstones. Retornar à 0.1.38 reintroduz o ciclo: preferir manter a funcionalidade desabilitada enquanto se investiga, sem ativação ou merge automáticos.

Fontes primárias para interpretar o grafo (a causa foi provada no motor, não apenas por documentação):

- https://dev.mysql.com/doc/refman/8.0/en/innodb-locks-set.html
- https://dev.mysql.com/doc/refman/8.0/en/innodb-transaction-isolation-levels.html
- https://dev.mysql.com/doc/refman/8.0/en/innodb-consistent-read.html
