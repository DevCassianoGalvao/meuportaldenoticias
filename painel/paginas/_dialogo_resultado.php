<?php
declare(strict_types=1);
/** Diálogo que mostra o resultado de "Testar fonte" e "Coletar agora". Preenchido por assets/js/fontes.js. */
?>
<dialog class="dialogo dialogo--largo" id="dlg-resultado" aria-labelledby="dlg-resultado-t" data-mesa="<?= e(rota('mesa')) ?>">
    <div class="dialogo__corpo">
        <h2 id="dlg-resultado-t" data-titulo></h2>
        <div data-corpo aria-live="polite"></div>
    </div>
    <div class="dialogo__rodape">
        <button class="botao botao--primario" type="button" data-fechar>Fechar</button>
    </div>
</dialog>
