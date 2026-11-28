<?php
declare(strict_types=1);

/**
 * Tema base do site dos portais: um só tema, pintado com os tokens de cada portal (cores, fonte do título, logo).
 * Mobile primeiro, CSS num arquivo (tema/site.css), JavaScript só para o menu.
 */

use Site\Site;

/* ---------- Tokens do portal ---------- */

function site_rgb(string $hex): array
{
    $h = ltrim($hex, '#');
    return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
}

function site_contraste(string $a, string $b): float
{
    $lum = function (string $hex): float {
        $c = array_map(function ($v) {
            $v /= 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, site_rgb($hex));
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    [$x, $y] = [$lum($a), $lum($b)];
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/** Arquivo .woff da fonte de título do portal (lido do CSS dos cards, para não manter duas listas). */
function site_fonte_titulo(array $portal): array
{
    static $mapa = null;
    if ($mapa === null) {
        $mapa = [];
        $css = (string) @file_get_contents(PASTA_PAINEL . '/assets/css/cards-fontes.css');
        if (preg_match_all('/font-family:\s*"([^"]+)";\s*src:\s*url\("\.\.\/fontes\/cards\/([a-z0-9-]+\.woff)"\)/', $css, $m, PREG_SET_ORDER)) {
            foreach ($m as [, $familia, $arquivo]) {
                $mapa[$familia] ??= $arquivo;
            }
        }
    }
    $familia = Cards::familiaTitulo((string) $portal['tipografia_titulo']);
    return [$familia, $mapa[$familia] ?? null];
}

function site_tokens(array $portal): string
{
    $prim = cor_valida($portal['cor_primaria'], '#C8102E');
    $sec = cor_valida($portal['cor_secundaria'], '#14213D');
    $tinta = '#16191C';
    $primTexto = site_contraste($prim, '#FFFFFF') >= 4.5 ? $prim : (site_contraste($sec, '#FFFFFF') >= 4.5 ? $sec : $tinta);
    $sobrePrim = site_contraste('#FFFFFF', $prim) >= site_contraste($tinta, $prim) ? '#FFFFFF' : $tinta;
    $sobreSec = site_contraste('#FFFFFF', $sec) >= site_contraste($tinta, $sec) ? '#FFFFFF' : $tinta;
    [$familia, $arquivo] = site_fonte_titulo($portal);
    $face = $arquivo ? '@font-face{font-family:"' . $familia . '";src:url("/fonte/' . $arquivo . '") format("woff");font-weight:100 900;font-display:swap}' : '';
    return $face . ':root{--prim:' . $prim . ';--sec:' . $sec . ';--prim-texto:' . $primTexto . ';--sobre-prim:' . $sobrePrim . ';--sobre-sec:' . $sobreSec
        . ';--fonte-titulo:"' . $familia . '",system-ui,sans-serif}';
}

/* ---------- Moldura ---------- */

/**
 * @param array $meta titulo, descricao, canonical, imagem, tipo (website|article), jsonld (array), robots, versao_id
 */
function site_cabeca(array $portal, array $meta): void
{
    $titulo = $meta['titulo'] ?? $portal['nome'];
    $desc = $meta['descricao'] ?? ($portal['site_slogan'] ?: ($portal['descricao'] ?: 'Notícias de ' . $portal['cidade']));
    $canon = $meta['canonical'] ?? ('https://' . $portal['dominio'] . '/');
    $logo = $portal['logo'] ? url_publica('uploads/' . $portal['logo']) : null;
    $editorias = Site::editorias((int) $portal['id']);
    $GLOBALS['__site_anuncios'] = [];
    $GLOBALS['__site_versao'] = (int) ($meta['versao_id'] ?? 0);
    ?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($canon) ?>">
<?php if (!empty($meta['robots'])): ?><meta name="robots" content="<?= e($meta['robots']) ?>">
<?php endif; ?>
<meta property="og:site_name" content="<?= e($portal['nome']) ?>">
<meta property="og:locale" content="pt_BR">
<meta property="og:type" content="<?= e($meta['tipo'] ?? 'website') ?>">
<meta property="og:title" content="<?= e($meta['og_titulo'] ?? $titulo) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($canon) ?>">
<?php if (!empty($meta['imagem'])): ?><meta property="og:image" content="<?= e($meta['imagem']) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:image" content="<?= e($meta['imagem']) ?>">
<?php endif; ?>
<?php if (!empty($meta['publicado'])): ?><meta property="article:published_time" content="<?= e(date('c', strtotime($meta['publicado']))) ?>">
<?php endif; ?>
<link rel="alternate" type="application/rss+xml" title="<?= e($portal['nome']) ?>" href="/feed">
<?php if ($logo): ?><link rel="icon" href="<?= e($logo) ?>">
<?php endif; ?>
<link rel="stylesheet" href="/tema/site.css?v=<?= e(VERSAO) ?>">
<style><?= site_tokens($portal) ?></style>
<?php if (!empty($meta['jsonld'])): ?><script type="application/ld+json"><?= json_encode($meta['jsonld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endif; ?>
<?php if (!empty($portal['adsense_cliente']) && preg_match('/^ca-pub-\d{6,20}$/', $portal['adsense_cliente'])): ?><script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=<?= e($portal['adsense_cliente']) ?>" crossorigin="anonymous"></script>
<?php endif; ?>
<?php if (!empty($portal['analytics_id']) && preg_match('/^G-[A-Z0-9]{4,15}$/', $portal['analytics_id'])): ?><script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($portal['analytics_id']) ?>"></script>
<script src="/tema/ga.js" data-id="<?= e($portal['analytics_id']) ?>"></script>
<?php endif; ?>
</head>
<body>
<a class="pular" href="#conteudo">Pular para o conteúdo</a>
<header class="topo">
    <div class="topo__faixa"></div>
    <div class="topo__marca envelope">
        <a class="marca" href="/">
            <?php if ($logo): ?><img class="marca__logo" src="<?= e($logo) ?>" alt="<?= e($portal['nome']) ?>" height="56"><?php else: ?><span class="marca__nome"><?= e($portal['nome']) ?></span><?php endif; ?>
        </a>
        <p class="topo__data"><?= e(site_data_extenso()) ?><?= $portal['site_slogan'] ? '<br>' . e($portal['site_slogan']) : '' ?></p>
        <button class="topo__menu" type="button" aria-expanded="false" aria-controls="menu">Menu</button>
    </div>
    <nav class="menu" id="menu" aria-label="Editorias">
        <div class="envelope menu__dentro">
            <ul class="menu__lista">
                <li><a href="/">Últimas</a></li>
                <?php foreach (array_slice($editorias, 0, 10) as $ed): ?><li><a href="/<?= e($ed['slug']) ?>/"><?= e($ed['nome']) ?></a></li><?php endforeach; ?>
            </ul>
            <form class="busca" action="/busca" method="get" role="search">
                <label class="so-leitor" for="q">Buscar no site</label>
                <input id="q" name="q" type="search" placeholder="Buscar" value="<?= e((string) ($_GET['q'] ?? '')) ?>" maxlength="80">
            </form>
        </div>
    </nav>
</header>
<?php site_anuncio($portal, 'topo'); ?>
<main id="conteudo" class="envelope">
<?php
}

function site_rodape(array $portal): void
{
    ?>
</main>
<?php site_anuncio($portal, 'rodape'); ?>
<footer class="rodape">
    <div class="envelope rodape__dentro">
        <p class="rodape__nome"><?= e($portal['nome']) ?></p>
        <ul class="rodape__links">
            <?php foreach (Site::paginas((int) $portal['id']) as $pg): ?><li><a href="/pagina/<?= e($pg['slug']) ?>"><?= e($pg['titulo']) ?></a></li><?php endforeach; ?>
            <li><a href="/feed">RSS</a></li>
        </ul>
        <p class="rodape__nota">Notícias de <?= e($portal['cidade'] ?: 'Nova Friburgo') ?>. © <?= date('Y') ?> <?= e($portal['nome']) ?>.</p>
    </div>
</footer>
<?php $an = implode(',', array_unique($GLOBALS['__site_anuncios'] ?? [])); ?>
<img class="pixel" src="/v.gif?m=<?= (int) ($GLOBALS['__site_versao'] ?? 0) ?><?= $an !== '' ? '&amp;a=' . e($an) : '' ?>" alt="" width="1" height="1" loading="eager">
<script src="/tema/site.js" defer></script>
</body>
</html>
<?php
}

function site_data_extenso(): string
{
    return Ia\Jornalista::dataPorExtenso();
}

/* ---------- Anúncios ---------- */

function site_anuncio(array $portal, string $posicao): void
{
    $a = Site::anuncio((int) $portal['id'], $posicao);
    if (!$a) {
        return;
    }
    $GLOBALS['__site_anuncios'][] = (int) $a['id'];
    echo '<aside class="anuncio anuncio--' . e($posicao) . '" aria-label="Publicidade"><span class="anuncio__rotulo">Publicidade</span>';
    if ($a['tipo'] === 'codigo') {
        echo (string) $a['codigo']; // HTML do AdSense ou parceiro, colado pelo dono do portal
    } elseif ($a['imagem']) {
        [$l, $h] = @getimagesize(caminho_upload($a['imagem'])) ?: [728, 90];
        echo '<a href="/a/' . (int) $a['id'] . '" rel="sponsored noopener" target="_blank"><img src="' . e(url_publica('uploads/' . $a['imagem'])) . '" alt="' . e($a['nome']) . '" width="' . (int) $l . '" height="' . (int) $h . '" loading="lazy"></a>';
    }
    echo '</aside>';
}

/* ---------- Pedaços de lista ---------- */

function site_quando(?string $data): string
{
    if (!$data) {
        return '';
    }
    $t = strtotime($data);
    $dif = time() - $t;
    if ($dif < 3600) {
        return 'há ' . max(1, intdiv($dif, 60)) . ' min';
    }
    if (date('Y-m-d', $t) === date('Y-m-d')) {
        return 'hoje, ' . date('H\hi', $t);
    }
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) {
        return 'ontem, ' . date('H\hi', $t);
    }
    return date('d/m/Y, H\hi', $t);
}

function site_item(array $portal, array $m, string $classe = 'item', bool $foto = true, bool $lazy = true): void
{
    $url = '/' . $m['editoria_slug'] . '/' . $m['slug'];
    ?>
    <article class="<?= e($classe) ?>">
        <?php if ($foto && $m['foto_local']): ?>
            <a class="<?= e($classe) ?>__foto" href="<?= e($url) ?>" tabindex="-1" aria-hidden="true">
                <img src="<?= e(Site::urlFoto($m['foto_local'])) ?>" alt="" width="640" height="360" style="object-position:<?= e($m['foto_foco']) ?>"<?= $lazy ? ' loading="lazy"' : ' fetchpriority="high"' ?>>
            </a>
        <?php endif; ?>
        <div class="<?= e($classe) ?>__texto">
            <a class="editoria" href="/<?= e($m['editoria_slug']) ?>/"><?= e($m['editoria_nome']) ?></a>
            <h2 class="<?= e($classe) ?>__titulo"><a href="<?= e($url) ?>"><?= e(Site::titulo($m)) ?></a></h2>
            <?php if ($classe === 'destaque'): ?><p class="destaque__resumo"><?= e(Site::resumo($m, 200)) ?></p><?php endif; ?>
            <p class="quando"><time datetime="<?= e(date('c', strtotime((string) $m['site_publicada_em']))) ?>"><?= e(site_quando($m['site_publicada_em'])) ?></time></p>
        </div>
    </article>
    <?php
}

function site_paginacao(int $pagina, int $total, string $base): void
{
    $paginas = (int) ceil($total / Site::POR_PAGINA);
    if ($paginas <= 1) {
        return;
    }
    echo '<nav class="paginacao" aria-label="Páginas">';
    if ($pagina > 1) {
        echo '<a rel="prev" href="' . e($base . ($pagina - 1 > 1 ? '?p=' . ($pagina - 1) : '')) . '">Mais recentes</a>';
    }
    echo '<span>Página ' . $pagina . ' de ' . $paginas . '</span>';
    if ($pagina < $paginas) {
        echo '<a rel="next" href="' . e($base . '?p=' . ($pagina + 1)) . '">Mais antigas</a>';
    }
    echo '</nav>';
}

/* ---------- Páginas ---------- */

function site_capa(array $portal): void
{
    $pid = (int) $portal['id'];
    $ultimas = Site::ultimas($pid, 13);
    site_cabeca($portal, [
        'titulo' => $portal['nome'] . ($portal['site_slogan'] ? ': ' . $portal['site_slogan'] : ''),
        'jsonld' => ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $portal['nome'], 'url' => 'https://' . $portal['dominio'] . '/',
            'potentialAction' => ['@type' => 'SearchAction', 'target' => 'https://' . $portal['dominio'] . '/busca?q={q}', 'query-input' => 'required name=q']],
    ]);
    if (!$ultimas) {
        echo '<section class="vazio"><h1>' . e($portal['nome']) . '</h1><p>As primeiras notícias aparecem aqui em breve.</p></section>';
        site_rodape($portal);
        return;
    }
    $destaque = null;
    foreach ($ultimas as $i => $m) {
        if ($m['foto_local']) {
            $destaque = $m;
            unset($ultimas[$i]);
            break;
        }
    }
    $destaque ??= array_shift($ultimas);
    echo '<h1 class="so-leitor">' . e($portal['nome']) . ': últimas notícias</h1>';
    echo '<div class="capa">';
    echo '<div class="capa__principal">';
    site_item($portal, $destaque, 'destaque', true, false);
    echo '</div><section class="capa__ultimas" aria-labelledby="ultimas-t"><h2 class="secao" id="ultimas-t">Últimas</h2>';
    foreach (array_slice($ultimas, 0, 6) as $m) {
        site_item($portal, $m, 'item', false);
    }
    echo '</section>';
    site_anuncio($portal, 'lateral');
    echo '</div>';

    // blocos por editoria (as mais usadas, com pelo menos 2 matérias)
    $mostradas = array_merge([$destaque['id']], array_column(array_slice($ultimas, 0, 6), 'id'));
    foreach (array_slice(array_filter(Site::editorias($pid), fn($e) => (int) $e['n'] >= 2), 0, 4) as $ed) {
        $lista = array_values(array_filter(Site::ultimas($pid, 8, 0, $ed['slug']), fn($m) => !in_array($m['id'], $mostradas, true)));
        if (count($lista) < 2) {
            continue;
        }
        echo '<section class="bloco" aria-labelledby="ed-' . e($ed['slug']) . '"><div class="bloco__cabeca"><h2 class="secao" id="ed-' . e($ed['slug']) . '">' . e($ed['nome']) . '</h2><a href="/' . e($ed['slug']) . '/">Ver todas</a></div><div class="grade">';
        foreach (array_slice($lista, 0, 4) as $m) {
            site_item($portal, $m, 'cartao');
        }
        echo '</div></section>';
    }
    site_rodape($portal);
}

function site_editoria(array $portal, string $slug, int $pagina): void
{
    $nome = preg_match('/^[a-z0-9-]+$/', $slug) ? Site::nomeEditoria($slug) : null;
    $total = $nome ? Site::contar((int) $portal['id'], $slug) : 0;
    if (!$nome || $total === 0 || ($pagina - 1) * Site::POR_PAGINA >= $total) {
        site_404($portal);
    }
    $lista = Site::ultimas((int) $portal['id'], Site::POR_PAGINA, ($pagina - 1) * Site::POR_PAGINA, $slug);
    site_cabeca($portal, [
        'titulo' => $nome . ($pagina > 1 ? ', página ' . $pagina : '') . ' | ' . $portal['nome'],
        'descricao' => 'Notícias de ' . $nome . ' em ' . ($portal['cidade'] ?: 'Nova Friburgo') . ', no ' . $portal['nome'] . '.',
        'canonical' => 'https://' . $portal['dominio'] . '/' . $slug . '/' . ($pagina > 1 ? '?p=' . $pagina : ''),
    ]);
    echo '<header class="cabeca-lista"><h1>' . e($nome) . '</h1><p>' . $total . ' notícia' . ($total === 1 ? '' : 's') . '</p></header><div class="lista">';
    foreach ($lista as $m) {
        site_item($portal, $m, 'linha');
    }
    echo '</div>';
    site_paginacao($pagina, $total, '/' . $slug . '/');
    site_rodape($portal);
}

function site_materia(array $portal, string $editoria, string $slug): void
{
    $m = preg_match('/^[a-z0-9-]+$/', $slug) && preg_match('/^[a-z0-9-]+$/', $editoria) ? Site::materia((int) $portal['id'], $editoria, $slug) : null;
    if (!$m) {
        $outra = preg_match('/^[a-z0-9-]+$/', $slug) ? Site::materiaPorSlug((int) $portal['id'], $slug) : null;
        if ($outra) {
            header('Location: /' . $outra['editoria_slug'] . '/' . $outra['slug'], true, 301);
            exit;
        }
        site_404($portal);
    }
    $url = Site::urlMateria($portal, $m);
    $titulo = Site::titulo($m);
    $og = Site::imagemOg($m);
    $logo = $portal['logo'] ? url_publica('uploads/' . $portal['logo']) : null;
    $jsonld = [
        '@context' => 'https://schema.org', '@type' => 'NewsArticle',
        'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
        'headline' => mb_substr($titulo, 0, 110),
        'description' => Site::resumo($m),
        'datePublished' => date('c', strtotime((string) $m['site_publicada_em'])),
        'dateModified' => date('c', max(strtotime((string) $m['site_publicada_em']), strtotime((string) $m['atualizado_em']))),
        'articleSection' => $m['editoria_nome'],
        'author' => ['@type' => 'Organization', 'name' => $portal['nome'], 'url' => 'https://' . $portal['dominio'] . '/'],
        'publisher' => ['@type' => 'NewsMediaOrganization', 'name' => $portal['nome'], 'url' => 'https://' . $portal['dominio'] . '/'] + ($logo ? ['logo' => ['@type' => 'ImageObject', 'url' => $logo]] : []),
    ];
    if ($og) {
        $jsonld['image'] = [$og];
    }
    site_cabeca($portal, [
        'titulo' => $titulo . ' | ' . $portal['nome'], 'og_titulo' => $titulo, 'descricao' => Site::resumo($m), 'canonical' => $url,
        'imagem' => $og, 'tipo' => 'article', 'jsonld' => $jsonld, 'publicado' => $m['site_publicada_em'], 'versao_id' => $m['id'],
    ]);
    $corpo = Site::corpo($m);
    ?>
    <div class="materia-grade">
    <article class="materia">
        <header class="materia__cabeca">
            <a class="editoria" href="/<?= e($m['editoria_slug']) ?>/"><?= e($m['editoria_nome']) ?></a>
            <h1 class="materia__titulo"><?= e($titulo) ?></h1>
            <p class="quando">Publicado <time datetime="<?= e(date('c', strtotime((string) $m['site_publicada_em']))) ?>"><?= e(site_quando($m['site_publicada_em'])) ?></time></p>
        </header>
        <?php if ($m['foto_local']): ?>
            <figure class="materia__foto">
                <img src="<?= e(Site::urlFoto($m['foto_local'])) ?>" alt="" width="1200" height="675" style="object-position:<?= e($m['foto_foco']) ?>" fetchpriority="high">
                <?php if ($m['foto_credito']): ?><figcaption>Foto: <?= e($m['foto_credito']) ?></figcaption><?php endif; ?>
            </figure>
        <?php endif; ?>
        <div class="materia__corpo">
            <?php foreach ($corpo as $i => $bloco): ?>
                <?= $bloco /* HTML da lista branca de Jornalista::htmlPermitido, ou legenda escapada */ ?>
                <?php if ($i === 1): site_anuncio($portal, 'meio_materia'); endif; ?>
            <?php endforeach; ?>
        </div>
        <div class="compartilhar" aria-label="Compartilhar">
            <span>Compartilhe:</span>
            <a href="https://wa.me/?text=<?= e(rawurlencode($titulo . ' ' . $url)) ?>" target="_blank" rel="noopener">WhatsApp</a>
            <a href="https://www.facebook.com/sharer/sharer.php?u=<?= e(rawurlencode($url)) ?>" target="_blank" rel="noopener">Facebook</a>
            <button type="button" data-copiar="<?= e($url) ?>">Copiar link</button>
        </div>
    </article>
    <aside class="materia__lado">
        <?php site_anuncio($portal, 'lateral'); ?>
        <?php $rel = array_values(array_filter(Site::ultimas((int) $portal['id'], 5, 0, $m['editoria_slug']), fn($x) => $x['id'] !== $m['id'])); ?>
        <?php if ($rel): ?>
            <section aria-labelledby="rel-t"><h2 class="secao" id="rel-t">Mais de <?= e($m['editoria_nome']) ?></h2>
            <?php foreach (array_slice($rel, 0, 4) as $x) { site_item($portal, $x, 'item', false); } ?>
            </section>
        <?php endif; ?>
    </aside>
    </div>
    <?php
    site_rodape($portal);
}

function site_busca(array $portal, string $q): void
{
    $res = mb_strlen($q) >= 3 ? Site::buscar((int) $portal['id'], $q) : [];
    site_cabeca($portal, ['titulo' => ($q !== '' ? 'Busca: ' . $q : 'Busca') . ' | ' . $portal['nome'], 'robots' => 'noindex, follow', 'canonical' => 'https://' . $portal['dominio'] . '/busca']);
    echo '<header class="cabeca-lista"><h1>Busca</h1>';
    if ($q === '') {
        echo '<p>Escreva o que procura no campo de busca, no alto da página.</p>';
    } elseif (mb_strlen($q) < 3) {
        echo '<p>Use pelo menos 3 letras.</p>';
    } else {
        echo '<p>' . count($res) . ' resultado' . (count($res) === 1 ? '' : 's') . ' para “' . e($q) . '”' . (count($res) === 50 ? ' (mostrando os 50 mais recentes)' : '') . '.</p>';
    }
    echo '</header><div class="lista">';
    foreach ($res as $m) {
        site_item($portal, $m, 'linha');
    }
    echo '</div>';
    site_rodape($portal);
}

function site_pagina(array $portal, string $slug): void
{
    $pg = preg_match('/^[a-z0-9-]+$/', $slug) ? Site::pagina((int) $portal['id'], $slug) : null;
    if (!$pg) {
        site_404($portal);
    }
    site_cabeca($portal, ['titulo' => $pg['titulo'] . ' | ' . $portal['nome'], 'canonical' => 'https://' . $portal['dominio'] . '/pagina/' . $slug]);
    echo '<article class="materia materia--pagina"><h1 class="materia__titulo">' . e($pg['titulo']) . '</h1><div class="materia__corpo">'
        . Ia\Jornalista::htmlPermitido((string) $pg['conteudo']) . '</div></article>';
    site_rodape($portal);
}

function site_404(array $portal): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    site_cabeca($portal, ['titulo' => 'Página não encontrada | ' . $portal['nome'], 'robots' => 'noindex']);
    echo '<section class="vazio"><h1>Página não encontrada</h1><p>O endereço pode ter mudado. Veja as <a href="/">últimas notícias</a> ou use a busca.</p></section>';
    site_rodape($portal);
    exit;
}

/* ---------- RSS e sitemaps ---------- */

function site_feed(array $portal): never
{
    header('Content-Type: application/rss+xml; charset=utf-8');
    $base = 'https://' . $portal['dominio'];
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
        . '<title>' . e($portal['nome']) . '</title><link>' . e($base) . '/</link><description>' . e($portal['site_slogan'] ?: 'Notícias de ' . $portal['cidade']) . '</description>'
        . '<language>pt-BR</language><atom:link href="' . e($base) . '/feed" rel="self" type="application/rss+xml"/>';
    foreach (Site::ultimas((int) $portal['id'], 30) as $m) {
        $url = Site::urlMateria($portal, $m);
        echo '<item><title>' . e(Site::titulo($m)) . '</title><link>' . e($url) . '</link><guid isPermaLink="true">' . e($url) . '</guid>'
            . '<pubDate>' . date(DATE_RSS, strtotime((string) $m['site_publicada_em'])) . '</pubDate><category>' . e($m['editoria_nome']) . '</category>'
            . '<description>' . e(Site::resumo($m, 300)) . '</description>'
            . ($m['foto_local'] ? '<enclosure url="' . e(Site::urlFoto($m['foto_local'])) . '" type="image/jpeg" length="0"/>' : '') . '</item>';
    }
    echo '</channel></rss>';
    exit;
}

function site_sitemap(array $portal, bool $noticias): never
{
    header('Content-Type: application/xml; charset=utf-8');
    $pid = (int) $portal['id'];
    $base = 'https://' . $portal['dominio'];
    if ($noticias) {
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">';
        foreach (Db::all("SELECT v.slug, v.titulo_site, v.titulo_card, v.site_publicada_em, COALESCE(e.slug, 'noticias') AS editoria_slug FROM versoes v JOIN pautas pa ON pa.id = v.pauta_id LEFT JOIN editorias e ON e.id = pa.editoria_id WHERE v.portal_id = ? AND v.slug IS NOT NULL AND v.site_publicada_em >= ? ORDER BY v.site_publicada_em DESC LIMIT 1000", [$pid, date('Y-m-d H:i:s', time() - 48 * 3600)]) as $m) {
            echo '<url><loc>' . e(Site::urlMateria($portal, $m)) . '</loc><news:news><news:publication><news:name>' . e($portal['nome']) . '</news:name><news:language>pt</news:language></news:publication>'
                . '<news:publication_date>' . date('c', strtotime((string) $m['site_publicada_em'])) . '</news:publication_date><news:title>' . e(Site::titulo($m)) . '</news:title></news:news></url>';
        }
        echo '</urlset>';
        exit;
    }
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    echo '<url><loc>' . e($base) . '/</loc><changefreq>hourly</changefreq></url>';
    foreach (Site::editorias($pid) as $ed) {
        echo '<url><loc>' . e($base . '/' . $ed['slug'] . '/') . '</loc><changefreq>hourly</changefreq></url>';
    }
    foreach (Db::all("SELECT v.slug, v.site_publicada_em, v.atualizado_em, COALESCE(e.slug, 'noticias') AS editoria_slug FROM versoes v JOIN pautas pa ON pa.id = v.pauta_id LEFT JOIN editorias e ON e.id = pa.editoria_id WHERE v.portal_id = ? AND v.slug IS NOT NULL AND v.site_publicada_em IS NOT NULL ORDER BY v.site_publicada_em DESC LIMIT 45000", [$pid]) as $m) {
        echo '<url><loc>' . e(Site::urlMateria($portal, $m)) . '</loc><lastmod>' . date('c', max(strtotime((string) $m['site_publicada_em']), strtotime((string) $m['atualizado_em']))) . '</lastmod></url>';
    }
    foreach (Site::paginas($pid) as $pg) {
        echo '<url><loc>' . e($base . '/pagina/' . $pg['slug']) . '</loc></url>';
    }
    echo '</urlset>';
    exit;
}
