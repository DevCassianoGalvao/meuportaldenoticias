/* Fontes: "Testar fonte", "Coletar agora" e pequenos ajustes dos formulários. Sem bibliotecas. */
(function () {
    'use strict';

    var dialogo = document.getElementById('dlg-resultado');

    function criar(tag, classe, texto) {
        var el = document.createElement(tag);
        if (classe) { el.className = classe; }
        if (texto !== undefined) { el.textContent = texto; }
        return el;
    }

    function chamar(raiz, dados) {
        var fd = new FormData();
        Object.keys(dados).forEach(function (k) { fd.append(k, dados[k]); });
        return fetch(raiz.dataset.api, {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'X-CSRF': raiz.dataset.csrf }
        }).then(function (r) {
            return r.json().catch(function () { return { ok: false, erro: 'O servidor respondeu algo inesperado.' }; })
                .then(function (j) {
                    if (!j.ok && !j.erro) { j.erro = 'Erro ' + r.status + '.'; }
                    return j;
                });
        }, function () {
            return { ok: false, erro: 'Não consegui falar com o servidor. Confira sua conexão.' };
        });
    }

    function formatarData(s) {
        if (!s) { return ''; }
        var d = new Date(s.replace(' ', 'T'));
        if (isNaN(d.getTime())) { return ''; }
        return d.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
    }

    /** Lista de itens do teste: título com link e data, sem usar innerHTML. */
    function desenharLista(resp) {
        var caixa = criar('div');
        if (!resp.ok) {
            caixa.appendChild(criar('p', 'aviso aviso--erro', resp.erro));
            return caixa;
        }
        if (!resp.itens.length) {
            caixa.appendChild(criar('p', 'aviso aviso--atencao', 'Não encontrei nenhuma notícia. Se a fonte é uma página, ajuste os seletores.'));
            return caixa;
        }
        caixa.appendChild(criar('p', 'ajuda', resp.total === 1 ? 'Achei 1 notícia.' : 'Achei ' + resp.total + ' notícias. Estas são as ' + resp.itens.length + ' primeiras:'));
        var ol = criar('ol', 'teste__lista');
        resp.itens.forEach(function (i) {
            var li = criar('li');
            var a = criar('a', '', i.titulo);
            a.href = i.url;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            li.appendChild(a);
            var d = formatarData(i.data);
            if (d) { li.appendChild(criar('small', 'teste__data', d)); }
            ol.appendChild(li);
        });
        caixa.appendChild(ol);
        return caixa;
    }

    function abrirDialogo(titulo, corpo) {
        if (!dialogo || typeof dialogo.showModal !== 'function') { return; }
        dialogo.querySelector('[data-titulo]').textContent = titulo;
        var c = dialogo.querySelector('[data-corpo]');
        c.textContent = '';
        c.appendChild(corpo);
        if (!dialogo.open) { dialogo.showModal(); }
    }

    function ocupar(botao, texto) {
        var original = botao.textContent;
        botao.disabled = true;
        botao.textContent = texto;
        return function () { botao.disabled = false; botao.textContent = original; };
    }

    /* ---------- Testar fonte (por id, nas listas) ---------- */
    document.querySelectorAll('[data-testar-fonte]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var raiz = botao.closest('[data-fontes]');
            if (!raiz) { return; }
            var liberar = ocupar(botao, 'Testando…');
            abrirDialogo('Testando ' + (botao.dataset.nome || 'a fonte'), criar('p', 'ajuda', 'Abrindo a fonte…'));
            chamar(raiz, { acao: 'testar', id: botao.dataset.testarFonte }).then(function (resp) {
                abrirDialogo('Teste de ' + (botao.dataset.nome || 'a fonte'), desenharLista(resp));
                liberar();
            });
        });
    });

    /* ---------- Coletar agora ---------- */
    document.querySelectorAll('[data-coletar-fonte]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var raiz = botao.closest('[data-fontes]');
            if (!raiz) { return; }
            var liberar = ocupar(botao, 'Coletando…');
            abrirDialogo('Coletando ' + (botao.dataset.nome || 'a fonte'), criar('p', 'ajuda', 'Lendo a fonte e baixando fotos. Pode levar até um minuto.'));
            chamar(raiz, { acao: 'coletar', id: botao.dataset.coletarFonte }).then(function (resp) {
                var caixa = criar('div');
                if (!resp.ok && resp.erro) {
                    caixa.appendChild(criar('p', 'aviso aviso--erro', resp.erro));
                } else if (resp.novas > 0) {
                    caixa.appendChild(criar('p', 'aviso aviso--ok', resp.novas === 1 ? '1 pauta nova na Mesa.' : resp.novas + ' pautas novas na Mesa.'));
                    var a = criar('a', 'botao', 'Abrir a Mesa');
                    a.href = dialogo.dataset.mesa;
                    caixa.appendChild(a);
                } else {
                    caixa.appendChild(criar('p', 'aviso', 'Nenhuma notícia nova desta vez.'));
                }
                if (resp.ignoradas > 0) {
                    caixa.appendChild(criar('p', 'ajuda', resp.ignoradas + (resp.ignoradas === 1 ? ' item foi ignorado' : ' itens foram ignorados') + ' (antigos, repetidos ou bloqueados pelas palavras da fonte).'));
                }
                if (resp.pendentes > 0) {
                    caixa.appendChild(criar('p', 'ajuda', resp.pendentes + ' ainda ' + (resp.pendentes === 1 ? 'espera' : 'esperam') + ' a próxima coleta.'));
                }
                abrirDialogo('Coleta de ' + (botao.dataset.nome || 'a fonte'), caixa);
                dialogo.dataset.recarregar = '1';
                liberar();
            });
        });
    });
    if (dialogo) {
        dialogo.addEventListener('close', function () {
            if (dialogo.dataset.recarregar === '1') { location.reload(); }
        });
    }

    /* ---------- Página da fonte: testar com os valores da tela, mesmo sem salvar ---------- */
    document.querySelectorAll('form[data-fonte-id]').forEach(function (form) {
        var botao = form.querySelector('[data-testar-formulario]');
        var saida = form.querySelector('[data-resultado-teste]');
        if (botao && saida) {
            botao.addEventListener('click', function () {
                var liberar = ocupar(botao, 'Testando…');
                saida.textContent = '';
                saida.appendChild(criar('p', 'ajuda', 'Abrindo a fonte…'));
                var v = function (n) { var el = form.elements[n]; return el ? el.value : ''; };
                chamar(form, {
                    acao: 'testar', id: form.dataset.fonteId, tipo: v('tipo'),
                    seletor_item: v('seletor_item'), seletor_link: v('seletor_link'), seletor_titulo: v('seletor_titulo')
                }).then(function (resp) {
                    saida.textContent = '';
                    saida.appendChild(desenharLista(resp));
                    liberar();
                });
            });
        }

        // seletores só fazem sentido para páginas sem RSS
        var tipo = form.elements.tipo;
        var grupo = form.querySelector('[data-so-html]');
        if (tipo && grupo) {
            var atualizar = function () { grupo.hidden = tipo.value !== 'html'; };
            tipo.addEventListener('change', atualizar);
            atualizar();
        }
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
})();
