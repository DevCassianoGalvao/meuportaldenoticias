/*
 * Aba Aparência do portal: prévia ao vivo dos cards, miniaturas dos modelos, sugestão de cores do logo,
 * aviso de contraste e download da prévia em JPEG. Usa window.Cards (cards.js).
 */
(function () {
    'use strict';

    var raiz = document.getElementById('aparencia');
    if (!raiz || !window.Cards) { return; }

    var form = raiz.closest('form');
    var base = JSON.parse(raiz.dataset.visual || '{}');
    var fotos = JSON.parse(raiz.dataset.fotos || '[]');
    var TITULOS = {
        curto: 'Feira de flores volta à praça no sábado',
        medio: 'Prefeitura anuncia recapeamento de 12 ruas no Centro e em Olaria a partir de segunda',
        longo: 'Defesa Civil emite alerta de chuva forte para a Região Serrana e orienta moradores de áreas de risco a procurar os pontos de apoio'
    };

    var campoTitulo = document.getElementById('previa-titulo');
    var campoFoto = document.getElementById('previa-foto');
    var campoArquivoFoto = document.getElementById('previa-foto-arquivo');
    var campoEditoria = document.getElementById('previa-editoria');
    var campoUrgente = document.getElementById('previa-urgente');
    var campoSeguranca = document.getElementById('previa-seguranca');
    var palcoFeed = document.getElementById('palco-feed');
    var palcoStory = document.getElementById('palco-story');
    var avisoContraste = document.getElementById('aviso-contraste');
    var avisoTitulo = document.getElementById('aviso-titulo');
    var urlsLocais = { logo: null, logo_negativo: null, foto: null };

    /* ---------- Leitura do formulário ---------- */

    function valor(nome) {
        var c = form.elements[nome];
        if (!c) { return null; }
        if (c instanceof RadioNodeList) { return c.value; }
        if (c.type === 'checkbox') { return c.checked; }
        return c.value;
    }

    function familia(nomeSelect) {
        var s = form.elements[nomeSelect];
        return s && s.selectedOptions[0] ? s.selectedOptions[0].dataset.familia : null;
    }

    function visualAtual(template) {
        var logo = urlsLocais.logo || base.logo;
        var neg = urlsLocais.logo_negativo || base.logoNegativo;
        return {
            template: template || valor('template') || 'faixa',
            templateStory: template ? null : (valor('template_story') || null),
            alinhamento: valor('alinhamento_card') === 'centro' ? 'centro' : 'esquerda',
            corPrimaria: valor('cor_primaria'),
            corSecundaria: valor('cor_secundaria'),
            corTexto: valor('cor_texto'),
            fonteTitulo: familia('tipografia_titulo'),
            fonteApoio: familia('tipografia_apoio'),
            caixaAlta: !!valor('titulo_caixa_alta'),
            chamada: (valor('chamada_card') || '').trim(),
            mostrarData: !!valor('mostrar_data'),
            logo: logo,
            logoNegativo: neg,
            perfil: base.perfil,
            nome: (valor('nome') || base.nome || '').trim()
        };
    }

    function dadosAtuais() {
        return {
            titulo: campoTitulo.value.trim() || TITULOS.medio,
            editoria: campoEditoria.value,
            foto: campoFoto.value === 'arquivo' ? urlsLocais.foto : campoFoto.value,
            urgente: campoUrgente.checked
        };
    }

    /* ---------- Desenho ---------- */

    function colocar(palco, card, formato) {
        var t = Cards.TAMANHOS[formato];
        var escala = palco.clientWidth / t.largura;
        card.style.transform = 'scale(' + escala + ')';
        card.style.transformOrigin = '0 0';
        palco.style.height = Math.round(t.altura * escala) + 'px';
        palco.replaceChildren(card);
    }

    var vez = 0;
    function desenhar() {
        var minha = ++vez;
        var visual = visualAtual();
        var dados = dadosAtuais();

        var feed = Cards.montar(visual, dados, 'feed');
        var story = Cards.montar(visual, dados, 'story');
        colocar(palcoFeed, feed, 'feed');
        colocar(palcoStory, story, 'story');
        palcoStory.classList.toggle('previa--seguranca', campoSeguranca.checked);

        Promise.all([Cards.preparar(feed), Cards.preparar(story)]).then(function (r) {
            if (minha !== vez) { return; }
            avisoTitulo.hidden = r[0] && r[1];
        });

        document.querySelectorAll('[data-miniatura]').forEach(function (palco) {
            var mini = Cards.montar(visualAtual(palco.dataset.miniatura), dados, 'feed');
            colocar(palco, mini, 'feed');
            Cards.preparar(mini);
        });

        var c = Cards.contraste(visual.corTexto, visual.corPrimaria);
        avisoContraste.hidden = c >= 4.5;
        avisoContraste.querySelector('[data-razao]').textContent = c.toFixed(1).replace('.', ',');
    }

    var espera = null;
    function agendar() {
        clearTimeout(espera);
        espera = setTimeout(desenhar, 120);
    }

    /* ---------- Arquivos locais (só para a prévia; salvar continua pelo formulário) ---------- */

    function urlDoArquivo(input, chave) {
        var arq = input.files && input.files[0];
        if (urlsLocais[chave]) { URL.revokeObjectURL(urlsLocais[chave]); }
        urlsLocais[chave] = arq && /^image\//.test(arq.type) ? URL.createObjectURL(arq) : null;
    }

    ['logo', 'logo_negativo'].forEach(function (nome) {
        var inp = form.elements[nome];
        if (inp) { inp.addEventListener('change', function () { urlDoArquivo(inp, nome); agendar(); }); }
    });

    // "Remover logo": marca o campo escondido e salva o portal, para o card voltar a mostrar o nome
    document.querySelectorAll('[data-remover-logo]').forEach(function (botao) {
        botao.addEventListener('click', function () {
            var campo = form.elements[botao.dataset.removerLogo];
            if (!campo) { return; }
            campo.value = '1';
            if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
        });
    });

    if (campoArquivoFoto) {
        campoArquivoFoto.addEventListener('change', function () {
            urlDoArquivo(campoArquivoFoto, 'foto');
            if (urlsLocais.foto) { campoFoto.value = 'arquivo'; }
            agendar();
        });
    }

    /* ---------- Sugerir cores do logo ---------- */

    function hex(r, g, b) {
        return '#' + [r, g, b].map(function (v) { return ('0' + Math.round(v).toString(16)).slice(-2); }).join('').toUpperCase();
    }

    function sugerirCores() {
        var url = urlsLocais.logo || base.logo;
        var aviso = document.getElementById('aviso-sugestao');
        if (!url) { aviso.textContent = 'Envie um logo primeiro.'; aviso.hidden = false; return; }
        var img = new Image();
        img.onload = function () {
            var lado = 80;
            var cv = document.createElement('canvas');
            cv.width = lado; cv.height = lado;
            var ctx = cv.getContext('2d');
            ctx.drawImage(img, 0, 0, lado, lado);
            var px = ctx.getImageData(0, 0, lado, lado).data;
            var baldes = {};
            for (var i = 0; i < px.length; i += 4) {
                if (px[i + 3] < 200) { continue; }
                var r = px[i], g = px[i + 1], b = px[i + 2];
                var max = Math.max(r, g, b), min = Math.min(r, g, b);
                if (max > 235 && min > 225) { continue; } // quase branco: fundo
                var k = (r >> 4) + '-' + (g >> 4) + '-' + (b >> 4);
                var bd = baldes[k] || (baldes[k] = { n: 0, r: 0, g: 0, b: 0, sat: 0, lum: 0 });
                bd.n++; bd.r += r; bd.g += g; bd.b += b;
            }
            var lista = Object.keys(baldes).map(function (k) {
                var bd = baldes[k];
                var r = bd.r / bd.n, g = bd.g / bd.n, b = bd.b / bd.n;
                var max = Math.max(r, g, b), min = Math.min(r, g, b);
                return { cor: hex(r, g, b), n: bd.n, sat: max ? (max - min) / max : 0, lum: (max + min) / 2 };
            }).sort(function (a, b) { return b.n - a.n; });
            if (!lista.length) { aviso.textContent = 'Não achei cores no logo. Escolha à mão.'; aviso.hidden = false; return; }
            var principal = lista.slice().sort(function (a, b) { return (b.n * (0.3 + b.sat)) - (a.n * (0.3 + a.sat)); })[0];
            var apoio = lista.filter(function (c) {
                return c.cor !== principal.cor && Cards.contraste(c.cor, principal.cor) >= 2;
            }).sort(function (a, b) { return a.lum - b.lum; })[0];
            form.elements.cor_primaria.value = principal.cor.toLowerCase();
            form.elements.cor_secundaria.value = (apoio ? apoio.cor : '#14213D').toLowerCase();
            form.elements.cor_texto.value = Cards.contraste('#FFFFFF', principal.cor) >= Cards.contraste('#111418', principal.cor) ? '#ffffff' : '#111418';
            ['cor_primaria', 'cor_secundaria', 'cor_texto'].forEach(function (n) {
                form.elements[n].dispatchEvent(new Event('input', { bubbles: true }));
            });
            aviso.textContent = 'Cores sugeridas a partir do logo. Ajuste se quiser e salve.';
            aviso.hidden = false;
            agendar();
        };
        img.onerror = function () { aviso.textContent = 'Não consegui ler o logo.'; aviso.hidden = false; };
        img.src = url;
    }

    /* ---------- Baixar prévia em JPEG ---------- */

    function baixar(formato, botao) {
        var palco = formato === 'story' ? palcoStory : palcoFeed;
        var card = palco.querySelector('.card');
        var rotulo = botao.textContent;
        botao.disabled = true;
        botao.textContent = 'Gerando…';
        Cards.preparar(card)
            .then(function () { return Cards.gerarJpeg(card, formato); })
            .then(function (blob) {
                var a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = (base.slug || 'portal') + '-' + (formato === 'story' ? (valor('template_story') || valor('template')) : valor('template')) + '-' + formato + '.jpg';
                document.body.appendChild(a);
                a.click();
                setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 2000);
            })
            .catch(function (e) { alert('Não consegui gerar o JPEG: ' + e.message); })
            .finally(function () { botao.disabled = false; botao.textContent = rotulo; });
    }

    /* ---------- Ligações ---------- */

    form.addEventListener('input', function (ev) {
        if (ev.target.closest('#aparencia, [data-painel="dados"]')) { agendar(); }
    });
    form.addEventListener('change', function (ev) {
        if (ev.target.closest('#aparencia, [data-painel="dados"]')) { agendar(); }
    });

    document.querySelectorAll('[data-titulo-exemplo]').forEach(function (b) {
        b.addEventListener('click', function () { campoTitulo.value = TITULOS[b.dataset.tituloExemplo]; agendar(); });
    });
    document.getElementById('sugerir-cores').addEventListener('click', sugerirCores);
    document.querySelectorAll('[data-baixar]').forEach(function (b) {
        b.addEventListener('click', function () { baixar(b.dataset.baixar, b); });
    });

    // A aba começa escondida: desenha quando ela fica visível e quando a janela muda de tamanho.
    var aba = raiz.closest('[data-painel]');
    new MutationObserver(function () { if (!aba.hidden) { agendar(); } }).observe(aba, { attributes: true, attributeFilter: ['hidden'] });
    window.addEventListener('resize', agendar);
    if (!campoTitulo.value) { campoTitulo.value = TITULOS.medio; }
    if (fotos.length && !campoFoto.value) { campoFoto.value = fotos[0]; }
    if (!aba.hidden) { agendar(); }

    window.Aparencia = { desenhar: desenhar };
})();
