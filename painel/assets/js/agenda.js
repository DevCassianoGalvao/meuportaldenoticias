/* Agenda: abrir o detalhe de um post, mudar horário e cancelar. */
(function () {
    'use strict';
    var raiz = document.querySelector('[data-agenda]');
    if (!raiz) { return; }

    function api(dados) {
        var fd = new FormData();
        Object.keys(dados).forEach(function (k) { fd.append(k, dados[k]); });
        return fetch(raiz.dataset.api, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF': raiz.dataset.csrf } })
            .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'O servidor respondeu algo inesperado (erro ' + r.status + '). Veja Ajustes › Registro.' }; }); },
                  function () { return { ok: false, erro: 'Não consegui falar com o servidor.' }; });
    }

    document.querySelectorAll('[data-post]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = document.getElementById('post-' + b.dataset.post);
            if (d) { d.showModal(); }
        });
    });

    document.querySelectorAll('dialog').forEach(function (d) {
        var mostrar = function (r, ok) {
            var saidas = d.querySelectorAll('[data-resultado]');
            var saida = saidas[saidas.length - 1];
            saida.textContent = r.ok ? ok(r) : r.erro;
            saida.className = r.ok ? 'texto-ok' : 'texto-erro';
            if (r.ok) { d.dataset.recarregar = '1'; }
        };
        var mudar = d.querySelector('[data-mudar]');
        if (mudar) {
            mudar.addEventListener('click', function () {
                mudar.disabled = true;
                api({ acao: 'mudar_horario', versao_id: mudar.dataset.mudar, horario: d.querySelector('[data-novo-horario]').value }).then(function (r) {
                    mudar.disabled = false;
                    mostrar(r, function (x) { return 'Horário mudado para ' + x.horario.slice(8, 10) + '/' + x.horario.slice(5, 7) + ' às ' + x.horario.slice(11, 16) + '.'; });
                });
            });
        }
        var cancelar = d.querySelector('[data-cancelar]');
        if (cancelar) {
            var confirmando = false;
            cancelar.addEventListener('click', function () {
                if (!confirmando) {
                    confirmando = true;
                    cancelar.textContent = 'Confirmar cancelamento';
                    setTimeout(function () { confirmando = false; cancelar.textContent = 'Cancelar'; }, 5000);
                    return;
                }
                cancelar.disabled = true;
                api({ acao: 'cancelar', versao_id: cancelar.dataset.cancelar }).then(function (r) {
                    mostrar(r, function (x) { return x.mensagem; });
                    if (!r.ok) { cancelar.disabled = false; }
                });
            });
        }
        var tentar = d.querySelector('[data-tentar]');
        if (tentar) {
            tentar.addEventListener('click', function () {
                tentar.disabled = true;
                api({ acao: 'tentar_de_novo', versao_id: tentar.dataset.tentar }).then(function (r) {
                    mostrar(r, function (x) { return x.mensagem; });
                    if (!r.ok) { tentar.disabled = false; }
                });
            });
        }
        d.addEventListener('close', function () { if (d.dataset.recarregar === '1') { location.reload(); } });
    });
})();
