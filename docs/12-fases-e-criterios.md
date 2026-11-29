# 12 — Fases de construção e critérios de pronto

Cada fase termina com um pacote que o dono sobe na hospedagem e testa. Uma fase só está pronta quando **todos** os critérios estão marcados.

A coluna "Modelo sugerido" diz onde vale usar o Claude Opus (partes com integração delicada ou decisões de produto) e onde o Claude Sonnet com esforço médio resolve bem, seguindo esta especificação.

| Fase | Entrega | Modelo sugerido | Docs |
|---|---|---|---|
| 1 | Fundação, painel e portais | Sonnet | 01, 02, 08 |
| 2 | Templates de card e conversão em JPEG | Opus | 05, 08 |
| 3 | Fontes e coleta | Sonnet | 07 |
| 4 | Mesa e IA | Opus | 03, 04, 07 |
| 5 | Instagram e Facebook | Opus | 06 |
| 6 | Monitoramento e alertas | Sonnet | 09 |
| 7 | Site dos portais | Sonnet | 10 |
| 8 | Teste geral na hospedagem | Opus para revisar | todos |
| 9 | Assistente de conexão, central de ajuda e revisão | Opus | 06, 08 |

---

## Fase 1 — Fundação, painel e portais
- [x] `app/bootstrap.php` com autoload, `Db`, helpers, `Auth` e cabeçalhos de segurança
- [x] `painel/instalar.php` completo (checagens, tabelas, editorias, usuário, trava)
- [x] `.htaccess` de `storage/` e de `painel/uploads/` bloqueando execução e listagem
- [x] Login e saída, com limite de tentativas
- [x] Layout do painel com o sistema visual de `08` (navegação, tipografia, cores, componentes: botões, campos, abas, tabelas, gaveta, avisos, etiquetas de estado)
- [x] Portais: lista, novo, editar (abas Dados, Agenda, Redação e Redes só com os campos, sem conexão ainda), duplicar, arquivar, restaurar, excluir com confirmação digitada
  - Nota: cores e logo ficam na aba Dados nesta fase. A aba Aparência completa (templates e tipografias) entra na fase 2.
- [x] Ajustes: IA (campos, sem chamada), E-mail (campos), Meta (campos), Editorias (CRUD), Senha, Registro (logs)
- [x] Tudo funcionando em 360 px e no teclado
- **Critério:** criar 3 portais, duplicar 1, arquivar e excluir outro, sem nenhum erro no log do PHP e com MySQL real.
  - Verificado em servidor local com SQLite (schema convertido): fluxo completo, validações, CSRF, escape de HTML, upload de logo e conferência visual em 1280 e 360 px, sem erros no PHP nem no console. A navegação só por teclado (setas nas abas, foco visível) foi implementada, mas não testada à mão.
  - **Falta:** rodar o instalador e repetir o fluxo num MySQL real (a Napoleon). O instalador só foi testado até a tela de checagens e a divisão do SQL (19 comandos no schema).

## Fase 2 — Templates de card
- [x] Tipografias do título e de apoio em `painel/assets/fontes/cards/`, com licenças (10 de título, 5 de apoio; ver mudança na lista em `05`)
- [x] `cards.js`: `montar`, `ajustarTitulo`, `preparar`, `gerarJpeg`, `enviar`, com o progresso a cargo da Mesa (fase 4)
- [x] Os 5 templates (`faixa`, `degrade`, `moldura`, `manchete`, `plantao`) em feed e Story, respeitando as margens de segurança
- [x] `html-to-image` copiado em `vendor/` com a licença
- [x] Aba Aparência: escolha de template com miniaturas ao vivo, cores, "sugerir cores do logo", aviso de contraste, tipografias, caixa alta, chamada, data, logos, prévia de feed e Story com título editável
- [x] `api/enviar-card.php` com todas as validações
- [x] Logo sem moldura (a etiqueta com o nome só aparece sem logo), botão "Remover logo", modelo de Story separado do feed e alinhamento do texto por portal (esquerda ou centro)
- [x] Migrações do banco aplicadas sozinhas (`app/Migracoes.php`)
- [x] Fotos do corpo da matéria com crédito do fotógrafo (site, legenda e campo na gaveta) e foto ilustrativa automática do Pixabay quando a matéria não tem foto
- [x] Buscas do Pixabay traduzidas para o inglês pela IA (ficha `termos_banco_imagem` e `Ia\TermosDeFoto`), com cache e reserva em português sem IA
- [x] "Postar agora" só muda os horários; a tarja "Urgente" do card é uma caixa separada na pauta, que refaz os cards agendados
- [x] Fotos da pauta com "Usar em todas" e "Remover"
- [x] Botão "Baixar em JPEG" na aba Aparência (testa a conversão sem precisar de pauta)
- **Critério:** os JPEGs baixados saem com 1080×1350 e 1080×1920 exatos, com as fontes certas, no Chrome e no Edge, para os 5 templates com títulos de 30 e de 90 caracteres.
  - Verificado no Chrome (sem cabeça, via Playwright):
    - os 5 modelos × feed e Story × títulos de 40 e de 128 caracteres geraram 20 JPEGs nas dimensões exatas, todos com o título cabendo;
    - as 10 fontes de título apareceram certas no JPEG;
    - o logo quebrado caiu para o nome do portal sem derrubar a conversão;
    - `enviar-card.php` aceitou o card certo e recusou tamanho errado, versão não aprovada e CSRF inválido.
  - **Falta:** conferir no Edge (usa o mesmo motor do Chrome) e num Chrome comum, fora do modo sem cabeça.

## Fase 3 — Fontes e coleta
- [x] Aba Fontes do portal: colar URLs, detectar o tipo, testar, palavras exigidas (os seletores ficam na página de cada fonte, com teste antes de salvar)
- [x] `Http` com proteção contra SSRF, `Extrator` (JSON-LD, metatags, corpo, imagens) e `Coletor`
- [x] `cron/coletar.php` com trava, limites de tempo e regras de primeira coleta e de 48 horas
- [x] Download e tratamento das fotos
- [x] Deduplicação por URL e por título parecido
- [x] Pré-seleção de portais
- [x] Tela Fontes (estado, erros, "Coletar agora")
- [x] Alerta interno (sem e-mail ainda) de fonte com 5 erros seguidos
- **Critério:** com 5 fontes reais de Nova Friburgo cadastradas, 24 horas de cron sem pautas repetidas, com texto e fotos corretos em pelo menos 90% das pautas.
  - Verificado aqui, com um servidor local que imita fontes (a rede deste ambiente não alcança sites reais):
    - RSS e Atom, página HTML com e sem seletores, página em ISO-8859-1, JSON-LD com `@graph`, fotos em JPEG, PNG e WebP;
    - primeira coleta (5 itens, o resto vira "visto"), itens com mais de 48 horas, palavras de bloqueio, mesma notícia em outro endereço e título parecido (aviso, sem descartar);
    - matéria com erro 500 (tenta 3 vezes e abandona) e fonte que falha 5 vezes seguidas (abre o alerta e fecha quando volta);
    - trava do cron, recusa pelo navegador, e a proteção contra endereços internos (127.x, 10.x, 192.168.x, 169.254.x, IPv6 local, portas diferentes de 80 e 443);
    - telas no Chrome (desktop e celular): cadastro pela aba do portal, tela Fontes, "Testar fonte", "Coletar agora", edição de seletores.
  - **Falta:** rodar com as fontes reais de Nova Friburgo por 24 horas na hospedagem e conferir o texto e as fotos de uma amostra das pautas. É nesse teste que aparecem as particularidades de cada site, e os seletores são o ajuste para elas.

## Fase 4 — Mesa e IA
- [x] `Ia\Provedor` com Anthropic, OpenAI e Gemini, mais "Testar conexão"
- [x] `Ia\Jornalista` (extrair, redigir, ditar, refazer), lotes acima de 8 portais, `uso_ia`, teto mensal
- [x] `Ia\Verificador` com as 6 verificações
- [x] Mesa completa: fila, pauta aberta, folha de contato, gaveta de edição, alertas, bloqueios de aprovação, atalhos e a animação de marcação
- [x] Escrever pauta (fiel/desenvolver) e Colar link
- [x] Fotos: distribuição, enquadramento, envio manual e busca na internet (Brave Search; ver `13`)
- [x] Aprovar e agendar e Postar agora: conversão dos cards, `Agenda`, prévia e ajuste de horários, criação de `publicacoes`
- [x] Tela Agenda (linha do tempo, mudar horário, cancelar)
- **Critério:** 20 pautas reais geradas para 10 portais, com títulos visivelmente diferentes entre portais, nenhum fato inventado nas conferências por amostragem e agenda respeitando janelas, intervalos e limites.
  - Verificado aqui com a IA, a busca e a Meta em modo simulado (este ambiente não alcança as APIs):
    - fluxo completo no Chrome: gerar 5 versões, conferir avisos, editar, enquadrar, trocar foto pela busca, aprovar, gerar e enviar os cards (1080×1350 e 1080×1920), prévia e ajuste de horários, Postar agora, editar uma versão já agendada (card refeito), descartar e desfazer, Escrever pauta, Colar link e celular;
    - `Agenda`: janela de horário, intervalo mínimo, posts por dia, urgente, mudar horário e cancelar;
    - `Verificador`: números, nomes, `[confirmar: …]`, vocabulário em tema sensível, tamanhos e repetição;
    - teto mensal (recusa aos 100% e alerta).
  - **Falta:** rodar com uma chave real de cada provedor (os formatos de requisição seguem a documentação conhecida, mas não foram testados contra as APIs) e o teste do critério com 20 pautas reais. A trava "portal sem conexão com a Meta" só fica ativa fora do modo simulado da Meta.

## Fase 5 — Instagram e Facebook
- [x] `Meta\Conexao`: OAuth com `state`, token longo, lista de Páginas e Instagrams, ligação ao portal, testar
- [x] `Meta\Publicador`: feed, Story, Facebook, primeiro comentário e legenda final
- [x] `cron/publicar.php`: fila, containers em processamento, travados, novas tentativas, urgentes primeiro
- [x] Tratamento dos erros da tabela de `06` e limite de publicação
- [x] `cron/tokens.php`
- [x] Modo simulado da Meta com respostas gravadas em `testes/respostas/meta/`
- **Critério:** 3 dias de operação com 2 portais reais, sem post duplicado, com 100% dos posts agendados publicados ou com erro explicado e o primeiro comentário em todos.
  - Verificado em modo simulado: 52 publicações de 5 portais (feed, Story e Facebook) com comentário; token inválido (para a fila e alerta), limite de chamadas (15 min), falha ao baixar o card (espera crescente), rede 3 vezes (erro definitivo e alerta), parâmetro inválido, cota de 50 e uso em 46 (adia 1 h), contêiner processando, contêiner já publicado e Facebook que publicou sem a resposta chegar (nos dois casos, **sem publicar de novo**), comentário que falha e sai na segunda tentativa, "Tentar de novo", `cron/tokens.php` e as telas de conexão no Chrome.
  - **Falta:** o critério real, que depende do domínio com HTTPS e das contas da Meta (pendências 1 e 8).

## Fase 6 — Monitoramento e alertas
- [x] `cron/metricas.php` e `Meta\Metricas` (posts e contas)
- [x] Tela Monitorar completa (placar, gráficos, melhores posts, editorias, saúde)
- [x] `Email` (Brevo), e-mail de teste
- [x] `Alertas` com todas as regras, anti-repetição e teto diário
- [x] Resumo diário e aviso de pautas esperando
- **Critério:** forçar cada tipo de alerta em ambiente de teste e receber exatamente um e-mail por ocorrência.
  - Verificado com o Brevo simulado (os e-mails vão para `storage/logs/emails-simulados.log`): conexão perdida (repetida não reabre), publicação agrupada por janela de 30 minutos (só sai quando a janela fecha), fonte, agendador parado, IA 80% e 100%, limite do Instagram e pautas esperando. Primeira rodada: 8 alertas, 8 e-mails; segunda rodada: 0. O teto de 20 por dia segurou o 21º. O resumo das 21h segue a mesma regra (uma chave por dia).
  - **Falta:** receber os e-mails reais, com a chave do Brevo e o remetente verificado (pendência 9).

## Fase 7 — Site dos portais
- [x] Roteamento por domínio, rotas, tema base com os tokens do portal
- [x] Capa, editoria, matéria, busca, páginas institucionais
- [x] SEO (metatags, OG 1200×630, JSON-LD, sitemaps, RSS, robots)
- [x] Anúncios (imagem e código), cliques e impressões
- [x] Cache e contador de visitas
- [x] Aba Site no portal e link na legenda
- **Critério:** um portal com domínio real no ar, validado pelo teste de resultados avançados do Google, sitemap aceito no Search Console e PageSpeed mobile acima de 85.
  - Verificado num servidor local: todas as rotas (capa, editoria com paginação, matéria, busca, páginas, RSS e os dois sitemaps, válidos como XML), 404 para domínio desconhecido, 301 de `www.` e de editoria trocada, cache de 2 minutos (apagado ao publicar), pixel de visita que ignora robôs, impressões e cliques de anúncio, imagem de compartilhamento 1200×630 e o visual no Chrome (computador e celular). A capa tem 12 KB de HTML, 10 KB de CSS e 28 KB da fonte do título, sem contar as fotos.
  - **Falta:** o critério real, com domínio no ar (teste de resultados avançados, Search Console e PageSpeed).

## Fase 8 — Teste geral
- [x] Revisão de segurança (CSRF, XSS, SQL, uploads, SSRF, permissões de pasta)
  - Feito: auditoria de toda saída HTML (só sai sem `e()` o que é número, texto fixo ou HTML já filtrado pela lista branca), de todo SQL com variável (só nomes de coluna de listas fixas e números convertidos com `(int)`), CSRF central no roteador e no início da API, uploads sempre redesenhados pelo GD, SSRF em todas as buscas externas (fontes, link colado, fotos, miniaturas), `.htaccess` novos em `painel/` e `painel/paginas/`, instalador que exige a senha do banco.
  - Aceito de propósito: o código de anúncio colado pelo dono entra no site como está (é assim que o AdSense funciona).
- [ ] Revisão do `11-hospedagem-e-instalacao.md` instalando do zero numa conta limpa
  - O documento foi revisado (cron de backup, restauração, permissões, `max_execution_time = 180`). **Falta** a instalação real num MySQL: este ambiente não tem MySQL e não instala pacotes. Todo o sistema foi testado em SQLite; as consultas foram revisadas para MySQL 5.7+ (sem funções exclusivas de um banco, `GROUP BY` compatível com `ONLY_FULL_GROUP_BY`, `LIKE … ESCAPE '!'`).
- [x] Backup e restauração testados
  - `cron/backup.php` + `ferramentas/restaurar.php`: cópia, dados apagados, restauração e comparação tabela por tabela iguais (inclusive texto com aspas, ponto e vírgula, barra invertida, quebra de linha e emoji); arquivo corrompido recusado sem mexer no banco; ficam só os 4 últimos.
- [x] `cron/limpeza.php` (estava no plano do cron e ainda não existia): fotos de pautas descartadas, cards de versões descartadas, logs e alertas antigos, cache do site.

## Fase 9 — Assistente de conexão, central de ajuda e revisão
- [x] Tela "Conectar redes" com os 6 passos e as conferências automáticas (`06`)
- [x] `Meta\Conexao`: conferir o app, ler as permissões, pedir de novo, `tasks` das Páginas, sugestão de Página por nome e ligação em lote
- [x] Links para o assistente em Ajustes › Meta, na aba Redes e na lista de Portais
- [x] Central de ajuda com busca, tópicos de todas as telas e item contextual na navegação (`08`)
- [x] Textos de redes sociais sem HTML nem Markdown (`Texto::paraRede`)
- [x] Revisão do código atrás de erros, com testes de ponta a ponta
- **Critério:** conectar 2 portais reais só pelo assistente, sem abrir outro documento, e achar na ajuda a resposta de cada tela.
  - Verificado com a Meta simulada: app conferido e recusado, permissões recusadas e "Pedir as permissões de novo", sugestão de Página pelo nome, troca de Páginas entre dois portais, Página repetida, Página sem Instagram (o portal recusado fica como estava), busca da ajuda, links contextuais e celular.
  - Revisão: fluxo completo (Escrever pauta, Gerar versões, Postar agora, editar agendada, Colar link, descartar e desfazer) e todos os crons num SQLite com as travas do modo estrito do MySQL (tamanho de cada VARCHAR, inteiro de verdade nas colunas INT e datas válidas), sem nenhuma recusa; todas as telas e crons de novo com o banco devolvendo tudo como texto (como o MySQL faz com somas), sem erro de tipo.
  - Corrigido na revisão: erros da Meta chegavam em inglês; o bloqueio de login por IP valeria para todos atrás da Cloudflare; os sites mostravam o endereço do painel nas fotos e o e-mail do Brevo nas páginas, ligando os portais ao dono; não havia como recuperar a senha.
  - **Falta:** o critério real, com o app da Meta e 2 portais de verdade.

