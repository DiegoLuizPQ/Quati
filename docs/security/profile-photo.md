# Foto de perfil — 0.1.8

Referências consultadas em 20/10/2026:

- [OWASP File Upload Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html): lista de formatos permitidos, validação real do conteúdo, limites, recriação da imagem, autorização/CSRF e armazenamento fora da raiz web.
- [Google: mudar a foto da conta](https://support.google.com/accounts/answer/27442?hl=pt-BR): acesso por Dados pessoais, iniciais quando não há foto, prévia, corte, rotação e confirmação.
- [PHP/GD: imagecreatefromstring](https://www.php.net/manual/en/function.imagecreatefromstring.php): decodificação efetiva e tratamento de imagens inválidas.

## Implementação

Aceita JPG, PNG e WebP de até 4 MiB, 16 milhões de pixels, 8192 pixels por lado e mínimo de 32 pixels por lado. Confere extensão, MIME por Fileinfo e cabeçalho; decodifica com GD, limita memória e transforma em JPEG de 384 × 384. Não confia no MIME informado pelo navegador nem no nome original para armazenar. SVG, GIF, HEIC, arquivos executáveis e formatos fora da lista são recusados. Corrige as oito orientações EXIF de JPEG, aplica corte/zoom/rotação validados no servidor e recria os pixels sem preservar EXIF/GPS, comentários, nome original ou conteúdo anexado.

O envelope usa o Crypto existente: XChaCha20-Poly1305, nonce aleatório, chave versionada em DATA_KEYS e contexto `avatar:<id>`, que autentica a propriedade. O nome é um HMAC do identificador interno usando a chave de índice existente. Arquivos `.enc` em `var/private/avatars`, diretório 0700, arquivos 0600, escrita temporária já criptografada e troca por rename atômico. Não manter histórico; substituição e remoção retiram o arquivo anterior do armazenamento ativo. Backups obedecem à política de retenção operacional.

O upload multipart original passa pelo arquivo temporário normal do PHP durante a requisição; ele não é movido para armazenamento permanente e o PHP o remove ao final. O armazenamento permanente contém somente a versão processada e criptografada. A foto é descriptografada em memória para a resposta HTTPS da própria conta. Isso é criptografia em repouso, não criptografia ponta a ponta.

GET `/conta/foto` depende de sessão válida; não aceita identificador de outra pessoa e não publica URL de arquivos. Usa JPEG fixo, nosniff, no-store/private e Cross-Origin-Resource-Policy same-origin. POST exige sessão, origem e CSRF, com limite de 20 operações por IP/conta em 15 minutos. Registra apenas o evento de alteração/remoção na auditoria. Não compartilha a foto com provedores externos ou claims OIDC neste incremento.

A exportação de dados inclui a foto JPEG processada em base64. Remoção pode ser feita sem informar a senha, por ser uma ação de perfil, com sessão e CSRF. A solicitação de exclusão da conta permanece no fluxo existente de análise; não foi criada exclusão automática de toda a conta.

## Uso e operação

Dados pessoais → Foto do perfil. Modal nativo com foco contido, Escape, cancelar, seleção de arquivo, prévia circular, arraste por mouse/toque, setas de teclado, zoom e giro. Seleção e cancelamento são locais; só o botão Salvar envia o original e o corte. Sem JavaScript há formulário multipart com corte central e remoção. Mensagens de resultado são toasts. Mantém as iniciais quando não há foto.

Requer PHP GD com JPEG/PNG/WebP, EXIF e Fileinfo; as extensões estão declaradas no Composer. Nenhuma migração de banco. `public/.user.ini` configura upload de 5M, POST de 6M e memória de 192M para este site; a aplicação continua impondo 4 MiB. Recarregar PHP 8.3 FPM na atualização para aplicar imediatamente. Uma configuração administrativa do pool/webserver pode prevalecer; nesse caso revisar os limites no Hestia, sem publicar phpinfo.

`var` já é ignorado pelo Git. O servidor somente recebe código. Incluir `var/private/avatars` nos backups privados e guardar DATA_KEYS e EMAIL_INDEX_KEY com os segredos existentes, separados do backup de arquivos. Não trocar essas chaves arbitrariamente. Não colocar fotos no diretório de cache: limpar caches não pode remover fotos reais. Manter PHP/GD e suas bibliotecas corrigidos. O teste PHPUnit usa outra pasta no cache de teste e não toca nas fotos reais.
