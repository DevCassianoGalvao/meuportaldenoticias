<?php
declare(strict_types=1);

/**
 * Site público dos portais (docs/10-site-dos-portais.md). Todos os domínios apontam para esta pasta;
 * o portal é escolhido pelo domínio. Rotas: / , /{editoria}/ , /{editoria}/{slug} , /busca , /pagina/{slug},
 * /feed , /sitemap.xml , /sitemap-noticias.xml , /robots.txt , /a/{id} , /v.gif , /fonte/{arquivo}.woff , /midia/{arquivo}
 */

define('SEM_SESSAO', true);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/tema/partes.php';

use Site\Site;

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');

$hostBruto = (string) ($_SERVER['HTTP_HOST'] ?? '');
$portal = Site::portalPorHost($hostBruto);
if (!$portal) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="robots" content="noindex"><title>Site não encontrado</title>'
        . '<body style="font-family:system-ui,sans-serif;max-width:40rem;margin:15vh auto;padding:0 1rem;color:#1E252B"><h1>Site não encontrado</h1><p>Este endereço não está ligado a nenhum portal.</p></body></html>';
    exit;
}
// entrou por www.: manda para o domínio sem www (um endereço só para o Google)
if (str_starts_with(strtolower($hostBruto), 'www.')) {
    header('Location: https://' . $portal['dominio'] . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

$pid = (int) $portal['id'];
Site::$dominio = (string) $portal['dominio'];
$caminho = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
$partes = $caminho === '/' ? [] : explode('/', trim($caminho, '/'));

/* ---------- Rotas sem página HTML ---------- */

if ($caminho === '/v.gif') {
    // pixel de visita (funciona mesmo com a página em cache); anúncios exibidos vêm em "a"
    if (!Site::ehRobo((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        Site::contarVisita($pid, max(0, (int) ($_GET['m'] ?? 0)));
        foreach (array_slice(array_filter(array_map('intval', explode(',', (string) ($_GET['a'] ?? '')))), 0, 6) as $aid) {
            Db::exec('UPDATE anuncios SET impressoes = impressoes + 1 WHERE id = ? AND portal_id = ?', [$aid, $pid]);
        }
    }
    header('Content-Type: image/gif');
    header('Cache-Control: no-store');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}
if (($partes[0] ?? '') === 'midia' && count($partes) >= 3) {
    // fotos, logos e anúncios pelo domínio do próprio portal (ver Site::urlMidia)
    $arq = Site::arquivoMidia($pid, implode('/', array_slice($partes, 1)));
    if (!$arq) {
        http_response_code(404);
        exit;
    }
    $tipos = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    $mod = (int) filemtime($arq);
    header('Content-Type: ' . ($tipos[strtolower(pathinfo($arq, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Cache-Control: public, max-age=2592000');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mod) . ' GMT');
    if (strtotime((string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '')) === $mod) {
        http_response_code(304);
        exit;
    }
    header('Content-Length: ' . filesize($arq));
    readfile($arq);
    exit;
}
if (count($partes) === 2 && $partes[0] === 'a') {
    $a = Db::one('SELECT id, link FROM anuncios WHERE id = ? AND portal_id = ? AND tipo = ?', [(int) $partes[1], $pid, 'imagem']);
    if (!$a || !preg_match('~^https?://~i', (string) $a['link'])) {
        site_404($portal);
    }
    if (!Site::ehRobo((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        Db::exec('UPDATE anuncios SET cliques = cliques + 1 WHERE id = ?', [(int) $a['id']]);
    }
    header('Location: ' . $a['link'], true, 302);
    exit;
}
if (count($partes) === 2 && $partes[0] === 'fonte' && preg_match('/^[a-z0-9-]+\.woff$/', $partes[1])) {
    $arq = PASTA_PAINEL . '/assets/fontes/cards/' . $partes[1];
    if (!is_file($arq)) {
        site_404($portal);
    }
    header('Content-Type: font/woff');
    header('Cache-Control: public, max-age=31536000, immutable');
    readfile($arq);
    exit;
}
if ($caminho === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo "User-agent: *\nAllow: /\nDisallow: /busca\nDisallow: /a/\n\nSitemap: https://{$portal['dominio']}/sitemap.xml\nSitemap: https://{$portal['dominio']}/sitemap-noticias.xml\n";
    exit;
}
if ($caminho === '/feed') {
    site_feed($portal);
}
if ($caminho === '/sitemap.xml' || $caminho === '/sitemap-noticias.xml') {
    site_sitemap($portal, $caminho === '/sitemap-noticias.xml');
}

/* ---------- Páginas HTML (com cache de 2 minutos) ---------- */

$chaveCache = $caminho . '?' . http_build_query(array_intersect_key($_GET, ['p' => 1, 'q' => 1]));
$usarCache = !isset($_GET['q']);
if ($usarCache && ($html = Site::lerCache($pid, $chaveCache)) !== null) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Cache: sim');
    echo $html;
    exit;
}

ob_start();
if ($partes === []) {
    site_capa($portal);
} elseif ($partes[0] === 'busca' && count($partes) === 1) {
    site_busca($portal, trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 80)));
} elseif ($partes[0] === 'pagina' && count($partes) === 2) {
    site_pagina($portal, $partes[1]);
} elseif (count($partes) === 1) {
    site_editoria($portal, $partes[0], max(1, (int) ($_GET['p'] ?? 1)));
} elseif (count($partes) === 2) {
    site_materia($portal, $partes[0], $partes[1]);
} else {
    site_404($portal);
}
$html = (string) ob_get_clean();
if ($usarCache && http_response_code() === 200) {
    Site::gravarCache($pid, $chaveCache, $html);
}
header('Content-Type: text/html; charset=utf-8');
echo $html;
