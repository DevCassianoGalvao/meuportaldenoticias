<?php
declare(strict_types=1);

/** Central de ajuda: busca, lista de tópicos e o tópico aberto (docs/08, tela 9). */

$topicos = Ajuda::topicos();
$t = $_GET['t'] ?? '';
$t = is_string($t) && isset($topicos[$t]) ? $t : (string) array_key_first($topicos);
$topico = $topicos[$t] ?? null;
$conteudo = $topico ? Ajuda::html($t) : ['html' => '', 'secoes' => []];
$titulo_pagina = $topico ? $topico['titulo'] . ', Ajuda' : 'Ajuda';
$estilos_extras = ['assets/css/ajuda.css'];
$scripts_extras = ['assets/js/ajuda.js'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Ajuda</h1>
        <p>Para que serve cada tela e como fazer cada coisa, com os nomes dos botões iguais aos do painel.</p>
    </div>
</header>

<div class="ajuda-central">
    <aside class="ajuda-indice" aria-label="Tópicos da ajuda">
        <div class="campo ajuda-indice__busca">
            <label for="busca-ajuda">Buscar na ajuda</label>
            <input id="busca-ajuda" type="search" autocomplete="off" placeholder="Ex.: Stories, horário, senha">
            <p class="campo__ajuda" id="busca-ajuda-resultado" role="status"></p>
        </div>
        <form class="ajuda-indice__seletor" method="get" action="<?= e(url('index.php')) ?>">
            <input type="hidden" name="p" value="ajuda">
            <label for="seletor-ajuda">Tópico</label>
            <select id="seletor-ajuda" name="t" data-enviar-ao-mudar>
                <?php foreach ($topicos as $item): ?>
                    <option value="<?= e($item['slug']) ?>"<?= escolhido($t, $item['slug']) ?>><?= e($item['titulo']) ?></option>
                <?php endforeach; ?>
            </select>
            <noscript><button class="botao botao--pequeno" type="submit">Abrir</button></noscript>
        </form>
        <ol class="ajuda-indice__lista" id="lista-ajuda">
            <?php foreach ($topicos as $item): ?>
                <li data-texto="<?= e(Ajuda::textoBusca($item['slug'])) ?>">
                    <a href="<?= e(rota('ajuda', ['t' => $item['slug']])) ?>"<?= $item['slug'] === $t ? ' aria-current="page"' : '' ?>><?= e($item['titulo']) ?></a>
                </li>
            <?php endforeach; ?>
        </ol>
        <p class="vazio-curto" id="ajuda-nada" hidden>Nenhum tópico fala disso. Tente outra palavra.</p>
    </aside>

    <article class="painel ajuda-texto">
        <?php if ($topico): ?>
            <h2 class="ajuda-texto__titulo"><?= e($topico['titulo']) ?></h2>
            <?php if (count($conteudo['secoes']) > 2): ?>
                <nav class="ajuda-texto__secoes" aria-label="Neste tópico">
                    <span>Neste tópico:</span>
                    <?php foreach ($conteudo['secoes'] as $i => $sec): ?><?= $i ? ', ' : ' ' ?><a href="#<?= e($sec['id']) ?>"><?= e($sec['titulo']) ?></a><?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <?= $conteudo['html'] /* gerado por Ajuda::html, que escapa todo o texto com e() */ ?>
        <?php else: ?>
            <p>Os textos da ajuda não foram encontrados na pasta ajuda/ do servidor.</p>
        <?php endif; ?>
    </article>
</div>
