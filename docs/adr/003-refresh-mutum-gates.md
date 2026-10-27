# ADR — Refresh do Mutum: não habilitar o grant nativo sem controles de família

Data: 27/10/2026. Estado: **bloqueado para habilitação; diagnóstico reproduzido**.

O motor pinado faz rotação simples, mas a prova real isolada demonstrou consumo concorrente duplo, descendente aceito após replay e renovação nativa depois da revogação da sessão central. A entrada pública Quati continua recusando refresh. Não foram alterados vendor, protocolo, banco, chaves ou cadastro do cliente.

Aplicamos a condição de parada aprovada: não implementar um OAuth próprio para preencher lacunas essenciais. Próximo passo é avaliar evolução upstream/extensão suportada ou outro componente OIDC em PoC, com decisão separada. O contrato proposto, evidências, modelo alvo, atividade central de 30 min e critérios de homologação estão em [renovação Mutum](../oidc-refresh-mutum.md).

Isso não entrega a meta de uma hora contínua no Mutum e não é autorização para ativar refresh em produção. A política e os endpoints atuais continuam valendo. Nenhuma atualização de segredos ou do 1Password é necessária.
