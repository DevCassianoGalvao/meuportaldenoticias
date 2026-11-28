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

Todos os templates usam **a mesma marcação**. Só o CSS muda. A função `montarCard(dados, portal, formato)` em `painel/assets/js/cards.js` gera:

```html
<div class="card card--{template} card--{feed|story}"
     style="--cor-primaria:#C8102E; --cor-secundaria:#14213D; --cor-texto:#FFFFFF;
            --fonte-titulo:'Anton'; --fonte-apoio:'Source Sans 3';
            --titulo-caixa:uppercase; --foto-foco:50% 40%;">
  <img class="card__foto" src="/uploads/pautas/12/foto-1.jpg" alt="">
  <div class="card__logo"><img src="/uploads/portais/3/logo.png" alt=""></div>
  <span class="card__editoria">Polícia</span>
  <h1 class="card__titulo">Homem é preso após perseguição na RJ-116</h1>
  <div class="card__rodape">
    <span class="card__perfil">@friburgoagora</span>
    <span class="card__data">28 nov 2026</span>
    <span class="card__chamada">Leia na legenda</span>
  </div>
</div>
```

- O card é sempre desenhado no tamanho real (1080 px de largura). Na tela, ele é reduzido com `transform: scale()` dentro de um contêiner.
- `--titulo-caixa` vem de `portais.titulo_caixa_alta` (`uppercase` ou `none`).
- `card__data` e `card__chamada` somem quando o portal desliga essas opções.
- **Pauta urgente:** o template `plantao` troca o texto da editoria por "Urgente". Os outros acrescentam a classe `card--urgente`, que pinta a tarja de vermelho.

## Os 5 templates

Arquivos em `painel/assets/templates/{slug}.css`. Cada um tem a regra para `.card--feed` e para `.card--story`.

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
Fundo `--cor-secundaria`. A foto fica numa "janela" no topo (margens de 48 px, 60% da altura) com filete de 6 px em `--cor-primaria`. Abaixo vem a editoria em `--cor-primaria` (texto, sem fundo) e o título em `--cor-texto`. Logo no canto inferior direito.

### 4. `manchete` — Manchete
Bloco de título no topo, em `--cor-primaria` (cerca de 42% da altura), com o título grande. A foto ocupa o resto. O logo fica numa pílula branca sobre a junção entre bloco e foto. Editoria pequena acima do título. Rodapé sobre a foto, com sombra para leitura.

### 5. `plantao` — Plantão
Barra superior em `--cor-primaria` com a editoria (ou "Urgente") e a data. Foto no meio. Embaixo, uma caixa branca sobreposta à foto com o título em `--cor-secundaria` (texto escuro) e borda esquerda grossa em `--cor-primaria`. Logo dentro da caixa.

**Stories:** mesma linguagem visual, com título 15–20% maior e os blocos reposicionados dentro da área segura.

## Título que cabe sempre

`ajustarTitulo(elemento)` em `cards.js` reduz o `font-size` por busca binária, entre o máximo e o mínimo do template, até o título caber na sua caixa (`scrollHeight <= clientHeight`). Os valores ficam em variáveis CSS do template (`--titulo-max`, `--titulo-min`).

Se o título não couber nem no tamanho mínimo, o card mostra a borda em alerta e a Mesa exibe "Título longo demais para este modelo. Encurte o título." A aprovação fica bloqueada.

## Tipografias

Fontes com licença aberta (OFL), hospedadas no próprio painel (`painel/assets/fontes/`, arquivos `.woff2` com o `OFL.txt` ao lado). Nada vem do Google Fonts por link externo: a conversão em imagem precisa das fontes na mesma origem.

**Título** (`portais.tipografia_titulo`):

| Slug | Fonte | Caráter |
|---|---|---|
| `anton` | Anton | Condensada, impacto de manchete popular |
| `bebas` | Bebas Neue | Condensada, só maiúsculas |
| `oswald` | Oswald 700 | Condensada, mais legível que Anton |
| `archivo-black` | Archivo Black | Larga e pesada |
| `montserrat` | Montserrat 800 | Geométrica, moderna |
| `poppins` | Poppins 700 | Geométrica, amigável |
| `barlow-condensed` | Barlow Condensed 700 | Condensada, técnica, boa em minúsculas |
| `roboto-condensed` | Roboto Condensed 700 | Neutra, jornalística |
| `bitter` | Bitter 800 | Serifa egípcia, jornal tradicional |
| `playfair` | Playfair Display 800 | Serifa elegante, para cultura e turismo |

**Apoio** (editoria, rodapé, chamada), em `portais.tipografia_apoio`: `source-sans` (Source Sans 3), `inter`, `roboto`, `barlow` e `open-sans`.

As fontes que não estiverem no repositório são baixadas do repositório oficial do Google Fonts (licença OFL) na fase 2 e versionadas junto com o código.

## Conversão em JPEG (no navegador)

Biblioteca: **html-to-image** (licença MIT), copiada em `painel/assets/vendor/html-to-image/` com a licença. Nada de CDN.

Na aprovação, `cards.js` faz, para cada versão e formato:
1. Monta o card fora da tela (`position: fixed; left: -99999px`) no tamanho real.
2. Espera `document.fonts.ready` e o `decode()` de todas as imagens.
3. Converte com `htmlToImage.toJpeg(no, { width: 1080, height: 1350 (ou 1920), pixelRatio: 1, quality: 0.92, cacheBust: true })`.
4. Envia por `fetch` (`FormData`: `versao_id`, `formato`, `arquivo`) para `painel/api/enviar-card.php`, com o cabeçalho `X-CSRF`.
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
- Escolha do template entre as 5 miniaturas, desenhadas ao vivo com o logo e as cores do portal.
- Três cores (`primária`, `secundária` e `texto`), com o botão "Sugerir cores do logo", que extrai as duas cores dominantes do logo num `<canvas>`.
- **Aviso de contraste:** se o texto sobre a cor primária ficar abaixo de 4,5:1 (WCAG), aparece "Texto pode ficar difícil de ler".
- Tipografia do título e de apoio (lista acima), caixa alta ligada ou desligada, texto da chamada e se mostra a data.
- Envio do logo (PNG com fundo transparente recomendado) e do logo negativo, opcional.
- Prévia lado a lado do feed e do Story, com uma notícia de exemplo de título editável e uma foto de exemplo trocável, para testar títulos curtos e longos.
