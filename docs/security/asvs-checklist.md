# Checklist de segurança — escopo implementado e gates

| Área ASVS aplicável | Estado na V1 | Evidência / pendência |
|---|---|---|
| Arquitetura e limites | Implementado | ADRs, inventário e modelo de ameaças antes do schema |
| Senhas e armazenamento | Implementado | Argon2id, NFC, 8–128 por decisão encerrada do proprietário, bloqueio de senhas comuns e verificação de vazamento; benchmark final pendente |
| MFA e recuperação | TOTP implementado | QR local, replay/reserva, prova atual; passkeys e recuperação total de fatores pendentes |
| Sessões | Implementado | Host-only/Secure/HttpOnly/Lax, rotação, idle/absoluto, revogação, navegador confiável e arquivos do portal cifrados |
| Autorização de recursos | Implementado no domínio | Recursos de sessão/dispositivo ligados ao dono; multi-tenant Mutum pendente |
| Validação e injeção | Implementado no escopo | DBAL parametrizado, autoescape, CSP, testes XSS/CSRF/Origin |
| Criptografia | Nativos com envelope | Sodium AEAD, key_id, AAD, chaves distintas; rotação massiva e KMS pendentes |
| Comunicações | Configurado/testado local | HTTPS no browser e TLS para DB remoto; infraestrutura final pendente |
| Dados pessoais | Minimizado | E-mail/nome/CPF cifrados; CPF único por HMAC; sem CNPJ; bases/prazos sujeitos a revisão |
| APIs/protocolo | PoC local | OP mantido, Code+S256, claims verificadas; conformance oficial pendente |
| Logs | Eventos e detecção local | Falhas, bloqueios, trilha assinada e alerta por limiar; destino externo imutável e entrega ao operador pendentes |
| Configuração/cadeia de suprimentos | Locks/audits | Dois Composers + npm; sem CDN, sem segredos; reauditar no deploy |
| Operação e continuidade | Documentado | Backup restaurado, pentest, runbooks exercitados e RPO/RTO ainda gates |

Não é uma certificação ASVS. Validar versão/itens aplicáveis em revisão formal antes do piloto.
