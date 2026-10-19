# Plano de implementação

1. Arquitetura, inventário, ameaças, aceite e dependências — antes de schema/telas.
2. Portal funcional: cadastro, confirmação, login, antiabuso, recuperação, sessões, MFA, dispositivos e perfil.
3. Runtime OP e adaptador padrão: SimpleSAMLphp/OIDC, sem protocolo próprio; PoC/homologação obrigatórias.
4. Contratos dos consumidores/Mutum; nenhum acesso concedido por plano enviado no browser.
5. Passkeys, administradores resistentes a phishing, e-mail transacional contratado, incidentes e direitos.
6. Conformance OpenID/WebAuthn, teste MySQL/concorrência, pentest, restauração, monitoramento e piloto.

Cada entrega informa o que foi testado e o que ainda impede uso real. Instalação no GitHub não realiza deploy no servidor do usuário.

## Estado da entrega 0.1.0

| Fase | Estado |
|---|---|
| 0 · Motor | PoC local com dois RPs concluída; Nexora/Mutum reais e conformance pendentes |
| 1 · Base | Código, chaves, migrations e controles entregues; backup/restauração/infra final pendentes |
| 2 · Identidade | Cadastro, confirmação, login e recovery implementados/testados |
| 3 · Federação | Code+S256 local validado; perfil restrito e experimental |
| 4 · Conta/MFA | Portal, TOTP, reserva, sessões, confiança e step-up local implementados |
| 5 · Mutum | Separação e contratos documentados; API/consumidores reais não alterados |
| 6 · Passkeys/hardening | WebAuthn, pentest, recuperação total e canais operacionais pendentes |
| 7 · Produção | Bloqueada até completar gates, revisão e piloto controlado |
