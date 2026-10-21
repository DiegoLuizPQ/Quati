# Inventário de dados — proposta para revisão

| Dado | Finalidade / base proposta | Acesso e proteção | Retenção proposta |
|---|---|---|---|
| ID opaco | Vincular identidade; execução de contrato | Portal/claims mínimos | Vida da conta; exclusão sob análise |
| E-mail | Login e avisos; contrato / legítimo interesse a validar | Cifra AEAD e índice HMAC; sem plaintext no log | Vida da conta |
| CPF | Unicidade de cadastro; base a aprovar pelo responsável | AEAD por usuário + HMAC único; máscara no perfil; somente titular na exportação | Vida da conta; exclusão sob análise |
| Nome opcional | Apresentação; contrato | Cifra AEAD; exportação ao titular | Vida da conta |
| Hash senha | Autenticar; contrato | Argon2id; nunca exportar hash | Até troca/exclusão |
| TOTP | Segundo fator; segurança | AEAD/chave própria | Até revogação |
| Códigos de reserva | Recuperação do segundo fator | Hash de segredo aleatório; uso único | Até consumo/regeneração |
| Sessões/dispositivos | Segurança; legítimo interesse a validar | Verificadores; sem fingerprint; rótulo resumido de navegador/OS | Expiração + 30 dias |
| IP derivado HMAC | Controle de abuso | Sem IP bruto persistido | 24 h |
| Auditoria | Segurança e defesa de direitos | ID/ação/resultado; sem credenciais | 90 dias propostos |
| Outbox de e-mail | Entrega confiável de notificações | Payload cifrado; worker restrito | 24 h após envio; falhas em até 7 dias |

CPF coletado para unicidade de conta: AEAD por usuário, índice HMAC separado e único, exibição mascarada e exportação autenticada do titular. Não integra claims OIDC nem logs/e-mails. CNPJ, telefone e dados biométricos não coletados. Operador SMTP, região e termos a definir antes de piloto. Bases legais/prazos são propostas de engenharia, não parecer jurídico. Exportação autenticada sem hashes/segredos; exclusão é solicitação para análise de vínculos/obrigações, não destruição automática indiscriminada. Backup segue prazo aprovado e expiração própria. Solicitações e incidentes exigem runbook e responsável da Goootech.

O OP armazena apenas ID opaco, confirmação e ponteiros internos de sessão. E-mail/nome só são acrescentados ao userinfo depois da validação do access token, sem persistência duplicada em claro. A checagem de senhas usa Pwned Passwords pelo validator Symfony, com prefixo de hash e resposta k-anônima; incluir esse operador na revisão de privacidade.
