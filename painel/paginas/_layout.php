<?php
declare(strict_types=1);

/** Moldura do painel: navegação lateral (barra inferior no celular) e conteúdo. */

$usuario = Auth::usuario();
$novas = 0;
$alertas = 0;
try {
    $novas = (int) Db::val("SELECT COUNT(*) FROM pautas WHERE status IN ('nova','em_revisao')");
    $alertas = (int) Db::val('SELECT COUNT(*) FROM alertas WHERE aberto = 1');
} catch (Throwable) {
    // tabelas ainda sem dados
}
$contadores = ['mesa' => [$novas, ''], 'monitorar' => [$alertas, 'alerta']];
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titulo_pagina) ?>, Rede de Portais</title>
<link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/icone.svg')) ?>">
<link rel="stylesheet" href="<?= e(url_ativo('assets/css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(url_ativo('assets/css/componentes.css')) ?>">
<?php foreach ($estilos_extras ?? [] as $css): ?><link rel="stylesheet" href="<?= e(url_ativo($css)) ?>">
<?php endforeach; ?>
<script src="<?= e(url_ativo('assets/js/painel.js')) ?>" defer></script>
<?php foreach ($scripts_extras ?? [] as $js): ?><script src="<?= e(url_ativo($js)) ?>" defer></script>
<?php endforeach; ?>
</head>
<body>
<div class="app">
    <nav class="nav" aria-label="Principal">
        <a class="nav__marca" href="<?= e(rota('mesa')) ?>">Rede de Portais<small>Painel central</small></a>
        <ul class="nav__lista">
            <?php foreach ($PAGINAS as $slug => [$rotulo, $mostrar]): if (!$mostrar) { continue; } ?>
                <li>
                    <a class="nav__item<?= $navegacao_ativa === $slug ? ' nav__item--ativo' : '' ?>"
                       href="<?= e($slug === 'ajuda' && !empty($ajuda_da_tela) ? rota('ajuda', ['t' => $ajuda_da_tela]) : rota($slug)) ?>"<?= $navegacao_ativa === $slug ? ' aria-current="page"' : '' ?>>
                        <?= icone($slug) ?>
                        <span class="nav__rotulo"><?= e($rotulo) ?></span>
                        <?php if (!empty($contadores[$slug][0])): ?>
                            <span class="nav__contador<?= $contadores[$slug][1] ? ' nav__contador--' . $contadores[$slug][1] : '' ?>">
                                <?= (int) $contadores[$slug][0] ?><span class="so-leitor"> <?= $slug === 'mesa' ? 'pautas esperando' : 'alertas abertos' ?></span>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="nav__rodape">
            <?= e($usuario['nome'] ?? '') ?><br>
            <a href="<?= e(rota('sair')) ?>">Sair</a>
        </div>
    </nav>

    <main class="principal" id="conteudo">
        <?php if ($fl = flashes()): ?>
            <div class="avisos" role="status">
                <?php foreach ($fl as $f): ?>
                    <p class="aviso aviso--<?= e($f['tipo']) ?>"><?= e($f['msg']) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?= $conteudo ?>
    </main>
</div>
</body>
</html>
