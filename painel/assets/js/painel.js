/* Comportamentos do painel. Sem bibliotecas. Cada bloco só age se o elemento existir na página. */
(function () {
    'use strict';

    /* ---------- Abas ---------- */
    document.querySelectorAll('.abas').forEach(function (abas) {
        var botoes = abas.querySelectorAll('[data-aba]');
        var form = abas.closest('form, .painel') || document;

        function abrir(nome, mudarHash) {
            botoes.forEach(function (b) {
                b.setAttribute('aria-selected', b.dataset.aba === nome ? 'true' : 'false');
            });
            form.querySelectorAll('[data-painel]').forEach(function (p) {
                p.hidden = p.dataset.painel !== nome;
            });
            if (mudarHash) {
                history.replaceState(null, '', '#' + nome);
            }
        }

        botoes.forEach(function (b, i) {
            b.addEventListener('click', function () { abrir(b.dataset.aba, true); });
            b.addEventListener('keydown', function (ev) {
                var alvo = null;
                if (ev.key === 'ArrowRight') { alvo = botoes[(i + 1) % botoes.length]; }
                if (ev.key === 'ArrowLeft') { alvo = botoes[(i - 1 + botoes.length) % botoes.length]; }
                if (alvo) { ev.preventDefault(); alvo.focus(); abrir(alvo.dataset.aba, true); }
            });
        });

        var daUrl = location.hash.replace('#', '');
        var existe = Array.prototype.some.call(botoes, function (b) { return b.dataset.aba === daUrl; });
        abrir(existe && !document.getElementById('resumo-erros') ? daUrl : (abas.dataset.abaInicial || botoes[0].dataset.aba), false);
    });

    /* ---------- Resumo de erros recebe o foco ---------- */
    var resumo = document.getElementById('resumo-erros');
    if (resumo) { resumo.focus(); }

    /* ---------- Seletores de cor mostram o código ---------- */
    document.querySelectorAll('input[type="color"][data-cor-hex]').forEach(function (inp) {
        var saida = document.getElementById(inp.dataset.corHex);
        inp.addEventListener('input', function () {
            if (saida) { saida.textContent = inp.value.toUpperCase(); }
        });
    });

    /* ---------- Prévia do logo ---------- */
    document.querySelectorAll('input[type="file"][data-previa]').forEach(function (inp) {
        inp.addEventListener('change', function () {
            var caixa = document.getElementById(inp.dataset.previa);
            var arq = inp.files && inp.files[0];
            if (!caixa || !arq || !/^image\//.test(arq.type)) { return; }
            caixa.textContent = '';
            var img = document.createElement('img');
            img.alt = 'Prévia do logo escolhido';
            img.src = URL.createObjectURL(arq);
            caixa.appendChild(img);
        });
    });

    /* ---------- Descrição do tom de voz ---------- */
    var tom = document.getElementById('c-tom_voz');
    var tomAjuda = document.getElementById('tom-ajuda');
    if (tom && tomAjuda) {
        tom.addEventListener('change', function () {
            tomAjuda.textContent = tom.selectedOptions[0].dataset.descricao || '';
        });
    }

    /* ---------- Aviso do limite diário do Instagram ---------- */
    var posts = document.getElementById('c-posts_dia_max');
    var aviso = document.getElementById('aviso-limite');
    if (posts && aviso) {
        var checar = function () { aviso.hidden = !(parseInt(posts.value, 10) * 2 > 40); };
        posts.addEventListener('input', checar);
        checar();
    }

    /* ---------- Diálogos de confirmação ---------- */
    document.querySelectorAll('[data-abrir]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var dlg = document.getElementById(botao.dataset.abrir);
            if (!dlg || typeof dlg.showModal !== 'function') { return; }
            var id = dlg.querySelector('input[name="id"]');
            if (id) { id.value = botao.dataset.id || ''; }
            dlg.querySelectorAll('[data-preencher="nome"]').forEach(function (el) { el.textContent = botao.dataset.nome || ''; });
            dlg.querySelectorAll('input[type="text"], input:not([type])').forEach(function (i) { i.value = ''; });
            dlg.showModal();
            var primeiro = dlg.querySelector('input:not([type="hidden"])');
            if (primeiro) { primeiro.focus(); }
        });
    });
    document.querySelectorAll('[data-fechar]').forEach(function (b) {
        b.addEventListener('click', function () { b.closest('dialog').close(); });
    });
    document.querySelectorAll('dialog.dialogo').forEach(function (d) {
        d.addEventListener('click', function (ev) { if (ev.target === d) { d.close(); } });
    });

    /* ---------- Botões que demoram: mostram que estão trabalhando ---------- */
    document.querySelectorAll('form').forEach(function (form) {
        var botao = form.querySelector('[data-ocupar]');
        if (!botao) { return; }
        form.addEventListener('submit', function () {
            var texto = botao.dataset.ocupar;
            setTimeout(function () { botao.disabled = true; botao.textContent = texto; }, 0);
        });
    });

    /* ---------- Endereço com #trecho abre o bloco recolhido (passos do assistente) ---------- */
    var abrirTrecho = function () {
        var alvo = location.hash.length > 1 ? document.getElementById(location.hash.slice(1)) : null;
        if (alvo && alvo.tagName === 'DETAILS') { alvo.open = true; alvo.scrollIntoView({ block: 'start' }); }
    };
    abrirTrecho();
    window.addEventListener('hashchange', abrirTrecho);

    /* ---------- Copiar um valor (assistente de conexão) ---------- */
    document.querySelectorAll('[data-copiar]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var campo = document.querySelector(botao.dataset.copiar);
            if (!campo || !campo.value) { return; }
            var pronto = function () {
                var antes = botao.textContent;
                botao.textContent = 'Copiado';
                setTimeout(function () { botao.textContent = antes; }, 1600);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(campo.value).then(pronto, function () { campo.select(); });
            } else {
                campo.select();
                try { if (document.execCommand('copy')) { pronto(); } } catch (e) { /* o texto fica selecionado para copiar à mão */ }
            }
        });
    });

    /* ---------- Filtros que se aplicam ao mudar ---------- */
    document.querySelectorAll('[data-enviar-ao-mudar]').forEach(function (campo) {
        campo.addEventListener('change', function () { campo.form.submit(); });
    });
})();
