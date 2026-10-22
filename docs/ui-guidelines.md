# Interface do Quati

## Conta — versão 0.1.12

A referência fornecida pelo proprietário é o painel do Google One: cabeçalho compacto, menu lateral, conteúdo central, bordas discretas, bastante espaço livre e poucas palavras. Preservar a marca e a paleta Quati. Não adicionar slogans, parágrafos promocionais ou explicações repetidas ao lado de controles autoexplicativos.

A página inicial mostra saudação, conta/e-mail/status e três atalhos. Cada configuração tem sua seção: Dados pessoais, Segurança, Dispositivos, Atividade e Privacidade. Início permanece na lateral; Dados pessoais e Sair ficam no dropdown da foto no cabeçalho, inclusive no celular. Segurança, Dispositivos, Atividade e Privacidade são acessados dentro de Dados pessoais. Essas telas indicam o grupo Dados pessoais no dropdown e oferecem um link de retorno. Apenas uma seção é renderizada por vez. Ajuda necessária à execução ou às consequências de uma ação fica dentro do formulário correspondente; não remover rótulos ou avisos de segurança para reduzir texto.

Mobile usa menu expansível nativo; não depende de JavaScript para a navegação. As ações existentes, CSRF, autenticação, prova de senha/MFA e toasts continuam válidos. Após editar ou falhar na validação, a navegação retorna à seção correspondente.

## Regressão de densidade visual

O cenário Playwright `conta limpa` verifica as seis seções em 1440, 390 e 320 pixels. Limita palavras **visíveis** no conteúdo e texto total da página, tamanho de parágrafos visíveis (150 caracteres), ausência de slogans antigos, rolagem horizontal e funcionamento da navegação móvel. Ajuda em details fechado não entra na contagem; a expansão e a presença dos campos também são exercitadas.

| Seção | Limite de palavras visíveis no conteúdo |
|---|---:|
| Início | 120 |
| Dados pessoais | 90 |
| Segurança | 100 |
| Dispositivos | 220 |
| Atividade | 250 |
| Privacidade | 90 |

O limite da página inteira é o da seção mais 60 palavras para navegação e cabeçalho. Os testes usam dados sintéticos estáveis, para não confundir conteúdo fornecido pelo usuário com novas explicações de interface.

Esses limites são critérios objetivos contra excesso de texto, não uma avaliação completa da estética. Capturas desktop, mobile e tema escuro devem ser inspecionadas ao mudar o layout. Não aumentar os limites apenas para contornar um teste; revisar primeiro a necessidade do texto.

## Foto opcional (0.1.8)

Adicionar somente uma linha de foto em Dados pessoais. Edição em modal: instruções curtas de formato/tamanho e corte, sem explicações técnicas na interface. O editor fica fora do orçamento da tela fechada, mas tem regressão própria de largura, navegação por teclado, cancelamento e confirmação no celular. Não ampliar os limites de palavras existentes.

## Modal de foto (0.1.9)

Seleção com avatar ilustrado ou foto atual, ação própria no lugar do campo nativo visível, SVGs locais, fundo discreto e confirmação somente após uma seleção válida. O corte aparece em uma superfície separada com giro e zoom compactos. Referências: [Material dialogs](https://github.com/material-components/material-components-android/blob/master/docs/components/Dialog.md) e [foto da Conta Google](https://support.google.com/accounts/answer/27442?hl=pt-BR). Preservar campo nativo acessível ao teclado e formulário sem JavaScript. O modal inicial tem no máximo 30 palavras visíveis; editor sem rolagem horizontal em 320, 390 e 1440 pixels, com inspeção de tema escuro.

## Menu da conta (0.1.10)

A foto/inicial no cabeçalho abre um dropdown compacto com Dados pessoais e Sair. Não duplicar essas ações no cabeçalho ou na lateral, reservada às áreas do sistema. Início permanece na lateral; em telas menores, as configurações oferecem retorno a Início. O menu usa details/summary nativos, funciona sem JavaScript e recebe fechamento por clique externo, Escape com retorno do foco e saída por Tab. Manter logout POST com CSRF, botões confortáveis e posicionamento dentro da largura de 320 pixels.

## Identidade no dropdown (0.1.12)

O dropdown reúne uma foto/inicial maior, nome e e-mail em um cartão superior, seguido por Dados pessoais e Sair em linhas separadas. Referência: print da Conta Google fornecido pelo proprietário, adaptado às cores Quati e às opções existentes. Não adicionar planos, contas extras ou explicações. Nome e endereço podem quebrar linha; o painel continua dentro da tela em 320 pixels. Manter foto privada, fechamento por teclado/clique externo e logout POST com CSRF.

## Destaque das opções (0.1.13)

Hover e foco de teclado preenchem toda a linha do dropdown com um azul claro visível, como no print de referência. No tema escuro, usar azul mais claro que a superfície da linha. Texto e ícones continuam legíveis; foco tem contorno interno adicional e o clique pressionado tem um tom próprio. A regressão compara a mudança visual do fundo e a equivalência entre mouse e teclado nos dois temas.

## Rolagem da conta (QUI-001 · 0.1.17)

O cabeçalho permanece aderente ao topo (72 px no computador, 64 px até 800 px). A lateral ocupa a altura disponível abaixo dele e permanece visível; em janelas baixas, seu conteúdo pode rolar internamente. No celular, preservar a lateral oculta e o cabeçalho compacto. O conteúdo mantém a rolagem normal da página, sem criar outro painel de rolagem.

Reservar margem de rolagem para campos e controles alcançados por teclado. O menu da foto fica acima das notificações; o diálogo nativo de foto permanece na camada superior. O atalho “Ir ao conteúdo” deve continuar visível quando recebe foco. Não adicionar textos explicativos à interface para este comportamento.

## Edição da foto (0.1.18)

A foto em Dados pessoais tem um lápis sobreposto, sem ampliar a área de clique para a linha inteira. No modal, usar lápis quando existe foto salva e “+” na seleção inicial sem foto. A seleção fica restrita ao disco circular, incluindo foto, aro e ícone; os cantos e o espaço ao redor não abrem arquivos. Remover o botão redundante “Escolher foto”. Preservar o nome acessível do campo, indicador de foco dentro do círculo, abertura com Enter/Espaço, corte/rotação, cancelamento e alternativa sem JavaScript. Durante o corte, o seletor circular fica compacto e permite escolher outro arquivo.

## Espera ao salvar foto (0.1.19)

Ao salvar, substituir os controles do modal por um indicador circular e “Salvando foto…”. Manter o modal aberto e impedir novos envios, edição, remoção e fechamento enquanto a requisição estiver em andamento. Não simular porcentagem ou prazo. Indicar estado ocupado e mover o foco para a mensagem; respeitar movimento reduzido com indicador estático e texto visível.

Enviar o formulário em segundo plano, preservando CSRF, arquivo e corte. Após o redirect do servidor, navegar para Dados pessoais e exibir o toast correspondente. Não seguir o redirect no fetch, para não consumir o toast antecipadamente. Se a conexão falhar, restaurar os controles e permitir repetir o envio sem escolher o arquivo novamente. A alternativa sem JavaScript permanece com envio nativo.

## Marca exibida · 0.1.20

Exibir o símbolo original do quati ao lado do nome Goootech. O lettering vetorial próprio usa formas arredondadas, azul #153052 no tema claro e branco suave #f5f1eb no escuro, junto do cobre já presente no animal. Não depender de fontes externas. Manter favicons e o desenho do animal; o nome técnico do projeto, URLs, issuer OIDC e dados existentes continuam Quati.

A composição compartilhada em `_brand.html.twig` atende login, cadastro, cabeçalho da conta, páginas públicas e erro. Ajustar o tamanho sem esticar o animal ou comprimir letras; conferir 320, 390 e 1440 px nos dois temas. A marca já diz Goootech, portanto não repetir “por goootech” ao lado.

## Informações pessoais · 0.1.23

Nome de exibição e e-mail usam linhas inteiras clicáveis: ícone, rótulo, valor e seta, com a mesma altura e espaçamento. Hover e foco preenchem a linha com azul claro no tema claro e azul contrastante no escuro; o teclado recebe também contorno interno. A listagem não contém formulários abertos ou botões de salvar. A foto mantém seu editor e a área circular de clique já definida.

Cada linha abre uma página própria (`/conta/perfil/nome` e `/conta/perfil/email`) com somente o formulário correspondente, voltar e cancelar. Em caso de erro, manter o usuário na edição; após salvar, voltar à listagem com toast. E-mail continua exigindo prova de senha/autenticador e confirmação do novo endereço. O atalho de e-mail em Segurança abre a mesma página, evitando dois editores diferentes. Não adicionar campos novos ou textos introdutórios.

## Confirmação de identidade em modal · 0.1.24

Com JavaScript, a senha atual e o código MFA saem dos formulários da conta e aparecem somente após continuar a ação. Um diálogo compartilhado atende troca de senha/e-mail, preparo/desativação de MFA, renovação dos códigos, exportação e solicitação de exclusão. Login e cadastro mantêm seus fluxos próprios. Sem JavaScript, os mesmos campos continuam nos formulários nativos.

O modal mostra o contexto da ação, foco na senha, cancelar e confirmar. Durante a verificação real, ocultar os controles e mostrar indicador girando com estado ocupado; bloquear fechamento e repetição. Após a resposta válida do servidor, animar um visto verde e anunciar “Identidade confirmada”, antes de enviar o formulário original. Esse estado não afirma que o e-mail já foi alterado ou que uma solicitação final foi aceita. Em erro, manter os dados editados na página e limpar senha/código. Respeitar movimento reduzido, teclado, foco e tema escuro. Não guardar credenciais no navegador.

## Confirmação em etapas · 0.1.25

No modal, mostrar somente a senha na primeira etapa. Com MFA ativo, o botão “Avançar” valida a senha no servidor e abre somente o campo do código, com orientação curta e “Etapa 2 de 2”. A senha é apagada imediatamente. Código incorreto mantém a segunda etapa; “Voltar” retorna à senha e apaga o código. Cancelar/reabrir reinicia o fluxo. Sem MFA, confirmar apenas a senha e seguir. O visto verde aparece somente ao terminar todos os fatores exigidos. Manter foco no campo da etapa, indicador de verificação, retorno de erro e animações com movimento reduzido.

## Texto do modal · 0.1.26

Não repetir o nome do botão da página dentro do modal de identidade (por exemplo, “Enviar confirmação”). Na senha, o título, rótulo e botões bastam; omitir a instrução redundante “Digite a senha da sua conta”. Manter o contador quando houver duas etapas e a orientação curta do aplicativo somente no código. A regressão impõe orçamento de 14 palavras na primeira etapa sem MFA e impede a volta dos textos redundantes.

## Troca de e-mail pendente · 0.1.27

Enquanto existir uma troca pendente da conta, exibir faixa amarela persistente nas páginas da conta: “Confirme seu novo e-mail”, endereço de destino e orientação curta, deixando claro que o endereço atual continua valendo. O aviso faz parte da página, sem temporizador ou botão de fechar; não é um toast nem uma sobreposição fixa. Consultar o estado no servidor a cada acesso, inclusive após F5 ou nova sessão. Oferecer “Revisar e-mail”, preenchendo o endereço pendente para facilitar uma nova solicitação pelo fluxo protegido existente.

Se o token expirar, manter a faixa com título de expiração e orientação para solicitar outro link. Após confirmação/consumo ou invalidação da solicitação, não exibir a faixa. Preservar contraste nos dois temas, leitura por tecnologia assistiva e quebra de endereços longos no celular. Não mostrar links secretos de confirmação na página.

## Cancelar troca de e-mail · 0.1.28

A faixa oferece “Cancelar troca”. Com JavaScript, abrir diálogo de confirmação com destino e duas opções: “Manter troca” (foco inicial) e “Sim, cancelar troca”. Escape, X e manter fecham sem alterar a solicitação. Somente a confirmação faz POST. Bloquear repetição enquanto o navegador envia. Sem JavaScript, o link abre uma página própria com a mesma confirmação.

A confirmação usa o identificador da solicitação exibida, para impedir que uma tela antiga cancele uma troca criada depois. Ao cancelar, invalidar o link e retirar a faixa, mantendo endereço atual e sessão. Mostrar toast de conclusão e registrar atividade. Não usar um simples X de dispensa na faixa.

## Retorno SSO automático · 0.1.31

Produto oficial previamente autorizado não pede cliques de consentimento ou retorno, exceto se a solicitação exigir consentimento. Espera transitória com marca, indicador de progresso e título “Conectando…”, sem subtítulo explicativo. Botão permanece como recuperação. Sem scripts inline ou ticket em URL; clientes externos continuam com consentimento explícito.

### Acesso ao Mutum

`Gerenciar empresas`: abaixo de Início no desktop, com ícone de organização e foco/hover evidentes; atalho compacto no celular. Destino fixo `https://mutum.goootech.net/entrar`, sem texto auxiliar ou parâmetros pessoais.

## Goootech — Menu de Conta v1

O dropdown do Mutum 0.2.0, commit `9f648a3`, é a referência aprovada para o menu de conta Goootech. No Quati: avatar de 76 px acima de nome/e-mail/CPF mascarado centralizados, cartão suave, painel com raio de 28 px e apenas Dados pessoais/Sair. Sem Atualizar dados. Tokens, medidas, interação e responsabilidades de logout estão em [Menu de Conta v1](design-system/account-menu-v1.md). Não alterar cabeçalho, Tema, navegação ou integração para reproduzir o componente.
