<?php
declare(strict_types=1);

/**
 * Lê páginas e feeds sem biblioteca externa (DOM do PHP).
 * - feed(): itens de um RSS ou Atom.
 * - lista(): links de notícias de uma página HTML (com seletores ou no padrão).
 * - materia(): título, resumo, texto, data e imagens de uma matéria.
 * Regras: docs/07-fontes-e-coleta.md.
 */
final class Extrator
{
    private const TIPOS_ARTIGO = ['newsarticle', 'article', 'reportagenewsarticle', 'blogposting', 'liveblogposting', 'analysisnewsarticle'];
    private const CORPOS = ['[itemprop=articleBody]', 'article', '.entry-content', '.post-content', '.noticia', '.materia', '.conteudo', 'main'];
    private const LIXO_CLASSES = 'share|compartilh|related|relacionad|leia-tamb|leia-mais|veja-tamb|newsletter|coment|publicidade|banner|advert|social|breadcrumb|tags?|autor|author|sidebar|widget|whatsapp|assine|propaganda|navegacao|pagination|paginacao';

    /* ------------------------------------------------------------------ */
    /*  Documento                                                          */
    /* ------------------------------------------------------------------ */

    /** Converte para UTF-8 respeitando o charset do cabeçalho e da página. */
    public static function paraUtf8(string $conteudo, string $tipoCabecalho = ''): string
    {
        if (str_starts_with($conteudo, "\xEF\xBB\xBF")) {
            return substr($conteudo, 3);
        }
        $charset = '';
        if (preg_match('/charset=["\']?([\w\-]+)/i', $tipoCabecalho, $m)) {
            $charset = $m[1];
        } elseif (preg_match('/<meta[^>]+charset=["\']?([\w\-]+)/i', substr($conteudo, 0, 4096), $m)) {
            $charset = $m[1];
        } elseif (preg_match('/^<\?xml[^>]+encoding=["\']([\w\-]+)/i', $conteudo, $m)) {
            $charset = $m[1];
        }
        $charset = strtoupper($charset);
        if ($charset === '' || $charset === 'UTF-8' || $charset === 'UTF8') {
            return mb_check_encoding($conteudo, 'UTF-8') ? $conteudo : (string) mb_convert_encoding($conteudo, 'UTF-8', 'ISO-8859-1');
        }
        $lista = array_map('strtoupper', mb_list_encodings());
        if (in_array($charset, $lista, true) || $charset === 'ISO-8859-1' || $charset === 'WINDOWS-1252') {
            return (string) mb_convert_encoding($conteudo, 'UTF-8', $charset === 'WINDOWS-1252' ? 'Windows-1252' : $charset);
        }
        return mb_check_encoding($conteudo, 'UTF-8') ? $conteudo : (string) mb_convert_encoding($conteudo, 'UTF-8', 'ISO-8859-1');
    }

    public static function documentoHtml(string $html, string $tipoCabecalho = ''): DOMDocument
    {
        $html = self::paraUtf8($html, $tipoCabecalho);
        // o texto já está em UTF-8; sem isto o libxml releria pelo charset antigo declarado na página
        $html = preg_replace('/<meta[^>]+charset[^>]*>/i', '', $html) ?? $html;
        $dom = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        return $dom;
    }

    private static function documentoXml(string $xml, string $tipoCabecalho = ''): ?DOMDocument
    {
        $xml = self::paraUtf8($xml, $tipoCabecalho);
        $xml = preg_replace('/^<\?xml[^>]*\?>/i', '', ltrim($xml)) ?? $xml;
        $dom = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);
        $ok = $dom->loadXML('<?xml version="1.0" encoding="UTF-8"?>' . $xml, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        return $ok ? $dom : null;
    }

    /** O conteúdo parece RSS, Atom ou RDF? */
    public static function pareceFeed(string $conteudo): bool
    {
        return (bool) preg_match('/<(rss|feed|rdf:RDF)[\s>]/i', substr($conteudo, 0, 6000));
    }

    /* ------------------------------------------------------------------ */
    /*  Seletores simples → XPath                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Aceita: tag, .classe, #id, tag.classe, [atributo], [atributo=valor], descendência com espaço e vírgula.
     * $relativo = true gera expressão relativa ao item (".//a").
     */
    public static function seletorParaXpath(string $seletor, bool $relativo = false): ?string
    {
        $partes = [];
        foreach (explode(',', $seletor) as $grupo) {
            $grupo = trim($grupo);
            if ($grupo === '') {
                continue;
            }
            $caminho = $relativo ? '.' : '';
            foreach (preg_split('/\s+/', $grupo) ?: [] as $simples) {
                $x = self::simplesParaXpath($simples);
                if ($x === null) {
                    return null;
                }
                $caminho .= '//' . $x;
            }
            $partes[] = $caminho;
        }
        return $partes ? implode(' | ', $partes) : null;
    }

    private static function simplesParaXpath(string $s): ?string
    {
        if (!preg_match('/^([a-zA-Z][a-zA-Z0-9]*|\*)?((?:[.#][\w\-]+|\[[\w\-:]+(?:=["\']?[^\]"\']+["\']?)?\])*)$/', $s, $m)) {
            return null;
        }
        $tag = ($m[1] ?? '') !== '' ? strtolower($m[1]) : '*';
        $cond = [];
        preg_match_all('/([.#])([\w\-]+)|\[([\w\-:]+)(?:=["\']?([^\]"\']+)["\']?)?\]/', $m[2] ?? '', $achados, PREG_SET_ORDER);
        foreach ($achados as $a) {
            if (($a[1] ?? '') === '.') {
                $cond[] = "contains(concat(' ', normalize-space(@class), ' '), ' " . $a[2] . " ')";
            } elseif (($a[1] ?? '') === '#') {
                $cond[] = "@id='" . $a[2] . "'";
            } else {
                $cond[] = isset($a[4]) && $a[4] !== '' ? '@' . $a[3] . "='" . $a[4] . "'" : '@' . $a[3];
            }
        }
        return $tag . ($cond ? '[' . implode(' and ', $cond) . ']' : '');
    }

    /* ------------------------------------------------------------------ */
    /*  Feed RSS / Atom                                                    */
    /* ------------------------------------------------------------------ */

    /**
     * @return array{nome:string, itens:array<int,array{titulo:string,url:string,data:?string,resumo:string,texto:string,imagens:array}>}
     */
    public static function feed(string $xml, string $urlBase, string $tipoCabecalho = ''): array
    {
        $dom = self::documentoXml($xml, $tipoCabecalho);
        if (!$dom) {
            throw new RuntimeException('Não consegui ler o feed: o XML está com defeito.');
        }
        $xp = new DOMXPath($dom);
        $nome = Texto::limpar(self::primeiroTexto($xp, '/*/*[local-name()="channel"]/*[local-name()="title"] | /*/*[local-name()="title"]'));

        $nos = $xp->query('//*[local-name()="item"] | //*[local-name()="entry"]');
        $itens = [];
        foreach ($nos ?: [] as $no) {
            $titulo = Texto::limpar(html_entity_decode(strip_tags(self::primeiroTexto($xp, './*[local-name()="title"]', $no)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $link = '';
            foreach ($xp->query('./*[local-name()="link"]', $no) ?: [] as $l) {
                /** @var DOMElement $l */
                $href = trim($l->getAttribute('href'));
                $rel = $l->getAttribute('rel');
                if ($href !== '' && ($rel === '' || $rel === 'alternate')) {
                    $link = $href;
                    break;
                }
                if ($href === '' && trim($l->textContent) !== '') {
                    $link = trim($l->textContent);
                    break;
                }
            }
            if ($link === '') {
                $guid = trim(self::primeiroTexto($xp, './*[local-name()="guid"]', $no));
                $link = preg_match('~^https?://~i', $guid) ? $guid : '';
            }
            $url = $link !== '' ? Url::resolver($urlBase, $link) : null;
            if ($titulo === '' || !$url) {
                continue;
            }

            $dataTxt = self::primeiroTexto($xp, './*[local-name()="pubDate"] | ./*[local-name()="published"] | ./*[local-name()="date"] | ./*[local-name()="updated"]', $no);
            $resumoHtml = self::primeiroTexto($xp, './*[local-name()="description"] | ./*[local-name()="summary"]', $no);
            $textoHtml = self::primeiroTexto($xp, './*[local-name()="encoded"] | ./*[local-name()="content"]', $no);

            $imagens = [];
            foreach ($xp->query('./*[local-name()="enclosure"] | ./*[local-name()="content"][@url] | ./*[local-name()="thumbnail"]', $no) ?: [] as $m) {
                /** @var DOMElement $m */
                $tipo = $m->getAttribute('type');
                $u = $m->getAttribute('url');
                if ($u !== '' && ($tipo === '' || str_starts_with($tipo, 'image'))) {
                    $r = Url::resolver($urlBase, $u);
                    if ($r) {
                        $imagens[] = ['url' => $r, 'legenda' => ''];
                    }
                }
            }
            foreach ([$textoHtml, $resumoHtml] as $trecho) {
                if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $trecho, $mm)) {
                    foreach ($mm[1] as $u) {
                        $r = Url::resolver($urlBase, $u);
                        if ($r) {
                            $imagens[] = ['url' => $r, 'legenda' => ''];
                        }
                    }
                }
            }

            $itens[] = [
                'titulo'  => $titulo,
                'url'     => $url,
                'data'    => self::converterData($dataTxt),
                'resumo'  => self::htmlParaTexto($resumoHtml),
                'texto'   => self::htmlParaTexto($textoHtml),
                'imagens' => $imagens,
            ];
        }
        return ['nome' => $nome, 'itens' => $itens];
    }

    private static function primeiroTexto(DOMXPath $xp, string $expr, ?DOMNode $contexto = null): string
    {
        $r = $contexto ? $xp->query($expr, $contexto) : $xp->query($expr);
        return $r && $r->length ? (string) $r->item(0)->textContent : '';
    }

    /** Descobre o endereço do feed declarado numa página HTML. */
    public static function feedDeclarado(DOMDocument $dom, string $urlBase): ?string
    {
        $xp = new DOMXPath($dom);
        foreach ($xp->query('//link[@rel="alternate"][@href]') ?: [] as $l) {
            /** @var DOMElement $l */
            $tipo = strtolower($l->getAttribute('type'));
            if (in_array($tipo, ['application/rss+xml', 'application/atom+xml'], true)) {
                $r = Url::resolver($urlBase, $l->getAttribute('href'));
                if ($r) {
                    return $r;
                }
            }
        }
        return null;
    }

    /* ------------------------------------------------------------------ */
    /*  Lista de notícias numa página HTML                                 */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<int,array{titulo:string,url:string,data:?string}>
     * Com seletor_item: cada item é procurado e dentro dele o link e o título.
     * Sem seletores: links dentro de article, h2 e h3 que apontam para o mesmo site.
     */
    public static function lista(string $html, string $urlBase, array $fonte = [], string $tipoCabecalho = ''): array
    {
        $dom = self::documentoHtml($html, $tipoCabecalho);
        $xp = new DOMXPath($dom);
        $base = self::baseHref($xp, $urlBase);
        $selItem = trim((string) ($fonte['seletor_item'] ?? ''));
        $selLink = trim((string) ($fonte['seletor_link'] ?? ''));
        $selTitulo = trim((string) ($fonte['seletor_titulo'] ?? ''));
        $personalizado = $selItem !== '' || $selLink !== '';

        $candidatos = []; // [DOMElement $a, ?DOMElement $item]
        if ($selItem !== '') {
            $xItem = self::seletorParaXpath($selItem);
            if ($xItem === null) {
                throw new RuntimeException('O seletor do item não é válido: ' . $selItem);
            }
            $xLink = $selLink !== '' ? self::seletorParaXpath($selLink, true) : './/a[@href]';
            if ($xLink === null) {
                throw new RuntimeException('O seletor do link não é válido: ' . $selLink);
            }
            foreach ($xp->query($xItem) ?: [] as $item) {
                /** @var DOMElement $item */
                $a = null;
                if ($item->nodeName === 'a' && $item->hasAttribute('href') && $selLink === '') {
                    $a = $item;
                } else {
                    $r = $xp->query($xLink, $item);
                    $a = $r && $r->length ? $r->item(0) : null;
                    if ($a && $a->nodeName !== 'a') {
                        $interno = $xp->query('.//a[@href]', $a);
                        $a = $interno && $interno->length ? $interno->item(0) : ($a->hasAttribute('href') ? $a : null);
                    }
                }
                if ($a instanceof DOMElement && $a->hasAttribute('href')) {
                    $candidatos[] = [$a, $item];
                }
            }
        } elseif ($selLink !== '') {
            $xLink = self::seletorParaXpath($selLink);
            if ($xLink === null) {
                throw new RuntimeException('O seletor do link não é válido: ' . $selLink);
            }
            foreach ($xp->query($xLink) ?: [] as $a) {
                if ($a instanceof DOMElement && $a->nodeName === 'a' && $a->hasAttribute('href')) {
                    $candidatos[] = [$a, null];
                }
            }
        } else {
            foreach ($xp->query('//article//a[@href] | //h2//a[@href] | //h3//a[@href]') ?: [] as $a) {
                $candidatos[] = [$a, null];
            }
        }

        $itens = [];
        $vistos = [];
        foreach ($candidatos as [$a, $item]) {
            /** @var DOMElement $a */
            $url = Url::resolver($base, $a->getAttribute('href'));
            if (!$url || !preg_match('~^https?://~i', $url) || !Url::mesmoSite($url, $urlBase)) {
                continue;
            }
            $chave = Url::normalizar($url);
            if (isset($vistos[$chave]) || $chave === Url::normalizar($urlBase)) {
                continue;
            }

            $titulo = '';
            if ($selTitulo !== '' && $item instanceof DOMElement) {
                $xT = self::seletorParaXpath($selTitulo, true);
                $r = $xT ? $xp->query($xT, $item) : null;
                $titulo = $r && $r->length ? Texto::limpar($r->item(0)->textContent) : '';
            }
            if ($titulo === '') {
                $titulo = Texto::limpar($a->textContent);
            }
            if ($titulo === '' && $a->hasAttribute('title')) {
                $titulo = Texto::limpar($a->getAttribute('title'));
            }
            if ($titulo === '' && $item instanceof DOMElement) {
                $h = $xp->query('.//h1|.//h2|.//h3|.//h4', $item);
                $titulo = $h && $h->length ? Texto::limpar($h->item(0)->textContent) : '';
            }

            if (!$personalizado && !self::pareceLinkDeMateria($url, $titulo)) {
                continue;
            }
            if ($titulo === '') {
                continue;
            }
            $data = null;
            if ($item instanceof DOMElement) {
                $t = $xp->query('.//time[@datetime]', $item);
                if ($t && $t->length) {
                    $data = self::converterData($t->item(0)->getAttribute('datetime'));
                }
            }
            $vistos[$chave] = true;
            $itens[] = ['titulo' => $titulo, 'url' => $url, 'data' => $data];
        }
        return $itens;
    }

    /** Padrão sem seletores: descarta menus, categorias e links curtos. */
    private static function pareceLinkDeMateria(string $url, string $titulo): bool
    {
        if (mb_strlen($titulo) < 25 || count(preg_split('/\s+/', $titulo) ?: []) < 4) {
            return false;
        }
        $caminho = strtolower((string) parse_url($url, PHP_URL_PATH));
        if ($caminho === '' || $caminho === '/') {
            return false;
        }
        return !preg_match('~/(categoria|category|tag|tags|autor|author|page|pagina|busca|search|feed|contato|sobre|politica-de|termos)(/|$)~', $caminho);
    }

    private static function baseHref(DOMXPath $xp, string $urlPagina): string
    {
        $b = $xp->query('//base[@href]');
        if ($b && $b->length) {
            $r = Url::resolver($urlPagina, $b->item(0)->getAttribute('href'));
            if ($r) {
                return $r;
            }
        }
        return $urlPagina;
    }

    /* ------------------------------------------------------------------ */
    /*  Matéria                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * @return array{titulo:string,resumo:string,texto:string,data:?string,imagens:array,canonica:?string,nome_site:string}
     */
    public static function materia(string $html, string $url, string $tipoCabecalho = ''): array
    {
        $dom = self::documentoHtml($html, $tipoCabecalho);
        $xp = new DOMXPath($dom);
        $base = self::baseHref($xp, $url);

        $ld = self::jsonLd($xp);
        $meta = self::metatags($xp);

        // título: JSON-LD, og:title, h1, <title>
        $titulo = Texto::limpar((string) ($ld['headline'] ?? ''));
        if ($titulo === '') {
            $titulo = Texto::limpar($meta['og:title'] ?? '');
        }
        if ($titulo === '') {
            $h1 = $xp->query('//h1');
            $titulo = $h1 && $h1->length ? Texto::limpar($h1->item(0)->textContent) : '';
        }
        if ($titulo === '') {
            $t = $xp->query('//title');
            $titulo = $t && $t->length ? Texto::limpar(preg_replace('/\s+[\|\-–—]\s+[^\|\-–—]+$/u', '', $t->item(0)->textContent) ?? '') : '';
        }
        $titulo = Texto::limpar(html_entity_decode($titulo, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        $resumo = Texto::limpar((string) ($ld['description'] ?? ''));
        if ($resumo === '') {
            $resumo = Texto::limpar($meta['og:description'] ?? ($meta['description'] ?? ''));
        }

        // texto: articleBody do JSON-LD, senão o corpo da página
        $texto = '';
        if (!empty($ld['articleBody']) && is_string($ld['articleBody'])) {
            $texto = self::htmlParaTexto($ld['articleBody']);
        }
        $corpoNo = self::localizarCorpo($xp);
        if (mb_strlen($texto) < 200 && $corpoNo) {
            $texto = self::textoDoCorpo($corpoNo, $xp);
        }
        if (mb_strlen($texto) > 20000) {
            $texto = rtrim(mb_substr($texto, 0, 20000)) . '…';
        }

        // data
        $data = self::converterData((string) ($ld['datePublished'] ?? ''))
            ?? self::converterData($meta['article:published_time'] ?? '')
            ?? self::converterData($meta['og:updated_time'] ?? '');
        if ($data === null) {
            $t = $xp->query('//time[@datetime] | //*[@itemprop="datePublished"][@content] | //*[@itemprop="datePublished"][@datetime]');
            if ($t && $t->length) {
                $e = $t->item(0);
                $data = self::converterData($e->getAttribute('datetime') ?: $e->getAttribute('content'));
            }
        }

        // imagens: og:image, twitter:image, JSON-LD, imagens do corpo
        $imagens = [];
        $adicionar = function (?string $u, string $legenda = '', bool $declarada = false) use (&$imagens, $base): void {
            if (!$u) {
                return;
            }
            $r = Url::resolver($base, $u);
            if ($r && preg_match('~^https?://~i', $r) && self::imagemUtil($r, $declarada)) {
                $imagens[] = ['url' => $r, 'legenda' => Texto::limpar($legenda)];
            }
        };
        $adicionar($meta['og:image'] ?? null, '', true);
        $adicionar($meta['twitter:image'] ?? ($meta['twitter:image:src'] ?? null), '', true);
        foreach (self::urlsDeImagemLd($ld['image'] ?? null) as $u) {
            $adicionar($u, '', true);
        }
        if ($corpoNo) {
            foreach ($xp->query('.//img', $corpoNo) ?: [] as $img) {
                /** @var DOMElement $img */
                $fonteImg = self::melhorOrigemImagem($img);
                $legenda = '';
                $fig = $img->parentNode;
                for ($i = 0; $i < 3 && $fig; $i++, $fig = $fig->parentNode) {
                    if ($fig instanceof DOMElement && $fig->nodeName === 'figure') {
                        $fc = $xp->query('.//figcaption', $fig);
                        $legenda = $fc && $fc->length ? $fc->item(0)->textContent : '';
                        break;
                    }
                }
                if ($legenda === '') {
                    $legenda = $img->getAttribute('alt');
                }
                $adicionar($fonteImg, $legenda);
            }
        }

        $canonica = null;
        $c = $xp->query('//link[@rel="canonical"][@href]');
        if ($c && $c->length) {
            $canonica = Url::resolver($base, $c->item(0)->getAttribute('href'));
        }

        return [
            'titulo'    => $titulo,
            'resumo'    => $resumo,
            'texto'     => $texto,
            'data'      => $data,
            'imagens'   => self::unirImagens($imagens),
            'canonica'  => $canonica,
            'nome_site' => Texto::limpar($meta['og:site_name'] ?? ''),
        ];
    }

    /** Dados do primeiro JSON-LD de artigo (ou array vazio). */
    private static function jsonLd(DOMXPath $xp): array
    {
        foreach ($xp->query('//script[@type="application/ld+json"]') ?: [] as $s) {
            $json = json_decode(trim($s->textContent), true);
            if ($json === null) {
                // alguns sites colocam quebra de linha dentro das strings
                $json = json_decode(preg_replace('/[\x00-\x1F]+/', ' ', trim($s->textContent)) ?? '', true);
            }
            if (!is_array($json)) {
                continue;
            }
            $achado = self::acharArtigo($json);
            if ($achado) {
                return $achado;
            }
        }
        return [];
    }

    private static function acharArtigo(array $no): ?array
    {
        if (isset($no['@graph']) && is_array($no['@graph'])) {
            $r = self::acharArtigo($no['@graph']);
            if ($r) {
                return $r;
            }
        }
        $tipo = $no['@type'] ?? null;
        if ($tipo !== null) {
            foreach ((array) $tipo as $t) {
                if (is_string($t) && in_array(strtolower($t), self::TIPOS_ARTIGO, true)) {
                    return $no;
                }
            }
        }
        foreach ($no as $v) {
            if (is_array($v)) {
                $r = self::acharArtigo($v);
                if ($r) {
                    return $r;
                }
            }
        }
        return null;
    }

    /** @return string[] */
    private static function urlsDeImagemLd(mixed $img): array
    {
        if ($img === null) {
            return [];
        }
        if (is_string($img)) {
            return [$img];
        }
        $saida = [];
        if (is_array($img)) {
            if (isset($img['url']) && is_string($img['url'])) {
                return [$img['url']];
            }
            foreach ($img as $i) {
                $saida = array_merge($saida, self::urlsDeImagemLd($i));
            }
        }
        return $saida;
    }

    /** @return array<string,string> */
    private static function metatags(DOMXPath $xp): array
    {
        $m = [];
        foreach ($xp->query('//meta[@content]') ?: [] as $no) {
            /** @var DOMElement $no */
            $chave = strtolower($no->getAttribute('property') ?: $no->getAttribute('name') ?: $no->getAttribute('itemprop'));
            if ($chave !== '' && !isset($m[$chave])) {
                $m[$chave] = trim($no->getAttribute('content'));
            }
        }
        return $m;
    }

    private static function localizarCorpo(DOMXPath $xp): ?DOMElement
    {
        foreach (self::CORPOS as $sel) {
            $x = self::seletorParaXpath($sel);
            $r = $x ? $xp->query($x) : null;
            if ($r && $r->length) {
                // entre vários, o que tem mais parágrafos de texto
                $melhor = null;
                $maior = 0;
                foreach ($r as $no) {
                    $n = self::tamanhoDeParagrafos($xp, $no);
                    if ($n > $maior) {
                        $maior = $n;
                        $melhor = $no;
                    }
                }
                if ($melhor && $maior >= 200) {
                    return $melhor;
                }
            }
        }
        // último recurso: o bloco com mais texto em <p>
        $melhor = null;
        $maior = 0;
        $pais = [];
        foreach ($xp->query('//p') ?: [] as $p) {
            $pai = $p->parentNode;
            if ($pai instanceof DOMElement) {
                $id = spl_object_id($pai);
                $pais[$id] = ($pais[$id] ?? ['no' => $pai, 'n' => 0]);
                $pais[$id]['n'] += mb_strlen(trim($p->textContent));
            }
        }
        foreach ($pais as $p) {
            if ($p['n'] > $maior) {
                $maior = $p['n'];
                $melhor = $p['no'];
            }
        }
        return $melhor;
    }

    private static function tamanhoDeParagrafos(DOMXPath $xp, DOMNode $no): int
    {
        $n = 0;
        foreach ($xp->query('.//p', $no) ?: [] as $p) {
            $n += mb_strlen(trim($p->textContent));
        }
        return $n;
    }

    /** Parágrafos do corpo, sem menus, compartilhamento e "leia também". */
    private static function textoDoCorpo(DOMElement $corpo, DOMXPath $xp): string
    {
        $copia = $corpo->cloneNode(true);
        $doc = new DOMDocument();
        $doc->appendChild($doc->importNode($copia, true));
        $x = new DOMXPath($doc);

        $lixo = $x->query('//script|//style|//nav|//aside|//footer|//form|//noscript|//iframe|//button|//svg|//figure|//select|//header[not(ancestor::article)]');
        foreach (iterator_to_array($lixo ?: []) as $no) {
            $no->parentNode?->removeChild($no);
        }
        // blocos de lixo por classe ou id; um bloco que guarda a maior parte do texto é o corpo
        // (temas como "has-sidebar" põem a palavra em volta de tudo), então esse não sai
        $totalTexto = max(1, mb_strlen($doc->documentElement->textContent));
        $porClasse = $x->query('//*[@class or @id][not(self::article or self::main)]');
        foreach (iterator_to_array($porClasse ?: []) as $no) {
            /** @var DOMElement $no */
            if (!$no->parentNode || $no->parentNode instanceof DOMDocument) {
                continue;
            }
            if (!preg_match('/(^|[\s_-])(' . self::LIXO_CLASSES . ')([\s_-]|$)/i', $no->getAttribute('class') . ' ' . $no->getAttribute('id'))) {
                continue;
            }
            if (mb_strlen($no->textContent) / $totalTexto > 0.5) {
                continue;
            }
            $no->parentNode->removeChild($no);
        }

        $paragrafos = [];
        foreach ($x->query('//p | //h2 | //h3 | //h4 | //li | //blockquote') ?: [] as $no) {
            // evita contar duas vezes o <p> dentro de <li> ou <blockquote>
            if ($no->nodeName === 'p' && $x->query('ancestor::li | ancestor::blockquote', $no)->length) {
                continue;
            }
            $t = Texto::limpar(preg_replace('/\s*\n\s*/', ' ', $no->textContent) ?? '');
            if ($t === '' || mb_strlen($t) < 2) {
                continue;
            }
            if (preg_match('/^(leia (tamb[eé]m|mais)|veja (tamb[eé]m|mais)|compartilhe|siga (o|a|nosso)|receba as not[ií]cias|publicidade|continua depois)/iu', $t)) {
                continue;
            }
            if (end($paragrafos) === $t) {
                continue;
            }
            $paragrafos[] = $t;
        }
        return implode("\n\n", $paragrafos);
    }

    /** Converte um trecho de HTML (descrição de feed, articleBody) em parágrafos de texto. */
    public static function htmlParaTexto(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        if (!str_contains($html, '<')) {
            $t = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\r\n?/", "\n", Texto::limpar($t)) ?? $t) ?? $t);
        }
        $html = preg_replace('~<(script|style)[^>]*>.*?</\1>~is', '', $html) ?? $html;
        $html = preg_replace('~</(p|div|h[1-6]|li|blockquote|tr)>|<br\s*/?>~i', "\n\n", $html) ?? $html;
        $t = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $linhas = array_filter(array_map(fn($l) => Texto::limpar($l), preg_split('/\n+/', $t) ?: []), fn($l) => $l !== '');
        return implode("\n\n", $linhas);
    }

    private static function melhorOrigemImagem(DOMElement $img): ?string
    {
        $srcset = $img->getAttribute('srcset') ?: $img->getAttribute('data-srcset');
        if ($srcset !== '') {
            $melhor = null;
            $maior = 0;
            foreach (explode(',', $srcset) as $parte) {
                $p = preg_split('/\s+/', trim($parte));
                if (!empty($p[0])) {
                    $peso = isset($p[1]) ? (int) $p[1] : 1;
                    if ($peso >= $maior) {
                        $maior = $peso;
                        $melhor = $p[0];
                    }
                }
            }
            if ($melhor) {
                return $melhor;
            }
        }
        foreach (['data-src', 'data-lazy-src', 'data-original', 'src'] as $a) {
            $v = trim($img->getAttribute($a));
            if ($v !== '' && !str_starts_with($v, 'data:')) {
                return $v;
            }
        }
        return null;
    }

    /**
     * Descarta o que claramente não é foto de matéria.
     * $declarada: imagem que o próprio site indica como a principal (og:image, twitter:image, JSON-LD). Nela só olhamos o nome
     * do arquivo, porque a pasta costuma ter nomes como "facebook_thumb" ou "share" e a foto é boa.
     */
    private static function imagemUtil(string $url, bool $declarada = false): bool
    {
        $caminho = strtolower((string) parse_url($url, PHP_URL_PATH));
        if (preg_match('/\.(svg|gif|ico)$/', $caminho)) {
            return false;
        }
        $arquivo = basename($caminho);
        if (preg_match('~(logo|icon|avatar|sprite|pixel|placeholder|blank|loading|emoji|gravatar|favicon|default)~', $arquivo)) {
            return false;
        }
        if ($declarada) {
            return true;
        }
        return !preg_match('~(banner|share|whatsapp|facebook|twitter|instagram|publicidade)~', $arquivo)
            && !preg_match('~/(ads?|banners?|logos?|icons?|avatars?)/~', $caminho);
    }

    /** Remove repetidas, inclusive a mesma foto em tamanhos diferentes (…-300x200.jpg). */
    private static function unirImagens(array $imagens): array
    {
        $saida = [];
        $vistas = [];
        foreach ($imagens as $i) {
            $sem = preg_replace('/[-_]\d{2,4}x\d{2,4}(\.\w+)$/', '$1', explode('?', $i['url'])[0]) ?? $i['url'];
            $chave = Url::host($i['url']) . strtolower((string) parse_url($sem, PHP_URL_PATH));
            if (isset($vistas[$chave])) {
                if ($i['legenda'] !== '' && $saida[$vistas[$chave]]['legenda'] === '') {
                    $saida[$vistas[$chave]]['legenda'] = $i['legenda'];
                }
                continue;
            }
            $vistas[$chave] = count($saida);
            $saida[] = $i;
        }
        return $saida;
    }

    /** Converte uma data qualquer para "Y-m-d H:i:s" no fuso do sistema, ou null. */
    public static function converterData(string $s): ?string
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }
        try {
            $d = new DateTimeImmutable($s);
            return $d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        } catch (Throwable) {
            $t = strtotime($s);
            return $t ? date('Y-m-d H:i:s', $t) : null;
        }
    }
}
