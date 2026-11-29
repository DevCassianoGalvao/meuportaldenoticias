<?php
declare(strict_types=1);

/**
 * Roteador do painel: index.php?p=NOME carrega paginas/NOME.php (lista branca).
 * Cada página trata o próprio POST no topo, define $titulo_pagina e escreve o conteúdo (capturado e colocado no layout).
 */

// primeira visita, sem config.php: a instalação começa criando a configuração
if (!getenv('REDE_CONFIG') && !is_file(__DIR__ . '/../config.php')) {
    header('Location: configurar.php');
    exit;
}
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
    'conectar'  => ['Conectar redes', false],
    'ajuda'     => ['Ajuda', true],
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
Migracoes::aplicar(); // atualiza o banco quando chega código novo (database/migracoes)

// "Conectar com Facebook": vai para o login da Meta e volta em meta-retorno (docs/06)
if ($p === 'meta-conectar' || $p === 'meta-retorno') {
    try {
        if ($p === 'meta-conectar') {
            $_SESSION['meta_voltar'] = ($_GET['voltar'] ?? '') === 'conectar' ? 'conectar' : 'ajustes';
            redirecionar(Meta\Conexao::urlLogin(($_GET['de_novo'] ?? '') === '1'));
        }
        if (isset($_GET['error'])) {
            throw new RuntimeException('A conexão foi cancelada no Facebook.');
        }
        $n = Meta\Conexao::concluir((string) ($_GET['code'] ?? ''), (string) ($_GET['state'] ?? ''));
        $faltam = count(Meta\Conexao::permissoesFaltando());
        $trecho = $faltam ? '#passo-5' : '#passo-6';
        flash($faltam ? 'atencao' : 'ok', 'Conectado: ' . $n . ($n === 1 ? ' Página encontrada.' : ' Páginas encontradas.')
            . ($faltam ? ' Mas ' . $faltam . ($faltam === 1 ? ' permissão ficou' : ' permissões ficaram') . ' sem autorizar. Veja o passo 5.' : ' Agora ligue cada portal à sua Página no passo 6.'));
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
        $trecho = '#passo-5';
    }
    $voltar = $_SESSION['meta_voltar'] ?? 'conectar';
    unset($_SESSION['meta_voltar']);
    redirecionar($voltar === 'ajustes' ? rota('ajustes') . '#meta' : rota('conectar') . $trecho);
}

if (!isset($PAGINAS[$p])) {
    http_response_code(404);
    $p = 'mesa';
    flash('erro', 'Essa página não existe.');
}

require __DIR__ . '/paginas/_componentes.php';

$titulo_pagina = $PAGINAS[$p][0];
$navegacao_ativa = ['portal' => 'portais', 'fonte' => 'fontes', 'site-paginas' => 'portais', 'site-anuncios' => 'portais', 'conectar' => 'ajustes'][$p] ?? $p;
// tópico de ajuda da tela atual: o item "Ajuda" da navegação abre direto nele
$ajuda_da_tela = ['mesa' => 'mesa', 'agenda' => 'agenda', 'portais' => 'portais', 'portal' => 'portal', 'fontes' => 'fontes', 'fonte' => 'fontes',
    'site-paginas' => 'site', 'site-anuncios' => 'site', 'monitorar' => 'monitorar', 'ajustes' => 'ajustes', 'conectar' => 'conectar-redes'][$p] ?? null;

ob_start();
require __DIR__ . '/paginas/' . $p . '.php';
$conteudo = ob_get_clean();

require __DIR__ . '/paginas/_layout.php';
