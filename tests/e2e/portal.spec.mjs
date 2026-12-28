import {test,expect} from './fixtures.mjs';
import {readFileSync} from 'node:fs';
async function confirmIdentity(page,otp){const dialog=page.getByRole('dialog',{name:'Confirme sua identidade',exact:true});await expect(dialog).toBeVisible();await dialog.getByLabel('Senha atual',{exact:true}).fill('minha frase longa e segura 2026');if(otp){await expect(dialog.getByLabel('Código do autenticador ou de recuperação')).not.toBeVisible();await dialog.getByRole('button',{name:'Avançar',exact:true}).click();await expect(dialog.getByLabel('Código do autenticador ou de recuperação')).toBeVisible();await expect(dialog.getByLabel('Senha atual',{exact:true})).not.toBeVisible();await dialog.getByLabel('Código do autenticador ou de recuperação').fill(otp);}await dialog.getByRole('button',{name:'Confirmar',exact:true}).click();}

test('login, tema, perfil, sessão e logout no navegador real',async({page,context})=>{
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.goto('/entrar');await expect(page.getByRole('heading',{name:'Entrar',exact:true})).toBeVisible();
 await page.screenshot({path:'var/e2e-results/login-desktop.png',fullPage:true});
 await page.getByRole('button',{name:'Alternar tema claro e escuro'}).click();await expect(page.locator('html')).toHaveAttribute('data-theme','dark');
 await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);await expect(page.getByRole('heading',{name:'Olá, Cláudio.'})).toBeVisible();
 await page.screenshot({path:'var/e2e-results/account-dark.png',fullPage:true});
 const cookies=await context.cookies();const session=cookies.find(c=>c.name==='__Host-quati_session');expect(session?.secure).toBe(true);expect(session?.httpOnly).toBe(true);expect(session?.sameSite).toBe('Lax');
 expect(session.value).toMatch(/^[A-Za-z0-9,-]+$/);const stored=readFileSync('var/sessions/'+(process.env.QUATI_E2E_APP_ENV==='prod'?'prod':'dev')+'/sess_'+session.value,'utf8');expect(JSON.parse(stored).v).toBe(1);expect(stored).not.toContain('claudio@example.test');expect(stored).not.toContain('quati_verifier');
 await page.getByLabel('Abrir menu da conta').click();await page.getByRole('navigation',{name:'Menu da conta',exact:true}).getByRole('link',{name:'Dados pessoais',exact:true}).click();await page.getByRole('link',{name:'Editar nome de exibição',exact:true}).click();await page.getByLabel('Nome de exibição').fill('Cláudio de teste');await page.getByRole('button',{name:'Salvar nome'}).click();await expect(page.getByRole('link',{name:'Editar nome de exibição',exact:true})).toContainText('Cláudio de teste');await page.goto('/conta');await expect(page.getByRole('heading',{name:'Olá, Cláudio de teste.'})).toBeVisible();
 await page.getByLabel('Abrir menu da conta').click();await page.getByRole('button',{name:'Sair',exact:true}).click();await expect(page).toHaveURL(/\/entrar$/);await page.goto('/conta');await expect(page).toHaveURL(/\/entrar$/);expect(errors).toEqual([]);
});
test('layout móvel sem rolagem horizontal e cadastro com resposta neutra',async({page})=>{
 await page.setViewportSize({width:390,height:844});await page.goto('/cadastro');await expect(page.getByRole('heading',{name:'Como você se chama?'})).toBeVisible();expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await page.screenshot({path:'var/e2e-results/register-mobile.png',fullPage:true});
 await page.getByLabel('Como quer ser chamado?').fill('Conta de teste');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('E-mail',{exact:true}).fill('novo@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('CPF',{exact:true}).fill('12345678909');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Crie uma senha').fill('Ab3!xY7?');await page.getByLabel('Confirme sua senha').fill('Ab3!xY7?');await page.getByRole('button',{name:'Criar minha conta'}).click();await expect(page).toHaveURL(/\/cadastro\/confirmacao$/);await expect(page.getByText('Se o cadastro puder ser concluído',{exact:false})).toBeVisible();
});
test('MFA real: QR code, códigos únicos, confiança e step-up',async({page})=>{
 const {spawnSync}=await import('node:child_process');
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
 await page.goto('/conta?secao=seguranca');await page.locator('summary').filter({hasText:'Verificação em duas etapas'}).click();const setup=page.locator('form[action="/conta/mfa/preparar"]');await setup.getByRole('button',{name:'Configurar autenticador'}).click();await confirmIdentity(page);
 await expect(page).toHaveURL(/\/conta\/mfa\/configurar$/);const seed=(await page.locator('code.secret').textContent()).trim();await expect(page.locator('canvas')).toBeVisible();expect(await page.locator('canvas').evaluate(c=>c.width)).toBeGreaterThan(0);
 const code=spawnSync('php',['tests/totp-code.php'],{input:seed,encoding:'utf8'});expect(code.status).toBe(0);await page.getByLabel('Código que aparece no aplicativo').fill(code.stdout.trim());await page.getByRole('button',{name:'Ativar verificação em duas etapas'}).click();await expect(page.getByRole('heading',{name:'Seus códigos de recuperação.'})).toBeVisible();const codes=await page.locator('.recovery-codes code').allTextContents();expect(codes).toHaveLength(10);
 await page.getByRole('link',{name:'Já guardei. Entrar novamente'}).click();await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page.getByRole('heading',{name:'Confirme que é você'})).toBeVisible();await page.getByLabel('Código do autenticador ou de recuperação').fill(codes[0]);await page.getByLabel('Confiar neste navegador por 30 dias').check();await page.getByRole('button',{name:'Confirmar',exact:true}).click();await expect(page).toHaveURL(/\/conta$/);
 await page.getByLabel('Abrir menu da conta').click();await page.getByRole('button',{name:'Sair',exact:true}).click();await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);
 await page.goto('/conta?secao=seguranca');await page.locator('summary').filter({hasText:'Senha'}).first().click();const password=page.locator('form[action="/conta/senha"]');await password.locator('[name=new_password]').fill('outra frase longa segura de teste');await password.evaluate(form=>form.submit());await expect(page.getByRole('alert')).toContainText('Confirme sua senha atual e o código');
 await page.locator('summary').filter({hasText:'Verificação em duas etapas'}).click();const disable=page.locator('form[action="/conta/mfa/desativar"]');await disable.getByRole('button',{name:'Desativar verificação em duas etapas'}).click();const identity=page.getByRole('dialog',{name:'Confirme sua identidade',exact:true});const secret=identity.getByLabel('Senha atual',{exact:true});const factor=identity.getByLabel('Código do autenticador ou de recuperação');await expect(factor).not.toBeVisible();await secret.fill('incorreta');await identity.getByRole('button',{name:'Avançar',exact:true}).click();await expect(identity.getByRole('alert')).toContainText('Senha incorreta');await expect(factor).not.toBeVisible();await secret.fill('minha frase longa e segura 2026');await identity.getByRole('button',{name:'Avançar',exact:true}).click();await expect(factor).toBeFocused();await expect(secret).not.toBeVisible();await expect(secret).toHaveValue('');await expect(identity.locator('[data-reauth-step]')).toHaveText('Etapa 2 de 2');await page.screenshot({path:'var/e2e-results/reauth-otp-desktop.png',animations:'disabled'});await page.setViewportSize({width:390,height:740});await page.screenshot({path:'var/e2e-results/reauth-otp-mobile.png',animations:'disabled'});await factor.fill('invalid-code');await identity.getByRole('button',{name:'Confirmar',exact:true}).click();await expect(identity.getByRole('alert')).toContainText('Código inválido');await expect(factor).toBeVisible();await identity.getByRole('button',{name:'Voltar',exact:true}).click();await expect(secret).toBeFocused();await expect(factor).not.toBeVisible();await expect(identity.locator('[data-reauth-step]')).toHaveText('Etapa 1 de 2');await confirmIdentity(page,codes[1]);await expect(page).toHaveURL(/\/entrar$/);
});
test('etapas mantêm foco, permitem voltar e mostram erros em toast',async({page})=>{
 await page.setViewportSize({width:320,height:740});
 await page.goto('/entrar');await expect(page.locator('#email')).toBeFocused();await expect(page.locator('[name=password]')).toHaveCount(0);await expect(page.locator('[name=otp]')).toHaveCount(0);
 await page.getByLabel('E-mail',{exact:true}).fill('inexistente@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await expect(page.locator('#password')).toBeFocused();
 await page.getByRole('link',{name:'Trocar e-mail'}).click();await expect(page.locator('#email')).toBeVisible();await expect(page.locator('[name=password]')).toHaveCount(0);
 await page.goto('/cadastro');await page.getByLabel('Como quer ser chamado?').fill('Pessoa de teste');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('E-mail',{exact:true}).fill('voltar@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();
 await page.getByRole('link',{name:'Voltar',exact:true}).click();await expect(page.locator('#email')).toHaveValue('voltar@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();
 await page.getByLabel('CPF',{exact:true}).fill('123.456.789-09');await page.getByRole('button',{name:'Avançar',exact:true}).click();
 await page.getByLabel('Crie uma senha',{exact:true}).fill('uma frase de teste bem segura');await page.getByLabel('Confirme sua senha',{exact:true}).fill('uma outra frase diferente segura');await page.getByRole('button',{name:'Criar minha conta'}).click();await expect(page.getByRole('alert')).toContainText('As senhas precisam ser iguais');await expect(page.locator('#password')).toHaveValue('');
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
});
test('celular carrega CSS, JavaScript e marca com a versão publicada',async({page,request})=>{
 await page.setViewportSize({width:390,height:844});
 const release=await (await request.get('/saude')).json();
 const assets=[];page.on('response',response=>{if(new URL(response.url()).pathname.startsWith('/assets/'))assets.push({url:response.url(),status:response.status()});});
 await page.goto('/entrar');
 await expect(page.locator('meta[name="quati-version"]')).toHaveAttribute('content',release.version);
 await expect(page.getByRole('heading',{name:'Entrar',exact:true})).toBeVisible();
 await expect(page.locator('link[rel=stylesheet]')).toHaveAttribute('href','/assets/app.css?v='+release.version);
 await expect(page.locator('script[src]')).toHaveAttribute('src','/assets/app.js?v='+release.version);
 const theme=await page.locator('html').getAttribute('data-theme');await page.getByRole('button',{name:'Alternar tema claro e escuro'}).click();await expect(page.locator('html')).toHaveAttribute('data-theme',theme==='dark'?'light':'dark');
 expect(assets.some(asset=>new URL(asset.url).pathname==='/assets/app.css')).toBe(true);
 expect(assets.some(asset=>new URL(asset.url).pathname==='/assets/app.js')).toBe(true);
 for(const asset of assets){expect(new URL(asset.url).searchParams.get('v')).toBe(release.version);expect(asset.status).toBe(200);}
});
test('toast de sucesso não desloca o cartão, pausa na leitura e desaparece',async({page})=>{
 await page.clock.install();
 await page.goto('/entrar');const before=await page.locator('.auth-card').boundingBox();
 await page.goto('/reenviar-confirmacao');await page.getByLabel('E-mail da conta').fill('toast-success@example.test');await page.getByRole('button',{name:'Enviar instruções'}).click();
 const toast=page.getByRole('status');await expect(toast).toContainText('Se houver uma conta elegível');await page.waitForLoadState('load');await expect(toast.getByRole('button',{name:'Fechar notificação'})).toBeVisible();await expect(page.locator('#main [data-toast]')).toHaveCount(0);
 const after=await page.locator('.auth-card').boundingBox();expect(after.y).toBeCloseTo(before.y,0);
 await page.screenshot({path:'var/e2e-results/toast-success-desktop.png',fullPage:true,animations:'disabled'});
 await toast.hover();await page.clock.fastForward(7000);await expect(toast).toBeVisible();
 await page.mouse.move(5,5);await page.clock.fastForward(6100);await expect(toast).toHaveCount(0);
});
test('toast de erro no celular pode ser fechado pelo teclado e não mostra a seta do e-mail',async({page})=>{
 await page.setViewportSize({width:390,height:844});await page.clock.install();
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('toast-error@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();
 await expect(page.getByRole('heading',{name:'Digite sua senha'})).toBeVisible();await expect(page.locator('.identity-chip')).toHaveText('toast-error@example.test');await expect(page.locator('.identity-chip [aria-hidden]')).toHaveCount(0);
 await page.getByLabel('Senha',{exact:true}).fill('senha incorreta');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
 const toast=page.getByRole('alert');await expect(toast).toContainText('Não foi possível entrar');
 await page.screenshot({path:'var/e2e-results/toast-error-mobile.png',fullPage:true,animations:'disabled'});
 expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
 const close=toast.getByRole('button',{name:'Fechar notificação'});await close.focus();await page.clock.fastForward(11000);await expect(toast).toBeVisible();await close.press('Enter');await expect(toast).toHaveCount(0);await expect(page.locator('#password')).toBeFocused();
});
test('cadastro pendente recupera senha, confirma e-mail e oferece MFA sem login automático',async({page})=>{
 const {readFileSync}=await import('node:fs');const fixture=JSON.parse(readFileSync('var/e2e/recovery-fixture.json','utf8'));
 await page.setViewportSize({width:390,height:844});
 await page.goto('/recuperar');await page.getByLabel('E-mail da conta').fill('pending@example.test');await page.getByRole('button',{name:'Enviar instruções'}).click();await expect(page.getByRole('status')).toContainText('Se houver uma conta elegível');
 await page.goto(fixture.url);await expect(page.getByRole('heading',{name:'Conclua seu cadastro'})).toBeVisible();expect(new URL(page.url()).hash).toBe('');
 await expect(page.locator('[name=token]')).toHaveValue(/[a-f0-9]{64}/);await page.screenshot({path:'var/e2e-results/pending-recovery-mobile.png',fullPage:true,animations:'disabled'});
 const password='minha nova frase para recuperar cadastro';await page.getByLabel('Nova senha',{exact:true}).fill(password);await page.getByLabel('Confirme sua nova senha').fill(password);await page.getByRole('button',{name:'Salvar senha e confirmar e-mail'}).click();
 await expect(page).toHaveURL(/\/entrar$/);await expect(page.getByRole('status')).toContainText('E-mail confirmado e nova senha salva');
 await page.getByLabel('E-mail',{exact:true}).fill('pending@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill(password);await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta\/boas-vindas$/);await expect(page.getByRole('button',{name:'Sim, ativar'})).toBeVisible();await page.getByRole('button',{name:'Agora não'}).click();await expect(page).toHaveURL(/\/conta$/);
 await page.getByLabel('Abrir menu da conta').click();await page.getByRole('button',{name:'Sair',exact:true}).click();await page.goto(fixture.url);await page.getByLabel('Nova senha',{exact:true}).fill(password);await page.getByLabel('Confirme sua nova senha').fill(password);await page.getByRole('button',{name:'Salvar senha e confirmar e-mail'}).click();await expect(page.getByRole('alert')).toContainText('Este link é inválido, expirou ou já foi utilizado');
});
test('conta limpa: orçamento de texto, navegação e layout em desktop e celular',async({page})=>{
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);
 const sections={inicio:120,perfil:90,seguranca:100,dispositivos:220,atividade:250,privacidade:90};
 for(const width of [1440,390,320]){
  await page.setViewportSize({width,height:900});
  for(const [section,budget] of Object.entries(sections)){
   await page.goto(section==='inicio'?'/conta':'/conta?secao='+section);
   await expect(page.locator('.account-nav a span')).toHaveText(['Início','Gerenciar empresas','CasaPlanejada']);
   await expect(page.locator('.account-nav a[href="/conta?secao=perfil"]')).toHaveCount(0);const view=page.locator('[data-account-view]');await expect(view).toHaveAttribute('data-account-view',section);
   const visible=await view.innerText();const words=visible.trim().split(/\s+/u).filter(Boolean).length;
   expect(words,`Texto visível em ${section}, ${width}px`).toBeLessThanOrEqual(budget);
   const pageWords=(await page.locator('body').innerText()).trim().split(/\s+/u).filter(Boolean).length;
   expect(pageWords,`Texto total em ${section}, ${width}px`).toBeLessThanOrEqual(budget+60);
   expect(visible).not.toMatch(/Vamos cuidar da sua conta|SEU ESPAÇO NA GOOOTECH|Pronta para conectar|Muitas possibilidades/i);
   // Only visible prose counts; action-specific help stays inside collapsed details.
   const paragraphs=await view.locator('p').evaluateAll(nodes=>nodes.filter(n=>n.checkVisibility()).map(n=>n.innerText.trim()));
   for(const paragraph of paragraphs)expect(paragraph.length).toBeLessThanOrEqual(150);
   expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),`Overflow em ${section}, ${width}px`).toBe(true);
   await page.mouse.move(1,1);
   if(width===1440&&section==='inicio')await page.screenshot({path:'var/e2e-results/account-clean-desktop.png',fullPage:true,animations:'disabled'});
   if(section==='perfil'&&(width===1440||width===390))await page.screenshot({path:`var/e2e-results/account-personal-${width}.png`,fullPage:true,animations:'disabled'});
   if(width===390&&section==='inicio')await page.screenshot({path:'var/e2e-results/account-clean-mobile.png',fullPage:true,animations:'disabled'});
  }
 }
 await page.setViewportSize({width:390,height:844});await page.goto('/conta');await page.getByLabel('Abrir menu da conta').click();await page.getByRole('navigation',{name:'Menu da conta'}).getByRole('link',{name:'Dados pessoais',exact:true}).click();await expect(page.getByRole('navigation',{name:'Configurações de dados pessoais'}).getByRole('link')).toHaveCount(4);await page.getByRole('navigation',{name:'Configurações de dados pessoais'}).getByRole('link',{name:'Segurança',exact:true}).click();await expect(page.getByRole('heading',{name:'Segurança',exact:true})).toBeVisible();await page.locator('summary').filter({hasText:'Senha'}).click();await expect(page.locator('form[action="/conta/senha"] [name=current_password]')).not.toBeVisible();
 await page.getByRole('button',{name:'Alternar tema claro e escuro'}).click();await expect(page.locator('html')).toHaveAttribute('data-theme','dark');expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await page.screenshot({path:'var/e2e-results/account-clean-security-dark.png',fullPage:true,animations:'disabled'});
});
test('foto do perfil: prévia, corte, cancelamento, envio privado e remoção sem JavaScript',async({page,browser})=>{
 const {spawnSync}=await import('node:child_process');
 const fixture=spawnSync('php',['-r',"$i=imagecreatetruecolor(120,80);imagefilledrectangle($i,0,0,59,79,0xff0000);imagefilledrectangle($i,60,0,119,79,0x0000ff);imagepng($i);"],{encoding:null});expect(fixture.status).toBe(0);
 const photo={name:'minha-foto.png',mimeType:'image/png',buffer:fixture.stdout};
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await page.goto('/conta?secao=perfil');
 let uploads=0;page.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname==='/conta/foto')uploads++;});
 await expect(page.locator('.photo-avatar .photo-edit-badge svg')).toBeVisible();
 await page.getByRole('link',{name:'Alterar foto do perfil'}).click();const dialog=page.getByRole('dialog',{name:'Foto do perfil'});
 const checkPicker=async(hasPhoto)=>{
  const picker=dialog.locator('.photo-picker');const input=dialog.getByLabel('Escolher foto');
  await expect(dialog.locator('.photo-pick-action')).toHaveCount(0);await expect(dialog.getByText('Escolher foto',{exact:true})).toHaveCount(0);
  await expect(dialog.locator('.photo-empty-avatar img')).toHaveCount(hasPhoto?1:0);
  const glyph=await dialog.locator('.photo-empty-badge path').first().getAttribute('d');expect(glyph).toBe(hasPhoto?'m16 3 5 5-12 12-6 1 1-6Z':'M12 5v14M5 12h14');
  let opened=0;const onChooser=()=>opened++;page.on('filechooser',onChooser);
  for(const width of [320,390,1440]){
   await page.setViewportSize({width,height:900});await picker.scrollIntoViewIfNeeded();const box=await picker.boundingBox();const before=opened;
   // Corners of the square and the blank area next to the circle must not open files.
   for(const [x,y] of [[box.x+3,box.y+3],[box.x-8,box.y+box.height/2],[box.x+box.width+8,box.y+box.height/2]])await page.mouse.click(x,y);
   expect(opened).toBe(before);
   for(const target of ['image','ring','badge']){
    const circle=await picker.boundingBox();const badge=await dialog.locator('.photo-empty-badge').boundingBox();const [x,y]=target==='badge'?[badge.x+badge.width/2,badge.y+badge.height/2]:[circle.x+circle.width/2,circle.y+(target==='ring'?8:circle.height/2)];
    expect(await page.evaluate(([x,y])=>Boolean(document.elementFromPoint(x,y)?.closest('.photo-picker')),[x,y]),`${width}: ${target} dentro do seletor`).toBe(true);
    const pending=page.waitForEvent('filechooser',{timeout:3000});await page.mouse.click(x,y);const chooser=await pending;await chooser.setFiles([]);
   }
   for(const key of ['Enter','Space']){await input.focus();await expect(input).toBeFocused();const pending=page.waitForEvent('filechooser');await page.keyboard.press(key);await (await pending).setFiles([]);}
   expect(await dialog.evaluate(n=>n.scrollWidth<=n.clientWidth)).toBe(true);await page.screenshot({path:`var/e2e-results/photo-circle-${hasPhoto?'saved':'empty'}-${width}.png`,fullPage:true});
  }
  page.off('filechooser',onChooser);
 };
 await checkPicker(false);await expect(dialog).toBeVisible();expect((await dialog.innerText()).trim().split(/\s+/u).length).toBeLessThanOrEqual(30);expect(await dialog.locator('input[type=file]').evaluate(n=>n.getBoundingClientRect().width)).toBe(1);await page.screenshot({path:'var/e2e-results/photo-picker-desktop.png',fullPage:true});
 await dialog.getByLabel('Escolher foto').setInputFiles(photo);await expect(dialog.locator('canvas')).toBeVisible();await dialog.getByRole('button',{name:'Cancelar',exact:true}).click();await expect(dialog).not.toBeVisible();expect(uploads).toBe(0);
 await page.setViewportSize({width:390,height:844});await page.getByRole('link',{name:'Alterar foto do perfil'}).click();await dialog.getByLabel('Escolher foto').setInputFiles({name:'ruim.svg',mimeType:'image/svg+xml',buffer:Buffer.from('<svg/>')});await expect(dialog.locator('[data-photo-status]')).toContainText('Escolha uma foto JPG');await expect(dialog.locator('button[type=submit]').first()).toBeDisabled();
 await dialog.getByLabel('Escolher foto').setInputFiles(photo);await expect(dialog.locator('canvas')).toBeVisible();await dialog.getByLabel('Zoom',{exact:true}).focus();await page.keyboard.press('ArrowRight');await dialog.locator('canvas').focus();await page.keyboard.press('ArrowRight');expect(Number(await dialog.locator('[name=crop_x]').inputValue())).toBeGreaterThan(.5);await dialog.getByRole('button',{name:'Girar',exact:true}).click();await expect(dialog.locator('[name=rotation]')).toHaveValue('90');
 expect(await dialog.evaluate(n=>n.scrollWidth<=n.clientWidth)).toBe(true);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);for(const width of [320,390,1440]){await page.setViewportSize({width,height:900});expect(await dialog.evaluate(n=>n.scrollWidth<=n.clientWidth)).toBe(true);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await page.screenshot({path:`var/e2e-results/photo-editor-${width}.png`,fullPage:true});}await page.evaluate(()=>document.documentElement.dataset.theme='dark');await page.screenshot({path:'var/e2e-results/photo-editor-dark.png',fullPage:true});await page.evaluate(()=>document.documentElement.dataset.theme='light');
 await dialog.getByRole('button',{name:'Salvar foto'}).click();await expect(page.getByRole('status')).toContainText('Foto atualizada.');expect(uploads).toBe(1);await expect(page.locator('.photo-avatar img')).toBeVisible();await expect(page.locator('.account-menu-profile img')).toHaveCount(1);await expect.poll(()=>page.locator('.photo-avatar img').evaluate(n=>n.complete&&n.naturalWidth===384)).toBe(true);
 await page.getByRole('link',{name:'Alterar foto do perfil'}).click();await checkPicker(true);await dialog.getByRole('button',{name:'Cancelar',exact:true}).click();
 const response=await page.request.get('/conta/foto');expect(response.status()).toBe(200);expect(response.headers()['content-type']).toBe('image/jpeg');expect(response.headers()['cache-control']).toContain('no-store');
 await page.goto('/conta');await expect(page.locator('.account-identity img')).toBeVisible();await page.setViewportSize({width:1440,height:900});await page.screenshot({path:'var/e2e-results/photo-account-desktop.png',fullPage:true});
 const plain=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true});await plain.addCookies(await page.context().cookies());const fallback=await plain.newPage();await fallback.goto('https://localhost:18443/conta?secao=perfil');await expect(fallback.locator('noscript').getByLabel('Escolher foto')).toBeVisible();await fallback.locator('noscript').getByRole('button',{name:'Remover foto'}).click();await expect(fallback.getByRole('status')).toContainText('Foto removida.');await expect(fallback.locator('img[src="/conta/foto"]')).toHaveCount(0);await fallback.getByLabel('Abrir menu da conta').click();await expect(fallback.getByRole('navigation',{name:'Menu da conta'}).getByRole('link',{name:'Dados pessoais',exact:true})).toBeVisible();await plain.close();
});

test('menu da foto: dados pessoais e saída com teclado e celular',async({page})=>{
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);
 const trigger=page.getByLabel('Abrir menu da conta');const menu=page.getByRole('navigation',{name:'Menu da conta',exact:true});
 await expect(page.getByRole('button',{name:'Sair',exact:true})).not.toBeVisible();await expect(page.locator('.account-nav a')).toHaveCount(3);
 for(const width of [1440,390,320]){
  await page.setViewportSize({width,height:900});await trigger.focus();await page.keyboard.press('Enter');await expect(menu).toBeVisible();await expect(menu.locator('.menu-avatar')).toBeVisible();await expect(menu.locator('.account-menu-identity strong')).toContainText('Cláudio');await expect(menu.locator('.account-menu-email')).toHaveText('claudio@example.test');await expect(menu.getByRole('link',{name:'Dados pessoais',exact:true})).toBeVisible();await expect(menu.getByRole('button',{name:'Sair',exact:true})).toBeVisible();
  const bounds=await menu.boundingBox();expect(bounds.x).toBeGreaterThanOrEqual(0);expect(bounds.x+bounds.width).toBeLessThanOrEqual(width);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  await page.screenshot({path:`var/e2e-results/account-dropdown-${width}.png`,fullPage:true});await page.keyboard.press('Tab');await expect(menu.getByRole('link',{name:'Dados pessoais',exact:true})).toBeFocused();await page.keyboard.press('Escape');await expect(menu).not.toBeVisible();await expect(trigger).toBeFocused();
  await trigger.click();await page.mouse.click(10,300);await expect(menu).not.toBeVisible();
 }
 await page.setViewportSize({width:1440,height:900});await trigger.click();
 for(const theme of ['light','dark']){
  await page.evaluate(value=>document.documentElement.dataset.theme=value,theme);
  for(const [index,item] of [menu.getByRole('link',{name:'Dados pessoais',exact:true}),menu.getByRole('button',{name:'Sair',exact:true})].entries()){
   await page.mouse.move(10,350);await trigger.focus();const before=await item.evaluate(n=>getComputedStyle(n).backgroundColor);await item.hover();const hovered=await item.evaluate(n=>getComputedStyle(n).backgroundColor);
   const rgb=value=>value.match(/\d+/g).slice(0,3).map(Number);expect(rgb(before).reduce((sum,value,i)=>sum+Math.abs(value-rgb(hovered)[i]),0)).toBeGreaterThan(40);
   await page.screenshot({path:`var/e2e-results/menu-hover-${theme}-${index}.png`,fullPage:true});await page.mouse.move(10,350);await trigger.focus();await page.keyboard.press('Tab');if(index===1)await page.keyboard.press('Tab');await expect(item).toBeFocused();await expect.poll(()=>item.evaluate(n=>getComputedStyle(n).backgroundColor)).toBe(hovered);
  }
 }
 await page.evaluate(()=>document.documentElement.dataset.theme='light');await page.keyboard.press('Escape');
 await trigger.click();await menu.getByRole('link',{name:'Dados pessoais',exact:true}).click();await expect(page.getByRole('heading',{name:'Dados pessoais',exact:true})).toBeVisible();await trigger.click();await menu.getByRole('button',{name:'Sair',exact:true}).click();await expect(page).toHaveURL(/\/entrar$/);
});

test('sessão vencida, inativa ou revogada volta ao login sem ciclo de redirecionamentos',async({page})=>{
 const {readFileSync}=await import('node:fs');const {resolve}=await import('node:path');const {spawnSync}=await import('node:child_process');
 const database=readFileSync('var/e2e/session-db-path.txt','utf8');expect(database.startsWith(resolve('var/e2e')+'/db-')).toBe(true);expect(database).toMatch(/db-[a-f0-9]{24}\.sqlite$/);
 const login=async()=>{await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);};
 for(const change of ['expires_at = 1','last_seen = 1','revoked_at = 1']){
  await login();const result=spawnSync('php',['-r','$db=new PDO("sqlite:".$argv[1]);$db->exec("UPDATE auth_sessions SET ".$argv[2]);',database,change],{encoding:'utf8'});expect(result.status).toBe(0);
  const response=await page.goto('/conta');expect(response.status()).toBe(200);await expect(page).toHaveURL(/\/entrar$/);await expect(page.getByLabel('E-mail',{exact:true})).toBeVisible();await page.reload();await expect(page).toHaveURL(/\/entrar$/);
 }
 await login();
});

test('cabeçalho e lateral permanecem visíveis ao rolar, com menu, foco e modal acessíveis',async({page})=>{
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);
 for(const [width,height,theme] of [[1440,600,'light'],[1024,360,'dark'],[390,600,'light'],[320,480,'dark']]){
  await page.setViewportSize({width,height});await page.goto('/conta?secao=seguranca');await page.evaluate(value=>document.documentElement.dataset.theme=value,theme);
  // Open real forms to create a long page without a spacer or synthetic layout.
  for(const summary of await page.locator('.setting>summary').all())await summary.click();
  await page.evaluate(()=>{document.documentElement.style.scrollBehavior='auto';window.scrollTo({top:0,behavior:'instant'});});await expect.poll(()=>page.evaluate(()=>scrollY)).toBe(0);
  const header=page.locator('.account-topbar');const before=await header.boundingBox();expect(before.y).toBe(0);
  const contentBefore=await page.locator('.account-content').boundingBox();
  await page.evaluate(()=>window.scrollTo({top:document.documentElement.scrollHeight,behavior:'instant'}));await expect.poll(()=>page.evaluate(()=>scrollY)).toBeGreaterThan(200);
  const after=await header.boundingBox();expect(after.y).toBe(0);expect(after.height).toBe(width>800?72:64);
  expect((await page.locator('.account-content').boundingBox()).y).toBeLessThan(contentBefore.y-200);
  if(width>800){
   const sidebar=await page.locator('.account-sidebar').boundingBox();expect(sidebar.y).toBe(after.height);expect(sidebar.y+sidebar.height).toBeLessThanOrEqual(height);
   const footer=page.locator('.account-sidebar-footer');await expect(footer).toBeInViewport();await expect(page.getByRole('navigation',{name:'Minha conta'}).getByRole('link',{name:'Início'})).toBeInViewport();
  }else await expect(page.locator('.account-sidebar')).not.toBeVisible();
  expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
  const trigger=page.getByLabel('Abrir menu da conta');await trigger.click();const menu=page.getByRole('navigation',{name:'Menu da conta',exact:true});await expect(menu).toBeVisible();
  const bounds=await menu.boundingBox();expect(bounds.y).toBeGreaterThanOrEqual(after.height);expect(bounds.y+bounds.height).toBeLessThanOrEqual(height);
  const personal=menu.getByRole('link',{name:'Dados pessoais',exact:true});await personal.hover();expect(await personal.evaluate(n=>{const r=n.getBoundingClientRect();return n.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));})).toBe(true);
  await page.screenshot({path:`var/e2e-results/sticky-scroll-${width}.png`});await page.keyboard.press('Escape');
  const field=page.getByLabel('Nova senha',{exact:true});await field.evaluate(n=>n.scrollIntoView({block:'start',behavior:'instant'}));await field.focus();await page.keyboard.press('Tab');
  const focused=await page.locator(':focus').boundingBox();expect(focused.y).toBeGreaterThanOrEqual(after.height);expect(focused.y+focused.height).toBeLessThanOrEqual(height);
  await trigger.click();await personal.click();await expect(page.getByRole('heading',{name:'Dados pessoais',exact:true})).toBeVisible();
  await page.getByRole('link',{name:'Editar nome de exibição',exact:true}).click();const name=page.getByLabel('Nome de exibição');await name.fill(await name.inputValue());await page.getByRole('button',{name:'Salvar nome'}).click();await expect(page.getByRole('status')).toBeVisible();
  await page.evaluate(()=>window.scrollTo({top:document.documentElement.scrollHeight,behavior:'instant'}));await trigger.click();await expect(menu).toBeVisible();await personal.click();
  await page.getByLabel('Alterar foto do perfil').click();const dialog=page.getByRole('dialog',{name:'Foto do perfil',exact:true});await expect(dialog).toBeVisible();
  expect(await dialog.evaluate(n=>{const r=n.getBoundingClientRect();return n.contains(document.elementFromPoint(r.x+r.width/2,r.y+r.height/2));})).toBe(true);
  await page.keyboard.press('Escape');await expect(dialog).not.toBeVisible();await expect(page.getByLabel('Alterar foto do perfil')).toBeFocused();
 }
});

test('salvar foto mostra espera, impede duplicação e permite tentar novamente após erro',async({page})=>{
 const {spawnSync}=await import('node:child_process');const fixture=spawnSync('php',['-r','$i=imagecreatetruecolor(80,80);imagefilledrectangle($i,0,0,79,79,0x336699);imagepng($i);'],{encoding:null});expect(fixture.status).toBe(0);
 const photo={name:'loading.png',mimeType:'image/png',buffer:fixture.stdout};
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
 let held,arrived,requests=0;
 await page.route('**/conta/foto',async route=>{
  if(route.request().method()!=='POST'){await route.continue();return;}
  requests++;arrived();await held;await route.continue();
 });
 for(const [width,theme,reject] of [[1440,'light',false],[320,'dark',true]]){
  await page.setViewportSize({width,height:740});await page.goto('/conta?secao=perfil');await page.evaluate(value=>document.documentElement.dataset.theme=value,theme);
  await page.getByLabel('Alterar foto do perfil').click();const dialog=page.getByRole('dialog',{name:'Foto do perfil',exact:true});await dialog.getByLabel('Escolher foto').setInputFiles(photo);await expect(dialog.locator('canvas')).toBeVisible();
  // Reject only this fixture on the real server, to exercise its error redirect and retry.
  if(reject)await dialog.locator('[name=zoom]').evaluate(n=>n.value='4');
  const before=requests;let release;held=new Promise(resolve=>release=resolve);const received=new Promise(resolve=>arrived=resolve);
  const click=dialog.getByRole('button',{name:'Salvar foto',exact:true}).click({noWaitAfter:true});await received;
  try{
   const state=()=>page.evaluate(()=>{
    const d=document.querySelector('[data-photo-dialog]'),l=d.querySelector('[data-photo-loading]'),f=d.querySelector('[data-photo-form]');
    const visible=n=>n.getClientRects().length>0;
    return {open:d.open,busy:d.getAttribute('aria-busy'),loading:visible(l),text:l.textContent,focused:document.activeElement===l,inert:f.inert,saveVisible:visible(f.querySelector('[type=submit]')),cancelVisible:visible(f.querySelector('[data-photo-close]')),animation:getComputedStyle(d.querySelector('.photo-spinner')).animationName,noOverflow:d.scrollWidth<=d.clientWidth&&document.documentElement.scrollWidth<=innerWidth};
   });
   await expect.poll(state).toMatchObject({open:true,busy:'true',loading:true,focused:true,inert:true,saveVisible:false,cancelVisible:false,animation:'photo-spin',noOverflow:true});expect((await state()).text).toContain('Salvando foto…');
   // A second submit event must be canceled even without the hidden button.
   expect(await page.evaluate(()=>document.querySelector('[data-photo-form]').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})))).toBe(false);expect(requests).toBe(before+1);
   await page.keyboard.press('Escape');expect(await state()).toMatchObject({open:true,loading:true});
   await page.emulateMedia({reducedMotion:'reduce'});expect((await state()).animation).toBe('none');await page.emulateMedia({reducedMotion:'no-preference'});
   await page.screenshot({path:`var/e2e-results/photo-loading-${width}.png`});
  }finally{release();await click;}
  if(reject){
   await expect(page.getByRole('alert')).toBeVisible();await page.waitForLoadState('load');await expect(dialog).not.toBeVisible();await page.getByLabel('Alterar foto do perfil').click();await expect(dialog).not.toHaveAttribute('aria-busy','true');await expect(dialog.locator('[data-photo-loading]')).not.toBeVisible();
   await dialog.getByLabel('Escolher foto').setInputFiles(photo);await expect(dialog.getByRole('button',{name:'Salvar foto',exact:true})).toBeEnabled();await dialog.getByRole('button',{name:'Salvar foto',exact:true}).click();
  }
  await expect(page.getByRole('status')).toContainText('Foto atualizada.');await expect(page.locator('.photo-avatar img')).toBeVisible();expect(requests).toBe(before+(reject?2:1));
 }
 await page.goto('/conta?secao=perfil');await page.getByLabel('Alterar foto do perfil').click();const dialog=page.getByRole('dialog',{name:'Foto do perfil',exact:true});await dialog.getByLabel('Escolher foto').setInputFiles(photo);
 await page.unroute('**/conta/foto');await page.route('**/conta/foto',route=>route.request().method()==='POST'?route.abort('failed'):route.continue());
 await dialog.getByRole('button',{name:'Salvar foto',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('Não foi possível salvar a foto. Tente novamente.');await expect(dialog).not.toHaveAttribute('aria-busy','true');await expect(dialog.locator('[data-photo-loading]')).not.toBeVisible();await expect(dialog.getByRole('button',{name:'Salvar foto',exact:true})).toBeEnabled();expect(await dialog.locator('[data-photo-form]').evaluate(n=>n.inert)).toBe(false);
 await page.unroute('**/conta/foto');await dialog.getByRole('button',{name:'Salvar foto',exact:true}).click();await expect(page.getByRole('status')).toContainText('Foto atualizada.');

});

test('dados pessoais: linhas uniformes, destaque e edição exclusiva com retorno',async({page})=>{
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
 for(const [width,theme] of [[1440,'light'],[390,'light'],[320,'dark']]){
  await page.setViewportSize({width,height:900});await page.goto('/conta?secao=perfil');await page.evaluate(t=>{document.documentElement.dataset.theme=t;localStorage.setItem('quati-theme',t);},theme);
  const fields=page.getByRole('navigation',{name:'Informações pessoais',exact:true});await expect(fields.locator('a')).toHaveCount(2);await expect(page.locator('.account-content input:not([type=hidden]):visible')).toHaveCount(0);
  const name=fields.getByRole('link',{name:'Editar nome de exibição',exact:true});const email=fields.getByRole('link',{name:'Editar e-mail',exact:true});
  expect((await name.boundingBox()).height).toBe((await email.boundingBox()).height);
  await page.mouse.move(0,0);const base=await name.evaluate(n=>getComputedStyle(n).backgroundColor);await name.hover();await expect.poll(()=>name.evaluate(n=>getComputedStyle(n).backgroundColor)).not.toBe(base);await name.focus();await page.keyboard.press('Enter');await expect(page).toHaveURL(/\/conta\/perfil\/nome$/);
  await expect(page.getByLabel('Nome de exibição',{exact:true})).toBeVisible();await expect(page.locator('form[action="/conta/email"]')).toHaveCount(0);await expect(page.getByRole('dialog')).not.toBeVisible();await page.getByRole('link',{name:'Cancelar',exact:true}).click();await expect(page).toHaveURL(/\/conta\?secao=perfil$/);
  await email.click();await expect(page).toHaveURL(/\/conta\/perfil\/email$/);await expect(page.getByLabel('Novo e-mail',{exact:true})).toBeVisible();await expect(page.getByLabel('Senha atual',{exact:true})).not.toBeVisible();await expect(page.locator('input[name=name]')).toHaveCount(0);
  for(const url of ['/conta/perfil/nome','/conta/perfil/email','/conta?secao=perfil']){await page.goto(url);await expect(page.locator('html')).toHaveAttribute('data-theme',theme);expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);expect((await page.locator('[data-account-view]').innerText()).split(/\s+/u).length).toBeLessThan(90);await page.screenshot({path:`var/e2e-results/profile-editor-${url.split('/').at(-1).replace('?','-')}-${width}.png`,fullPage:true,animations:'disabled'});}
  await page.screenshot({path:`var/e2e-results/profile-uniform-${width}.png`,fullPage:true,animations:'disabled'});
 }
 await page.goto('/conta/perfil/nome');await page.getByLabel('Nome de exibição',{exact:true}).fill('Cláudio atualizado');await page.getByRole('button',{name:'Salvar nome',exact:true}).click();await expect(page).toHaveURL(/\/conta\?secao=perfil$/);await expect(page.getByRole('status')).toContainText('Nome atualizado.');await expect(page.getByRole('link',{name:'Editar nome de exibição',exact:true})).toContainText('Cláudio atualizado');
 await page.goto('/conta/perfil/email');await page.getByLabel('Novo e-mail',{exact:true}).fill('novo@example.test');await page.getByRole('button',{name:'Enviar confirmação',exact:true}).click();await page.getByRole('dialog',{name:'Confirme sua identidade',exact:true}).getByLabel('Senha atual',{exact:true}).fill('incorreta');await page.getByRole('button',{name:'Confirmar',exact:true}).click();await expect(page).toHaveURL(/\/conta\/perfil\/email$/);await expect(page.getByRole('alert')).toBeVisible();await expect(page.getByLabel('Senha atual',{exact:true})).toHaveValue('');
});

test('confirmação em modal: cancelar, verificar, sucesso verde, rede e download',async({page,browser})=>{
 // Hold the existing 700 ms presentation timer only while observing the success state.
 await page.clock.install();
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
 const dialog=page.getByRole('dialog',{name:'Confirme sua identidade',exact:true});let attempts=0,actions=0;
 page.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname==='/conta/autenticar')attempts++;if(r.method()==='POST'&&new URL(r.url()).pathname==='/conta/email')actions++;});
 for(const [width,theme] of [[1440,'light'],[390,'dark'],[320,'light']]){
  await page.setViewportSize({width,height:740});await page.goto('/conta/perfil/email');await page.evaluate(t=>{localStorage.setItem('quati-theme',t);document.documentElement.dataset.theme=t;},theme);
  const next=page.getByRole('button',{name:'Enviar confirmação',exact:true});await expect(page.getByLabel('Senha atual',{exact:true})).not.toBeVisible();await page.getByLabel('Novo e-mail',{exact:true}).fill('modal@example.test');await next.click();await expect(dialog).toBeVisible();await expect(dialog.getByLabel('Senha atual',{exact:true})).toBeFocused();await expect(dialog).not.toContainText('Enviar confirmação');await expect(dialog).not.toContainText('Digite a senha da sua conta.');expect((await dialog.innerText()).trim().split(/\s+/u).length).toBeLessThanOrEqual(14);
  await page.screenshot({path:`var/e2e-results/reauth-${width}.png`,animations:'disabled'});expect(await dialog.evaluate(n=>n.scrollWidth<=n.clientWidth)).toBe(true);await page.keyboard.press('Escape');await expect(dialog).not.toBeVisible();await expect(next).toBeFocused();await expect(page.getByLabel('Novo e-mail',{exact:true})).toHaveValue('modal@example.test');
  const before=attempts,mutations=actions;await next.click();if(width===1440){await dialog.getByLabel('Senha atual',{exact:true}).fill('incorrect');await dialog.getByRole('button',{name:'Confirmar',exact:true}).click();await expect(dialog.getByRole('alert')).toContainText('Senha incorreta');await expect(dialog.getByLabel('Senha atual',{exact:true})).toHaveValue('');expect(attempts).toBe(before+1);expect(actions).toBe(mutations);await expect(page.getByLabel('Novo e-mail',{exact:true})).toHaveValue('modal@example.test');}
  let release,arrived;const gate=new Promise(resolve=>{release=resolve;}),received=new Promise(resolve=>{arrived=resolve;});await page.route('**/conta/autenticar',async route=>{arrived();await gate;await route.continue();});
  await dialog.getByLabel('Senha atual',{exact:true}).fill('minha frase longa e segura 2026');await dialog.getByRole('button',{name:'Confirmar',exact:true}).click();await expect(dialog.getByRole('status')).toContainText(/Verificando/);await expect(dialog).toHaveAttribute('aria-busy','true');await page.keyboard.press('Escape');await expect(dialog).toBeVisible();await expect(dialog.getByRole('button',{name:'Fechar confirmação de identidade'})).toBeDisabled();
  await received;await page.screenshot({path:`var/e2e-results/reauth-loading-${width}.png`,animations:'disabled'});
  await page.clock.pauseAt(await page.evaluate(()=>Date.now())+1000);
  release();
  try{
   await expect(dialog.getByRole('status')).toContainText('Identidade confirmada');await expect(dialog).toHaveClass(/is-verified/);await expect(dialog.locator('.reauth-check')).toBeVisible();await page.screenshot({path:`var/e2e-results/reauth-success-${width}.png`,animations:'disabled'});
  }finally{await page.clock.resume();}
  await expect(page).toHaveURL(/\/conta\?secao=perfil$/);await expect(page.getByRole('status')).toContainText('Se o endereço estiver disponível');expect(actions).toBe(mutations+1);await page.unroute('**/conta/autenticar');
 }
 await page.goto('/conta/perfil/email');await page.getByLabel('Novo e-mail',{exact:true}).fill('network@example.test');await page.getByRole('button',{name:'Enviar confirmação',exact:true}).click();await page.route('**/conta/autenticar',r=>r.abort());await confirmIdentity(page);await expect(dialog.getByRole('alert')).toContainText('Não foi possível conectar');await expect(dialog).not.toHaveAttribute('aria-busy','true');await expect(dialog.getByLabel('Senha atual',{exact:true})).toHaveValue('');await page.unroute('**/conta/autenticar');await dialog.getByRole('button',{name:'Cancelar',exact:true}).click();
 await page.goto('/conta?secao=privacidade');await page.locator('summary').filter({hasText:'Baixar meus dados'}).click();await page.getByRole('button',{name:'Baixar arquivo JSON',exact:true}).click();const downloading=page.waitForEvent('download');await confirmIdentity(page);const file=await downloading;expect(file.suggestedFilename()).toBe('quati-meus-dados.json');await expect(dialog).not.toBeVisible();
 // Native fallback keeps proof in the actual form when scripting is unavailable.
 const plain=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true});await plain.addCookies(await page.context().cookies());const fallback=await plain.newPage();await fallback.goto('https://localhost:18443/conta/perfil/email');await expect(fallback.getByLabel('Senha atual',{exact:true})).toBeVisible();await plain.close();
});

test('confirmação verde é observável com resposta nativa lenta e segue com uma única ação',async({page})=>{
 await page.clock.install();
 await page.setViewportSize({width:320,height:740});
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();
 await page.goto('/conta/perfil/email');await page.getByLabel('Novo e-mail',{exact:true}).fill('slow-proof@example.test');await page.getByRole('button',{name:'Enviar confirmação',exact:true}).click();
 const dialog=page.getByRole('dialog',{name:'Confirme sua identidade',exact:true});
 let release,arrived,actions=0,nativeStatus;
 const gate=new Promise(resolve=>{release=resolve;}),received=new Promise(resolve=>{arrived=resolve;});
 page.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname==='/conta/email')actions++;});
 await page.route('**/conta/autenticar',async route=>{
  arrived();await gate;
  const until=Date.now()+950;
  const response=await route.fetch();nativeStatus=response.status();
  // Fault injection: deliver the genuine response inside the gap between assertion polls.
  // This is simulated network latency, not a larger assertion/test timeout.
  await new Promise(resolve=>setTimeout(resolve,Math.max(0,until-Date.now())));
  await route.fulfill({response});
 });
 await confirmIdentity(page);await received;
 await expect(dialog).toHaveAttribute('aria-busy','true');
 await page.clock.pauseAt(await page.evaluate(()=>Date.now())+1000);
 release();
 try{
  await expect(dialog.getByRole('status')).toContainText('Identidade confirmada');
  expect(nativeStatus).toBe(200);await expect(dialog).toHaveClass(/is-verified/);await expect(dialog.locator('.reauth-check')).toBeVisible();
  await expect(dialog.getByRole('button',{name:'Fechar confirmação de identidade'})).toBeDisabled();
  expect(actions).toBe(0);
 }finally{await page.clock.resume();}
 await expect(page).toHaveURL(/\/conta\?secao=perfil$/);expect(actions).toBe(1);
 await expect(page.locator('.pending-email-alert')).toContainText('Confirme seu novo e-mail');
 await page.unroute('**/conta/autenticar');
});

test('troca de e-mail mantém aviso até confirmação, inclusive após recarregar e navegar',async({page,browser})=>{
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);
 await page.goto('/conta/perfil/email');await page.getByLabel('Novo e-mail',{exact:true}).fill('aviso-pendente@example.test');await page.getByRole('button',{name:'Enviar confirmação',exact:true}).click();await confirmIdentity(page);await expect(page).toHaveURL(/\/conta\?secao=perfil$/);
 const warning=page.locator('.pending-email-alert');await expect(warning).toContainText('Confirme seu novo e-mail');await expect(warning).toContainText('aviso-pendente@example.test');await expect(page.getByRole('link',{name:'Editar e-mail',exact:true})).toContainText('claudio@example.test');await expect(warning.locator('button')).toHaveCount(0);
 for(const [width,theme,path] of [[1440,'light','/conta?secao=perfil'],[390,'dark','/conta'],[320,'light','/conta?secao=seguranca']]){
  await page.setViewportSize({width,height:900});await page.goto(path);await page.evaluate(t=>{localStorage.setItem('quati-theme',t);document.documentElement.dataset.theme=t;},theme);await page.reload();await expect(warning).toBeVisible();await expect(warning).toContainText('aviso-pendente@example.test');await expect(warning).not.toHaveAttribute('data-toast');expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await page.screenshot({path:`var/e2e-results/pending-email-${width}.png`,fullPage:true,animations:'disabled'});
 }
 await warning.getByRole('link',{name:'Revisar e-mail',exact:true}).click();await expect(page.getByLabel('Novo e-mail',{exact:true})).toHaveValue('aviso-pendente@example.test');await expect(warning).toBeVisible();
 const plain=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true});await plain.addCookies(await page.context().cookies());const fallback=await plain.newPage();await fallback.goto('https://localhost:18443/conta?secao=perfil');await expect(fallback.locator('.pending-email-alert')).toContainText('aviso-pendente@example.test');await plain.close();
});

test('cancelamento da troca exige confirmação e pode ser abandonado sem alterar a pendência',async({page,browser})=>{
 await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('claudio@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta$/);
 await page.goto('/conta/perfil/email');await page.getByLabel('Novo e-mail',{exact:true}).fill('cancel-ui@example.test');await page.getByRole('button',{name:'Enviar confirmação',exact:true}).click();await confirmIdentity(page);await expect(page).toHaveURL(/\/conta\?secao=perfil$/);
 const warning=page.locator('.pending-email-alert');const open=warning.getByRole('link',{name:'Cancelar troca',exact:true});const dialog=page.getByRole('dialog',{name:'Cancelar troca de e-mail?',exact:true});let posts=0;page.on('request',r=>{if(r.method()==='POST'&&new URL(r.url()).pathname==='/conta/email/cancelar')posts++;});
 for(const [width,theme] of [[1440,'light'],[390,'dark'],[320,'light']]){
  await page.setViewportSize({width,height:800});await page.evaluate(t=>document.documentElement.dataset.theme=t,theme);await open.click();await expect(dialog).toBeVisible();await expect(dialog.getByRole('link',{name:'Manter troca',exact:true})).toBeFocused();await expect(dialog).toContainText('cancel-ui@example.test');expect(posts).toBe(0);expect(await dialog.evaluate(n=>n.scrollWidth<=n.clientWidth)).toBe(true);await page.screenshot({path:`var/e2e-results/cancel-email-${width}.png`,animations:'disabled'});await dialog.getByRole('link',{name:'Manter troca',exact:true}).click();await expect(dialog).not.toBeVisible();await expect(open).toBeFocused();await expect(warning).toBeVisible();await open.click();await page.keyboard.press('Escape');await expect(dialog).not.toBeVisible();expect(posts).toBe(0);
 }
 await open.click();await dialog.getByRole('button',{name:'Sim, cancelar troca',exact:true}).click();await expect(page.getByRole('status')).toContainText('Troca de e-mail cancelada');expect(posts).toBe(1);await expect(warning).toHaveCount(0);await page.reload();await expect(warning).toHaveCount(0);await expect(page.getByRole('link',{name:'Editar e-mail',exact:true})).toContainText('claudio@example.test');
 // A second synthetic request exercises the real confirmation page without scripting.
 await page.goto('/conta/perfil/email');await page.getByLabel('Novo e-mail',{exact:true}).fill('cancel-fallback@example.test');await page.getByRole('button',{name:'Enviar confirmação',exact:true}).click();await confirmIdentity(page);await expect(page).toHaveURL(/\/conta\?secao=perfil$/);
 const plain=await browser.newContext({javaScriptEnabled:false,ignoreHTTPSErrors:true});await plain.addCookies(await page.context().cookies());const fallback=await plain.newPage();await fallback.goto('https://localhost:18443/conta?secao=perfil');await fallback.locator('.pending-email-alert').getByRole('link',{name:'Cancelar troca',exact:true}).click();await expect(fallback).toHaveURL(/\/conta\/email\/cancelar$/);await expect(fallback.locator('.profile-editor')).toContainText('cancel-fallback@example.test');await fallback.locator('.profile-editor').getByRole('button',{name:'Sim, cancelar troca',exact:true}).click();await expect(fallback.locator('.pending-email-alert')).toHaveCount(0);await expect(fallback.getByRole('status')).toContainText('Troca de e-mail cancelada');await plain.close();
});

test('CPF de conta antiga vem após login, bloqueia atalhos e fica mascarado no perfil',async({page})=>{
 await page.setViewportSize({width:390,height:844});await page.goto('/entrar');await page.getByLabel('E-mail',{exact:true}).fill('legacy@example.test');await page.getByRole('button',{name:'Avançar',exact:true}).click();await page.getByLabel('Senha',{exact:true}).fill('minha frase longa e segura 2026');await page.getByRole('button',{name:'Entrar na minha conta'}).click();await expect(page).toHaveURL(/\/conta\/cpf$/);await expect(page.getByLabel('CPF',{exact:true})).toBeFocused();await expect(page.locator('input[name=password],input[name=otp]')).toHaveCount(0);await expect(page.locator('.auth-card p')).toHaveCount(0);
 await page.goto('/conta?secao=perfil');await expect(page).toHaveURL(/\/conta\/cpf$/);await page.getByLabel('CPF',{exact:true}).fill('111.111.111-11');await page.getByRole('button',{name:'Continuar',exact:true}).click();await expect(page.getByRole('alert')).toContainText('Informe um CPF válido');await page.getByLabel('CPF',{exact:true}).fill('012.345.678-90');await page.screenshot({path:'var/e2e-results/cpf-legacy-mobile.png',fullPage:true});expect(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);await page.getByRole('button',{name:'Continuar',exact:true}).click();await expect(page).toHaveURL(/\/conta$/);await page.goto('/conta?secao=perfil');await expect(page.locator('.profile-fields')).toContainText('***.***.***-90');await expect(page.locator('body')).not.toContainText('012.345.678-90');
});
