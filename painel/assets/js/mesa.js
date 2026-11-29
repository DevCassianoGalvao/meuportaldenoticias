/*
 * Mesa: folha de contato, gaveta de edição, fotos, geração, aprovação com conversão dos cards e agendamento.
 * Fluxo: docs/03-fluxo-editorial.md. Servidor: painel/api/pauta.php. Sem bibliotecas além de cards.js.
 */
(function () {
    'use strict';

    /* ---------- Atalhos J/K na fila (funcionam mesmo sem pauta aberta) ---------- */
    document.addEventListener('keydown', function (ev) {
        if (ev.ctrlKey || ev.metaKey || ev.altKey) { return; }
        var alvo = ev.target;
        if (alvo && (alvo.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(alvo.tagName))) { return; }
        if (document.querySelector('dialog[open]') || (document.getElementById('gaveta') && !document.getElementById('gaveta').hidden)) { return; }
        var tecla = ev.key.toLowerCase();
        if (tecla !== 'j' && tecla !== 'k') { return; }
        var itens = Array.prototype.slice.call(document.querySelectorAll('[data-fila-item]'));
        if (!itens.length) { return; }
        var atual = itens.findIndex(function (a) { return a.classList.contains('fila__item--aberta'); });
        var proximo = tecla === 'j' ? atual + 1 : atual - 1;
        if (atual === -1) { proximo = 0; }
        if (itens[proximo]) { ev.preventDefault(); location.href = itens[proximo].href; }
    });

    var bloco = document.getElementById('mesa-dados');
    if (!bloco) { return; }
    var D = JSON.parse(bloco.textContent);
    var porId = {};
    D.versoes.forEach(function (v) { porId[v.id] = v; });

    /* ---------- Utilidades ---------- */

    function el(tag, classe, texto) {
        var e = document.createElement(tag);
        if (classe) { e.className = classe; }
        if (texto !== undefined && texto !== null) { e.textContent = texto; }
        return e;
    }

    function api(dados, arquivo) {
        var fd = new FormData();
        Object.keys(dados).forEach(function (k) {
            var v = dados[k];
            if (Array.isArray(v)) { v.forEach(function (x) { fd.append(k + '[]', x); }); } else if (v !== undefined && v !== null) { fd.append(k, v); }
        });
        if (arquivo) { fd.append('arquivo', arquivo); }
        return fetch(D.api, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF': D.csrf } })
            .then(function (r) {
                return r.json().catch(function () { return { ok: false, erro: 'O servidor respondeu algo inesperado (erro ' + r.status + ').' }; });
            }, function () { return { ok: false, erro: 'Não consegui falar com o servidor. Confira sua conexão.' }; });
    }

    function colocar(palco, card, formato) {
        var t = Cards.TAMANHOS[formato];
        var largura = palco.clientWidth || 200;
        var escala = largura / t.largura;
        card.style.transform = 'scale(' + escala + ')';
        card.style.transformOrigin = '0 0';
        palco.style.height = Math.round(t.altura * escala) + 'px';
        palco.replaceChildren(card);
    }

    function dadosDoCard(v) {
        return { titulo: v.titulo_card, editoria: D.pauta.editoria, foto: v.foto, foco: v.foto_foco, urgente: D.pauta.urgente };
    }

    function hora(h) {
        if (!h) { return ''; }
        var d = new Date(h.replace(' ', 'T'));
        return d.toLocaleString('pt-BR', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
    }

    function paraCampoData(h) {
        return h ? h.replace(' ', 'T').slice(0, 16) : '';
    }

    function editavel(v) {
        return ['rascunho', 'aprovada', 'agendada'].indexOf(v.status) !== -1;
    }

    /* ---------- Folha de contato ---------- */

    var folha = document.querySelector('[data-folha]');

    function figuraDe(id) { return document.querySelector('.copia[data-versao="' + id + '"]'); }

    function motivos(v) {
        var m = (v.bloqueios || []).slice();
        if (v._tituloLongo) { m.push('Título longo demais para este modelo. Encurte o título.'); }
        return m;
    }

    function desenharCopia(v) {
        var fig = figuraDe(v.id);
        if (!fig) { return Promise.resolve(); }
        var palco = fig.querySelector('[data-palco]');
        var card = Cards.montar(v.visual, dadosDoCard(v), 'feed');
        colocar(palco, card, 'feed');
        return Cards.preparar(card).then(function (coube) {
            v._tituloLongo = !coube;
            mostrarBloqueios(v);
        });
    }

    function mostrarBloqueios(v) {
        var fig = figuraDe(v.id);
        if (!fig) { return; }
        var m = editavel(v) && v.status !== 'agendada' ? motivos(v) : [];
        fig.querySelector('[data-bloqueios]').textContent = m.join('. ');
        fig.classList.toggle('copia--bloqueada', m.length > 0);
        atualizarBotoes();
    }

    function selecionadas() {
        return Array.prototype.slice.call(document.querySelectorAll('[data-selecionar]:checked:not(:disabled)'))
            .map(function (c) { return porId[c.value]; }).filter(Boolean);
    }

    function atualizarBotoes() {
        var sel = selecionadas();
        var aviso = document.querySelector('[data-motivo]');
        var problemas = [];
        sel.forEach(function (v) {
            var m = motivos(v);
            if (m.length) { problemas.push(v.portal_nome + ': ' + m.join(', ')); }
        });
        document.querySelectorAll('[data-aprovar]').forEach(function (b) {
            b.disabled = sel.length === 0 || problemas.length > 0;
            if (!b.hasAttribute('data-urgente')) {
                b.textContent = 'Aprovar e agendar' + (sel.length ? ' ' + sel.length : '');
            }
        });
        var disponiveis = document.querySelectorAll('[data-selecionar]:not(:disabled)').length;
        document.querySelectorAll('[data-aprovar]').forEach(function (b) { b.hidden = disponiveis === 0; });
        if (aviso) {
            aviso.textContent = disponiveis === 0 ? 'Todas as versões já foram agendadas. Para mudar horários, use a Agenda.'
                : sel.length === 0 ? 'Marque pelo menos uma versão para aprovar.' : problemas.join('. ');
            aviso.classList.toggle('ajuda', disponiveis === 0);
        }
    }

    if (folha) {
        D.versoes.forEach(function (v) { desenharCopia(v); });
        document.querySelectorAll('[data-selecionar]').forEach(function (c) { c.addEventListener('change', atualizarBotoes); });
        var largura = folha.clientWidth;
        if (window.ResizeObserver) {
            new ResizeObserver(function () {
                if (Math.abs(folha.clientWidth - largura) < 8) { return; }
                largura = folha.clientWidth;
                document.querySelectorAll('.copia [data-palco]').forEach(function (palco) {
                    var card = palco.querySelector('.card');
                    if (card) { colocar(palco, card, 'feed'); }
                });
            }).observe(folha);
        }
        atualizarBotoes();
    }

    /* ---------- Gerar versões / Reescrever todas ---------- */

    var formGerar = document.querySelector('[data-gerar]');
    var editoriaMudou = false;
    if (formGerar) {
        var selEditoria = formGerar.querySelector('[data-editoria]');
        if (selEditoria) { selEditoria.addEventListener('change', function () { editoriaMudou = true; }); }
        var confirmando = false;
        formGerar.addEventListener('submit', function (ev) {
            ev.preventDefault();
            var botao = formGerar.querySelector('button[type="submit"]');
            var status = formGerar.querySelector('[data-status-geracao]');
            var portais = Array.prototype.map.call(formGerar.querySelectorAll('input[name="portais[]"]:checked'), function (c) { return c.value; });
            if (!portais.length) { status.textContent = 'Marque pelo menos um portal.'; status.className = 'texto-erro'; return; }
            if (D.versoes.length && !confirmando) {
                confirmando = true;
                var rotulo = botao.textContent;
                botao.textContent = 'Confirmar: reescrever todas';
                status.textContent = 'As edições feitas à mão nos textos se perdem. As versões agendadas não mudam.';
                setTimeout(function () { if (confirmando) { confirmando = false; botao.textContent = rotulo; } }, 5000);
                return;
            }
            confirmando = false;
            botao.disabled = true;
            botao.textContent = botao.dataset.rotuloOcupado;
            status.className = 'ajuda';
            status.textContent = 'A IA está escrevendo as versões de ' + portais.length + (portais.length === 1 ? ' portal' : ' portais') + '. Leva de 20 segundos a 1 minuto.';
            var f = formGerar.elements;
            api({
                acao: 'gerar', pauta_id: D.pauta.id, portais: portais, tom: f.tom.value,
                editoria_id: f.editoria_id.value, editoria_manual: editoriaMudou ? '1' : '',
                instrucoes: f.instrucoes ? f.instrucoes.value : ''
            }).then(function (r) {
                if (r.ok) { status.textContent = r.mensagem + '.'; location.reload(); return; }
                status.textContent = r.erro;
                status.className = 'texto-erro';
                botao.disabled = false;
                botao.textContent = D.versoes.length ? 'Reescrever todas' : 'Gerar versões';
            });
        });
    }

    /* ---------- Gaveta ---------- */

    var gaveta = document.getElementById('gaveta');
    var atual = null;          // versão aberta
    var focoAtual = null;      // enquadramento ainda não salvo
    var ultimoFoco = null;     // elemento que abriu a gaveta

    function g(sel) { return gaveta.querySelector(sel); }

    function campos() { return gaveta.querySelectorAll('[data-g-campo]'); }

    function contar() {
        ['titulo_card', 'legenda'].forEach(function (c) {
            var campo = g('[data-g-campo="' + c + '"]');
            var saida = g('[data-g-contador="' + c + '"]');
            saida.textContent = campo.value.length;
            saida.parentNode.classList.toggle('texto-erro', c === 'titulo_card' ? campo.value.length > 90 : campo.value.length > 2200);
        });
    }

    function previas() {
        if (!atual) { return; }
        var d = dadosDoCard(atual);
        d.titulo = g('[data-g-campo="titulo_card"]').value;
        d.foco = focoAtual || atual.foto_foco;
        var feed = Cards.montar(atual.visual, d, 'feed');
        var story = Cards.montar(atual.visual, d, 'story');
        colocar(g('[data-g-feed]'), feed, 'feed');
        colocar(g('[data-g-story]'), story, 'story');
        Cards.preparar(feed).then(function (coube) {
            g('[data-g-feed]').classList.toggle('gaveta__palco--alerta', !coube);
        });
        Cards.preparar(story);
    }

    var espera = null;
    function previasDepois() { clearTimeout(espera); espera = setTimeout(previas, 150); }

    function desenharAlertas() {
        var lista = g('[data-g-alertas]');
        lista.replaceChildren();
        (atual.alertas || []).forEach(function (a) {
            var li = el('li', 'aviso-versao' + (a.tipo === 'bloqueio' ? ' aviso-versao--bloqueio' : '') + (a.conferido ? ' aviso-versao--conferido' : ''));
            li.appendChild(el('span', '', a.texto));
            if (a.tipo === 'aviso' && !a.conferido && editavel(atual)) {
                var b = el('button', 'botao botao--pequeno', 'Conferido');
                b.type = 'button';
                b.addEventListener('click', function () {
                    b.disabled = true;
                    api({ acao: 'conferir', versao_id: atual.id, codigo: a.codigo }).then(function (r) {
                        if (r.ok) { atualizarVersao(r.versao); desenharAlertas(); } else { status(r.erro, true); b.disabled = false; }
                    });
                });
                li.appendChild(b);
            } else if (a.conferido) {
                li.appendChild(el('span', 'etiqueta etiqueta--ok', 'Conferido'));
            }
            lista.appendChild(li);
        });
        lista.hidden = !(atual.alertas || []).length;
    }

    function desenharFotos() {
        var lista = g('[data-g-fotos]');
        lista.replaceChildren();
        D.fotos.forEach(function (f) {
            var li = el('li', 'fotos__item');
            var b = el('button', 'fotos__escolher');
            b.type = 'button';
            b.setAttribute('aria-pressed', f.local === atual.foto_local ? 'true' : 'false');
            b.setAttribute('aria-label', 'Usar esta foto' + (f.legenda ? ': ' + f.legenda : ''));
            var img = el('img');
            img.src = f.url;
            img.alt = '';
            b.appendChild(img);
            b.disabled = !editavel(atual);
            b.addEventListener('click', function () {
                if (f.local === atual.foto_local) { return; }
                status('Trocando a foto…');
                api({ acao: 'usar_foto', versao_id: atual.id, local: f.local }).then(function (r) {
                    if (!r.ok) { status(r.erro, true); return; }
                    focoAtual = null;
                    atualizarVersao(r.versao);
                    desenharFotos();
                    previas();
                    status('Foto trocada.');
                    recriarCardsSeAgendada();
                });
            });
            li.appendChild(b);
            li.appendChild(el('span', '', { busca: 'Busca', upload: 'Enviada' }[f.origem] || 'Fonte'));
            lista.appendChild(li);
        });
        var origem = { fonte: 'Foto da fonte', busca: 'Foto achada na busca', upload: 'Foto enviada por você' }[atual.foto_origem_tipo] || '';
        g('[data-g-foto-origem]').textContent = atual.foto ? origem + (atual.foto_origem_url ? ': ' + atual.foto_origem_url : '') : 'Esta versão está sem foto.';
        var credito = g('[data-g-campo="foto_credito"]');
        if (credito) { credito.value = atual.foto_credito || ''; } // a foto trocou: o crédito acompanha
    }

    function status(texto, erro) {
        var s = g('[data-g-status]');
        s.textContent = texto || '';
        s.className = erro ? 'texto-erro' : 'ajuda';
    }

    function abrirGaveta(id, origem) {
        atual = porId[id];
        if (!atual) { return; }
        focoAtual = null;
        ultimoFoco = origem || null;
        g('[data-g-portal]').textContent = atual.portal_nome;
        campos().forEach(function (c) {
            var v = atual[c.dataset.gCampo];
            c.value = v === null || v === undefined ? '' : v;
            c.readOnly = !editavel(atual);
        });
        g('[data-g-site]').hidden = !atual.tem_site;
        g('[data-g-somente-leitura]').hidden = editavel(atual);
        g('[data-g-salvar]').disabled = !editavel(atual);
        g('[data-g-refazer]').disabled = !editavel(atual);
        var tom = g('[data-g-tom]');
        tom.replaceChildren();
        Object.keys(D.tons).forEach(function (k) {
            var o = el('option', '', D.tons[k]);
            o.value = k;
            o.selected = k === atual.tom_usado;
            tom.appendChild(o);
        });
        status('');
        contar();
        desenharAlertas();
        desenharFotos();
        gaveta.hidden = false;
        document.body.classList.add('com-gaveta');
        requestAnimationFrame(function () { previas(); gaveta.focus(); });
    }

    function fecharGaveta() {
        gaveta.hidden = true;
        document.body.classList.remove('com-gaveta');
        atual = null;
        if (ultimoFoco) { ultimoFoco.focus(); }
    }

    function atualizarVersao(nova) {
        var v = porId[nova.id];
        if (!v) { return; }
        Object.keys(nova).forEach(function (k) { v[k] = nova[k]; });
        desenharCopia(v);
    }

    if (gaveta) {
        document.querySelectorAll('[data-abrir-versao]').forEach(function (b) {
            b.addEventListener('click', function () { abrirGaveta(b.dataset.abrirVersao, b); });
        });
        g('[data-fechar-gaveta]').addEventListener('click', fecharGaveta);
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && !gaveta.hidden && !document.querySelector('dialog[open]')) { fecharGaveta(); }
        });
        g('[data-g-campo="titulo_card"]').addEventListener('input', function () { contar(); previasDepois(); });
        g('[data-g-campo="legenda"]').addEventListener('input', contar);

        // enquadramento: arrastar a foto no card de feed
        var palcoFeed = g('[data-g-feed]');
        var arrasto = null;
        palcoFeed.addEventListener('pointerdown', function (ev) {
            if (!atual || !atual.foto || !editavel(atual)) { return; }
            var foco = (focoAtual || atual.foto_foco || '50% 50%').split(' ').map(parseFloat);
            arrasto = { x: ev.clientX, y: ev.clientY, fx: foco[0], fy: foco[1] };
            palcoFeed.setPointerCapture(ev.pointerId);
        });
        palcoFeed.addEventListener('pointermove', function (ev) {
            if (!arrasto) { return; }
            var r = palcoFeed.getBoundingClientRect();
            var fx = Math.max(0, Math.min(100, Math.round(arrasto.fx - (ev.clientX - arrasto.x) / r.width * 100)));
            var fy = Math.max(0, Math.min(100, Math.round(arrasto.fy - (ev.clientY - arrasto.y) / r.height * 100)));
            focoAtual = fx + '% ' + fy + '%';
            var card = palcoFeed.querySelector('.card');
            if (card) { card.style.setProperty('--foto-foco', focoAtual); }
        });
        palcoFeed.addEventListener('pointerup', function () {
            if (!arrasto) { return; }
            arrasto = null;
            previas();
            status('Enquadramento ajustado. Salve a versão para guardar.');
        });

        g('[data-g-salvar]').addEventListener('click', function () {
            var b = this;
            var dados = { acao: 'salvar_versao', versao_id: atual.id };
            campos().forEach(function (c) {
                if (c.dataset.gCampo.indexOf('site') === -1 || atual.tem_site) { dados[c.dataset.gCampo] = c.value; }
            });
            if (focoAtual) { dados.foto_foco = focoAtual; }
            b.disabled = true;
            status('Salvando…');
            api(dados).then(function (r) {
                b.disabled = false;
                if (!r.ok) { status(r.erro, true); return; }
                focoAtual = null;
                (r.versoes || [r.versao]).forEach(atualizarVersao);
                desenharAlertas();
                status('Versão salva.');
                recriarCardsSeAgendada();
            });
        });

        g('[data-g-refazer]').addEventListener('click', function () {
            var b = this;
            b.disabled = true;
            status('A IA está reescrevendo esta versão…');
            api({ acao: 'refazer', versao_id: atual.id, tom: g('[data-g-tom]').value }).then(function (r) {
                b.disabled = false;
                if (!r.ok) { status(r.erro, true); return; }
                atualizarVersao(r.versao);
                abrirGaveta(atual.id, ultimoFoco);
                status(r.mensagem + '.');
            });
        });
    }

    /* ---------- Fotos: buscar e enviar ---------- */

    var dlgBusca = document.getElementById('dlg-busca');
    var buscaParaVersao = false;

    function fotoNova(r, paraVersao) {
        if (!r.ok) { return r; }
        D.fotos.push({ local: r.foto.local, url: r.foto.url, origem: r.foto.origem, legenda: '' });
        if (paraVersao && r.versao && atual) {
            atualizarVersao(r.versao);
            desenharFotos();
            previas();
            status('Foto colocada nesta versão.');
            recriarCardsSeAgendada();
        } else {
            location.reload();
        }
        return r;
    }

    document.querySelectorAll('[data-buscar-fotos]').forEach(function (b) {
        b.addEventListener('click', function () {
            buscaParaVersao = b.hasAttribute('data-para-versao');
            var termos = dlgBusca.querySelector('[name="termos"]');
            if (!termos.value) { termos.value = D.termos || ''; }
            dlgBusca.showModal();
            termos.focus();
        });
    });

    if (dlgBusca) {
        dlgBusca.querySelector('[data-form-busca]').addEventListener('submit', function (ev) {
            ev.preventDefault();
            var lista = dlgBusca.querySelector('[data-resultados]');
            lista.replaceChildren(el('li', 'ajuda', 'Buscando…'));
            api({ acao: 'buscar_fotos', pauta_id: D.pauta.id, termos: dlgBusca.querySelector('[name="termos"]').value }).then(function (r) {
                lista.replaceChildren();
                if (!r.ok) { lista.appendChild(el('li', 'texto-erro', r.erro)); return; }
                var buscou = r.consultas && r.consultas.length ? 'Busquei por: ' + r.consultas.join(' · ') : '';
                if (buscou) { lista.appendChild(el('li', 'ajuda busca__consultas', buscou)); }
                if (!r.resultados.length) { lista.appendChild(el('li', 'ajuda', 'Nada encontrado. Tente outras palavras, como o que aparece na foto: "atleta correndo", "ônibus", "chuva".')); return; }
                r.resultados.forEach(function (res) {
                    var li = el('li', 'busca__item');
                    var img = el('img');
                    img.alt = res.titulo || '';
                    img.loading = 'lazy';
                    img.src = res.imagem.indexOf('simulado:') === 0 ? res.miniatura : D.apiMiniatura + '?u=' + encodeURIComponent(res.miniatura);
                    li.appendChild(img);
                    li.appendChild(el('span', 'busca__origem', res.origem + (res.largura ? ', ' + res.largura + '×' + res.altura : '')));
                    var b = el('button', 'botao botao--pequeno', 'Usar esta foto');
                    b.type = 'button';
                    b.addEventListener('click', function () {
                        b.disabled = true;
                        b.textContent = 'Baixando…';
                        api({ acao: 'escolher_foto', pauta_id: D.pauta.id, versao_id: buscaParaVersao && atual ? atual.id : '', imagem: res.imagem, pagina: res.pagina, origem: res.origem })
                            .then(function (rr) {
                                if (!rr.ok) { b.disabled = false; b.textContent = 'Usar esta foto'; li.appendChild(el('span', 'texto-erro', rr.erro)); return; }
                                dlgBusca.close();
                                fotoNova(rr, buscaParaVersao);
                            });
                    });
                    li.appendChild(b);
                    lista.appendChild(li);
                });
            });
        });
    }

    document.querySelectorAll('[data-enviar-foto]').forEach(function (inp) {
        inp.addEventListener('change', function () {
            var arq = inp.files && inp.files[0];
            if (!arq) { return; }
            var paraVersao = inp.hasAttribute('data-para-versao');
            if (paraVersao && atual) { status('Enviando a foto…'); }
            api({ acao: 'enviar_foto', pauta_id: D.pauta.id, versao_id: paraVersao && atual ? atual.id : '' }, arq).then(function (r) {
                inp.value = '';
                if (!r.ok) {
                    if (paraVersao && atual) { status(r.erro, true); } else { mostrarAvisoGeral(r.erro); }
                    return;
                }
                fotoNova(r, paraVersao);
            });
        });
    });

    // Fotos da pauta: "Usar em todas" e "Remover" (o segundo pede um clique de confirmação)
    document.querySelectorAll('[data-foto-todas], [data-foto-remover]').forEach(function (b) {
        b.addEventListener('click', function () {
            var remover = b.hasAttribute('data-foto-remover');
            if (remover && !b.dataset.confirmar) {
                b.dataset.confirmar = '1';
                b.textContent = 'Confirmar remoção';
                setTimeout(function () { delete b.dataset.confirmar; b.textContent = 'Remover'; }, 4000);
                return;
            }
            b.disabled = true;
            api({ acao: remover ? 'remover_foto' : 'usar_foto_em_todas', pauta_id: D.pauta.id, local: remover ? b.dataset.fotoRemover : b.dataset.fotoTodas })
                .then(function (r) {
                    if (!r.ok) { b.disabled = false; mostrarAvisoGeral(r.erro); return; }
                    try { sessionStorage.setItem('mesa-aviso', r.mensagem); } catch (e) { /* sem armazenamento: só recarrega */ }
                    location.reload();
                });
        });
    });
    try {
        var avisoGuardado = sessionStorage.getItem('mesa-aviso');
        if (avisoGuardado && document.querySelector('[data-fotos-pauta]')) {
            sessionStorage.removeItem('mesa-aviso');
            var pAviso = el('p', 'aviso aviso--ok', avisoGuardado);
            document.querySelector('[data-fotos-pauta]').appendChild(pAviso);
            setTimeout(function () { pAviso.remove(); }, 8000);
        }
    } catch (e) { /* sem armazenamento */ }

    function mostrarAvisoGeral(texto) {
        var area = document.querySelector('[data-fotos-pauta]');
        var p = el('p', 'aviso aviso--erro', texto);
        area.appendChild(p);
        setTimeout(function () { p.remove(); }, 8000);
    }

    /* ---------- Cards em JPEG ---------- */

    var areaConversao = document.querySelector('[data-area-conversao]');

    function gerarEEnviar(v, formato) {
        var card = Cards.montar(v.visual, dadosDoCard(v), formato);
        areaConversao.replaceChildren(card);
        var tentar = function () {
            return Cards.preparar(card)
                .then(function () { return Cards.gerarJpeg(card, formato); })
                .then(function (blob) { return Cards.enviar(blob, v.id, formato, D.apiCard, D.csrf); });
        };
        return tentar().catch(function () { return tentar(); }).finally(function () { card.remove(); });
    }

    function cardsDe(v, progresso) {
        var formatos = [];
        if (v.postar_feed) { formatos.push('feed'); }
        if (v.postar_story) { formatos.push('story'); }
        return formatos.reduce(function (p, f) {
            return p.then(function () { if (progresso) { progresso(); } return gerarEEnviar(v, f); });
        }, Promise.resolve());
    }

    function recriarCardsSeAgendada() {
        if (!atual || atual.status !== 'agendada') { return; }
        var v = atual;
        status('Refazendo os cards desta versão…');
        cardsDe(v).then(function () { status('Versão salva e cards refeitos. O horário continua o mesmo.'); },
            function (e) { status('A versão foi salva, mas não consegui refazer os cards: ' + e.message, true); });
    }

    /* ---------- Tarja "Urgente" (só o visual do card; o horário é do "Postar agora") ---------- */

    var tarja = document.querySelector('[data-tarja-urgente]');
    if (tarja) {
        tarja.addEventListener('change', function () {
            var aviso = document.querySelector('[data-tarja-status]');
            var ligar = tarja.checked;
            tarja.disabled = true;
            aviso.textContent = 'Salvando…';
            api({ acao: 'tarja_urgente', pauta_id: D.pauta.id, urgente: ligar ? '1' : '' }).then(function (r) {
                if (!r.ok) { tarja.checked = !ligar; tarja.disabled = false; aviso.textContent = r.erro; return; }
                D.pauta.urgente = ligar;
                D.versoes.forEach(function (v) { desenharCopia(v); });
                if (atual) { previas(); }
                // versões já agendadas: o card que vai ao ar precisa ser refeito
                var agendadas = D.versoes.filter(function (v) { return v.status === 'agendada'; });
                if (!agendadas.length) { tarja.disabled = false; aviso.textContent = 'Salvo.'; return; }
                aviso.textContent = 'Refazendo os cards agendados…';
                agendadas.reduce(function (p, v) { return p.then(function () { return cardsDe(v); }); }, Promise.resolve())
                    .then(function () { aviso.textContent = 'Salvo. Cards agendados refeitos; os horários continuam os mesmos.'; },
                        function (e) { aviso.textContent = 'Salvo, mas não consegui refazer algum card: ' + e.message; })
                    .then(function () { tarja.disabled = false; });
            });
        });
    }

    /* ---------- Aprovar e agendar / Postar agora ---------- */

    var dlgAgenda = document.getElementById('dlg-agenda');

    function lapis(ids) {
        ids.forEach(function (id, i) {
            var fig = figuraDe(id);
            if (!fig) { return; }
            var palco = fig.querySelector('[data-palco]');
            var ns = 'http://www.w3.org/2000/svg';
            var svg = document.createElementNS(ns, 'svg');
            svg.setAttribute('class', 'lapis');
            svg.setAttribute('aria-hidden', 'true');
            var r = document.createElementNS(ns, 'rect');
            r.setAttribute('x', '0'); r.setAttribute('y', '0');
            r.setAttribute('width', '100%'); r.setAttribute('height', '100%');
            r.setAttribute('pathLength', '100');
            r.style.animationDelay = (i * 40) + 'ms';
            svg.appendChild(r);
            palco.parentNode.appendChild(svg);
        });
    }

    function desenharPlano(plano) {
        var lista = dlgAgenda.querySelector('[data-plano]');
        lista.replaceChildren();
        plano.forEach(function (p) {
            var li = el('li', 'plano__item');
            li.appendChild(el('span', 'plano__portal', p.portal));
            var campo = el('input');
            campo.type = 'datetime-local';
            campo.value = paraCampoData(p.horario);
            campo.setAttribute('aria-label', 'Horário de ' + p.portal);
            li.appendChild(campo);
            var b = el('button', 'botao botao--pequeno', 'Mudar horário');
            b.type = 'button';
            var saida = el('span', 'ajuda', p.aviso || '');
            b.addEventListener('click', function () {
                b.disabled = true;
                api({ acao: 'mudar_horario', versao_id: p.versao_id, horario: campo.value }).then(function (r) {
                    b.disabled = false;
                    saida.textContent = r.ok ? 'Agora sai ' + hora(r.horario) + '.' : r.erro;
                    saida.className = r.ok ? 'texto-ok' : 'texto-erro';
                });
            });
            li.appendChild(b);
            li.appendChild(saida);
            lista.appendChild(li);
        });
    }

    function aprovar(urgente) {
        var sel = selecionadas();
        if (!sel.length) { return; }
        var titulo = dlgAgenda.querySelector('[data-agenda-titulo]');
        var progresso = dlgAgenda.querySelector('[data-agenda-progresso]');
        var fechar = dlgAgenda.querySelector('[data-fechar-agenda]');
        dlgAgenda.querySelector('[data-plano]').replaceChildren();
        dlgAgenda.querySelector('[data-ir-agenda]').hidden = true;
        titulo.textContent = urgente ? 'Postar agora' : 'Aprovar e agendar';
        progresso.className = '';
        progresso.textContent = 'Conferindo as versões…';
        fechar.disabled = true;
        dlgAgenda.showModal();
        document.querySelectorAll('[data-aprovar]').forEach(function (b) { b.disabled = true; });

        var falhar = function (msg) {
            progresso.textContent = msg;
            progresso.className = 'texto-erro';
            fechar.disabled = false;
            dlgAgenda.dataset.recarregar = '1';
        };

        api({ acao: 'aprovar', pauta_id: D.pauta.id, versoes: sel.map(function (v) { return v.id; }) }).then(function (r) {
            if (!r.ok) { falhar(r.erro); return; }
            var ids = r.versoes;
            var total = 0, feito = 0;
            ids.forEach(function (id) { var v = porId[id]; total += (v.postar_feed ? 1 : 0) + (v.postar_story ? 1 : 0); });
            var passo = function () { feito++; progresso.textContent = 'Preparando cards ' + feito + ' de ' + total + '…'; };
            ids.reduce(function (p, id) {
                return p.then(function () { return cardsDe(porId[id], passo); });
            }, Promise.resolve()).then(function () {
                progresso.textContent = 'Calculando os horários…';
                return api({ acao: 'agendar', pauta_id: D.pauta.id, versoes: ids, urgente: urgente ? '1' : '' });
            }).then(function (ag) {
                if (!ag.ok) { falhar(ag.erro); return; }
                titulo.textContent = ag.mensagem;
                progresso.textContent = 'Você pode ajustar o horário de qualquer portal antes de sair.';
                desenharPlano(ag.plano);
                var link = dlgAgenda.querySelector('[data-ir-agenda]');
                link.href = D.urlAgenda;
                link.hidden = false;
                fechar.disabled = false;
                dlgAgenda.dataset.recarregar = '1';
                lapis(ids);
            }).catch(function (e) {
                falhar('Não consegui preparar os cards: ' + e.message + '. As versões ficaram aprovadas; tente de novo.');
            });
        });
    }

    document.querySelectorAll('[data-aprovar]').forEach(function (b) {
        b.addEventListener('click', function () { aprovar(b.hasAttribute('data-urgente')); });
    });
    if (dlgAgenda) {
        dlgAgenda.querySelector('[data-fechar-agenda]').addEventListener('click', function () { dlgAgenda.close(); });
        dlgAgenda.addEventListener('cancel', function (ev) { if (dlgAgenda.querySelector('[data-fechar-agenda]').disabled) { ev.preventDefault(); } });
        dlgAgenda.addEventListener('close', function () { if (dlgAgenda.dataset.recarregar === '1') { location.reload(); } });
    }

    /* ---------- Descartar com "Desfazer" ---------- */

    var caixaDesfazer = document.querySelector('[data-desfazer]');
    document.querySelectorAll('[data-descartar]').forEach(function (b) {
        b.addEventListener('click', function () {
            b.disabled = true;
            api({ acao: 'descartar', pauta_id: D.pauta.id }).then(function (r) {
                if (!r.ok) { b.disabled = false; mostrarAvisoGeral(r.erro); return; }
                caixaDesfazer.querySelector('[data-desfazer-texto]').textContent = r.mensagem + '.';
                caixaDesfazer.hidden = false;
                var sair = setTimeout(function () { location.href = D.urlFila; }, 8000);
                caixaDesfazer.querySelector('[data-desfazer-botao]').onclick = function () {
                    clearTimeout(sair);
                    api({ acao: 'desfazer_descarte', pauta_id: D.pauta.id }).then(function () { location.reload(); });
                };
            });
        });
    });
})();
