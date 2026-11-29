/*
 * Montagem dos cards e conversão em JPEG. Especificação: docs/05-cards-e-templates.md
 * Expõe window.Cards = { montar, ajustarTitulo, preparar, gerarJpeg, enviar, contraste, TAMANHOS }.
 * Depende de assets/vendor/html-to-image (window.htmlToImage) só para gerarJpeg.
 */
(function () {
    'use strict';

    var TAMANHOS = { feed: { largura: 1080, altura: 1350 }, story: { largura: 1080, altura: 1920 } };
    var MESES = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

    /* ---------- Cor e contraste (WCAG) ---------- */

    function rgb(hex) {
        var h = String(hex || '').replace('#', '');
        if (!/^[0-9a-fA-F]{6}$/.test(h)) { return [0, 0, 0]; }
        return [0, 2, 4].map(function (i) { return parseInt(h.substr(i, 2), 16); });
    }

    function luminancia(hex) {
        var c = rgb(hex).map(function (v) {
            v /= 255;
            return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
    }

    function contraste(a, b) {
        var la = luminancia(a), lb = luminancia(b);
        return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
    }

    function melhorTexto(fundo) {
        return contraste('#FFFFFF', fundo) >= contraste('#111418', fundo) ? '#FFFFFF' : '#111418';
    }

    /* ---------- Montagem ---------- */

    function el(tag, classe, texto) {
        var e = document.createElement(tag);
        if (classe) { e.className = classe; }
        if (texto !== undefined && texto !== null) { e.textContent = texto; }
        return e;
    }

    function dataCurta(d) {
        d = d || new Date();
        return d.getDate() + ' ' + MESES[d.getMonth()] + ' ' + d.getFullYear();
    }

    /**
     * visual: { template, templateStory, alinhamento, corPrimaria, corSecundaria, corTexto, fonteTitulo, fonteApoio, caixaAlta,
     *           chamada, mostrarData, logo, logoNegativo, perfil, nome }
     * dados:  { titulo, editoria, foto, foco, urgente, data (Date) }
     * formato: 'feed' | 'story'
     */
    function montar(visual, dados, formato) {
        formato = formato === 'story' ? 'story' : 'feed';
        var v = visual || {};
        var d = dados || {};
        var modelo = formato === 'story' ? (v.templateStory || v.template || 'faixa') : (v.template || 'faixa');
        var card = el('div', 'card card--' + modelo + ' card--' + formato);
        if (v.alinhamento === 'centro') { card.classList.add('card--centro'); }
        if (d.urgente) { card.classList.add('card--urgente'); }
        card.dataset.nome = v.nome || '';
        if (v.logoNegativo || v.logo) { card.classList.add('card--com-logo'); }

        var prim = v.corPrimaria || '#C8102E';
        var sec = v.corSecundaria || '#14213D';
        var estilo = {
            '--cor-primaria': prim,
            '--cor-secundaria': sec,
            '--cor-texto': v.corTexto || '#FFFFFF',
            '--sobre-secundaria': melhorTexto(sec),
            '--tinta': contraste(sec, '#FFFFFF') >= 4.5 ? sec : '#1E252B',
            '--cor-primaria-legivel': contraste(prim, sec) >= 3 ? prim : melhorTexto(sec),
            '--cor-primaria-sobre-branco': contraste(prim, '#FFFFFF') >= 3 ? prim : '#1E252B',
            '--fonte-titulo': '"' + (v.fonteTitulo || 'Card Anton') + '"',
            '--fonte-apoio': '"' + (v.fonteApoio || 'Card Source Sans') + '"',
            '--titulo-caixa': v.caixaAlta === false ? 'none' : 'uppercase',
            '--foto-foco': d.foco || '50% 50%'
        };
        Object.keys(estilo).forEach(function (k) { card.style.setProperty(k, estilo[k]); });

        var midia = el('div', 'card__midia');
        var foto = el('img', 'card__foto');
        foto.alt = '';
        foto.decoding = 'sync';
        if (d.foto) {
            foto.src = d.foto;
            midia.appendChild(foto);
        }

        var logo = el('div', 'card__logo');
        var logoUrl = v.logoNegativo || v.logo;
        if (logoUrl) {
            var li = el('img');
            li.alt = '';
            li.src = logoUrl;
            logo.appendChild(li);
        } else {
            logo.appendChild(el('span', 'card__logo-nome', v.nome || ''));
        }

        var bloco = el('div', 'card__bloco');
        bloco.appendChild(el('span', 'card__editoria', d.urgente ? 'Urgente' : (d.editoria || 'Cidade')));
        var caixa = el('div', 'card__caixa-titulo');
        caixa.appendChild(el('h1', 'card__titulo', d.titulo || ''));
        bloco.appendChild(caixa);

        var rodape = el('div', 'card__rodape');
        rodape.appendChild(el('span', 'card__perfil', v.perfil || v.nome || ''));
        if (v.mostrarData !== false) { rodape.appendChild(el('span', 'card__data', dataCurta(d.data))); }
        if (v.chamada) { rodape.appendChild(el('span', 'card__chamada', v.chamada)); }

        card.appendChild(midia);
        card.appendChild(logo);
        card.appendChild(bloco);
        card.appendChild(rodape);

        if (formato === 'story') {
            card.appendChild(el('div', 'card__seguranca card__seguranca--topo'));
            card.appendChild(el('div', 'card__seguranca card__seguranca--base'));
        }
        return card;
    }

    /* ---------- Título que cabe ---------- */

    /** Reduz o título por busca binária até caber na caixa. Retorna true se coube. O card precisa estar no DOM. */
    function ajustarTitulo(card) {
        var titulo = card.querySelector('.card__titulo');
        var caixa = card.querySelector('.card__caixa-titulo');
        if (!titulo || !caixa) { return true; }
        var cs = getComputedStyle(card);
        var max = parseFloat(cs.getPropertyValue('--titulo-max')) || 100;
        var min = parseFloat(cs.getPropertyValue('--titulo-min')) || 48;
        var limite = parseFloat(cs.getPropertyValue('--titulo-altura')) || caixa.clientHeight;

        function cabe(tam) {
            titulo.style.fontSize = tam + 'px';
            return titulo.scrollHeight <= limite + 1 && titulo.scrollWidth <= caixa.clientWidth + 1;
        }

        var coube = true;
        if (!cabe(max)) {
            var baixo = min, alto = max;
            if (!cabe(min)) {
                coube = false;
            } else {
                while (alto - baixo > 1) {
                    var meio = Math.floor((baixo + alto) / 2);
                    if (cabe(meio)) { baixo = meio; } else { alto = meio; }
                }
                cabe(baixo);
            }
        }
        card.classList.toggle('card--titulo-longo', !coube);
        return coube;
    }

    /** Imagem que não carregou sai do card (senão a conversão em JPEG falha): logo vira o nome, foto vira fundo liso. */
    function trocarImagemQuebrada(card, img) {
        var logo = img.closest('.card__logo');
        if (logo) {
            card.classList.remove('card--com-logo');
            logo.replaceChildren(el('span', 'card__logo-nome', card.dataset.nome || ''));
        } else {
            img.removeAttribute('src');
            img.hidden = true;
        }
        card.classList.add('card--imagem-quebrada');
    }

    /** Espera fontes e imagens do card e ajusta o título. */
    function preparar(card) {
        var cs = getComputedStyle(card);
        var fontes = [
            document.fonts.load('700 100px ' + cs.getPropertyValue('--fonte-titulo')),
            document.fonts.load('400 30px ' + cs.getPropertyValue('--fonte-apoio')),
            document.fonts.load('700 30px ' + cs.getPropertyValue('--fonte-apoio'))
        ];
        var imagens = Array.prototype.map.call(card.querySelectorAll('img'), function (img) {
            if (!img.getAttribute('src')) { return Promise.resolve(); }
            return img.decode().catch(function () { trocarImagemQuebrada(card, img); });
        });
        return Promise.all(fontes.concat(imagens)).then(function () { return ajustarTitulo(card); });
    }

    /* ---------- Conversão em JPEG ---------- */

    /**
     * Converte um card (já no DOM e preparado) em Blob JPEG no tamanho exato do formato.
     * Remove a escala da prévia e as áreas de segurança só na cópia que vira imagem.
     */
    function gerarJpeg(card, formato) {
        if (!window.htmlToImage) { return Promise.reject(new Error('Biblioteca de conversão não carregada.')); }
        var t = TAMANHOS[formato === 'story' ? 'story' : 'feed'];
        var opcoes = {
            width: t.largura,
            height: t.altura,
            canvasWidth: t.largura,
            canvasHeight: t.altura,
            pixelRatio: 1,
            quality: 0.92,
            cacheBust: false,
            style: { transform: 'none', margin: '0', position: 'static' },
            filter: function (no) { return !(no.classList && no.classList.contains('card__seguranca')); }
        };
        // toCanvas + canvas.toBlob: o toBlob da biblioteca ignora o tipo (sai PNG), e a CSP do painel
        // não deixa buscar data: URL com fetch.
        return window.htmlToImage.toCanvas(card, opcoes).then(function (canvas) {
            return new Promise(function (ok, falha) {
                canvas.toBlob(function (blob) {
                    if (blob) { ok(blob); } else { falha(new Error('O navegador não gerou a imagem.')); }
                }, 'image/jpeg', 0.92);
            });
        });
    }

    /** Envia o JPEG de uma versão ao servidor (fase 4 usa na aprovação). */
    function enviar(blob, versaoId, formato, urlApi, csrf) {
        var fd = new FormData();
        fd.append('versao_id', String(versaoId));
        fd.append('formato', formato);
        fd.append('arquivo', blob, 'card-' + formato + '.jpg');
        return fetch(urlApi, { method: 'POST', body: fd, headers: { 'X-CSRF': csrf }, credentials: 'same-origin' })
            .then(function (r) {
                return r.json().catch(function () { return { ok: false, erro: 'Resposta inválida do servidor (' + r.status + ').' }; });
            })
            .then(function (j) {
                if (!j.ok) { throw new Error(j.erro || 'Falha ao enviar o card.'); }
                return j;
            });
    }

    window.Cards = {
        TAMANHOS: TAMANHOS,
        montar: montar,
        ajustarTitulo: ajustarTitulo,
        preparar: preparar,
        gerarJpeg: gerarJpeg,
        enviar: enviar,
        contraste: contraste,
        rgb: rgb
    };
})();
