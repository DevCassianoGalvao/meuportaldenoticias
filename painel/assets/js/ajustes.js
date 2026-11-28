/* Ajustes: botão "Testar conexão" de cada provedor de IA. */
(function () {
    'use strict';
    var raiz = document.querySelector('[data-api-ia]');
    if (!raiz) { return; }
    raiz.querySelectorAll('[data-testar-ia]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var prov = botao.dataset.testarIa;
            var saida = raiz.querySelector('[data-resultado-ia="' + prov + '"]');
            var rotulo = botao.textContent;
            botao.disabled = true;
            botao.textContent = 'Testando…';
            saida.textContent = '';
            saida.className = 'ajuda';
            var fd = new FormData();
            fd.append('provedor', prov);
            // testa o que está digitado, mesmo antes de salvar
            var chave = document.getElementById('c-ia_chave_' + prov);
            var modelo = document.getElementById('c-ia_modelo_' + prov);
            if (chave && chave.value.trim()) { fd.append('chave', chave.value.trim()); }
            if (modelo && modelo.value.trim()) { fd.append('modelo', modelo.value.trim()); }
            fetch(raiz.dataset.apiIa, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF': raiz.dataset.csrf } })
                .then(function (r) { return r.json().catch(function () { return { ok: false, erro: 'O servidor respondeu algo inesperado (erro ' + r.status + '). Veja Ajustes › Registro.' }; }); },
                      function () { return { ok: false, erro: 'Não consegui falar com o servidor.' }; })
                .then(function (j) {
                    saida.textContent = j.ok ? j.mensagem : j.erro;
                    saida.className = j.ok ? 'texto-ok' : 'texto-erro';
                    botao.disabled = false;
                    botao.textContent = rotulo;
                });
        });
    });
})();
