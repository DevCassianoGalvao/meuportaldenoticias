# 00 — Visão geral

## O que é

Um painel central, instalado numa hospedagem cPanel, onde o dono opera sozinho uma rede de portais de notícias, todos dele. Cada portal é uma marca com Instagram e Página do Facebook próprios e, se quiser, um site.

O trabalho do sistema é transformar notícias em posts prontos, diferentes em cada portal, e publicá-los nas redes **somente depois da aprovação do dono**.

## O ciclo de uma notícia

```
 Fonte (RSS/site)  ─┐
 Link colado       ─┼─► PAUTA ──► escolher portais ──► IA escreve uma versão por portal
 Ideia ditada      ─┘            (regras + ajuste)    (título do card, legenda, 1º comentário,
                                                       texto do site, busca de foto)
                                                              │
                                                              ▼
                                         MESA DE APROVAÇÃO (folha de contato)
                                         revisa título, legenda, foto e card de cada portal
                                                              │  "Aprovar e agendar"
                                                              ▼
                                  cards viram JPEG no navegador ──► fila escalonada por portal
                                                              │
                                                              ▼
                           Instagram feed ─ Instagram Stories ─ Facebook ─ 1º comentário ─ site (opcional)
                                                              │
                                                              ▼
                                           métricas ──► painel de monitoramento
```

## Decisões tomadas

Respostas do dono em 28/11/2026. Elas valem como requisito.

| # | Tema | Decisão |
|---|---|---|
| 1 | Escolha dos portais | Regras automáticas pré-marcam os portais e o dono ajusta em cada pauta |
| 2 | Aprovação | **Tudo** passa pelo dono antes de sair. O dono também pode ditar matérias ou dar uma ideia, e a IA gera as versões |
| 3 | Horário | Publicação **escalonada** entre portais, nunca tudo no mesmo minuto |
| 4 | Variação | Título, legenda e, quando possível, foto diferentes em cada portal. **Sem gerar imagem com IA.** O sistema busca fotos e o dono aprova |
| 5 | Volume | Definido por portal no cadastro (média de 10 posts por dia) |
| 6 | Urgente | Botão "Postar agora" que fura a fila |
| 7 | Pauta manual | Sim: colar link, escrever texto ou dar uma ideia |
| 8 | Editorias | Lista única para a rede, com os temas de um portal de cidade (ver `07-fontes-e-coleta.md`) |
| 9 | Fontes | Cadastradas na criação do portal. Dá para **duplicar** um portal e mudar só nome e dados |
| 10 | Cobertura | Nova Friburgo (RJ) no primeiro momento |
| 11 | Crédito | Não creditar a fonte por padrão. O campo de crédito existe e é usado só se o dono quiser |
| 12 | Fotos | Foto da fonte (várias, se houver). Busca na internet quando fizer sentido (ex.: foto da banda de um show) |
| 13 | Foto por portal | A mesma foto serve, mas o sistema tenta usar fotos diferentes |
| 14 | Conferência de foto | Feita pelo dono na Mesa |
| 15 | Templates | **5 modelos prontos**. Por portal, o dono muda cores, logo e tipografia |
| 16 | Formato do feed | Retrato, 1080×1350 |
| 17 | Stories | Toda notícia vai também para os Stories (1080×1920) |
| 18 | Carrossel/Reels | Não |
| 19 | Destaque no título | Não |
| 20 | Elementos do card | Logo, tarja da editoria, @ do perfil, data e chamada. O template é **HTML/CSS**, não imagem pronta |
| 21 | Legenda | Precisa entregar a notícia completa, porque a maioria dos portais não terá site |
| 22 | Hashtags | Não usar |
| 23 | Link | Só para portal com site: o link da matéria entra no fim da legenda |
| 24 | Tom de voz | Definido por portal, com opção de trocar em cada notícia |
| 25 | Conexão das contas | Precisa ser simples (botão "Conectar com Facebook") |
| 26 | Post no Facebook | Foto com legenda |
| 27 | 1º comentário | Sim, sem hashtag, convidando as pessoas a opinar |
| 28 | Métricas | Sim, com painel de monitoramento |
| 29 | Site | Módulo de site pronto desde o início, ligado por portal |
| 30 | IA | Escolha entre Anthropic, OpenAI e Gemini, com modelos baratos de boa qualidade como padrão. O agente escreve como jornalista |
| 31 | Invenção | A IA não inventa nada a partir das fontes. Quando o dono dita, vale o que ele escreveu |
| 32 | Usuários | Só o dono |
| 33 | Acesso | Pelo painel web, de qualquer lugar (precisa funcionar bem no celular, mas o foco é desktop) |
| 34 | Avisos | E-mail pelo Brevo. Destino `cassianogalvao2020@gmail.com`, remetente `contato@cassianogalvao.com.br` |
| 35 | Excluir portal | Apaga tudo do sistema (os posts já publicados nas redes continuam lá) |
| 36 | Domínio do painel | A definir |
| 37 | Cron | A hospedagem permite |

## Fora do escopo

WhatsApp, venda de assinaturas, multiusuário, geração de imagem por IA, carrossel, Reels, hashtags e aplicativo de celular.

## Glossário

- **Portal:** uma marca da rede (nome, logo, cores, tom, contas sociais, site opcional).
- **Fonte:** endereço de onde o sistema coleta notícias (RSS ou página HTML).
- **Pauta:** uma notícia que entrou no sistema, seja coletada, colada por link ou ditada. Uma pauta é única na rede.
- **Versão:** a pauta reescrita para um portal específico. Uma pauta tem uma versão por portal escolhido.
- **Card:** a imagem do post. Existe em dois tamanhos: feed (1080×1350) e Stories (1080×1920).
- **Mesa:** a tela de aprovação.
- **Folha de contato:** a grade da Mesa que mostra os cards de todas as versões de uma pauta lado a lado.
- **Publicação:** o envio de uma versão para uma rede específica (feed do Instagram, Stories do Instagram ou Facebook).
- **Template:** um dos 5 modelos visuais de card, feitos em HTML/CSS.
