# 05 — Cards e templates

## Princípio

O card é **HTML/CSS** montado pelo painel com os dados da versão (foto, título, editoria, logo, @, data, chamada) e o visual do portal (template, cores, tipografias). O navegador do dono converte esse HTML em JPEG na hora da aprovação e envia ao servidor. O servidor nunca desenha cards.

Por que funciona bem aqui:
- O dono aprova tudo, então sempre há um navegador aberto no momento certo.
- O que aparece na Mesa é exatamente o que vai ao ar.
- A hospedagem compartilhada não precisa de navegador headless nem de serviço pago.

## Formatos

| Formato | Tamanho | Uso |
|---|---|---|
| Feed | 1080 × 1350 (4:5, retrato) | Instagram feed e Facebook |
| Story | 1080 × 1920 (9:16) | Instagram Stories |

**Margens de segurança:**
- **Feed:** texto e logo a pelo menos 64 px das bordas laterais. A grade do perfil do Instagram corta um pouco das laterais.
- **Story:** nada essencial nos 250 px de cima nem nos 340 px de baixo, onde ficam o nome do perfil e a caixa de resposta.

## Estrutura HTML comum

Todos os templates usam **a mesma marcação**. Só o CSS muda, com `display: grid` no `.card`: cada modelo posiciona as quatro partes em linhas da grade e sobrepõe a foto onde precisa. A função `Cards.montar(visual, dados, formato)` em `painel/assets/js/cards.js` gera:

```html
<div class="card card--{template} card--{feed|story} [card--urgente] [card--com-logo] [card--centro]"
     style="--cor-primaria:#C8102E; --cor-secundaria:#14213D; --cor-texto:#FFFFFF;
            --sobre-secundaria:#FFFFFF; --tinta:#14213D; --cor-primaria-legivel:…; --cor-primaria-sobre-branco:…;
            --fonte-titulo:'Card Anton'; --fonte-apoio:'Card Source Sans';
            --titulo-caixa:uppercase; --foto-foco:50% 40%;">
  <div class="card__midia"><img class="card__foto" src="/uploads/pautas/12/foto-1.jpg" alt=""></div>
  <div class="card__logo"><img src="/uploads/portais/3/logo.png" alt=""></div>
  <div class="card__bloco">
    <span class="card__editoria">Polícia</span>
    <div class="card__caixa-titulo"><h1 class="card__titulo">Homem é preso após perseguição na RJ-116</h1></div>
  </div>
  <div class="card__rodape">
    <span class="card__perfil">@friburgoagora</span>
    <span class="card__data">28 nov 2026</span>
    <span class="card__chamada">Leia na legenda</span>
  </div>
  <!-- só no Story, só na prévia (fora do JPEG): -->
  <div class="card__seguranca card__seguranca--topo"></div><div class="card__seguranca card__seguranca--base"></div>
</div>
```

- O card é sempre desenhado no tamanho real (1080 px de largura). Na tela, ele é reduzido com `transform: scale()` dentro de um contêiner.
- **Cores calculadas pelo JavaScript**, para o texto continuar legível com qualquer combinação que o dono escolher:
  - `--sobre-secundaria` é branco ou quase preto, o que contrastar mais com a cor de apoio;
  - `--tinta` é a cor de apoio, se ela for escura o bastante para texto sobre branco, ou grafite;
  - `--cor-primaria-legivel` e `--cor-primaria-sobre-branco` trocam a cor principal por uma legível quando o contraste dela fica abaixo de 3:1.
- `--titulo-caixa` vem de `portais.titulo_caixa_alta` (`uppercase` ou `none`).
- `card__data` e `card__chamada` só existem quando o portal liga essas opções.
- **Urgente:** em todos os modelos, a tarja da editoria vira "Urgente", em vermelho (`#D0161C`).
- **Logo:** com logo (comum ou negativo), o card mostra só o logo, sem moldura, com uma sombra leve para ler sobre qualquer foto (`card--com-logo`). Se existir o **logo negativo** (versão clara), os cards usam ele no lugar do comum. **Sem logo**, ou com o logo quebrado, a pílula branca mostra o nome do portal. O botão "Remover logo" da aba Aparência apaga o arquivo e o card volta a mostrar o nome. Imagem que não carrega é retirada do card antes da conversão, senão o JPEG falha.
- **Modelo do Story:** `portais.template_story` (vazio = o mesmo do feed). O Story é desenhado com esse modelo; o feed segue `portais.template`.
- **Alinhamento:** `portais.alinhamento_card` é `esquerda` (padrão) ou `centro` (`card--centro`). Vale para título, tarja da editoria e rodapé; o logo fica onde o modelo o põe. O `.card` define `text-align: left` para não herdar o alinhamento da tela onde aparece.
- **Sem logo**, ou com o logo quebrado: a pílula mostra o nome do portal. Imagem que não carrega é retirada do card antes da conversão, senão o JPEG falha.

## Os 5 templates

Arquivos em `painel/assets/templates/base.css` (comum a todos) e `painel/assets/templates/{slug}.css`. Cada modelo define `--titulo-max`, `--titulo-min` e `--titulo-altura` (em px) para o feed e para o Story.

### 1. `faixa` — Faixa
```
┌──────────────────────┐
│ [logo]               │
│                      │
│        FOTO          │
│     (100% fundo)     │
│ ┌────────┐           │
│ │EDITORIA│ (secund.) │
│ ├────────┴─────────┐ │
│ │ TÍTULO EM 2 A 4  │ │  faixa sólida cor-primaria,
│ │ LINHAS           │ │  texto cor-texto
│ │ @perfil · data   │ │
│ └──────────────────┘ │
└──────────────────────┘
```
Foto em tela cheia. Faixa sólida embaixo ocupando a largura toda (de 30% a 38% da altura, conforme o título). Tarja da editoria encostada no topo da faixa. Logo no canto superior esquerdo, sobre uma pílula branca semitransparente.

### 2. `degrade` — Degradê
Foto em tela cheia, com degradê de `--cor-secundaria` (opaca embaixo) até transparente a 55% da altura. Título grande em `--cor-texto` sobre o degradê. Editoria como etiqueta `--cor-primaria` acima do título. Logo centralizado no topo. Rodapé com @ e data em linha fina.

### 3. `moldura` — Moldura
Fundo `--cor-secundaria`. A foto fica numa "janela" no topo (margens de 48 px, 780 px de altura no feed) com filete de 6 px em `--cor-primaria`. Abaixo vem a editoria em `--cor-primaria-legivel` (texto, sem fundo) e o título em `--sobre-secundaria`. Logo no canto inferior direito. No feed, a chamada não aparece, para não brigar com o logo.

### 4. `manchete` — Manchete
Bloco de título no topo, em `--cor-primaria` (cerca de 42% da altura), com o título grande. A foto ocupa o resto. O logo fica numa pílula branca sobre a junção entre bloco e foto. Editoria pequena acima do título. Rodapé sobre a foto, com sombra para leitura.

### 5. `plantao` — Plantão
Barra superior em `--cor-primaria` com o @, a data e a chamada. Foto ocupando o resto, com o logo no canto superior esquerdo. Embaixo, uma caixa branca sobreposta à foto com a editoria (ou "Urgente") e o título em `--tinta` (texto escuro), com borda esquerda grossa em `--cor-primaria`.

**Stories:** mesma linguagem visual, com título 15–20% maior e os blocos reposicionados dentro da área segura.

## Título que cabe sempre

`ajustarTitulo(elemento)` em `cards.js` reduz o `font-size` por busca binária, entre o máximo e o mínimo do template, até o título caber na sua caixa (`scrollHeight <= clientHeight`). Os valores ficam em variáveis CSS do template (`--titulo-max`, `--titulo-min` e `--titulo-altura`). A função espera as fontes carregarem antes de medir (`Cards.preparar`).

Se o título não couber nem no tamanho mínimo, o card mostra a borda em alerta e a Mesa exibe "Título longo demais para este modelo. Encurte o título." A aprovação fica bloqueada.

## Tipografias

Fontes com licença aberta (OFL), hospedadas no próprio painel em `painel/assets/fontes/cards/`, com as licenças ao lado. Nada vem do Google Fonts por link externo, porque a conversão em imagem precisa das fontes na mesma origem.

Os arquivos são gerados por `ferramentas/gerar_fontes.py` (fontTools), uma ferramenta só de desenvolvimento:
- fixa o peso e a largura das fontes variáveis;
- corta para os caracteres latinos usados em português;
- salva em WOFF (de 10 a 29 KB cada, 476 KB no total).

As famílias ficam registradas em `painel/assets/css/cards-fontes.css` com o prefixo "Card", para não se misturarem com as fontes do painel. O catálogo fica em `app/Cards.php`.

**Título** (`portais.tipografia_titulo`):

| Slug | Fonte | Caráter |
|---|---|---|
| `anton` | Anton | Condensada, impacto de manchete popular (padrão) |
| `roboto-condensed` | Roboto Condensed 700 | Condensada e neutra |
| `open-sans-condensed` | Open Sans Condensed 800 | Condensada e muito legível |
| `archivo-black` | Archivo Black | Larga e pesada |
| `montserrat` | Montserrat 800 | Geométrica, moderna |
| `poppins` | Poppins 700 | Geométrica, amigável |
| `fira-sans` | Fira Sans Black | Forte, com cara de jornal |
| `inter` | Inter Black | Neutra e pesada |
| `bitter` | Bitter 800 | Serifa egípcia, jornal tradicional |
| `lora` | Lora 700 | Serifa elegante, para cultura e turismo |

> Mudança em relação ao plano inicial: Bebas Neue, Oswald, Barlow Condensed e Playfair Display não estavam disponíveis no ambiente de construção. Foram trocadas por Roboto Condensed, Open Sans Condensed, Fira Sans Black e Lora, que cobrem os mesmos estilos. Para acrescentar uma fonte depois: incluir no `gerar_fontes.py`, rodar, registrar em `cards-fontes.css` e em `Cards::FONTES_TITULO`.

**Apoio** (editoria, rodapé, chamada), em `portais.tipografia_apoio`: `source-sans` (Source Sans 3, padrão), `inter`, `roboto`, `open-sans` e `fira-sans`, cada uma com os pesos 400 e 700.

## Conversão em JPEG (no navegador)

Biblioteca: **html-to-image** 1.11.13 (licença MIT), copiada em `painel/assets/vendor/html-to-image/` com a licença. Nada de CDN.

Na aprovação, `cards.js` faz, para cada versão e formato:
1. Monta o card fora da tela (`position: fixed; left: -99999px`) no tamanho real.
2. Espera `document.fonts.ready` e o `decode()` de todas as imagens.
3. Converte com `htmlToImage.toCanvas(card, { width, height, canvasWidth, canvasHeight, pixelRatio: 1, style: { transform: 'none' } })` e depois `canvas.toBlob(…, 'image/jpeg', 0.92)` (`Cards.gerarJpeg`).
   - Não use `toJpeg`: ele devolve uma `data:` URL, e a CSP do painel bloqueia `fetch` de `data:`.
   - Não use o `toBlob` da biblioteca: ele ignora o tipo pedido e gera PNG.
   - Não passe `backgroundColor`: a biblioteca aplica essa cor por cima do fundo do card.
4. Envia por `fetch` (`FormData`: `versao_id`, `formato`, `arquivo`) para `painel/api/enviar-card.php`, com o cabeçalho `X-CSRF` (`Cards.enviar`).
5. Mostra o progresso ("Preparando cards 7 de 20…") e, se algum falhar, tenta mais uma vez antes de mostrar o erro.

**Requisito:** todas as imagens do card (foto e logo) precisam vir do próprio domínio do painel. Por isso, fotos da internet são sempre baixadas para `uploads/` antes de entrar na versão.

**O servidor (`enviar-card.php`):**
- confere login, CSRF, se a versão existe e se está em `aprovada`;
- confere se o arquivo é JPEG válido, nas dimensões exatas e com até 8 MB;
- redesenha o arquivo com o GD (JPEG, qualidade 90) e salva em `uploads/portais/{portal_id}/cards/{versao_id}-{formato}-{aleatorio}.jpg`;
- grava `versoes.card_feed` ou `versoes.card_story`;
- quando os dois cards exigidos pelas redes do portal estiverem salvos, a versão segue para o agendamento (`03-fluxo-editorial.md`, seção 6).

**Navegador recomendado:** Chrome ou Edge atualizados. O Safari tem limitações com `foreignObject`, a técnica usada pela biblioteca. Se o painel detectar Safari, mostra um aviso na Mesa.

## Tela de aparência do portal

Em Portais › Editar › **Aparência**:
- Escolha do template entre as 5 miniaturas, desenhadas ao vivo com o logo e as cores do portal; modelo do Story ("O mesmo do feed" ou outro) e alinhamento do texto (à esquerda ou centralizado).
- Três cores (`primária`, `secundária` e `texto`), com o botão "Sugerir cores do logo", que extrai as duas cores dominantes do logo num `<canvas>`.
- **Aviso de contraste:** se o texto sobre a cor primária ficar abaixo de 4,5:1 (WCAG), aparece "Texto pode ficar difícil de ler".
- Tipografia do título e de apoio (lista acima), caixa alta ligada ou desligada, texto da chamada e se mostra a data.
- Envio do logo (PNG com fundo transparente recomendado) e do logo negativo, opcional, cada um com botão "Remover".
- Prévia lado a lado do feed e do Story, com:
  - título de teste editável e os atalhos Curto, Médio e Longo;
  - duas fotos de exemplo (paisagens desenhadas por código, sem direitos de terceiros) ou uma foto do computador;
  - editoria de teste e a opção "Como urgente";
  - as áreas cobertas do Story destacadas.
- Botão "Baixar em JPEG" para feed e Story.
- A prévia muda na hora, mas só fica valendo depois de salvar o portal. Cores e logo saíram da aba Dados e ficam todos em Aparência.
