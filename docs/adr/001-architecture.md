# ADR-001 — Quati: identidade central da Goootech

Data: 2026-10-19. Estado: implementação inicial; piloto condicionado aos gates abaixo.

## Decisão
Portal PHP 8.3+ e Symfony 7.4 LTS; MySQL 8.4 em produção. SQLite somente para testes locais rápidos. Backend e frontend separados por diretórios; HTML/Twig, CSS e JS locais com build npm. Framework de segurança Symfony; Argon2id nativo; AEAD Sodium para e-mail e TOTP; HMAC de índice separado. A partir de 0.1.29, CPF cifrado com índice HMAC único identifica cadastros duplicados; não integra claims OIDC. Sem CNPJ, licenças, estoque ou permissões dos produtos no Quati.

OIDC pertence ao SimpleSAMLphp + módulo OIDC, em runtime/configuração separado do portal. Não escrever JWT/OIDC/WebAuthn próprios. Sessões do portal são locais, revogáveis e sem cookie Domain. Provedor OIDC só pode ser habilitado após PoC Code+PKCE S256, conformance e replay/revogação. Passkeys e upstream Google/Microsoft ficam em fase própria, sem botões falsos.

## ADR-002 — Dados e chaves
E-mail cifrado desde o primeiro incremento; índice HMAC-SHA-256 normalizado; chaves distintas para dados, índice e MFA, fora do Git e do banco. Envelope com key id para leitura de chaves antigas. Hash de senha Argon2id com memória 64 MiB, tempo 3 e paralelismo 1; benchmark antes do piloto. Sem senhas reversíveis, tokens no localStorage ou coleta de credenciais por produtos.

## ADR-003 — Autenticadores e recuperação
8 a 128 caracteres Unicode NFC, sem regra artificial de composição. Bloqueio de senhas comuns e validação Symfony NotCompromisedPassword quando habilitada com fail-closed. TOTP por biblioteca mantida, códigos de reserva de uso único. Recuperação de senha preserva MFA, revoga sessões e dispositivos; não remove o segundo fator. Sem fluxo automático de recuperação total de fatores. Mudanças críticas exigem prova recente de senha e segundo fator. Sem papel administrativo web neste incremento.

## ADR-004 — Sessões e confiança de navegador
Sessão autenticada: 30 min de inatividade, 12 h absolutas. Dispositivo confiável: cookie aleatório de 256 bits, verificador no banco, 30 dias absolutos sem renovar silenciosamente; nunca elimina a senha e nunca autoriza alteração de credenciais. Opcional e revogável. User-agent é rótulo informativo, não prova da máquina. Mudanças de senha/MFA invalidam confiança e sessões. Não usar fingerprint invasivo.

## Gates
Somente ambiente de teste até registrar: e-mail real, HTTPS, MySQL, backups restaurados, testes OIDC com consumidores, passkeys/admin forte, pentest e avaliação LGPD. Uma lista de pendências não equivale a aprovação de produção.
