# Quando algo dá errado

Primeiro, olhe o motivo escrito: na Mesa (aba Com erro), na Agenda (clique no post) ou em [Ajustes › Registro](tela:ajustes#registro).

## O post não saiu

- **"A conexão expirou" ou "Reconecte o portal":** a ligação do portal com a Meta caiu (senha trocada, permissão retirada). Abra o [assistente de conexão](tela:conectar), clique em "Conectar com Facebook de novo" e depois em "Ligar e testar". A fila do portal volta a andar sozinha.
- **"A Meta não conseguiu baixar o card":** o Instagram baixa os cards pelo endereço do painel. Confira se o painel abre com https de fora da sua rede (no celular, sem Wi-Fi). Se usa a Cloudflare, confira se o Bot Fight Mode e o modo "Estou sob ataque" estão desligados. O painel tenta de novo sozinho.
- **"Limite de publicações":** a conta chegou ao limite de 50 publicações em 24 horas. O post sai mais tarde, sozinho.
- **Erro de rede:** o painel tenta de novo em 5, 15 e 45 minutos. Se continuar, o post fica com erro e você recebe um alerta.

Depois de resolver, use **"Tentar de novo"** na Agenda ou na Mesa.

> O painel nunca publica a mesma notícia duas vezes no mesmo portal: antes de tentar de novo, ele confere se o post anterior chegou a sair.

## Nenhuma pauta nova

- Veja em [Monitorar](tela:monitorar) se o agendador está rodando.
- Veja em [Fontes](tela:fontes) se há fontes com erro ou pausadas.
- Fontes só são lidas quando estão ligadas a algum portal ativo.

## A IA não gera as versões

- **"Limite do mês atingido":** aumente o limite em Ajustes › IA ou espere o mês virar.
- **Chave inválida:** cole a chave de novo e clique em "Testar conexão".
- **Demorou demais:** gere de novo. Com muitos portais, pode levar até um minuto e meio.

## O botão "Aprovar e agendar" não deixa

O próprio botão diz o motivo. Veja [Revisar e aprovar](ajuda:versoes#quando-o-botao-de-aprovar-nao-deixa).

## O texto aparece com códigos estranhos no Instagram

Não deve acontecer: o painel tira códigos de site e de formatação da legenda antes de publicar. Se acontecer, edite a versão, apague os códigos e salve.

## Esqueci a senha

O instalador fica travado depois de usado, então ele não serve para isso. No Terminal do cPanel, na pasta da rede, rode:

`php ferramentas/nova-senha.php seu@email.com`

O comando mostra uma senha nova. Entre com ela e troque em Ajustes › Senha.
