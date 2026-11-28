# Fontes de notícias

Fonte é um site de onde vêm as notícias. A tela [Fontes](tela:fontes) mostra todas as fontes da rede, quando cada uma foi lida, os erros e os portais ligados.

## Adicionar fontes

Cole os endereços na aba Fontes do portal, ou em "Adicionar fontes" na tela Fontes, um por linha. O painel descobre sozinho o tipo:

- **RSS:** a lista de notícias que muitos sites oferecem. É o mais confiável.
- **Página comum:** quando o site não tem RSS, o painel lê os links da página de notícias.

Use o endereço da **página de notícias** do site, não a página inicial. Por exemplo, a seção "Notícias" da Prefeitura.

## Testar fonte

**"Testar fonte"** mostra as 10 notícias que seriam coletadas, com título, link e data. Se aparecerem coisas que não são notícias, ajuste a fonte (abaixo).

## Ajustar uma fonte

Clique em **"Editar"** na fonte. Depois de mudar, clique em "Salvar fonte".

- **Editoria sugerida:** a editoria usada quando a IA não escolher outra.
- **Olhar a cada (minutos):** de quanto em quanto tempo o painel lê a fonte. O mínimo é 10.
- **Ignorar títulos com:** notícias com essas palavras no título são ignoradas (por exemplo, "patrocinado, horóscopo").
- **Seletores da página:** só para páginas sem RSS, quando o teste traz coisas erradas. Diga onde fica "Cada notícia" na página (por exemplo, `div.lista-noticias article`), o "Link da notícia" e o "Título". Clique em "Testar fonte" para ver o resultado antes de salvar.

> Dica: para achar os seletores, abra a página no Chrome, clique com o botão direito numa notícia e escolha "Inspecionar". O nome depois de `class=` é o que você procura. Na dúvida, prefira uma fonte com RSS.

## Coletar agora e pausar

- **Coletar agora:** lê a fonte na hora, sem esperar.
- **Pausar:** para de ler a fonte sem apagar. **Reativar** volta.

## O que o painel ignora

- notícias com mais de 48 horas;
- na primeira leitura de uma fonte nova, tudo menos as 5 mais recentes, para não lotar a Mesa;
- notícias com palavras de bloqueio;
- endereços que já viraram pauta.

## Fonte com erro

Fontes com 5 erros seguidos aparecem em destaque no topo e geram um alerta. Os motivos mais comuns: o site mudou de endereço, está fora do ar ou bloqueia leitores automáticos. Teste a fonte para ver a mensagem.
