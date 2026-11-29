# 04 — IA: o jornalista

## Provedores

O dono escolhe o provedor em Configurações e pode trocar quando quiser. Cada provedor tem chave e modelo próprios. Todos ficam atrás da mesma interface:

```php
interface Ia\Provedor {
    /** Retorna ['dados' => array (JSON já decodificado), 'tokens_entrada' => int, 'tokens_saida' => int] */
    public function gerarJson(string $sistema, string $usuario, array $esquemaJson, int $maxTokens): array;
}
```

| Provedor | Modelo padrão (editável) | Endpoint | Como forçar JSON |
|---|---|---|---|
| Anthropic | `claude-haiku-5-5` | `POST https://api.anthropic.com/v1/messages` (cabeçalhos `x-api-key` e `anthropic-version`) | Uma ferramenta `responder` com `input_schema` = esquema e `tool_choice` forçando essa ferramenta |
| OpenAI | `gpt-6-luna` | `POST https://api.openai.com/v1/responses` (cabeçalho `Authorization: Bearer`) | `text.format = {type: "json_schema", strict: true, schema}` |
| Gemini | `gemini-3.1-flash-lite` | `POST https://generativelanguage.googleapis.com/v1beta/models/{modelo}:generateContent` (cabeçalho `x-goog-api-key`) | `generationConfig.responseMimeType = "application/json"` + `responseSchema` |

> Na implementação, confira na documentação de cada provedor o formato atual de requisição e de resposta (campos de uso de tokens, nomes de parâmetros). Os nomes de modelo ficam editáveis no painel justamente porque mudam com frequência.

**Comportamento comum:**
- Timeout de 90 segundos.
- Em erro 429 ou 5xx, tenta de novo uma vez depois de 3 segundos.
- Se o JSON vier inválido, faz mais uma tentativa com a mensagem "Sua resposta anterior não era JSON válido conforme o esquema. Responda de novo apenas com o JSON."
- Toda chamada, com sucesso ou não, vira uma linha em `uso_ia`, com custo estimado por `ia_precos` (preço por milhão de tokens de entrada e de saída, editável em Configurações).
- **Teto mensal:** antes de cada chamada, soma o `custo_usd` do mês. Com 80% do teto, manda e-mail (uma vez). Com 100%, recusa a chamada e a Mesa mostra "Limite mensal de IA atingido. Aumente o limite em Configurações."
- **Botão "Testar conexão"** em Configurações: faz uma chamada mínima e mostra o modelo e o tempo de resposta.
- **Modo simulado** (`simular.ia`): `Ia\Simulado` monta respostas no formato certo a partir do próprio pedido (ou lê `testes/respostas/ia/{ficha|versoes}.json`, se existir). A Mesa mostra um aviso enquanto ele estiver ligado.

Implementação: `app/Ia/` tem `Provedor`, `Anthropic`, `OpenAi`, `Gemini`, `Simulado`, `Cliente` (teto, novas tentativas e `uso_ia`), `Esquemas`, `Jornalista` e `Verificador`. No Gemini, o esquema é convertido para o subconjunto OpenAPI (`nullable` em vez de `["string","null"]`).

## Tarefas

| Tarefa | Quando | Entrada | Saída |
|---|---|---|---|
| `extrair` | Ao clicar em "Gerar versões" numa pauta de fonte ou de link | Título, texto e legendas das fotos da fonte, mais a lista de editorias | Ficha de fatos (esquema A) |
| `redigir` | Logo depois de `extrair`, e em "Reescrever todas" | Ficha + dados dos portais marcados + tom | Versões (esquema B) |
| `ditar` | Pauta ditada | Texto ou ideia do dono + modo + portais + tom | Ficha (esquema A) e versões (esquema B) em sequência; no modo fiel a ficha é o próprio texto do dono |
| `refazer` | "Reescrever esta versão" | Ficha + portal + versão atual + títulos das outras versões | Uma versão (esquema B com 1 item) |

A ficha da extração fica guardada em `pautas.ficha` (JSON) e é reaproveitada em `refazer` e em "Reescrever todas", para não pagar a extração de novo.

## Tons de voz

Escolhidos por portal (`portais.tom_voz`), com possibilidade de troca em cada pauta (`pautas.tom`):

| Slug | Nome no painel | Como escreve |
|---|---|---|
| `informativo` | Informativo | Sóbrio, direto, frases completas, sem adjetivos de valor. É o padrão |
| `popular` | Popular | Próximo do leitor, palavras simples, frases curtas, pode falar "você". Sem gíria pesada |
| `plantao` | Plantão | Muito direto, frases curtas, o essencial primeiro. Para fatos em andamento |
| `comunitario` | Comunitário | Acolhedor, foco no impacto no bairro e nos moradores, cita localidades |
| `explicativo` | Explicativo | Explica contexto e consequências ("o que muda para você") |
| `leve` | Leve | Descontraído, para cultura, turismo, curiosidades e animais. **Nunca** usado em editoria sensível, mesmo que escolhido: a IA cai para `informativo` |

## Regras do jornalista

Estas regras entram no prompt de sistema e são o coração da qualidade.

**Fidelidade (pautas de fonte e de link):**
- Use apenas fatos da ficha. Não invente nem deduza nomes, idades, números, valores, datas, horários, endereços, causas, falas, desdobramentos ou reações.
- Atribua as informações à fonte oficial quando houver ("segundo a Polícia Militar", "de acordo com a prefeitura").
- Se um dado essencial não estiver na ficha, escreva sem ele. Nunca preencha com suposição.
- Não copie frases da fonte. Reescreva com palavras e estrutura próprias, mantendo os fatos.
- O texto vai direto para as redes. Nunca escreva frases sobre a própria falta de informação ("o texto disponível traz apenas o título", "não há detalhes"). Escreva só o que se sabe e, no modo desenvolver, marque o que falta com `[confirmar: ...]`.

**Pauta ditada:** os fatos são os que o dono escreveu.
- No modo `fiel`, apenas organize e reescreva.
- No modo `desenvolver`, você pode estruturar, dar contexto genérico e escrever de forma completa, mas qualquer dado específico que faltar vira `[confirmar: o que falta]`.

**Ética:**
- Presunção de inocência: "suspeito", "detido", "preso em flagrante", "acusado". Nunca "bandido", "marginal" ou "criminoso", a menos que haja condenação citada na fonte.
- Não identifique crianças e adolescentes envolvidos em crimes ou acidentes (ECA), nem por nome, nem por apelido, nem por parentesco que os identifique.
- Não descreva método de suicídio. Se a pauta tratar de suicídio, marque `sensivel = true` com o motivo e escreva com cuidado, sem detalhes.
- Tragédias e mortes: sóbrio, sem adjetivos dramáticos e sem detalhes de ferimentos.
- Política: equilíbrio. Não adjetive pessoas nem partidos e não tome partido.
- Não opine.

**Formato para redes:**
- **Título do card:** até 90 caracteres, informativo e específico (o quê + onde/quem), sem ponto final, sem emoji, sem caixa alta (o template cuida disso) e sem caça-clique enganoso.
- **Legenda:** é a matéria completa, porque a maioria dos portais não tem site.
  - 1º parágrafo: o fato principal (o quê, quem, onde, quando).
  - 2 a 4 parágrafos curtos com os detalhes, em ordem de importância.
  - Quando houver serviço, um bloco final com Quando, Onde, Quanto e Contato, uma linha cada.
  - Entre 500 e 1.300 caracteres (o Instagram aceita até 2.200).
  - Sem hashtags e sem links: o sistema acrescenta o link se o portal tiver site.
  - Sem emoji, a menos que as instruções do portal peçam.
  - Texto puro, sem HTML e sem Markdown (Instagram e Facebook mostram as tags como texto). O sistema limpa o título, a legenda e o primeiro comentário em três momentos: quando a IA devolve, quando a edição é salva e logo antes de publicar (`Texto::paraRede`).
  - Evite clichês ("confira", "vale lembrar", "não perca", "fique ligado").
- **Primeiro comentário:** uma pergunta aberta e curta (até 150 caracteres), ligada à notícia, que convide o leitor a opinar. Sem hashtag, sem induzir resposta. Em mortes e tragédias, troque a pergunta por um convite respeitoso ("Deixe aqui sua mensagem de apoio à família"). Em política, a pergunta deve ser neutra.

**Diferença entre portais (regra mais importante do `redigir`):**
- Cada versão tem um ângulo de entrada diferente (o fato, o impacto, o lugar, a pessoa, o serviço).
- Títulos começam com palavras diferentes e não repetem a mesma estrutura.
- Nenhuma frase igual entre versões, salvo nomes próprios, dados e o bloco de serviço.
- O tom de cada portal precisa ser perceptível.

## Esquemas JSON

### A — Ficha de fatos (`extrair`)

```json
{
  "editoria_slug": "cidade",
  "sensivel": false,
  "motivo_sensivel": null,
  "resumo": "Uma frase com o fato principal.",
  "fatos": ["fato 1", "fato 2"],
  "pessoas": [{"nome": "Fulano de Tal", "papel": "secretário de Obras"}],
  "lugares": ["Praça Getúlio Vargas", "Centro"],
  "datas_horarios": ["sábado (29), das 9h às 17h"],
  "numeros": [{"valor": "R$ 2,3 milhões", "contexto": "valor da obra"}],
  "citacoes": [{"autor": "Fulano de Tal", "texto": "fala exata da fonte"}],
  "servico": {"quando": null, "onde": null, "quanto": null, "contato": null},
  "termos_busca_imagem": ["banda X show"],
  "termos_banco_imagem": ["rock concert", "music festival"],
  "sugestao_descartar": null
}
```

`sugestao_descartar` traz um motivo quando a fonte é publicidade, aviso sem notícia, conteúdo velho ou duplicado. A Mesa mostra o motivo, mas a decisão é do dono.

### B — Versões (`redigir`, `ditar`, `refazer`)

```json
{
  "versoes": [
    {
      "portal_id": 3,
      "angulo": "impacto para moradores do Centro",
      "titulo_card": "…",
      "legenda": "…",
      "primeiro_comentario": "…",
      "titulo_site": "…",
      "corpo_site": "<p>…</p><p>…</p>",
      "slug": "feira-de-flores-praca-do-suspiro-sabado"
    }
  ]
}
```

- `titulo_site` e `corpo_site` só vêm para portais com `tem_site = 1`. O corpo é HTML só com `<p>`, `<h2>`, `<ul>`, `<li>`, `<strong>` e `<blockquote>`, e passa por uma lista branca no PHP antes de salvar.
- O `slug` é validado e normalizado no PHP (`slugificar`) e, se já existir no portal, recebe `-2`, `-3` e assim por diante.

## Montagem do prompt de `redigir`

**Sistema:** o texto da seção "Regras do jornalista" + "Você escreve para portais de notícias de {cidade}/{uf}. Data de hoje: {data por extenso}."

**Usuário:**
```
FICHA DE FATOS
{ficha em JSON}

EDITORIA: {nome} {"(SENSÍVEL: " + motivo + ")" se sensível}

PORTAIS (escreva uma versão para cada, na mesma ordem):
- portal_id: 3 | nome: Friburgo Agora | tom: popular | tem_site: não
  instruções do portal: {portais.instrucoes_ia}
- portal_id: 5 | nome: Serra em Foco | tom: informativo | tem_site: sim
  …

TÍTULOS JÁ USADOS (não repetir nem parafrasear de perto): {só nos lotes seguintes e em refazer}

ORIENTAÇÃO EXTRA DO EDITOR: {pautas.instrucoes, se houver}
```

## Verificador (PHP, sem IA)

Roda depois de toda geração e grava avisos em `versoes.alertas`:
1. **Números:** todo número, valor, porcentagem, horário e data nas versões precisa aparecer na ficha ou no texto da fonte (comparação normalizada: "R$ 2,3 milhões" ≈ "2,3 milhões"; "9h" ≈ "9:00"). Se não aparecer, gera o aviso "Número não encontrado na fonte: …".
2. **Nomes:** sequências de duas ou mais palavras com inicial maiúscula fora do começo de frase precisam aparecer na fonte. Se não aparecerem, gera o aviso "Nome não encontrado na fonte: …".
3. **Marcadores** `[confirmar: …]`: bloqueiam a aprovação.
4. **Vocabulário proibido** em editoria sensível ("bandido", "marginal", "meliante", "vagabundo"): gera aviso.
5. **Tamanho:** título acima de 90 caracteres ou legenda fora de 300 a 2.000 caracteres gera aviso.
6. **Repetição entre versões:** frases de 8 ou mais palavras iguais em duas versões geram aviso.

Nas pautas ditadas, as verificações 1 e 2 comparam com o texto do dono.

## Custo estimado

Por pauta com 10 portais, a ordem de grandeza é de 4 a 6 mil tokens de entrada e 5 a 7 mil de saída, somando extração e redação. O custo real aparece no dashboard (`09-monitoramento-e-alertas.md`).

## Buscas de foto em inglês

O acervo do Pixabay é marcado em inglês, e uma frase inteira em português traz fotos sem relação. Por isso:
- A ficha traz `termos_banco_imagem`: 2 ou 3 buscas curtas em inglês com o que aparece na foto, sem nomes próprios (Bolsa Atleta → `athlete training`, `runner track`). A foto ilustrativa automática usa essas buscas, uma por vez.
- No botão "Buscar fotos", o texto que o dono escreve em português passa por `Ia\TermosDeFoto::paraBanco`: uma chamada pequena (tarefa `termos_foto`, até 200 tokens de saída) que devolve as buscas em inglês. A resposta fica em `storage/cache/termos-foto-*.json`, então o mesmo texto não é pago duas vezes. A Mesa mostra "Busquei por: …".
- Sem IA (sem chave, teto atingido ou erro), a busca vai em português com as 3 palavras principais do texto.
