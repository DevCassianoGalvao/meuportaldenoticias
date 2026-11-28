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
- [x] Botão "Baixar em JPEG" na aba Aparência (testa a conversão sem precisar de pauta)
- **Critério:** os JPEGs baixados saem com 1080×1350 e 1080×1920 exatos, com as fontes certas, no Chrome e no Edge, para os 5 templates com títulos de 30 e de 90 caracteres.
  - Verificado no Chrome (sem cabeça, via Playwright):
    - os 5 modelos × feed e Story × títulos de 40 e de 128 caracteres geraram 20 JPEGs nas dimensões exatas, todos com o título cabendo;
    - as 10 fontes de título apareceram certas no JPEG;
    - o logo quebrado caiu para o nome do portal sem derrubar a conversão;
    - `enviar-card.php` aceitou o card certo e recusou tamanho errado, versão não aprovada e CSRF inválido.
  - **Falta:** conferir no Edge (usa o mesmo motor do Chrome) e num Chrome comum, fora do modo sem cabeça.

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
