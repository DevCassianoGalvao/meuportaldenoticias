# Backup e segurança

## Backup

- **Banco de dados:** todo domingo às 4h, o painel guarda uma cópia em `storage/backups/` e fica com as 4 últimas. Baixe uma de vez em quando pelo Gerenciador de Arquivos do cPanel.
- **Fotos, cards e logos:** ficam em `painel/uploads/`. Use o backup do cPanel para eles.

Para voltar uma cópia do banco, no Terminal do cPanel, na pasta da rede:

`php ferramentas/restaurar.php storage/backups/NOME-DO-ARQUIVO.sql.gz --confirmo`

Isso apaga os dados atuais e carrega os da cópia. Se algo falhar no meio, nada muda.

## O que o painel já faz por você

- Senhas, chaves e ligações com a Meta ficam guardadas de forma cifrada.
- Fotos enviadas são redesenhadas, o que apaga os dados escondidos da câmera.
- A pasta de fotos não executa programas, mesmo que alguém envie um.
- Depois de 5 senhas erradas, o acesso fica bloqueado por 15 minutos.

## Usar a Cloudflare

O painel e os sites funcionam atrás da Cloudflare. Siga estes cuidados:

1. Coloque o domínio na Cloudflare **antes** de apontar para a hospedagem. Assim o endereço do servidor nunca fica registrado.
2. Use a **nuvem laranja** nos registros do painel e dos sites. Não crie registros `mail`, `ftp`, `cpanel` ou `webmail` com nuvem cinza: eles mostram o endereço do servidor.
3. Para o e-mail `contato@` dos sites, use o **Email Routing** da Cloudflare, que encaminha para a sua caixa.
4. Em SSL/TLS, escolha **Completo (estrito)**.
5. Desligue o **Rocket Loader**: ele atrapalha os botões do painel.
6. Deixe desligados o **Bot Fight Mode** e o modo **"Estou sob ataque"** no painel. Com eles ligados, a Meta não consegue baixar os cards e os posts falham.

O painel já reconhece o endereço real de quem acessa pela Cloudflare, e os sites mostram as fotos pelo próprio domínio, sem revelar o endereço do painel.

## O que depende de você

- Guarde a `chave_app` do `config.php` num lugar seguro. Se ela mudar, as chaves e ligações salvas deixam de abrir.
- Deixe `debug` desligado no `config.php`.
- Use uma senha longa e só sua.
- Não compartilhe o ID e a chave do app da Meta.
- Se quiser que os portais não apareçam ligados entre si, use um código diferente do Google Analytics em cada site. O código do AdSense é um por conta, então ele mostra que os sites são do mesmo dono.
