/* Site dos portais: só o menu no celular e o botão "Copiar link". */
(function () {
    'use strict';
    var botao = document.querySelector('.topo__menu');
    var menu = document.getElementById('menu');
    if (botao && menu) {
        botao.addEventListener('click', function () {
            var aberto = botao.getAttribute('aria-expanded') === 'true';
            botao.setAttribute('aria-expanded', aberto ? 'false' : 'true');
            menu.classList.toggle('menu--aberto', !aberto);
        });
    }
    document.querySelectorAll('[data-copiar]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!navigator.clipboard) { return; }
            navigator.clipboard.writeText(b.dataset.copiar).then(function () {
                b.textContent = 'Link copiado';
                setTimeout(function () { b.textContent = 'Copiar link'; }, 2500);
            });
        });
    });
})();
