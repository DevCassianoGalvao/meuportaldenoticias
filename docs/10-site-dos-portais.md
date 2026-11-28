# 10 — Site dos portais (módulo opcional)

Pronto desde o início, mas só ativado nos portais com `tem_site = 1` e `dominio` preenchido. Todos os sites são servidos pelo mesmo código em `rede/site/`.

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
- Contato (mostra o e-mail, sem formulário na primeira versão);
- Política de privacidade (texto-modelo com o nome do portal, cookies e anúncios);
- Anuncie.

Essas páginas ajudam na aprovação do AdSense.

## Desempenho e contagem

- **Cache de página** em `storage/cache/site/{portal_id}/` por 2 minutos, apagado quando uma versão do portal é publicada no site.
- **Visitas:** o pixel `/v.gif` incrementa `visitas_diarias` (funciona mesmo com a página em cache). Ignora robôs pelo user-agent e não guarda IP.

## Link na legenda

Para portais com site, a legenda final termina com `Leia mais: https://{dominio}/{editoria}/{slug}` (ver `06-meta-instagram-facebook.md`). A versão é publicada no site no momento em que o feed do Instagram sai.
