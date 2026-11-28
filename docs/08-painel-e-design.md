# 08 — Painel: telas e sistema visual

## Para quem e para quê

Um único editor que opera a rede inteira, quase sempre num computador, às vezes no celular. O trabalho principal é **olhar muitos cards rápido, corrigir o que precisa e aprovar**. O painel precisa fazer isso parecer uma mesa de edição, não um formulário.

## Conceito visual: a mesa de luz

Na fotografia e no jornalismo impresso, o editor escolhia fotos numa **mesa de luz**, olhando a **folha de contato** (todas as fotos de um filme lado a lado) e marcando as escolhidas com **lápis dermatográfico**. A Mesa do painel é isso:
- os cards de todos os portais ficam lado a lado sobre uma superfície clara e luminosa, como cópias fotográficas;
- aprovar um card é "marcá-lo": um traço de lápis contorna o card.

Esse é o **único elemento ousado** do painel. Todo o resto é silencioso, preciso e denso de informação.

## Plano de design

### Cores

| Nome | Hex | Uso |
|---|---|---|
| Vidro | `#E4E8EB` | Fundo geral do app |
| Luz | `#F9FAFB` | Superfície da mesa e dos painéis de trabalho |
| Grafite | `#1E252B` | Texto principal |
| Grafite claro | `#5A6670` | Texto secundário, rótulos |
| Filete | `#C7CED4` | Bordas e divisões |
| Lápis ciano | `#0A7EA8` | Ação principal, seleção, marcação de aprovado e status "agendado" |

Estados (sempre com ícone e texto, nunca só cor):

| Estado | Hex |
|---|---|
| Publicado | `#2D7A4E` |
| Aguardando você | `#A96500` |
| Erro | `#BE3A2F` |

Todos os pares texto/fundo usados devem passar no contraste AA (4,5:1 para texto normal).

### Tipografia

- **Bitter** (serifa egípcia, 600–700): só para **conteúdo jornalístico**, ou seja, títulos de pautas e versões nas listas e no editor. A notícia aparece com cara de notícia.
- **Source Sans 3** (400, 600): toda a interface (navegação, botões, formulários, tabelas). Números em tabelas com `font-variant-numeric: tabular-nums`.

**Escala**, com base 16 px e razão de 1,25: 12.8 · 16 · 20 · 25 · 31.25. Entrelinha 1,5 no texto corrido e 1,2 nos títulos. Linhas de texto com no máximo 72 caracteres. Rótulos em caixa normal (frase), nunca em caixa alta espaçada.

### Layout

```
┌────────────┬──────────────────────────────────────────────────────────────┐
│ Rede       │ Mesa                                   [Escrever pauta] [Colar link] │
│            ├────────────────────┬─────────────────────────────────────────┤
│ Mesa    12 │ Pautas novas       │ Prefeitura anuncia recapeamento em 12   │
│ Agenda     │ ───────────────    │ bairros   (Bitter)                       │
│ Portais    │ ▸ Título da pauta  │ Fonte · editoria · há 12 min             │
│ Fontes     │   fonte, há 4 min  │ [texto original recolhível] [fotos]      │
│ Monitorar  │   Título da pauta  │ Portais: ☑ A ☑ B ☐ C …   Tom: [padrão ▾] │
│ Ajustes    │   …                │ ┌──────┐┌──────┐┌──────┐┌──────┐┌──────┐ │
│            │                    │ │ card ││ card ││ card ││ card ││ card │ │  ← folha de contato
│            │                    │ │  A   ││  B   ││  C   ││  D   ││  E   │ │     (mesa de luz)
│ ─────────  │                    │ └──────┘└──────┘└──────┘└──────┘└──────┘ │
│ 2 alertas  │                    │ [Aprovar e agendar 10]  [Postar agora]   │
└────────────┴────────────────────┴─────────────────────────────────────────┘
```

- Navegação lateral estreita (220 px) com contadores úteis (pautas novas, alertas abertos).
- Mesa em dois painéis: fila (360 px) e pauta aberta.
- A folha de contato é uma grade de cards em 4:5. As colunas se ajustam à largura, com mínimo de 2 e máximo de 5. Clicar num card abre o editor da versão numa gaveta à direita, sem perder a grade de vista.
- Conteúdo alinhado à esquerda. Nada centralizado, exceto estados vazios.
- **Celular:** a navegação vira uma barra inferior. A Mesa vira lista e depois detalhe, e a folha de contato fica com 2 colunas.

### Princípios

1. **A notícia é o protagonista.** O que é da notícia usa Bitter; o que é da ferramenta usa Source Sans.
2. **Estrutura com significado.** Bordas e divisões separam coisas diferentes. Nada de caixas decorativas. Numeração só onde há sequência real (horários da agenda).
3. **Densidade calma.** Muita informação por tela, com espaçamento regular (base de 4 px: 4, 8, 12, 16, 24, 32).
4. **Raio com hierarquia:**
   - 2 px nos cards (são "cópias fotográficas");
   - 4 px em campos e botões;
   - 8 px nos painéis;
   - pílula só nas etiquetas de estado.
5. **Sombra só nas cópias sobre a mesa:** `0 1px 0 rgb(30 37 43 / .06), 0 8px 18px -10px rgb(30 37 43 / .35)`. Os painéis usam borda, não sombra.
6. **Um só momento de movimento:** ao aprovar, um traço de lápis ciano é desenhado em volta de cada card aprovado (SVG, `stroke-dashoffset`, 420 ms, com 40 ms de atraso entre cards). Com `prefers-reduced-motion`, o contorno aparece sem animação. O resto da interface só se move em resposta direta a uma ação (abrir gaveta, expandir texto).

### Revisão do plano contra o óbvio

- **Descartado:** tema escuro de "redação de TV" com um acento neon. É o visual padrão de painel gerado.
- **Descartado:** layout de jornal com filetes finos e colunas densas. Combina com o assunto, mas é o clichê mais óbvio para notícia. A referência ao jornalismo ficou no gesto (mesa de luz, folha de contato, lápis), e não na diagramação.
- **Descartado:** dashboard com fileira de "cartões de KPI" iguais, número grande e gradiente. O Monitoramento usa um **placar por portal** (tabela com minigráficos), que responde melhor à pergunta real: "qual portal está indo bem e qual tem problema?".
- **Descartado:** azul-SaaS como cor de ação. O ciano vem do "azul que não fotografa" e dos lápis de marcação de prova. Fica perto do vocabulário do ofício e longe do padrão.
- **Evitar em todo o painel:**
  - rótulos em caixa alta espaçada;
  - "eyebrows" acima de títulos;
  - metadados unidos por "·" (use vírgula ou quebra);
  - setas "→" em botões;
  - fonte monoespaçada em rótulos;
  - cartões iguais com a mesma sombra.

  (O "·" do esboço acima é só ilustração do wireframe.)

## Vocabulário

As ações têm o mesmo nome do começo ao fim do fluxo.

| Ação | Botão | Confirmação |
|---|---|---|
| Criar versões com IA | Gerar versões | "10 versões geradas" |
| Aprovar | Aprovar e agendar | "Agendado: 10 portais, das 14h05 às 16h20" |
| Urgente | Postar agora | "Saindo agora: 10 portais nos próximos 25 minutos" |
| Refazer | Reescrever esta versão / Reescrever todas | "Versão reescrita" |
| Jogar fora | Descartar pauta | "Pauta descartada" (com "Desfazer" por 8 s) |
| Contas | Conectar com Facebook | "Conectado: 10 Páginas encontradas" |
| Portal | Duplicar portal / Arquivar portal / Excluir portal | "Portal duplicado", "Portal arquivado", "Portal excluído" |

**Erros** dizem o que aconteceu e como resolver, sem pedir desculpas. Exemplo: "O Instagram do Serra em Foco recusou o post: a conexão expirou. Reconecte em Portais › Serra em Foco › Redes."

**Estados vazios** convidam à ação. Exemplo: "Nenhuma pauta nova. A próxima coleta é às 14h35, ou escreva uma pauta agora."

## Telas

1. **Entrar:** e-mail e senha, numa caixa centralizada sobre o fundo Vidro. Mensagem de bloqueio temporário depois de 5 tentativas.
2. **Mesa** (tela inicial):
   - **Fila:** abas Novas, Em revisão, Agendadas (pautas aprovadas, até tudo sair) e Com erro, mais filtro por editoria e fonte. Cada item mostra o título (Bitter), a fonte, o tempo, o aviso "parece repetida" e a etiqueta "sensível".
   - **Pauta aberta:**
     - original recolhível;
     - fotos encontradas;
     - portais pré-marcados (com o motivo ao passar o mouse, ex.: "pela fonte Prefeitura");
     - tom e editoria;
     - "Gerar versões".
   - **Com versões geradas:** folha de contato, gaveta do editor da versão (ver `03-fluxo-editorial.md`, seção 4), "Aprovar e agendar" e "Postar agora", mais a prévia do agendamento.
   - **Escrever pauta:** texto grande, modo (Fiel / Desenvolver), editoria, portais, tom, fotos e urgente.
   - **Colar link:** campo de URL que leva à pauta aberta.
   - **Atalhos:** `J`/`K` para a pauta seguinte e a anterior, `Esc` para fechar a gaveta.
3. **Agenda:** linha do tempo por dia, uma faixa por portal, com os posts nos horários (agendados, publicados e com erro). Clicar num post mostra o card, a legenda, os links e as ações "Mudar horário", "Cancelar" e "Tentar de novo".
4. **Portais:**
   - **Lista:** logo, nome, @, chips de redes e site, estado da conexão, posts de hoje e ações. Filtro Ativos / Arquivados.
   - **Novo e Editar**, em abas:
     - Dados: nome, cidade, descrição.
     - Aparência: `05-cards-e-templates.md`.
     - Fontes: endereços colados (um por linha), palavras exigidas por fonte, "Testar fonte" e "Tirar deste portal". Ver `07-fontes-e-coleta.md`.
     - Redes: conexão, redes ligadas e primeiro comentário.
     - Agenda: posts por dia, janela de horário e intervalo.
     - Redação: tom, instruções e assinatura.
     - Site: liga/desliga, domínio, slogan, AdSense e páginas.
   - **Duplicar:** pede só o novo nome. Copia tudo menos o logo, a conexão com a Meta e o domínio, e abre a edição.
   - **Arquivar:** confirmação simples. Para coletas e publicações e cancela a fila do portal.
   - **Excluir:** só para portal arquivado. Pede para digitar o nome do portal e explica: "Apaga o portal, as versões, os cards e as métricas deste sistema. Os posts que já estão no Instagram e no Facebook continuam lá."
5. **Fontes:** todas as fontes da rede, com estado (última coleta, erros seguidos), portais ligados, "Testar fonte", "Coletar agora", "Editar" (seletores, editoria sugerida, intervalo e palavras de bloqueio), "Pausar" e "Adicionar fontes". Fontes com 5 erros seguidos aparecem em destaque no topo.
6. **Monitorar:** `09-monitoramento-e-alertas.md`.
7. **Ajustes** (Configurações):
   - IA: provedor, modelos, chaves, preços, teto mensal e testar.
   - Meta: ID e segredo do app, conectar, versão da API e URL pública com teste.
   - E-mail: chave do Brevo, remetente, destino, testar e resumo diário.
   - Busca de imagens.
   - Editorias.
   - Senha.
   - Registro (logs com filtros).

8. **Conectar redes** (`?p=conectar`): o assistente de conexão com a Meta, descrito em `06-meta-instagram-facebook.md`. Os seis passos são uma sequência real, por isso são numerados. Cada passo é um bloco com o número, o título, o estado (etiqueta com ícone e texto) e o conteúdo, que recolhe quando o passo está Feito.
9. **Ajuda** (`?p=ajuda`): a central de ajuda.
   - Item "Ajuda" na navegação, por último. Ele abre o tópico da tela em que o dono está (na Agenda, abre "Agenda e horários"). No celular, o item fica na barra inferior com o rótulo curto "Ajuda".
   - Duas colunas: à esquerda, o campo "Buscar na ajuda" e a lista de tópicos; à direita, o tópico aberto. No celular, a lista vira um seletor no topo.
   - A busca filtra os tópicos pelo texto inteiro, sem diferenciar acentos, e mostra quantos tópicos têm a palavra.
   - Os textos ficam em `ajuda/NN-slug.md`, fora da raiz pública, num Markdown pequeno (títulos `##` e `###`, parágrafos, listas, `**negrito**`, `` `código` ``, `> dica` e links). Links `tela:mesa` levam à tela do painel e `ajuda:slug` a outro tópico. Tudo passa por `e()` antes de virar HTML (`app/Ajuda.php`).
   - Os textos explicam para que serve cada coisa e o passo a passo, com as palavras dos botões entre aspas, iguais às da tela. Mesmo vocabulário desta seção.
   - Telas com conceitos difíceis têm também um link "Como funciona" que abre o trecho certo: Aparência, seletores da fonte, Meta e Site.

## Qualidade mínima

- Funciona em telas a partir de 360 px.
- Foco visível em tudo (contorno de 2 px em Lápis ciano, deslocado 2 px).
- Navegável por teclado.
- `prefers-reduced-motion` respeitado.
- Rótulos ligados aos campos.
- Mensagens de erro ao lado do campo e também resumidas no topo do formulário.
- Fontes do painel hospedadas localmente (Bitter e Source Sans 3, OFL), com `font-display: swap`.
- CSS em `painel/assets/css/` organizado em `base.css` (variáveis, tipografia, reset), `componentes.css` e um arquivo por tela quando necessário. Classes no padrão `bloco__elemento--variacao`. Evitar seletores de tipo dentro de componentes, para não haver conflito de especificidade.
