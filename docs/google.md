# Google no Quati 0.2.2

O acesso local permanece disponível. A integração fica desligada até receber as três variáveis abaixo. O provedor Google autentica a conta externa. O Quati continua responsável pelo segundo fator e pelas autorizações SSO dos produtos.

## Implantação

Na atualização da 0.2.1 para a 0.2.2, o publicador executa testes isolados com SQLite e confere as páginas e o CSS por HTTPS. Preserva credenciais, dispositivos, dependências em produção e bancos de dados. A migração Version20261228000100 já faz parte da versão de origem. Em uma instalação já configurada, não refaça os passos de configuração abaixo.

Crie um cliente OAuth de aplicativo da Web no projeto Google Cloud da Goootech. Configure a tela de consentimento, e-mails de suporte, domínio e usuários de teste. Autorize exatamente https://quati.goootech.net/google/retorno como URI de redirecionamento. APP_ORIGIN deve ser https://quati.goootech.net. Só são solicitados openid e email. Não use o segredo OIDC do CasaPlanejada.

No clone publicado, rode como goootech em terminal privado `bash bin/configurar-google SHA_APROVADO`. O script pede as credenciais sem eco, preserva a configuração local existente e não substitui chaves Google já configuradas. A alternativa é provisionar GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET e GOOGLE_ENABLED=1 pelo gestor do ambiente. Nunca enviar segredos por chat, Git ou argumento do shell. Para desligar, mude GOOGLE_ENABLED para 0 na mesma origem e confira que os botões desapareceram. Não apague vínculos. O retorno OAuth recebe code e state na query. Configure os logs do proxy, Hestia e APM para registrar só o caminho sem query nessa rota e use APP_DEBUG=0.

## Critérios de aceite

- Sem credenciais, /entrar e /cadastro funcionam normalmente e o botão Google fica oculto.
- Com email_verified verdadeiro, inclusive para Hotmail e outros provedores externos, não enviar código de confirmação. O Google não entrega CPF nos escopos solicitados. Informar o CPF na primeira etapa, depois nome opcional, senha do Quati e TOTP. Cancelar antes de confirmar o TOTP não deve gerar conta, sessão ou acesso SSO. Após confirmar, guardar os dez códigos e entrar novamente com um código novo.
- Em domínios externos, a verificação do Google pode ser antiga. Nunca usar só o e-mail para assumir uma conta existente. Para vincular, a conta local deve estar ativa, verificada e com 2FA já configurado. Usar Continuar com Google e confirmar a senha local e um segundo fator. Um e-mail igual não autoriza vínculo automático. Conferir que o ID Quati permaneceu o mesmo.
- Após validar a identidade Google de uma conta já vinculada, conferir o mesmo dispositivo do login com senha. Sem confiança válida, pedir código. A opção “Confiar neste navegador por 30 dias” inicia o prazo somente com o código correto. Marcar em um fluxo também vale para o outro. Sair encerra a sessão e preserva a confiança.
- O cookie __Host-quati_trusted usa Secure, HttpOnly e SameSite=Lax. O servidor confere a conta, o verificador, a revogação e o vencimento. O acesso atualiza o último uso sem prorrogar os 30 dias. Ao vencer ou revogar, exigir novo código antes de conceder outra autorização. O cookie sozinho não autentica ninguém.
- A entrada por confiança não registra um código recém-verificado. Ações sensíveis continuam pedindo nova prova. Vincular, desvincular ou trocar credenciais revoga a confiança anterior.
- Conferir retorno ao CasaPlanejada por SSO. Não há refresh token Google. O índice do identificador Google usa o HMAC do Quati com prefixo próprio.
- Confirmar recusa de cancelamento, state expirado ou reutilizado, token inválido, assinatura incorreta, identificador diferente com e-mail já vinculado, CPF repetido e MFA incorreto.
- Em Segurança testar desvinculação com nova prova de senha e segundo fator. Confirmar a troca de e-mail remove o vínculo. O endereço anterior não acessa a conta e o novo exige vinculação explícita, senha local e segundo fator. Se só o endereço no Google mudar, recusar a divergência e orientar o acesso local. Não permitir desativar o 2FA enquanto houver vínculo. Trocas de credenciais revogam sessões e dispositivos confiáveis.

Referências oficiais em [OpenID Connect](https://developers.google.com/identity/openid-connect/openid-connect) e [verificação de identidade](https://developers.google.com/identity/gsi/web/guides/verify-google-id-token).
