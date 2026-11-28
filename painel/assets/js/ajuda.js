/* Central de ajuda: filtra os tópicos pelo texto inteiro, sem diferenciar acentos. */
(function () {
    'use strict';
    var campo = document.getElementById('busca-ajuda');
    var lista = document.getElementById('lista-ajuda');
    if (!campo || !lista) { return; }
    var itens = Array.prototype.slice.call(lista.querySelectorAll('li'));
    var saida = document.getElementById('busca-ajuda-resultado');
    var nada = document.getElementById('ajuda-nada');
    var limpar = function (s) { return s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim(); };

    campo.addEventListener('input', function () {
        var termos = limpar(campo.value).split(/\s+/).filter(Boolean);
        var achados = 0;
        itens.forEach(function (li) {
            var texto = li.dataset.texto || '';
            var ok = termos.every(function (t) { return texto.indexOf(t) !== -1; });
            li.hidden = !ok;
            if (ok) { achados++; }
        });
        lista.classList.toggle('ajuda-indice__lista--buscando', termos.length > 0);
        if (!termos.length) {
            saida.textContent = '';
            nada.hidden = true;
            return;
        }
        saida.textContent = achados === 1 ? '1 tópico fala disso.' : achados + ' tópicos falam disso.';
        nada.hidden = achados !== 0;
    });

    campo.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') { return; }
        var primeiro = itens.filter(function (li) { return !li.hidden; })[0];
        if (primeiro) { ev.preventDefault(); location.href = primeiro.querySelector('a').href; }
    });
})();
