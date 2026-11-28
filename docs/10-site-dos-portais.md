# 10 — Site dos portais (módulo opcional)

Pronto desde o início, mas só ativado nos portais com `tem_site = 1` e `dominio` preenchido. Todos os sites são servidos pelo mesmo código em `rede/site/`.

## Implementação

- `site/index.php` (rotas), `site/tema/partes.php` (páginas), `site/tema/site.css` e `site.js` (só o menu e "Copiar link"), `app/Site/Site.php` (consultas, cache, imagem de compartilhamento, páginas-padrão).
- **Tema:** cada portal pinta o mesmo tema com as cores dele e com a fonte de título dos cards, servida pelo próprio site em `/fonte/{arquivo}.woff` (mesma origem, sem depender do painel). Texto corrido numa serifa do sistema, que lê bem e não pesa. As cores de texto são escolhidas por contraste (4,5:1) a partir das cores do portal.
- **Fotos, logo, anúncios e imagem de compartilhamento** saem pelo domínio do próprio portal, em `/midia/{caminho dentro de uploads}` (`Site::urlMidia` e `Site::arquivoMidia`). Nenhum site mostra o endereço do painel, que é o mesmo para todos e ligaria os portais entre si. A rota só entrega imagens (jpg, png, webp) que são do portal: o logo e os anúncios dele, as fotos das pautas que ele publicou no site e a imagem de compartilhamento das matérias dele. Cache de 30 dias no navegador. A imagem 1200×630 é gerada na primeira visita à matéria e guardada em `uploads/og/`.
- **Anúncios:** as impressões são contadas pelo mesmo pixel da visita (`/v.gif?m=…&a=ids`), por isso continuam certas com a página em cache.
- **Painel:** Portais › Editar › **Site** (ligar, domínio, frase, AdSense e Analytics), com as telas "Páginas do site" e "Anúncios". Ao ligar o site, as quatro páginas-padrão são criadas.
- A versão vai para o site quando a primeira rede dela é publicada (`Meta\Publicador`), o que também apaga o cache do portal.

## Como o domínio chega ao portal

- No cPanel, cada domínio de portal é adicionado (Domínios › Criar domínio) com raiz em `/home/USUARIO/rede/site`, e o AutoSSL gera o certificado.
- `site/index.php` lê `HTTP_HOST` (sem `www.` e sem porta) e procura um portal com esse `dominio`, ativo e com `tem_site = 1`.
- Se não achar, devolve 404 com uma página neutra.
- Se o visitante entrar por `www.`, é redirecionado (301) para o domínio sem `www`, ou o contrário, conforme gravado no portal.

## Rotas (`site/.htaccess` → `index.php`)

| URL | Página |
|---|---|
| `/` | Capa: destaque, últimas notícias e blocos por editoria |
| `/{editoria}/` | Lista da editoria, paginada (`?p=2`) |
| `/{editoria}/{slug}` | Matéria |
| `/busca?q=` | Busca por título e texto (`LIKE`, limitada a 50 resultados) |
| `/pagina/{slug}` | Páginas institucionais |
| `/feed` | RSS 2.0 das últimas 30 matérias |
| `/sitemap.xml` | Todas as matérias e páginas |
| `/sitemap-noticias.xml` | Sitemap de Google Notícias (últimas 48 horas) |
| `/robots.txt` | Gerado, apontando os sitemaps |
| `/a/{id}` | Clique em anúncio: conta e redireciona |
| `/v.gif?m={versao_id}` | Contador de visita (pixel) |
| `/midia/{caminho}` | Fotos, logo e anúncios do portal, servidos pelo domínio dele |

**Conteúdo:** `versoes` do portal com `site_publicada_em` preenchido, com título, corpo, foto (`foto_local`, servida pela URL absoluta do painel), editoria e data.

## Página da matéria

- Título em H1, data e hora, editoria, foto com crédito (se houver) e corpo.
- Botões de compartilhar: links simples de WhatsApp, Facebook e "Copiar link", sem scripts de terceiros.
- Relacionadas: 4 matérias da mesma editoria.
- Anúncios nas posições `topo`, `lateral`, `meio_materia` (depois do 2º parágrafo) e `rodape`.
- **SEO:**
  - `<title>`, `meta description` (o começo da legenda), `canonical`;
  - Open Graph e Twitter Card com a foto, no tamanho 1200×630, gerada no servidor por recorte com GD;
  - JSON-LD `NewsArticle` (headline, datePublished, dateModified, image, publisher com o logo).

## Visual

- Um tema base (`site/tema/`) montado com os tokens do portal (cores, tipografias e logo), o que deixa cada site com a cara da sua marca.
- Mobile primeiro, sem frameworks, CSS em um arquivo e JavaScript só para o menu.
- Meta de desempenho: capa com menos de 150 KB, sem contar as fotos, e imagens com `loading="lazy"` e `width`/`height` definidos.
- **AdSense:** o script entra só se `adsense_cliente` estiver preenchido. **Analytics:** o GA4 entra só se `analytics_id` estiver preenchido.

## Páginas institucionais

Ao ligar o site, o sistema cria rascunhos de quatro páginas, editáveis no painel:
- Sobre / Expediente;
- Contato (mostra `contato@{domínio do portal}`, sem formulário na primeira versão). As quatro páginas usam esse e-mail, nunca o do painel ou o do Brevo, para não identificar o dono nem ligar os portais entre si. A caixa pode ser criada no cPanel (Contas de e-mail) ou como encaminhamento gratuito na Cloudflare (Email Routing);
- Política de privacidade (texto-modelo com o nome do portal, cookies e anúncios);
- Anuncie.

Essas páginas ajudam na aprovação do AdSense.

## Desempenho e contagem

- **Cache de página** em `storage/cache/site/{portal_id}/` por 2 minutos, apagado quando uma versão do portal é publicada no site.
- **Visitas:** o pixel `/v.gif` incrementa `visitas_diarias` (funciona mesmo com a página em cache). Ignora robôs pelo user-agent e não guarda IP.

## Link na legenda

Para portais com site, a legenda final termina com `Leia mais: https://{dominio}/{editoria}/{slug}` (ver `06-meta-instagram-facebook.md`). A versão é publicada no site no momento em que o feed do Instagram sai.
