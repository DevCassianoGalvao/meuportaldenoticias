# 06 — Meta: Instagram e Facebook

Toda a comunicação é pela **Graph API** oficial (`https://graph.facebook.com/{versao}/...`), com a versão configurável em `meta_versao_api`. As classes ficam em `app/Meta/`. As chamadas passam por `Meta\Cliente`, que trata erros, registra log e aceita o modo simulado.

> Os nomes de permissões, métricas e campos da Meta mudam com o tempo. Conferido na documentação oficial em novembro de 2026: o limite segue em 50 publicações por conta em 24 horas (`content_publishing_limit` com `quota_usage` e `config`); Story usa `media_type=STORIES` no mesmo `/{ig-user-id}/media`; os estados do contêiner são `FINISHED`, `IN_PROGRESS`, `ERROR`, `EXPIRED` e `PUBLISHED`; a versão atual da API é a v26.0 (a v25.0 continua válida e o campo é editável).

**Implementação (`app/Meta/`):** `Cliente` (chamadas, token no cabeçalho `Authorization: Bearer`, erros classificados em `ErroMeta`: token, limite, cota, mídia, rede ou definitivo), `Simulado`, `Conexao` e `Publicador`.

**Para não publicar duas vezes:**
- o contêiner do Instagram é gravado antes do `media_publish`; se a execução cair no meio, a próxima confere o contêiner e, se ele já estiver `PUBLISHED`, só marca como publicado (sem o id do post, o comentário fica sem fazer e isso vai para o log);
- no Facebook, numa nova tentativa, o sistema procura nos 5 posts mais recentes da Página um com o mesmo começo de legenda antes de enviar de novo.

**Modo simulado:** `simular.meta = true`. Respostas inventadas no formato da Meta (cinco Páginas, uma sem Instagram). `testes/respostas/meta/{operacao}.json` substitui uma resposta e `erros.json` força erros (veja `erros-exemplo.json`). No modo simulado, portal sem conexão também publica (de mentira), mas portal com conexão em erro fica parado, como no real.

## Preparação, uma única vez (passo a passo para o dono em `11-hospedagem-e-instalacao.md`)

1. **Gerenciador de Negócios** (business.facebook.com) com todas as Páginas da rede.
2. Cada Instagram precisa ser **conta profissional do tipo Empresa** (comercial), ligada à sua Página do Facebook. Só contas comerciais publicam Stories pela API.
3. **App na Meta** (developers.facebook.com), do tipo Empresa, com os produtos **Login do Facebook** e **API do Instagram com Login do Facebook**.
   - URI de redirecionamento: `https://PAINEL/index.php?p=meta-retorno`.
   - O app pode ficar em **modo de desenvolvimento**, porque só o dono (administrador do app) usa e todas as contas são dele. Dispensa a revisão de app da Meta.
4. Copiar o ID e a Chave Secreta do app para Configurações › Meta.

## Permissões pedidas no login

`pages_show_list`, `pages_read_engagement`, `pages_manage_posts`, `pages_manage_engagement`, `read_insights`, `business_management`, `instagram_basic`, `instagram_content_publish`, `instagram_manage_comments` e `instagram_manage_insights`.

## Conectar contas: o botão "Conectar com Facebook"

```
Painel ──► facebook.com/dialog/oauth (client_id, redirect_uri, state=CSRF, scope)
   ◄── ?code=…&state=…  (p=meta-retorno)
Servidor: code ──► token curto ──► token longo (~60 dias)  → configuracoes.meta_token_usuario
Servidor: GET /me/accounts?fields=id,name,access_token,picture,
          instagram_business_account{id,username,profile_picture_url}
   ──► tela "Contas disponíveis": lista Páginas e seus Instagrams
```

- O `state` é um token aleatório guardado na sessão e conferido na volta.
- **Ligar a um portal:** em Portais › Editar › Redes, um seletor mostra "Página + @instagram". Ao salvar, o portal recebe `fb_page_id`, `fb_page_nome`, `fb_page_token` (criptografado), `ig_user_id`, `ig_usuario` e `ig_foto_url`, e o sistema faz um teste de leitura. Se der certo, `conexao_status = ok`.
- **Validade:**
  - O token de Página obtido a partir de um token longo de usuário **não expira**, mas deixa de valer se a senha for trocada, a permissão revogada ou a Página removida do app.
  - O token de usuário (60 dias) só é necessário para **listar** contas. Quando estiver perto de vencer, o painel mostra "Reconecte com o Facebook para listar contas novas". As publicações não param.
- **Página sem Instagram ligado:** a lista mostra "Esta Página não tem Instagram comercial ligado" e o link da ajuda.
- **Botão "Testar conexão"** por portal: lê `GET /{page_id}?fields=name` e `GET /{ig_user_id}?fields=username`.

## Publicação (`cron/publicar.php` + `Meta\Publicador`)

A cada execução do cron:
1. Pega até 6 publicações em que `status = 'fila'`, `agendada_para <= agora` e `proxima_tentativa_em` é nulo ou já passou. Urgentes primeiro, depois as mais antigas.
2. Pega também as que estão `enviando` com `container_id` (Instagram processando) para conferir.
3. Retoma as que estão `enviando` há mais de 10 minutos sem progresso.

### Feed do Instagram (`ig_feed`)
1. `POST /{ig_user_id}/media` com `image_url = url_publica(card_feed)` e `caption = legenda final`. Guarda o `container_id` e marca `enviando`.
2. `GET /{container_id}?fields=status_code`:
   - `FINISHED`: segue.
   - `IN_PROGRESS`: espera 3 segundos e confere de novo, até 3 vezes. Se ainda não terminou, deixa para a próxima execução.
   - `ERROR` ou `EXPIRED`: erro.
3. `POST /{ig_user_id}/media_publish` com `creation_id`. Guarda o `post_id`.
4. `GET /{post_id}?fields=permalink` e guarda o `permalink`.
5. **Primeiro comentário:** se o portal tem `primeiro_comentario_ativo` e a versão tem texto, faz `POST /{post_id}/comments` com `message`. O resultado vai para `comentario_status`. Se o comentário falhar, a publicação continua `publicado`, o erro vai para o log e há uma nova tentativa na próxima execução (até 3).

### Story do Instagram (`ig_story`)
`POST /{ig_user_id}/media` com `image_url = url_publica(card_story)` e `media_type = STORIES`. Depois segue igual ao feed, sem legenda e sem comentário.

### Facebook (`fb`)
1. `POST /{page_id}/photos` com `url = url_publica(card_feed)`, `message = legenda final` e `published = true`, usando o token da Página. Guarda o `post_id`.
2. `GET /{post_id}?fields=permalink_url`.
3. **Primeiro comentário:** `POST /{post_id}/comments` com `message`, nas mesmas regras do Instagram.

### Legenda final
`legenda` da versão + `"\n\n" + assinatura_legenda` (se houver) + `"\n\nLeia mais: " + link` (se o portal tem site). Limite de 2.200 caracteres: se passar, o sistema corta a legenda no último parágrafo que couber, nunca no meio de uma frase.

### Limite de publicação do Instagram
- Antes de publicar no Instagram, consulta `GET /{ig_user_id}/content_publishing_limit?fields=quota_usage,config` (com cache de 10 minutos por conta).
- A Meta limita cada conta a 50 publicações pela API em 24 horas. Se o uso chegar a 45, adia a publicação em 1 hora e cria um alerta.

## Erros e novas tentativas

| Situação (código da Meta) | O que fazer |
|---|---|
| Token inválido (190, 102) | Para todas as publicações do portal, grava `conexao_status = erro`, cria alerta "Reconecte o portal X" e mantém a fila parada até reconectar |
| Limite de chamadas (4, 17, 32, 613) | Nova tentativa em 15 minutos, sem contar como tentativa |
| Falha ao baixar a imagem (mensagens de mídia, 9004, 2207xxx) | Nova tentativa com espera crescente. Se persistir, alerta "A Meta não conseguiu baixar o card. Confira se o painel está em HTTPS público" |
| Parâmetro inválido (100) e demais erros | Erro definitivo, com a mensagem da Meta no campo `erro` |
| Erro de rede ou 5xx | Nova tentativa com espera crescente (5, 15 e 45 minutos). Depois da 3ª falha, erro definitivo e alerta |

Toda resposta de erro da Meta vai para `logs` (sem o token).

## Métricas (`cron/metricas.php` + `Meta\Metricas`)

**Quando coletar cada publicação:** cerca de 1 h, 6 h, 24 h e 72 h depois de publicada. Stories em 1 h, 6 h e 20 h, porque somem em 24 h.

| Rede | Chamada | Campos guardados |
|---|---|---|
| Feed do Instagram | `GET /{post_id}/insights?metric=reach,views,likes,comments,shares,saved` | alcance, visualizações, curtidas, comentários, compartilhamentos, salvamentos |
| Story do Instagram | `GET /{post_id}/insights?metric=reach,views,replies` | alcance, visualizações, comentários (respostas) |
| Facebook | `GET /{post_id}?fields=reactions.summary(true),comments.summary(true),shares` e os insights do post | curtidas (reações), comentários, compartilhamentos, alcance quando disponível |

**Contas (1 vez ao dia):** `GET /{ig_user_id}?fields=followers_count` e `GET /{page_id}?fields=followers_count` gravam os seguidores do dia em `metricas_contas`.

Cada coleta grava uma linha em `metricas_posts` e atualiza as colunas `m_*` da publicação. Se a Meta recusar uma métrica (nome mudou), registra o aviso no log uma vez por dia e segue com as demais.
