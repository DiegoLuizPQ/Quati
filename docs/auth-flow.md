# Login e cadastro sequenciais — Quati 0.1.1

## Login

1. E-mail → Avançar (a mesma tela seguinte para contas existentes e inexistentes).
2. Senha → Entrar na minha conta.
3. Somente para quem ativou MFA: código do autenticador ou código de recuperação → Confirmar. Navegador confiável dentro da validade segue a política já existente.

Trocar e-mail/Voltar cancela qualquer prova de senha pendente. MFA não cria uma sessão autenticada antes de um código válido e não exige reenviar ou armazenar a senha entre telas.

## Cadastro

1. Nome de exibição opcional.
2. E-mail.
3. Senha e confirmação, mantendo a política de 8 a 128 caracteres.
4. Orientação de confirmação por e-mail, com resposta neutra para duplicidade.
5. Após confirmar o link e entrar, escolha **Sim, ativar** ou **Agora não** para a verificação em duas etapas.
6. Ativar abre o autenticador; a configuração só é concluída com um código válido. Os códigos de recuperação são exibidos uma única vez e é solicitada nova entrada. Adiar segue para a conta/produto e permite ativar depois em Minha conta.

A escolha só ocorre após comprovar o controle do e-mail e a senha, sem permitir alterações de segurança em contas alheias via cadastro duplicado. No onboarding, a prova da senha precisa ter menos de 10 minutos para iniciar a configuração do autenticador. A etapa do QR code continua limitada a 10 minutos.

## Interface

Cartão central com a logo Quati, uma tarefa por tela, campos com rótulos, foco no primeiro campo e botões de voltar/avançar. Temas claro e escuro preservam a paleta da marca. Em celulares, o cartão ocupa a largura disponível, sem painel promocional, frases institucionais ou ilustração grande.

## Atualização do servidor

Branch: `feature/quati-auth-sequencial`, baseada em `feature/quati-identity-foundation`. Sem migration e sem dependências novas; CSS compilado já versionado em `public/assets/app.css`. Após atualizar, recrie o cache Symfony com o mesmo usuário e ambiente de execução do site. Não execute PHPUnit no banco do site: use o harness isolado de testes.

## Recuperar cadastro pendente (0.1.4)

O mesmo ponto de entrada `/recuperar` atende quem já confirmou o e-mail e quem abandonou o cadastro:

- Conta confirmada: envia o link de redefinição já existente.
- Conta ativa com e-mail pendente: emite um token `activate`, de 32 bytes aleatórios, válido por 30 minutos. O e-mail leva a `/concluir-cadastro#token=...`, onde a pessoa define e confirma uma nova senha.
- Conta inexistente ou inativa: mantém a mesma resposta pública, sem criar conta ou emitir token.

Pedir o link não confirma o e-mail, não muda a senha e não invalida links anteriores. Abrir a página com GET também não altera a conta, evitando ativação por scanners de e-mail. Apenas POST com CSRF, token válido e senhas iguais dentro da política confirma o endereço e grava a nova senha, na mesma transação.

Ao concluir, `credentialsChanged` invalida todos os links pendentes, sessões e navegadores confiáveis e incrementa a versão de segurança. O identificador da conta é preservado, e MFA existente nunca é removido. O usuário recebe um aviso de alteração e precisa entrar com a nova senha; não há login automático. A escolha opcional de MFA e a continuidade SSO ficam preservadas.

Tokens são guardados como verificadores SHA-256, e mensagens/links ficam na outbox cifrada. A origem do link vem de `APP_ORIGIN`, não de headers enviados pelo solicitante. Reutilização, finalidade incorreta, expiração, CSRF, senhas inválidas e resposta neutra são cobertos por regressão. A UI de confirmação oferece acesso à recuperação e a tela do link permite solicitar um novo quando necessário.

Referência de revisão: https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html

## Navegação da conta (0.1.5)

`/conta` mostra um resumo compacto. O parâmetro `secao` aceita somente `inicio`, `perfil`, `seguranca`, `dispositivos`, `atividade` e `privacidade`; valor desconhecido volta para `/conta`. A seção selecionada é renderizada no servidor, com navegação acessível também sem JavaScript. Os endpoints POST existentes são mantidos; retornos de edição e validação direcionam à seção da ação.

Diretrizes e limites de texto em `docs/ui-guidelines.md`.

### Navegação simplificada (0.1.7)

O menu principal contém Início e Dados pessoais. Dentro de Dados pessoais há quatro opções: Segurança, Dispositivos, Atividade e Privacidade. As URLs e ações de cada seção continuam válidas, com retorno a Dados pessoais e indicação do grupo ativo.

### Foto de perfil (0.1.8)

Dados pessoais permite selecionar, ajustar e salvar/remover uma foto opcional. O avatar aparece no cabeçalho e no resumo. A leitura exige sessão e retorna somente a foto da própria conta. Segurança e operação: `docs/security/profile-photo.md`.

### Menu da conta (0.1.10)

Clicar na foto/inicial do cabeçalho abre Dados pessoais e Sair. A lateral mantém Início e fica reservada às áreas do sistema. As configurações continuam dentro de Dados pessoais; Sair continua POST com CSRF. Dropdown nativo com suporte a teclado, Escape e clique externo.

### Sessão inválida (0.1.11)

Sessão expirada, inativa ou revogada remove primeiro o token de autenticação em memória e depois invalida a sessão PHP. A resposta redireciona para `/entrar`; a próxima requisição é anônima e apresenta o formulário. Evita que o firewall grave novamente a autenticação antiga na sessão recém-criada. Não reinicia sessões válidas a cada atualização de versão.

## CPF obrigatório · 0.1.29

Cadastro em quatro telas: nome → e-mail → CPF → senha. CPF aceita 11 dígitos ou pontuação padrão; valida ambos os dígitos verificadores e rejeita repetidos. Sem CPF válido, não cria conta. Duplicidade mantém resposta pública neutra sem criar outra conta nem enviar confirmação à conta existente.

Contas anteriores permanecem com campos nulos até o próximo acesso. Senha e MFA continuam sendo exigidos antes de `/conta/cpf`; a sessão fica restrita a essa tela e à saída. O gate também alcança sessões já abertas. CSRF, limite de tentativas e atualização condicional impedem submissão cruzada, abuso e substituição de CPF já gravado. A conclusão retoma a escolha opcional de MFA ou SSO pendente; nenhum produto recebe CPF. A autorização, a troca de códigos e o userinfo OIDC consultam a presença do CPF, inclusive para artefatos emitidos antes da atualização. JWTs já entregues a terceiros continuam sujeitos à validade e às verificações desses produtos.

CPF armazenado em AEAD com contexto por usuário e unicidade por HMAC contextual com índice UNIQUE no banco, inclusive para concorrência. Nunca é gravado em logs, e-mails ou claims. Perfil mostra somente máscara; exportação autenticada inclui o valor do titular. Rotação de EMAIL_INDEX_KEY exige reconstruir também os índices CPF em procedimento controlado; não trocar a chave isoladamente.

A validação local verifica formato e dígitos, não situação cadastral nem titularidade na Receita. Não há consulta externa, biometria ou prova documental nesta entrega; eventual disputa de CPF exige análise assistida, sem revelar a conta associada. Não liberar CPF por conta inativa/exclusão solicitada automaticamente.

### Transição Goootech 0.1.34

A aprovação automática e o retorno nativo continuam em formulários POST da mesma
origem. CSRF, request e ticket permanecem nos campos existentes, sem tickets na
URL. Nenhuma política de confiança, consentimento externo, sessão ou MFA mudou.
A tela mostra a marca e “Conectando…” com indicador circular central de 80 px.
O botão `Continuar` fica invisível e fora da navegação por teclado inicialmente.
Após oito segundos, CSS revela a recuperação manual, inclusive com o bundle
bloqueado ou JavaScript desativado. O módulo libera o botão após esse mesmo prazo
se a navegação não terminar; bloqueia submissões simultâneas nesse intervalo.
Em erro síncrono de submissão ou retorno pelo histórico, a recuperação é imediata.
O rótulo permanece estável. Reutilizar um ticket continua sendo rejeitado pelo
backend, inclusive se a primeira tentativa tiver sido consumida. Não há retry
automático adicional. A preferência de movimento reduzido deixa o anel estático,
sem eliminar o prazo da recuperação. Consentimentos explícitos não usam essa tela.
