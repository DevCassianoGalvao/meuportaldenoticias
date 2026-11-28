/* Monitorar: ordenar o placar, trocar a série do gráfico e o detalhe ao passar o mouse. */
(function () {
    'use strict';

    /* ---------- Placar ordenável ---------- */
    document.querySelectorAll('table[data-ordenavel]').forEach(function (tabela) {
        var cabecas = tabela.querySelectorAll('th[data-ordem]');
        cabecas.forEach(function (th, col) {
            th.tabIndex = 0;
            var ordenar = function () {
                var asc = th.getAttribute('aria-sort') !== 'ascending';
                cabecas.forEach(function (c) { c.removeAttribute('aria-sort'); });
                th.setAttribute('aria-sort', asc ? 'ascending' : 'descending');
                var corpo = tabela.tBodies[0];
                var linhas = Array.prototype.slice.call(corpo.rows);
                linhas.sort(function (a, b) {
                    var x = a.cells[col].dataset.valor || '', y = b.cells[col].dataset.valor || '';
                    var r = th.dataset.ordem === 'numero' ? (parseFloat(x) || 0) - (parseFloat(y) || 0) : x.localeCompare(y, 'pt-BR');
                    return asc ? r : -r;
                });
                linhas.forEach(function (l) { corpo.appendChild(l); });
            };
            th.addEventListener('click', ordenar);
            th.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); ordenar(); } });
        });
    });

    /* ---------- Trocar a série (rede inteira ou um portal) ---------- */
    var seletor = document.querySelector('[data-trocar-serie]');
    if (seletor) {
        seletor.addEventListener('change', function () {
            document.querySelectorAll('svg[data-serie]').forEach(function (s) { s.toggleAttribute('hidden', s.dataset.serie !== seletor.value); });
        });
    }

    /* ---------- Linha: mira e detalhe do dia mais próximo ---------- */
    document.querySelectorAll('[data-grafico]').forEach(function (caixa) {
        var dica = caixa.querySelector('[data-dica]');
        caixa.querySelectorAll('svg.grafico--linha').forEach(function (svg) {
            var pontos = JSON.parse(svg.dataset.pontos || '[]');
            var alvo = svg.querySelector('.grafico__alvo');
            var mira = svg.querySelector('.grafico__mira');
            var marca = svg.querySelector('.grafico__marca');
            if (!alvo || !pontos.length) { return; }
            var mostrar = function (ev) {
                var r = svg.getBoundingClientRect();
                var escala = r.width / svg.viewBox.baseVal.width;
                var xLocal = (ev.clientX - r.left) / escala;
                var p = pontos.reduce(function (m, q) { return Math.abs(q.x - xLocal) < Math.abs(m.x - xLocal) ? q : m; }, pontos[0]);
                mira.setAttribute('x1', p.x); mira.setAttribute('x2', p.x); mira.removeAttribute('hidden');
                marca.setAttribute('cx', p.x); marca.setAttribute('cy', p.y); marca.removeAttribute('hidden');
                dica.replaceChildren();
                var forte = document.createElement('strong');
                forte.textContent = p.v;
                dica.appendChild(forte);
                dica.appendChild(document.createTextNode('pessoas em ' + p.dia));
                dica.style.left = (p.x * escala) + 'px';
                dica.style.top = (p.y * escala) + 'px';
                dica.hidden = false;
            };
            var esconder = function () { mira.setAttribute('hidden', ''); marca.setAttribute('hidden', ''); dica.hidden = true; };
            alvo.addEventListener('pointermove', mostrar);
            alvo.addEventListener('pointerleave', esconder);
        });
    });
})();
