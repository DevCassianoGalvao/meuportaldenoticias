# 07 — Fontes, coleta, fotos e editorias

## Cadastro de fontes (na criação do portal)

Em Portais › Novo/Editar › **Fontes**, o dono cola URLs, uma por linha. Para cada URL, o sistema faz o seguinte:
1. Normaliza a URL e procura em `fontes`. Se já existir, só cria a ligação em `portal_fonte`.
2. Se for nova, baixa a URL e **detecta o tipo**:
   - **RSS ou Atom:** o conteúdo XML tem `<rss>` ou `<feed>`, e a fonte vira `tipo = rss`.
   - **HTML com feed declarado:** se a página tem `<link rel="alternate" type="application/rss+xml">`, o sistema usa esse feed e grava `tipo = rss`.
   - **HTML sem feed:** a fonte vira `tipo = html`. Os seletores vêm vazios, e o sistema tenta o padrão (links dentro de `article`, `h2` e `h3` que apontam para o mesmo domínio).
   - Em sites WordPress sem feed declarado, o sistema ainda tenta `/feed/` uma vez.
   - A criação lê até 5 endereços por vez (cada um leva alguns segundos). Endereço sem `http://` ganha `https://`.
3. O botão **"Testar fonte"** (na aba Fontes do portal, na tela Fontes e na página da fonte) mostra os 10 itens que seriam coletados (título, link e data). Se o resultado estiver errado numa fonte HTML, o dono ajusta os seletores (`seletor_item`, `seletor_link`, `seletor_titulo`) na página da fonte (Fontes › Editar) e testa com os valores digitados, antes de salvar.
4. Campos opcionais por ligação: `palavras_exigidas` (ver `03-fluxo-editorial.md`, seção 2). Por fonte: editoria sugerida, intervalo e palavras de bloqueio.

**Seletores aceitos** (convertidos em XPath pelo `Extrator`): `tag`, `.classe`, `#id`, `tag.classe`, descendência com espaço (`div.lista a`) e `[atributo]`. É um subconjunto pequeno e suficiente, sem biblioteca externa.

**Duplicar portal** copia todas as ligações de fontes.

## Coleta (`cron/coletar.php` + `Coletor`)

A cada execução:
1. Seleciona até 8 fontes ativas, **com pelo menos um portal ativo ligado**, cuja `ultima_coleta` seja anterior a `agora - intervalo_min`, das mais atrasadas para as mais recentes (as que nunca coletaram vão primeiro). O botão "Coletar agora" ignora o intervalo e a ligação com portais.
2. Baixa a lista (RSS ou HTML) e, para cada item ainda não visto (`hash_url` não existe em `pautas`), aplica estes filtros:
   - descarta itens com data de publicação de mais de 48 horas;
   - na **primeira coleta** de uma fonte nova (enquanto `ultimo_sucesso` for nulo), pega só os 5 itens mais recentes, para não inundar a Mesa. Os outros viram "vistos" (ver abaixo) e nunca aparecem depois;
   - descarta se o título contiver alguma `palavras_bloqueio`.
   - Fontes HTML costumam não ter data na lista. Nesse caso a data é conferida depois de abrir a matéria, e uma matéria com mais de 48 horas também vira "vista".
3. Para cada item aprovado (até 10 por execução), abre a página da matéria com o `Extrator`, cria a pauta (`origem = fonte`, `status = nova`), baixa as fotos e calcula os portais pré-marcados.
4. Em sucesso, grava `ultimo_sucesso` e zera `erros_seguidos`. Em erro, incrementa `erros_seguidos` e grava `ultimo_erro`. Com 5 erros seguidos, alerta.

**Itens "vistos":** o que a coleta decide ignorar (antigo, bloqueado, repetido sob outro endereço ou fora do limite da primeira coleta) é gravado em `pautas` com `status = descartada`, o motivo em `erro` e sem `titulo_normalizado`. Assim o mesmo endereço nunca é olhado de novo e não entra na comparação de títulos. A Mesa não mostra essas linhas.

**Matéria que não abre:** a coleta tenta de novo nas execuções seguintes. Na terceira falha seguida a matéria vira "vista" e o motivo vai para os registros. Se **todas** as matérias tentadas numa execução falham, a fonte recebe um erro (a lista abriu, mas as páginas não).

**Título da pauta:** em fonte RSS vale o título do feed (já vem limpo). Em fonte HTML vale o título da própria matéria (JSON-LD, `og:title`, `h1`, `<title>`), porque o texto do link na lista costuma trazer data e categoria.

**Texto curto:** se a página rende menos de 80 caracteres, a coleta usa o conteúdo completo do feed (`content:encoded`) ou o resumo, quando eles tiverem 80 caracteres ou mais. Senão, conta como falha.

**Boa educação com os sites:**
- intervalo mínimo de 10 minutos por fonte;
- no máximo 1 requisição por segundo ao mesmo domínio;
- user-agent identificado;
- timeout de 20 segundos (o cron o reduz perto dos 45 segundos de limite);
- intervalo mínimo de 10 minutos por fonte, validado ao salvar.

**Segurança das requisições (`Http`):** só `http` e `https`, portas 80 e 443, sem usuário e senha na URL. Cada endereço, e cada redirecionamento (até 5), tem o IP conferido: faixas privadas, loopback, link local (169.254.x, que inclui o endereço de metadados de nuvem), 100.64.0.0/10 e IPv6 local são recusados. O IP conferido é fixado na conexão (`CURLOPT_RESOLVE`), para o DNS não trocar de resposta no meio. Páginas têm limite de 5 MB e imagens de 12 MB.

**Modo simulado:** com `'simular' => ['http' => true]`, `Http` não vai à internet. Ele lê `testes/respostas/http/indice.json`, que liga cada URL a um arquivo gravado (ou a uma mensagem de erro). A pasta traz um exemplo. Para testes numa máquina com servidor local, `'http_permitir_local' => true` libera localhost e outras portas; **nunca** ligue isso na hospedagem.

## Extração de uma matéria (`Extrator`)

Entrada: uma URL. Saída: `{titulo, resumo, texto, data, imagens[]}`. Busca nesta ordem e para no primeiro que der resultado:

1. **JSON-LD** (`<script type="application/ld+json">`) do tipo `NewsArticle`, `Article` ou `ReportageNewsArticle`: `headline`, `description`, `articleBody`, `datePublished` e `image`.
2. **Metatags:** `og:title`, `og:description`, `og:image`, `article:published_time`, `twitter:image`.
3. **Corpo do texto:** o primeiro que existir entre `[itemprop=articleBody]`, `article`, `.entry-content`, `.post-content`, `.noticia`, `.materia`, `.conteudo`, `main`. Se nenhum existir, usa o bloco com mais texto em `<p>`. Remove `script`, `style`, `nav`, `aside`, `footer`, `form`, blocos de compartilhamento e "leia também".
4. **Título:** `h1` e, por último, `<title>` (sem o " | Nome do Site").

**Detalhes:**
- **Codificação:** respeita o `charset` da página e converte para UTF-8 com `mb_convert_encoding`.
- **Texto:** parágrafos separados por linha em branco, entidades HTML decodificadas, espaços normalizados, limite de 20 mil caracteres.
- **Imagens:** primeiro as `<img>` da matéria, na ordem da página, numa área que vai do título (`h1`) até o fim do corpo, porque a foto de abertura costuma ficar entre os dois. Pula `header`, `footer`, `nav`, `aside`, formulários e blocos de "leia também", colunistas e publicidade. Para cada uma pega o maior arquivo disponível (link em volta da miniatura, `data-orig-file`/`data-large-file`, o maior item do `srcset`, `<picture><source>`, `data-src` e afins). Depois entram as imagens que o site declara como principal (JSON-LD, `og:image`, `twitter:image`), que só são descartadas pelo nome do arquivo (logo, ícone, favicon, `default`…), porque a pasta costuma se chamar `facebook_thumb` ou `share`. A mesma foto em outro tamanho ou recorte (`-300x200`, `_0`, `-scaled`, pasta de estilo) conta uma vez só, e fica a da matéria.
- **Crédito da foto:** procura em `data-credit`, `figcaption` e elementos de legenda ou crédito do bloco da foto, `title`, `alt`, na linha logo depois da foto e, nas declaradas, em `creditText`/`author`/`copyrightHolder` do JSON-LD. Reconhece "Foto: …", "Fotos: …", "Crédito: …", "Foto por …", "(Divulgação)", "Divulgação/PMNF", "Reprodução/…" e "Nome/Órgão". Sem crédito na página, usa "Reprodução/{nome do site}". Depois de "Colar link", a Mesa diz quantas fotos vieram e, se nenhuma serviu, por quê.

## Fotos (`Fotos`)

**Das fontes**, baixadas na criação da pauta:
- até 6 imagens por pauta;
- largura mínima de 500 px;
- descarta proporções extremas (mais largas que 3:1 ou mais altas que 1:3), que costumam ser logos e banners;
- descarta duplicadas por hash do arquivo;
- redimensiona para no máximo 2160 px no lado maior e salva em JPEG (qualidade 88) em `uploads/pautas/{pauta_id}/`;
- guarda `{url, local, largura, altura, legenda, origem, credito}` em `pautas.imagens`.

**Busca na internet** (botão "Buscar fotos" na Mesa):
- A interface `Fotos\Busca` tem uma implementação por provedor: `Fotos\Pixabay` (grátis, licença livre) e `Fotos\Brave` (pago, fotos com dono). O provedor e a chave ficam em Ajustes › IA.
- **Pixabay** (https://pixabay.com/api/docs/): busca em inglês, com as consultas que a IA monta a partir do texto em português (`04-ia-jornalista.md`, "Buscas de foto em inglês"), uma busca por consulta e resultados intercalados; só fotos, `safesearch`, largura mínima de 1080 px; usa `largeImageURL` (até 1280 px). As regras da API pedem guardar as respostas por 24 horas (o painel guarda em `storage/cache/pixabay-*.json`), baixar a foto para o servidor e mostrar de onde veio. O crédito fica "Autor/Pixabay (imagem ilustrativa)". É o único provedor usado sozinho, quando a pauta não tem foto (`03-fluxo-editorial.md`, seção 5).
- Os termos de busca vêm preenchidos com `termos_busca_imagem` da ficha, e o dono pode editar.
- Os resultados mostram a miniatura, o domínio de origem e as dimensões.
- A foto **só é baixada** quando o dono escolhe uma. Ela passa pelas mesmas regras das fotos da fonte e vai para a versão com `foto_origem_tipo = busca`.

**Envio manual:** "Enviar foto" na versão (ou na pauta ditada) usa `salvar_imagem_enviada`.

**Distribuição entre versões:** ver `03-fluxo-editorial.md`, seção 5.

## Deduplicação

- **Mesma URL:** a URL é normalizada antes de gerar o `sha1` (host em minúsculas, sem `#fragmento`, sem os parâmetros `utm_*`, `fbclid`, `gclid` e `amp`, sem a barra final). Se o `hash_url` já existe, o item é ignorado.
- **Mesma notícia de fontes diferentes:** o `titulo_normalizado` (minúsculas, sem acento, sem pontuação e sem palavras vazias como "de", "a", "o", "em" e "para") é comparado com as pautas das últimas 72 horas por similaridade de Jaccard das palavras. Com similaridade de 0,6 ou mais, grava `parecida_com = id` e a Mesa mostra "Parece a mesma notícia de …", com link. A pauta **não é descartada sozinha**: quem decide é o dono.

## Editorias

A lista única fica em `database/editorias.sql` (22 editorias de portal de cidade, com descrição para a IA) e pode ser editada em Configurações › Editorias.

Na extração, a IA escolhe `editoria_slug` dentro da lista. Se ela não escolher, vale a editoria sugerida da fonte. Na Mesa, o dono pode trocar.

> A lista foi montada com a estrutura típica de portal de cidade e com as particularidades de Nova Friburgo: Defesa Civil e chuvas, distritos e zona rural, Friburguense, moda íntima, turismo em Lumiar e São Pedro da Serra. Ainda falta comparar com as editorias do jornal A Voz da Serra (ver `13-pendencias.md`).

## Fontes candidatas para Nova Friburgo

Para o dono confirmar e completar na criação dos portais (o tipo, RSS ou HTML, é detectado no cadastro):
- Prefeitura de Nova Friburgo (pmnf.rj.gov.br, seção de notícias)
- Câmara Municipal de Nova Friburgo
- Governo do Estado do RJ, Polícia Militar (PMERJ), Polícia Civil e Defesa Civil estadual
- g1 Região Serrana / InterTV Serra+Mar
- A Voz da Serra
- Concessionárias locais de água e energia (avisos de interrupção)
- Agência Brasil (para Rio e Brasil)
