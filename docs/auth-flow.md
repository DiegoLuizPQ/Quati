# Login e cadastro sequenciais — Quati 0.1.1

## Login

1. E-mail → Avançar (a mesma tela seguinte para contas existentes e inexistentes).
2. Senha → Entrar na minha conta.
3. Somente para quem ativou MFA: código do autenticador ou código de recuperação → Confirmar. Navegador confiável dentro da validade segue a política já existente.

Trocar e-mail/Voltar cancela qualquer prova de senha pendente. MFA não cria uma sessão autenticada antes de um código válido e não exige reenviar ou armazenar a senha entre telas.

## Cadastro

1. Nome de exibição opcional.
2. E-mail.
3. Senha e confirmação, mantendo a política de 15 a 128 caracteres.
4. Orientação de confirmação por e-mail, com resposta neutra para duplicidade.
5. Após confirmar o link e entrar, escolha **Sim, ativar** ou **Agora não** para a verificação em duas etapas.
6. Ativar abre o autenticador; a configuração só é concluída com um código válido. Os códigos de recuperação são exibidos uma única vez e é solicitada nova entrada. Adiar segue para a conta/produto e permite ativar depois em Minha conta.

A escolha só ocorre após comprovar o controle do e-mail e a senha, sem permitir alterações de segurança em contas alheias via cadastro duplicado. No onboarding, a prova da senha precisa ter menos de 10 minutos para iniciar a configuração do autenticador. A etapa do QR code continua limitada a 10 minutos.

## Interface

Cartão central com a logo Quati, uma tarefa por tela, campos com rótulos, foco no primeiro campo e botões de voltar/avançar. Temas claro e escuro preservam a paleta da marca. Em celulares, o cartão ocupa a largura disponível, sem painel promocional, frases institucionais ou ilustração grande.

## Atualização do servidor

Branch: `feature/quati-auth-sequencial`, baseada em `feature/quati-identity-foundation`. Sem migration e sem dependências novas; CSS compilado já versionado em `public/assets/app.css`. Após atualizar, recrie o cache Symfony com o mesmo usuário e ambiente de execução do site. Não execute PHPUnit no banco do site: use o harness isolado de testes.
