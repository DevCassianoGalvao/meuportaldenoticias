# Site dos portais

Cada portal pode ter um site de notícias com a mesma cara do card: as mesmas cores e a mesma letra do título. Ao ligar o site, toda notícia aprovada sai também no site, no mesmo horário do feed do Instagram, e a legenda ganha "Leia mais:" com o link.

## Ligar o site

1. Compre o domínio do portal.
2. No cPanel, em Domínios › Criar domínio, adicione o domínio com a raiz na pasta `site` da rede e rode o AutoSSL.
3. No painel, abra o portal › aba **Site**, marque "Este portal tem site" e preencha o domínio, sem https e sem www.
4. Salve. As páginas básicas são criadas sozinhas.

> Se o domínio passar pela Cloudflare, crie o registro do domínio com a nuvem laranja (proxy) e use o modo SSL "Completo (estrito)".

## Páginas do site

Sobre, Contato, Política de privacidade e Anuncie. Revise os textos em **"Páginas do site"**: elas ajudam na aprovação do Google AdSense. "Nova página" cria outras.

As páginas mostram o e-mail `contato@` com o domínio do portal (por exemplo, contato@friburgoagora.com.br). Crie essa caixa no cPanel, em Contas de e-mail, ou um encaminhamento gratuito na Cloudflare (Email Routing) para o seu e-mail. Assim nenhum site mostra o seu e-mail pessoal, e um portal não aparece ligado ao outro.

## Anúncios

Em **"Anúncios"**, crie anúncios com imagem e link (o painel conta as impressões e os cliques) ou cole o código de um anunciante. As posições são: topo, lateral, no meio da matéria e rodapé. Dá para marcar início e fim.

Para o **Google AdSense**, preencha só o código do cliente (ca-pub-…) na aba Site.

## O que o site tem

- Capa com destaque, últimas notícias e blocos por editoria.
- Página de cada editoria, matéria, busca e páginas institucionais.
- Imagem de compartilhamento pronta para WhatsApp e Facebook.
- Mapa do site e RSS para o Google achar as notícias.
- Contador de visitas que não guarda o IP de ninguém.
