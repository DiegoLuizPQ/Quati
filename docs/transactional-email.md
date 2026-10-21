# E-mails transacionais · 0.1.22

## Arquitetura

`TransactionalEmail` reúne o catálogo de conteúdo de quatro ações (verify/reset/activate/email) e o aviso de segurança. Apresentação em `frontend/templates/email`: base, cabeçalho, botão e rodapé compartilhados; versões HTML e texto para ações e segurança; adaptação de payloads antigos. `AccountService` continua responsável por gerar, invalidar e consumir tokens. O renderer não cria novas ações de negócio.

A outbox mantém `to`, `subject` e `text` e acrescenta `html` dentro do mesmo envelope criptografado, ligado ao ID. Não há migration. A mensagem pronta é gerada na solicitação e sua validade absoluta coincide com `action_tokens.expires_at`: reset/activate 30 minutos; verify/email 1 hora. A espera na fila não renova o prazo. Mensagens antigas sem HTML recebem um layout com conteúdo escapado, mantendo assunto/texto e oferecendo botão somente para um link oficial reconhecido; sua expiração não é inventada.

O worker continua com limite de 50 mensagens, lease de 120 segundos e no máximo 10 tentativas. Falha mantém o payload cifrado para nova tentativa e produz apenas contagens sanitizadas. Sucesso apaga o payload. O Message-ID é estável por item, sem endereço ou token. **SMTP não oferece garantia de exatamente uma entrega**: falha do processo depois da aceitação SMTP e antes da gravação local pode repetir um envio. O ID estável não elimina essa janela.

## Conteúdo e identidade

- Confirmar cadastro, redefinir senha, concluir cadastro pendente e confirmar novo e-mail: finalidade própria, ação direta, prazo relativo desde a solicitação e validade absoluta em Brasília, cópia textual do link e orientação de solicitação não reconhecida.
- Avisos já existentes: senha alterada, e-mail alterado/alteração solicitada, duas etapas ativadas/desativadas. Sem CTA artificial; alterações não reconhecidas orientam revisar a segurança da conta, em vez de ignorar um possível incidente.
- Remetente usa o endereço **já configurado** em `MAIL_FROM`, com nome `Goootech | Quati`. Não altera SMTP, DNS, credenciais ou configuração da Brevo. Cabeçalhos Auto-Submitted e X-Auto-Response-Suppress reduzem respostas automáticas; não se adicionam ou removem rastreamento ou List-Unsubscribe do provedor.
- A logo PNG é a composição da arte original do quati com o lettering Goootech atual, sobre fundo branco para manter legibilidade em clientes com inversão de cores. URL pública estável `/assets/brand/email-goootech-v1.png`, HTTPS da própria instalação, sem token, query de rastreamento ou autenticação. Não remover essa versão enquanto mensagens antigas puderem referenciá-la. Fonte e helper de rasterização em `scripts/build-email-brand.py`; Pillow/CairoSVG são ferramentas opcionais de desenvolvimento, desnecessárias no servidor.

## Compatibilidade e limites

HTML independente do CSS do site, tabelas estruturais com role presentation, estilos essenciais inline, fontes de sistema e largura fluida de até 600 px. O contêiner de Outlook Word tem largura condicional MSO; o botão preserva cor/área de ação com padding alternativo MSO. Se cantos arredondados não forem suportados, permanece retangular. Melhorias móveis e tema escuro são progressivas; o texto/ação continuam presentes sem imagens ou blocos de estilo.

Referências primárias: [Symfony Mailer 7.4](https://symfony.com/doc/7.4/mailer.html), [CSS no Gmail](https://developers.google.com/workspace/gmail/design/css). O navegador local não reproduz o motor Word do Outlook, Gmail ou Apple Mail. A entrega precisa de conferência manual nesses clientes com conta de teste do proprietário; nenhuma mensagem real foi enviada nesta implementação. Não há garantia de eliminar SCL 5/spam por mudar o layout. Histórico/reputação continuam em acompanhamento no chamado Brevo 5627643, segundo o contexto fornecido pelo proprietário.

## Reproduzir sem enviar e-mails

```bash
php8.3 tests/preview-mails.php
```

Gera nove exemplos sintéticos HTML/texto/EML em `var/mail-previews`, sem carregar .env, banco ou SMTP. Tokens fictícios não autenticam ninguém. Abrir o HTML permite revisar; importar EML em um cliente de testes permite conferir sua renderização. Não é equivalente a uma entrega SMTP real. Os testes rápidos usam banco em memória e transporte capturado, com falhas simuladas.

```bash
php8.3 vendor/bin/phpunit tests/TransactionalEmailTest.php --no-progress
npm test
```

Playwright deve ser executado pelo launcher isolado; o teste de e-mail não registra rotas públicas de prévia nem envia mensagens. O router do harness foi atualizado para servir os SVGs versionados que a marca atual já utiliza.

## Evidências

Capturas do ambiente isolado, com endereços localhost e tokens fictícios; as mensagens reais usam APP_ORIGIN da instalação.

![Confirmação no computador](email-previews/confirmation-desktop.png)
![Recuperação no celular](email-previews/recovery-mobile.png)
![Aviso de segurança em modo escuro](email-previews/security-dark.png)
