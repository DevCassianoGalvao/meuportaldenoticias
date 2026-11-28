/* Anúncios: mostra só os campos do tipo escolhido (imagem ou código). */
(function () {
    'use strict';
    var tipo = document.getElementById('c-tipo');
    if (!tipo) { return; }
    var atualizar = function () {
        document.querySelectorAll('[data-tipo-anuncio]').forEach(function (b) { b.hidden = b.dataset.tipoAnuncio !== tipo.value; });
    };
    tipo.addEventListener('change', atualizar);
    atualizar();
})();
