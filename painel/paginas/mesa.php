<?php
declare(strict_types=1);

$temPortais = Portais::contar(false) > 0;
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Mesa</h1>
        <p>Onde as pautas chegam e você aprova o que sai em cada portal.</p>
    </div>
</header>
<section class="painel">
    <div class="vazio">
        <?php if (!$temPortais): ?>
            <h2>Comece criando um portal</h2>
            <p>A mesa mostra os cards de todos os portais lado a lado. Para isso, o primeiro passo é cadastrar um portal com nome, cores e logo.</p>
            <a class="botao botao--primario" href="<?= e(rota('portal')) ?>">Criar o primeiro portal</a>
        <?php else: ?>
            <h2>Nenhuma pauta ainda</h2>
            <p>A coleta de fontes e a escrita das versões com IA chegam nas fases 3 e 4. Quando chegarem, as pautas aparecem aqui para você aprovar.</p>
        <?php endif; ?>
    </div>
</section>
