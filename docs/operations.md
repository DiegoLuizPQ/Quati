# Operação, incidentes e reversão

## Rotina

- Monitorar liveness `/saude` e readiness separado (MySQL/OP/SMTP), fila de e-mails, idade da mensagem mais antiga, tentativas, falhas de login, erro de chaves, disco, certificados e indisponibilidade.
- `quati:mail:deliver` a cada minuto; `quati:cleanup` diariamente. Logs sem payload SMTP, links, tokens, senhas, seeds ou e-mails integrais. Registre quantidade/ID/correlation_id, ação e resultado.
- Aplicar patches em PHP, SO e dependências em branch, com testes e auditoria. Não habilitar debug ou profiler em ambiente com dados reais.
- Revalidar os prazos propostos de retenção antes do piloto. A limpeza implementa 90 dias para auditoria e diário de segurança, janela de expiração+30 dias para sessões/dispositivos, 24 h após envio e 7 dias máximos para outbox, expiração+24 h para artefatos de uso único.
- O usuário web não possui administração privilegiada. Registro de cliente OIDC é CLI e exige revisão. Nenhuma senha padrão de administrador foi criada.

## Chaves e rotação

1. Backups dos bancos e das chaves são separados, cifrados e acessíveis por identidades distintas.
2. Para dados/MFA, acrescente uma chave nova ao keyring, mantenha a anterior para leitura e altere apenas `*_ACTIVE_KEY` para novas escritas. Os envelopes têm versão/key_id e AAD com finalidade/usuário.
3. Recriptografar registros antigos exige job específico e teste: **não há comando automático de recriptografia em massa nesta versão**. Não retire a chave antiga até terminar a migração e encerrar a retenção dos backups que dependem dela. Há teste de leitura antiga/escrita nova.
4. A chave HMAC de e-mail exige migração coordenada dos índices e tratamento de unicidade; não basta substituí-la. A normalização atual é Unicode NFC, trim e comparação de e-mail sem diferença de caixa, documentada como política do serviço.
5. Chaves de assinatura OIDC usam recursos de rollover do módulo oficial: publicar chave pública nova antes de trocar a privada ativa, respeitar o cache/JWKS dos consumidores e testar tokens antigos. Não automatizado nem homologado nesta entrega.

## Backup e restauração

Definir formalmente RPO/RTO com a Goootech antes de produção. Proposta inicial a validar: backup diário cifrado fora do host e binlogs com retenção curta protegida para restauração pontual. Backup inclui os dois bancos, versão do código/lockfiles, configuração e o material de chaves sob processo separado.

Procedimento: criar rede isolada, restaurar bancos e chaves com privilégio mínimo, usar domínio/certificados de staging e SMTP sem destinatários reais; executar migrations em dry-run; testar leitura de campos cifrados, cadastro sintético, login, recuperação, MFA e OIDC. Registrar responsável, horários, checksums, duração e evidências. Nunca chamar um arquivo de backup de “restaurável” sem esse exercício. **Restauração operacional real ainda não executada nesta entrega.**

## Deploy e rollback

Usar releases imutáveis com vendor/locks correspondentes; limpar/aquecer cache antes da troca. Fazer backup e registrar a versão de schema antes das migrations. Esta V1 adiciona tabelas, mas uma reversão por `down()` apaga dados: em uma instalação usada, prefira rollback de código compatível e migração corretiva, não um down destrutivo.

Se houver falha: retirar novos logins do balanceador, desabilitar `SSO_ENABLED`, manter mensagens neutras, preservar evidências e avaliar o estado das sessões existentes. Não reativar uma chave/sessão potencialmente comprometida apenas para restaurar disponibilidade. DDL MySQL não é transacional como dados: verificar a versão registrada após falha de migration antes de repetir.

## Incidente

Conter a origem; preservar logs sanitizados e trilha de alterações; revogar sessões/bindings e rotacionar credenciais afetadas de acordo com o tipo de incidente. Separar identidade comprometida, infraestrutura e chaves: a resposta difere. Avaliar alcance e risco aos titulares, registrar evidências e acionar os responsáveis jurídico/privacidade para decidir comunicações aplicáveis. Conferir os requisitos vigentes da ANPD no momento do incidente; este runbook não substitui análise legal.

## Privacidade

`privacy_requests` é uma fila técnica, não um processo de atendimento concluído. Nomear responsável e SLA, verificar identidade, avaliar vínculos com Mutum e retenções, registrar resposta e somente então excluir/anonimizar conforme decisão aprovada. Exportação cobre dados sob guarda do Quati e exclui segredos; contratos pertencem ao Mutum. O aviso de privacidade está marcado como provisório e deve ser finalizado com canal real antes do piloto.


## Diagnóstico e registros da 0.1.14

Consulte `security/review-2026-10.md`: diário local assinado fora de public, alerta por limiar no logger PHP/Symfony, verificação de integridade via `quati:security:verify` e diagnóstico de permissões/temporários/espaço via `quati:security:check`. Configurar coleta externa, entrega real de alertas e orçamento/monitoramento de disco; a aplicação não configura esses serviços. Não guardar sessões ou temporários em backups. Conservar chaves antigas enquanto houver sessões cifradas válidas e backups dependentes. O diário usa HMAC derivado por finalidade do EMAIL_INDEX_KEY: substituir essa chave exige também planejamento de verificação dos registros históricos, além da migração dos índices de e-mail.
