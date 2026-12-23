# Navegação responsiva da conta · 0.1.35

## Causa da barra horizontal

Reprodução em Chromium, na página de perfil da 0.1.34, antes da mudança:

| Viewport | `.account-sidebar.clientWidth` | `.account-sidebar.scrollWidth` |
| --- | --- | --- |
| 801 / 1024 / 1120 px | 200 px | 227 px |
| 1280 / 1440 px | 224 px | 241 px |

O documento em si mantinha `scrollWidth === clientWidth`. A barra era **interna
à sidebar**: a antiga `.account-nav { align-self: start }` continuava ativa numa
filha de flexbox e permitia a largura intrínseca da navegação. O texto sem quebra,
paddings, ícone e gap ultrapassavam a área útil. Com `overflow-y: auto`, o outro
eixo computava `auto` e passava a oferecer rolagem horizontal. A redução da coluna
para 200 px em 1120 tornava a diferença maior. Esconder overflow no documento não
resolveria essa origem.

A navegação agora estica dentro da área útil (`align-self: stretch`, `width: 100%`,
`min-width: 0`); links têm espaçamento compatível e texto pode quebrar. A sidebar
mantém 224 px em todo desktop. Removidas as regras antigas da conta em 1050/720 px,
as versões antigas do menu mobile e os links soltos. Grids de campos usam
`minmax(0, 1fr)` e formulários/painéis têm dimensionamento limitado à área útil.
Não foi aplicado `overflow-x: hidden` ao html ou body. O overflow interno já
existente do dropdown v1 e do agrupamento de campos permanece local e inalterado.

## Componente

- `frontend/templates/_account-navigation.html.twig`: destinos compartilhados por
  sidebar, drawer e alternativa sem JavaScript. `/conta` e endereço fixo
  `https://mutum.goootech.net/entrar`. Na versão 0.1.42, logo abaixo de Gerenciar empresas,
  CasaPlanejada abre `https://casaplanejada.goootech.net/entrar.php` na mesma aba, sem parâmetros nem tickets.
- `frontend/templates/account.html.twig`: botão com `aria-controls`,
  `aria-expanded` e `aria-haspopup=dialog`; diálogo nativo com nome Menu, fechar
  e navegação própria. Nenhum link adicional solto acima do conteúdo.
- `frontend/scripts/account-navigation.js`: `showModal()` torna o fundo inerte;
  foco inicial no fechar, Tab/Shift+Tab cíclicos, ESC nativo, clique/toque externo
  e links fecham. Ao fechar, foco volta ao botão. Ao passar para desktop, fecha e
  foca a marca visível. Menu de avatar é fechado antes de abrir o drawer.
- `frontend/styles/app.css`: cores existentes, cápsulas, ícones locais, toque de
  44 px, foco visível e temas. Drawer com margem 12 px, largura máxima 320 px,
  cantos 24 px, altura da viewport dinâmica menos 24 px e rolagem vertical interna
  se necessária. Animação breve de entrada, desativada com redução de movimento.
  O corpo tem apenas a rolagem **vertical** bloqueada enquanto o modal está aberto.

Sem JavaScript, o botão fica oculto e uma navegação agrupada substitui o drawer
no celular; desktop mantém sua sidebar. Não há dependências, CDN ou mudanças de
backend/OIDC. A seleção Início é marcada apenas em `/conta`, como antes.

## Breakpoints

| Largura CSS | Comportamento |
| --- | --- |
| Até 800 px, inclusive | Cabeçalho 64 px; botão, marca, tema e avatar; drawer; sidebar oculta |
| A partir de 801 px | Cabeçalho 72 px e sidebar sticky de 224 px; botão oculto |
| Até 1120 px | Menor padding no conteúdo; não altera mais a largura da sidebar |
| Até 480 px | Padding/tipografia dos campos e espaçamento dos editores |
| Até 380 px | Marca compacta (símbolo 30 px, texto 90 px), controles preservados |

720/1050 px continuam atendendo estilos gerais de outras páginas, mas não
substituem mais o grid/navegação da conta. Desktop e celular consomem os mesmos
links. O dropdown de conta v1 mantém seu posicionamento e composição. Sua largura máxima
é relativa ao cabeçalho (`100% - 32px`), em vez de `100vw - 32px`, preservando
as margens também quando a barra vertical tradicional ocupa parte da viewport.

## Regressão

`npm run validate` preserva saída resumida e logs privados. O lote A inclui
`account-responsive`: seis seções em 15 dimensões × dois temas; editores longos;
sidebar sem scroll horizontal interno; controles e dropdown, incluindo Chromium
com barras tradicionais habilitadas (largura útil menor que `innerWidth`); drawer, foco,
clique, toque, Tab, ESC, resize e alternativa sem JS. Mede `scrollWidth`,
`clientWidth` e retângulos reais, sem apenas conferir classes. A verificação de
200% combina reflow de viewport CSS 640×400 (equivalente a 1280×800 em zoom 200%)
e escala CSS de 200% no desktop; não automatiza os controles de zoom da janela do
Chrome. O SSO usa provedor real e RP confidencial no sandbox; só o teste intercepta
o endereço de entrada do Mutum para o produto sintético. Sem produção.
