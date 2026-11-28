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

---

## Fase 1 — Fundação, painel e portais
- [ ] `app/bootstrap.php` com autoload, `Db`, helpers, `Auth` e cabeçalhos de segurança
- [ ] `painel/instalar.php` completo (checagens, tabelas, editorias, usuário, trava)
- [ ] `.htaccess` de `storage/` e de `painel/uploads/` bloqueando execução e listagem
- [ ] Login e saída, com limite de tentativas
- [ ] Layout do painel com o sistema visual de `08` (navegação, tipografia, cores, componentes: botões, campos, abas, tabelas, gaveta, avisos, etiquetas de estado)
- [ ] Portais: lista, novo, editar (abas Dados, Agenda, Redação e Redes só com os campos, sem conexão ainda), duplicar, arquivar, restaurar, excluir com confirmação digitada
- [ ] Ajustes: IA (campos, sem chamada), E-mail (campos), Meta (campos), Editorias (CRUD), Senha, Registro (logs)
- [ ] Tudo funcionando em 360 px e no teclado
- **Critério:** criar 3 portais, duplicar 1, arquivar e excluir outro, sem nenhum erro no log do PHP e com MySQL real.

## Fase 2 — Templates de card
- [ ] Tipografias do título e de apoio em `painel/assets/fontes/`, com licenças
- [ ] `cards.js`: `montarCard`, `ajustarTitulo`, conversão em JPEG, envio com progresso
- [ ] Os 5 templates (`faixa`, `degrade`, `moldura`, `manchete`, `plantao`) em feed e Story, respeitando as margens de segurança
- [ ] `html-to-image` copiado em `vendor/` com a licença
- [ ] Aba Aparência: escolha de template com miniaturas ao vivo, cores, "sugerir cores do logo", aviso de contraste, tipografias, caixa alta, chamada, data, logos, prévia de feed e Story com título editável
- [ ] `api/enviar-card.php` com todas as validações
- [ ] Botão "Baixar prévia em JPEG" na aba Aparência (testa a conversão sem precisar de pauta)
- **Critério:** os JPEGs baixados saem com 1080×1350 e 1080×1920 exatos, com as fontes certas, no Chrome e no Edge, para os 5 templates com títulos de 30 e de 90 caracteres.

## Fase 3 — Fontes e coleta
- [ ] Aba Fontes do portal: colar URLs, detectar o tipo, testar, seletores, palavras exigidas
- [ ] `Http` com proteção contra SSRF, `Extrator` (JSON-LD, metatags, corpo, imagens) e `Coletor`
- [ ] `cron/coletar.php` com trava, limites de tempo e regras de primeira coleta e de 48 horas
- [ ] Download e tratamento das fotos
- [ ] Deduplicação por URL e por título parecido
- [ ] Pré-seleção de portais
- [ ] Tela Fontes (estado, erros, "Coletar agora")
- [ ] Alerta interno (sem e-mail ainda) de fonte com 5 erros seguidos
- **Critério:** com 5 fontes reais de Nova Friburgo cadastradas, 24 horas de cron sem pautas repetidas, com texto e fotos corretos em pelo menos 90% das pautas.

## Fase 4 — Mesa e IA
- [ ] `Ia\Provedor` com Anthropic, OpenAI e Gemini, mais "Testar conexão"
- [ ] `Ia\Jornalista` (extrair, redigir, ditar, refazer), lotes acima de 8 portais, `uso_ia`, teto mensal
- [ ] `Ia\Verificador` com as 6 verificações
- [ ] Mesa completa: fila, pauta aberta, folha de contato, gaveta de edição, alertas, bloqueios de aprovação, atalhos e a animação de marcação
- [ ] Escrever pauta (fiel/desenvolver) e Colar link
- [ ] Fotos: distribuição, enquadramento, envio manual e busca na internet (provedor decidido em `13`)
- [ ] Aprovar e agendar e Postar agora: conversão dos cards, `Agenda`, prévia e ajuste de horários, criação de `publicacoes`
- [ ] Tela Agenda (linha do tempo, mudar horário, cancelar)
- **Critério:** 20 pautas reais geradas para 10 portais, com títulos visivelmente diferentes entre portais, nenhum fato inventado nas conferências por amostragem e agenda respeitando janelas, intervalos e limites.

## Fase 5 — Instagram e Facebook
- [ ] `Meta\Conexao`: OAuth com `state`, token longo, lista de Páginas e Instagrams, ligação ao portal, testar
- [ ] `Meta\Publicador`: feed, Story, Facebook, primeiro comentário e legenda final
- [ ] `cron/publicar.php`: fila, containers em processamento, travados, novas tentativas, urgentes primeiro
- [ ] Tratamento dos erros da tabela de `06` e limite de publicação
- [ ] `cron/tokens.php`
- [ ] Modo simulado da Meta com respostas gravadas em `testes/respostas/meta/`
- **Critério:** 3 dias de operação com 2 portais reais, sem post duplicado, com 100% dos posts agendados publicados ou com erro explicado e o primeiro comentário em todos.

## Fase 6 — Monitoramento e alertas
- [ ] `cron/metricas.php` e `Meta\Metricas` (posts e contas)
- [ ] Tela Monitorar completa (placar, gráficos, melhores posts, editorias, saúde)
- [ ] `Email` (Brevo), e-mail de teste
- [ ] `Alertas` com todas as regras, anti-repetição e teto diário
- [ ] Resumo diário e aviso de pautas esperando
- **Critério:** forçar cada tipo de alerta em ambiente de teste e receber exatamente um e-mail por ocorrência.

## Fase 7 — Site dos portais
- [ ] Roteamento por domínio, rotas, tema base com os tokens do portal
- [ ] Capa, editoria, matéria, busca, páginas institucionais
- [ ] SEO (metatags, OG 1200×630, JSON-LD, sitemaps, RSS, robots)
- [ ] Anúncios (imagem e código), cliques e impressões
- [ ] Cache e contador de visitas
- [ ] Aba Site no portal e link na legenda
- **Critério:** um portal com domínio real no ar, validado pelo teste de resultados avançados do Google, sitemap aceito no Search Console e PageSpeed mobile acima de 85.

## Fase 8 — Teste geral
- [ ] Revisão de segurança (CSRF, XSS, SQL, uploads, SSRF, permissões de pasta)
- [ ] Revisão do `11-hospedagem-e-instalacao.md` instalando do zero numa conta limpa
- [ ] Backup e restauração testados
