# Meu Portal de Notícias — rede de portais com postagem automática

Sistema próprio para operar uma **rede de portais de notícias** cujo canal principal é o **Instagram e o Facebook**. O site de cada portal é opcional.

Uma notícia entra (coletada de uma fonte, colada por link ou ditada por você), a IA escreve uma versão diferente para cada portal escolhido, o sistema monta o card de cada um com o template e as cores do portal, e você aprova tudo na **Mesa** antes de qualquer coisa ir ao ar. Depois de aprovado, o sistema agenda e publica de forma escalonada no feed e nos Stories do Instagram e na Página do Facebook, deixando um primeiro comentário que convida os seguidores a opinar.

- **Stack:** PHP 8, MySQL, HTML, CSS e JavaScript puros. Sem WordPress, sem framework, sem Composer, sem Node no servidor.
- **Hospedagem:** cPanel compartilhado (Napoleon), com cron.
- **IA:** Anthropic, OpenAI ou Gemini, à escolha no painel.
- **Avisos por e-mail:** Brevo.
- **Foco inicial:** Nova Friburgo (RJ).

## Documentação

Leia em ordem. A especificação é a fonte da verdade do projeto.

| Arquivo | Conteúdo |
|---|---|
| [docs/00-visao-geral.md](docs/00-visao-geral.md) | O que o sistema faz, decisões já tomadas e glossário |
| [docs/01-arquitetura.md](docs/01-arquitetura.md) | Pastas, componentes, cron, segurança e padrões de código |
| [docs/02-banco-de-dados.md](docs/02-banco-de-dados.md) | Tabelas, campos e estados (o SQL está em `database/schema.sql`) |
| [docs/03-fluxo-editorial.md](docs/03-fluxo-editorial.md) | Pauta, seleção de portais, Mesa de aprovação e agendamento escalonado |
| [docs/04-ia-jornalista.md](docs/04-ia-jornalista.md) | Provedores, prompts do jornalista, saídas em JSON e verificação |
| [docs/05-cards-e-templates.md](docs/05-cards-e-templates.md) | Os 5 templates em HTML/CSS, tipografias e conversão em JPEG no navegador |
| [docs/06-meta-instagram-facebook.md](docs/06-meta-instagram-facebook.md) | Conexão das contas, publicação, primeiro comentário, limites e métricas |
| [docs/07-fontes-e-coleta.md](docs/07-fontes-e-coleta.md) | Fontes RSS e HTML, extração, fotos, deduplicação e editorias |
| [docs/08-painel-e-design.md](docs/08-painel-e-design.md) | Telas do painel e sistema visual |
| [docs/09-monitoramento-e-alertas.md](docs/09-monitoramento-e-alertas.md) | Dashboard, métricas, consumo de IA e e-mails pelo Brevo |
| [docs/10-site-dos-portais.md](docs/10-site-dos-portais.md) | Módulo de site opcional por portal |
| [docs/11-hospedagem-e-instalacao.md](docs/11-hospedagem-e-instalacao.md) | Como instalar e configurar no cPanel |
| [docs/12-fases-e-criterios.md](docs/12-fases-e-criterios.md) | Ordem de construção e critérios de pronto de cada fase |
| [docs/13-pendencias.md](docs/13-pendencias.md) | O que ainda falta decidir ou confirmar |

Quem for programar neste repositório (pessoa ou IA) deve ler também o [CLAUDE.md](CLAUDE.md).

## Estado atual

- **Fase 1 pronta (falta validar num MySQL real):** instalador, login, painel com o visual definido em `docs/08`, cadastro de portais (criar, editar, duplicar, arquivar, restaurar e excluir) e Ajustes (IA, E-mail, Meta, Editorias, Senha e Registro).
- As integrações (IA, Meta, Brevo) ainda não fazem chamadas reais. Os ajustes só guardam os dados, com as chaves criptografadas.
- **Fase 2 pronta:** 5 modelos de card (feed 1080×1350 e Story 1080×1920), 10 tipografias de título, aba Aparência com prévia ao vivo e download em JPEG, e o endpoint que recebe os cards (`painel/api/enviar-card.php`).
- **Fase 3 pronta (falta rodar com fontes reais):** cadastro de fontes (RSS, Atom e páginas sem RSS) pela aba Fontes do portal e pela tela Fontes, "Testar fonte", "Coletar agora", seletores por fonte, `cron/coletar.php`, fotos baixadas e tratadas, notícia repetida (mesma URL e título parecido), pré-seleção de portais e alerta interno de fonte com 5 erros. Testada com um servidor local que imita fontes, porque este ambiente não alcança sites reais.
- **Fase 4 pronta (falta testar com chaves reais):** IA com Anthropic, OpenAI e Gemini, verificador de fatos, Mesa completa (fila, folha de contato, gaveta de edição, fotos, busca, Escrever pauta, Colar link), Aprovar e agendar, Postar agora e tela Agenda. Testada com IA, busca e Meta em modo simulado.
- **Fase 5 pronta (falta o teste real):** "Conectar com Facebook", ligação de cada portal à Página e ao Instagram, `cron/publicar.php` (feed, Stories, Facebook, primeiro comentário, novas tentativas, limite de 50 por dia, sem post duplicado), `cron/tokens.php` e "Tentar de novo" na Agenda. Testada com a Meta simulada.
- **Fase 6 pronta:** `cron/metricas.php` (métricas dos posts em 1, 6, 24 e 72 horas e seguidores por dia), tela Monitorar (placar, alcance por dia, melhores posts, editorias e saúde), alertas por e-mail pelo Brevo com teto diário e "Enviar e-mail de teste". Testada com Meta e Brevo simulados.
- **Fase 7 pronta:** site dos portais em `site/` (capa, editorias, matéria, busca, páginas, RSS, sitemaps, imagem de compartilhamento, anúncios com cliques e impressões, cache e contador de visitas) e a aba Site no cadastro do portal.
- **Fase 8 feita, com uma ressalva:** revisão de segurança, `cron/limpeza.php`, backup semanal do banco e restauração testada. A instalação do zero num MySQL real ainda precisa ser feita na Napoleon (aqui não há MySQL).
- **Fase 9 pronta:**
  - assistente "Conectar redes" com 6 passos conferidos sozinhos e ligação de vários portais de uma vez;
  - central de ajuda com busca e 17 tópicos, aberta pelo tópico da tela atual;
  - textos das redes sem HTML nem Markdown;
  - erros da Meta explicados em português;
  - IP real atrás da Cloudflare;
  - sites que não mostram o endereço do painel nem o e-mail do dono;
  - `ferramentas/nova-senha.php` para quem esqueceu a senha.
  Revisão de ponta a ponta num SQLite com as travas do modo estrito do MySQL (tamanho de texto, inteiros e datas).
- **Fotos:** a foto da matéria vem primeiro, inclusive as do meio do texto, com o crédito do fotógrafo (no site e no fim da legenda, editável na gaveta). Sem foto, o Pixabay (grátis) dá uma foto ilustrativa ao gerar as versões.
- **Ajustes nos cards:** com logo, o card mostra só o logo (sem a moldura branca), com botão "Remover logo"; o Story pode ter modelo próprio; o alinhamento do texto (esquerda ou centro) é escolhido por portal. O banco se atualiza sozinho com `app/Migracoes.php`.
- **Instalação pelo navegador:** sem `config.php`, o painel abre `configurar.php`, que confere o banco, gera a `chave_app` e grava o arquivo. O `.htaccess` da pasta da rede manda tudo para `painel/` quando a pasta é a raiz do domínio (como na Napoleon), sem expor `config.php`, `storage/` nem `.git/`.
- **O que falta para entrar no ar** (detalhes em `docs/13-pendencias.md`): domínio do painel com HTTPS, instalação na Napoleon, chaves de IA, Brevo, contas da Meta e o teste real de cada fase (critérios em `docs/12`).

Como testar no seu computador: `REDE_CONFIG=/caminho/config.php php -S localhost:8000 -t painel` (o `config.php` aponta para um MySQL local). Instalação na hospedagem: `docs/11-hospedagem-e-instalacao.md`.
