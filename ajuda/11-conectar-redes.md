# Conectar Instagram e Facebook

O painel publica pelas ferramentas oficiais da Meta (a empresa do Instagram e do Facebook). Para isso, você cria uma vez um "app" na Meta, que funciona como uma chave, e liga cada portal à sua Página. O [assistente de conexão](tela:conectar) faz esse caminho com você e confere cada passo sozinho.

## O que você precisa antes

- Uma **Página do Facebook** para cada portal, em que você é administrador.
- Um **Instagram profissional do tipo Empresa** para cada portal. No app do Instagram: Configurações › Tipo de conta e ferramentas › Mudar para conta profissional › Empresa. Conta de criador publica no feed, mas não publica Stories pelo painel.
- O Instagram **ligado à Página**. Na Página do Facebook: Configurações › Contas vinculadas › Instagram.
- O painel num endereço com **https** (por exemplo, https://painel.seudominio.com.br).

## Criar o app

1. Entre em [developers.facebook.com/apps](https://developers.facebook.com/apps/) com a sua conta do Facebook. Na primeira vez, a Meta pede para confirmar o cadastro de desenvolvedor.
2. Clique em **Criar app**. Em caso de uso, escolha **Outro**. Em tipo, escolha **Empresa**.
3. Dê um nome, como "Rede de Portais", e o seu e-mail. Se pedir, ligue ao seu Gerenciador de Negócios.
4. No painel do app, em **Instagram**, clique em **Configurar** e escolha **Configuração da API com Login do Facebook**.
5. Adicione o produto **Login do Facebook para Empresas**. Em Configurações, cole o **endereço de retorno** em "URIs de redirecionamento do OAuth válidos". O assistente mostra o endereço com um botão "Copiar".
6. Em **Configurações do app › Básico**, preencha o domínio do app e a política de privacidade (o assistente mostra os dois) e salve.
7. Deixe o app em **modo de desenvolvimento**. Ele só serve às contas de quem tem função no app (você), e por isso não precisa da análise da Meta.

> O site da Meta muda os nomes de vez em quando. Se um nome não bater, procure a opção parecida.

## Ligar ao painel

1. No passo 4 do assistente, cole o **ID do app** e a **Chave secreta** e clique em "Salvar e conferir".
2. No passo 5, clique em **"Conectar com Facebook"**. Na tela da Meta, escolha **todas** as Páginas e todos os Instagrams da rede e deixe todas as permissões ligadas.
3. No passo 6, escolha a Página de cada portal (o painel sugere pelo nome) e clique em **"Ligar e testar"**.

## Se algo não der certo

- **"O ID ou a chave do app não conferem":** copie de novo em Configurações do app › Básico. A chave aparece ao clicar em "Mostrar".
- **Permissões desmarcadas:** no passo 5, clique em "Pedir as permissões de novo" e deixe todas ligadas.
- **"Sem Instagram comercial ligado":** a conta ainda é pessoal ou não está ligada à Página. Ajuste e clique em "Buscar as Páginas de novo".
- **"Sua conta não pode publicar nesta Página":** peça acesso total à Página para a sua conta do Facebook.
- **O Facebook mostra erro de endereço ao voltar do login:** o endereço de retorno no app está diferente do mostrado no passo 3. Copie de novo.

## Quanto tempo a conexão dura

As publicações usam a ligação de cada Página, que não vence. Ela só para se você trocar a senha do Facebook, tirar a permissão ou sair da Página. Nesse caso, o portal fica "Com erro", a fila dele para e você recebe um alerta. A conexão usada para **listar** as Páginas vale 60 dias: quando estiver perto de vencer, o assistente mostra "Renovar a conexão".
