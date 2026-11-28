<?php
declare(strict_types=1);

/**
 * Roteador do painel: index.php?p=NOME carrega paginas/NOME.php (lista branca).
 * Cada página trata o próprio POST no topo, define $titulo_pagina e escreve o conteúdo (capturado e colocado no layout).
 */

require __DIR__ . '/../app/bootstrap.php';
cabecalhos_seguranca();

if (!is_file(PASTA_STORAGE . '/instalado.lock')) {
    redirecionar(url('instalar.php'));
}

// nome da página => [título, aparece na navegação]
$PAGINAS = [
    'mesa'      => ['Mesa', true],
    'agenda'    => ['Agenda', true],
    'portais'   => ['Portais', true],
    'portal'    => ['Portal', false],
    'fontes'    => ['Fontes', true],
    'fonte'     => ['Fonte', false],
    'site-paginas'  => ['Páginas do site', false],
    'site-anuncios' => ['Anúncios', false],
    'monitorar' => ['Monitorar', true],
    'ajustes'   => ['Ajustes', true],
];

$p = $_GET['p'] ?? 'mesa';
$p = is_string($p) ? $p : 'mesa';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validar();
}

if ($p === 'sair') {
    Auth::sair();
    redirecionar(rota('entrar'));
}

if ($p === 'entrar') {
    if (Auth::usuario() !== null) {
        redirecionar(rota('mesa'));
    }
    require __DIR__ . '/paginas/entrar.php';
    exit;
}

exigir_login();

// "Conectar com Facebook": vai para o login da Meta e volta em meta-retorno (docs/06)
if ($p === 'meta-conectar' || $p === 'meta-retorno') {
    try {
        if ($p === 'meta-conectar') {
            redirecionar(Meta\Conexao::urlLogin());
        }
        if (isset($_GET['error'])) {
            throw new RuntimeException('A conexão foi cancelada no Facebook.');
        }
        $n = Meta\Conexao::concluir((string) ($_GET['code'] ?? ''), (string) ($_GET['state'] ?? ''));
        flash('ok', 'Conectado: ' . $n . ($n === 1 ? ' Página encontrada.' : ' Páginas encontradas.') . ' Agora ligue cada portal à sua Página em Portais › Editar › Redes.');
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
    }
    redirecionar(rota('ajustes') . '#meta');
}

if (!isset($PAGINAS[$p])) {
    http_response_code(404);
    $p = 'mesa';
    flash('erro', 'Essa página não existe.');
}

require __DIR__ . '/paginas/_componentes.php';

$titulo_pagina = $PAGINAS[$p][0];
$navegacao_ativa = ['portal' => 'portais', 'fonte' => 'fontes', 'site-paginas' => 'portais', 'site-anuncios' => 'portais'][$p] ?? $p;

ob_start();
require __DIR__ . '/paginas/' . $p . '.php';
$conteudo = ob_get_clean();

require __DIR__ . '/paginas/_layout.php';
