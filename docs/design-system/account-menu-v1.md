# Goootech — Menu de Conta v1

Referência aprovada: Mutum 0.2.0, commit `9f648a3177d56ab521a3ae54e3948e31e1a1302a`, arquivos `frontend/templates/app.twig`, `frontend/src/app.css` e `frontend/src/app.js`. O botão Atualizar dados e os estados explicativos de carregamento do Mutum não pertencem ao componente. Implementação nativa Quati 0.1.33, sem importação de assets, JavaScript ou dados do servidor Mutum.

## Composição

1. Avatar pequeno do cabeçalho abre o painel. O aplicativo preserva seu cabeçalho: no Quati, Tema continua à esquerda do avatar, com os mesmos tamanhos/posições da versão anterior.
2. Painel arredondado, com um cartão superior de fundo suave.
3. Avatar grande centralizado acima do nome; nome, e-mail e CPF mascarado centralizados nessa ordem.
4. Ações abaixo do cartão: Dados pessoais e Sair, com ícones de pessoa e saída à esquerda. Não acrescentar botão de sincronização ou texto explicativo.

No Quati, reutilizar `hasAvatar`, `app.user.name`, `app.user.email` e `maskedCpf`. A imagem vem de `/conta/foto`, autenticada e privada. Se não houver foto, usar o ícone de pessoa do sistema, sem depender de rede. Não renderizar CPF completo; apenas a saída já mascarada do serviço existente, `***.***.***-NN`. Ausência de CPF não cria linha explicativa. Nome e e-mail são escapados pelo Twig; nomes extensos e endereços longos quebram linha, sem corte que esconda informações.

## Tokens locais do componente

Estes tokens ficam no painel e não alteram as cores do restante do produto. Outros frontends podem mapear os mesmos valores aos seus próprios tokens.

| Token Quati | Claro | Escuro | Uso |
| --- | --- | --- | --- |
| `--account-menu-bg` | `#FFFFFF` | `#0F1724` | Painel externo |
| `--account-menu-card` | `#F7F2ED` | `#182538` | Cartão superior e fundo do avatar |
| `--account-menu-text` | `#153052` | `#F5F1EB` | Nome, e-mail, ações e ícones |
| `--account-menu-muted` | `#526174` | `#C8D0DC` | CPF mascarado |
| `--account-menu-border` | `#D8CDC2` | `#46556B` | Borda externa |
| `--account-menu-focus` | `#984A27` | `#E5A578` | Contorno de foco |
| `--menu-hover` | `#E3EDF7` | `#314B68` | Linha selecionada por mouse ou teclado |
| `--menu-active` | `#CBDDEE` | `#3E5D7C` | Estado pressionado |

Cartão/painel seguem a paleta do Mutum. O destaque azul mais evidente já aprovado no Quati foi preservado para hover e foco das ações, sem depender apenas da mudança de cor do texto. A cor é definida por token e pode ser reutilizada nos próximos produtos.

## Medidas e tipografia

| Elemento | Especificação |
| --- | --- |
| Painel | 360 px; máximo largura da viewport menos 32 px; padding 12 px |
| Raio externo / cartão | 28 px / 20 px |
| Distância do cabeçalho | 12 px |
| Alinhamento horizontal | Direita a 28 px no desktop e 16 px no celular |
| Sombra | `0 12px 48px #0003` |
| Cartão superior | Padding vertical 24 px, horizontal 16 px |
| Avatar grande | 76 × 76 px; circular; imagem `object-fit: cover`; margem inferior 16 px |
| Ícone do avatar alternativo | 30 × 30 px, traço 1,7 |
| Nome | 21 px, peso 700, altura de linha 1,2, margem inferior 6 px, tracking −0,4 px |
| E-mail | 14 px, altura de linha 1,5, margem inferior 12 px |
| CPF | 12 px, altura de linha 1,5 |
| Ações | Altura mínima 48 px; padding 12 × 18 px; gap 12 px; raio 20 px |
| Texto / ícones das ações | 15 px, peso 550 / 21 × 21 px |
| Foco nas ações | Contorno sólido de 3 px, offset 3 px; mesmo fundo de hover |

Fonte do painel: `Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif`, como a referência. Nenhuma fonte externa é carregada: usar Inter se disponível localmente, com fallback nativo. Os demais elementos do Quati mantêm sua tipografia.

## Responsividade e interação

Abaixo de 800 px, usar o alinhamento de 16 px do lado direito. Manter avatar de 76 px e a mesma hierarquia, inclusive em 320 px. O painel nunca deve gerar rolagem horizontal. A altura máxima é a altura dinâmica da viewport menos a altura do cabeçalho e 24 px. Apenas o painel rola quando necessário, sem comprimir o cartão ou esconder as ações. Não aplicar rolagem permanente quando todos os itens couberem. `overscroll-behavior: contain` evita encadear a rolagem interna ao fundo.

No Quati, usar o disclosure nativo `details/summary`, aproveitando abertura/fechamento e fallback sem JavaScript. O JavaScript local sincroniza `aria-expanded`, fecha por pointerdown externo, saída de foco e ESC. ESC devolve o foco ao avatar. Tab segue a ordem natural: avatar → Dados pessoais → Sair → próximo elemento da página; não usar focus trap nem `role=menu` sem implementar o modelo completo de teclado de um menu ARIA. Abrir/fechar também deve funcionar com toque. Não incluir elementos focáveis no cartão de identidade.

Testes de tamanho incluem 1440×900, 390×844, 320×480, 720×450 (viewport CSS equivalente a desktop 1440×900 com zoom de 200%) e 320×240 (altura insuficiente, com rolagem interna). O caso de zoom usa redução da viewport CSS, sem alegar que houve teste manual dos controles de zoom de um navegador com interface gráfica. Conferir texto extenso e foco nas ações, nos dois temas.

## Ações e segurança por produto

Dados pessoais no Quati aponta para `/conta?secao=perfil`. No Mutum, o mesmo item pode apontar para o Quati por URL fixa. A identidade visual não exige copiar endpoints.

Sair no Quati mantém o formulário real `POST /sair`, CSRF `logout` e a revogação da sessão central. Não substituir por GET, link, fetch sem CSRF ou logout local do produto. Nenhum endpoint ou chamada OIDC é criado para montar o menu. CPF completo e tokens nunca devem entrar no markup, URL, atributos de dados ou armazenamento do navegador. A foto continua protegida pela sessão e pelo serviço de armazenamento privado do Quati.

A alteração do componente não muda APIs de CPF/foto, política OIDC, cadastro do cliente Mutum, permissões de empresas, MFA ou os formulários de edição. Cada produto deve preservar sua própria semântica de autenticação e saída.

## Implementação e regressão Quati

- `frontend/templates/account.html.twig`: cartão e dados já autorizados.
- `frontend/styles/app.css`: tokens e estilos limitados ao componente.
- `frontend/scripts/account-menu.js`: disclosure e foco; sem requisições remotas.
- `tests/e2e/account-menu-v1.spec.mjs`: composição, dimensões, temas, dados mascarados, overflow, altura curta, teclado, toque, foto e logout/CSRF/revogação.
- `tests/e2e/portal.spec.mjs`: comportamento existente de menu, hover, cabeçalho, modal e navegação.
- `tests/IdentityTest.php`: dados escapados/mascarados, ações e sessão central.

Os testes de navegador só devem rodar por `npm test` em cópia isolada, com contas, chaves e bancos sintéticos.
