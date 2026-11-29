# 02 — Banco de dados

O SQL completo está em `database/schema.sql`, e a carga inicial de editorias em `database/editorias.sql`. Este documento explica o papel de cada tabela, as regras que o código precisa respeitar e os estados possíveis.

## Mapa

```
usuarios        configuracoes        editorias
                                         │
portais ──┬── portal_fonte ── fontes ────┤
          │                      │       │
          │                   pautas ────┘
          │                      │
          ├────────────────── versoes (1 por pauta × portal)
          │                      │
          ├────────────────── publicacoes (1 por versão × rede) ── metricas_posts
          │
          ├── metricas_contas    ├── paginas_site    ├── anuncios    └── visitas_diarias

uso_ia · alertas · logs · tentativas_login
```

## Tabelas

### `usuarios`
Um registro só (o dono), criado pelo instalador. A tabela já admite mais de um usuário caso isso mude no futuro.

### `configuracoes`
Pares chave/valor. Os valores com prefixo `enc1:` estão criptografados. Leitura com `cfg('chave')` e gravação com `cfg_salvar('chave', $v, $secreto)`.

| Chave | Secreto | Uso |
|---|---|---|
| `ia_provedor` | não | `anthropic`, `openai` ou `gemini` |
| `ia_modelo_anthropic` / `ia_modelo_openai` / `ia_modelo_gemini` | não | Nome do modelo de cada provedor |
| `ia_chave_anthropic` / `ia_chave_openai` / `ia_chave_gemini` | **sim** | Chaves de API |
| `ia_precos` | não | JSON com o preço por milhão de tokens de entrada e saída de cada modelo, para estimar custo |
| `ia_limite_mensal_usd` | não | Teto mensal de gasto. Ao chegar a 80% avisa por e-mail; a 100% pausa a geração |
| `meta_app_id` | não | ID do app da Meta |
| `meta_app_secret` | **sim** | Segredo do app |
| `meta_versao_api` | não | Ex.: `v25.0` |
| `meta_token_usuario` | **sim** | Token longo do usuário (usado para listar Páginas) |
| `meta_token_expira` | não | Data de expiração do token do usuário |
| `meta_usuario_nome` | não | Nome da conta do Facebook conectada |
| `meta_contas` | **sim** | JSON com as Páginas, os Instagrams, as tarefas (`tasks`) e os tokens de Página encontrados no login |
| `meta_app_nome` / `meta_app_conferido_id` | não | Nome do app conferido pelo assistente de conexão e o ID que foi conferido |
| `meta_permissoes_faltando` | não | JSON com as permissões recusadas no último login |
| `brevo_chave` | **sim** | Chave de API do Brevo |
| `brevo_remetente_email` / `brevo_remetente_nome` | não | `contato@cassianogalvao.com.br` / nome exibido |
| `alerta_email_destino` | não | `cassianogalvao2020@gmail.com` |
| `alerta_resumo_diario` | não | `1` ou `0` |
| `busca_imagem_provedor` / `busca_imagem_chave` | chave **sim** | Provedor de busca de imagens na internet (ver `07-fontes-e-coleta.md`) |
| `fuso` | não | Padrão `America/Sao_Paulo` |

### `editorias`
A lista única da rede. `sensivel = 1` faz a IA aplicar regras extras de cuidado e a Mesa mostrar um aviso. `descricao` entra no prompt de classificação. A versão inicial vem de `database/editorias.sql`.

### `portais`
Uma marca da rede. Os grupos de campos são estes:
- **Identidade e card:** cores, logo, `template` (um dos 5 slugs de `05-cards-e-templates.md`), `template_story` (vazio = o mesmo do feed), `alinhamento_card` (`esquerda` ou `centro`), tipografias (slugs da lista de tipografias), caixa alta, chamada e se mostra data.
- **Redação:** `tom_voz` (um dos tons de `04-ia-jornalista.md`), `instrucoes_ia` em texto livre, assinatura da legenda e se faz o primeiro comentário.
- **Agenda:** `posts_dia_max`, janela `hora_inicio`–`hora_fim`, `intervalo_min` entre posts do mesmo portal e em quais redes posta.
- **Conexão Meta:** IDs e token da Página (criptografado), conta do Instagram e status da conexão.
- **Site:** `tem_site`, `dominio` (único), slogan, AdSense e Analytics.

`editorias_aceitas` guarda um JSON com os ids das editorias que o portal recebe. `NULL` significa todas.

**Arquivar** grava `ativo = 0` e `arquivado_em = agora()`. **Excluir** é definitivo: apaga o registro (as tabelas filhas caem em cascata) e a pasta `uploads/portais/{id}/`.

### `fontes` e `portal_fonte`
Uma fonte é única na rede (`hash_url`). Se dois portais cadastram a mesma URL, os dois apontam para o mesmo registro de `fontes`.

A **regra de pré-seleção** é `portal_fonte`: toda pauta vinda da fonte X chega com os portais ligados a X já marcados. O campo opcional `palavras_exigidas` restringe essa marcação. Por exemplo, um portal só de esportes pode receber da fonte "Prefeitura" apenas o que tiver "esporte" ou "Friburguense".

`erros_seguidos` cresce a cada falha de coleta e zera no sucesso. Com 5 erros seguidos, o sistema avisa por e-mail.

### `pautas`
Uma notícia, única na rede.
- `hash_url` impede coletar duas vezes a mesma URL.
- `titulo_normalizado` (minúsculas, sem acento, sem pontuação e sem palavras vazias) serve para avisar que a mesma notícia veio por outra fonte. Quando a semelhança é alta, `parecida_com` guarda o id da outra pauta, a Mesa mostra "parece repetida" com link para ela, e o dono decide.
- `imagens` é um JSON com as fotos encontradas e já baixadas para `uploads/pautas/{id}/`.
- `ficha` é o JSON da ficha de fatos extraída pela IA (`04-ia-jornalista.md`), reaproveitado quando o dono pede para reescrever.
- `portais_marcados` é um JSON com os ids dos portais escolhidos.

**Estados da pauta:**

```
nova ──► gerando ──► em_revisao ──► aprovada ──► publicada
  │          │            │
  │          └► erro ─────┤ (tentar de novo volta para gerando)
  └──────────────────────►└──► descartada
```

- `nova`: chegou e está esperando o dono abrir.
- `gerando`: a IA está escrevendo as versões.
- `em_revisao`: as versões existem e estão na folha de contato.
- `aprovada`: pelo menos uma versão foi aprovada e agendada.
- `publicada`: todas as publicações agendadas terminaram (com sucesso ou com erro definitivo).
- `descartada`: o dono descartou a pauta. A coleta também usa este estado para guardar endereços "vistos" que não devem voltar (antigos, bloqueados, repetidos); nesse caso `erro` traz o motivo e a Mesa não mostra a linha (ver `07-fontes-e-coleta.md`).
- `erro`: a geração falhou e o motivo fica em `erro`.

### `versoes`
A pauta escrita para um portal. A chave única é `(pauta_id, portal_id)`.

`foto_local` é sempre um arquivo dentro de `uploads/`. Foto da internet é baixada antes de ir para a versão, porque a conversão do card em imagem no navegador só funciona com imagens da mesma origem (ver `05-cards-e-templates.md`).

**Estados da versão:**
- `rascunho`: gerada e editável.
- `aprovada`: o dono aprovou e os cards ainda estão sendo enviados.
- `agendada`: os cards já estão salvos e as publicações foram criadas.
- `publicada`: todas as redes deram certo.
- `parcial`: alguma rede falhou de forma definitiva.
- `erro`: todas as redes falharam.
- `descartada`: o dono tirou o portal desta pauta.

### `publicacoes`
Uma linha por versão e rede (`ig_feed`, `ig_story`, `fb`). É a fila do `cron/publicar.php`.

**Estados:** `fila` → `enviando` → `publicado`, ou `erro`. O estado `cancelado` vale quando o dono cancela antes de sair.

Se `enviando` ficar parado por mais de 10 minutos, o cron trata como travado e tenta de novo. As novas tentativas são no máximo 3, com espera crescente (5, 15 e 45 minutos) gravada em `proxima_tentativa_em`.

O primeiro comentário tem estado próprio (`comentario_status`), para que uma falha nele não marque o post inteiro como erro.

As colunas `m_*` guardam as métricas mais recentes, para o dashboard não precisar varrer o histórico.

### `metricas_posts` e `metricas_contas`
- `metricas_posts` é o histórico de coletas: na 1ª hora, em 6 h, 24 h e 72 h depois da publicação.
- `metricas_contas` guarda os seguidores e o alcance diários de cada conta.

### `uso_ia`
Uma linha por chamada à IA, com tokens e custo estimado (a partir de `ia_precos`). Alimenta o quadro de consumo e o teto mensal.

### `alertas`
Evita repetir e-mails. Um alerta com a mesma `chave` aberta não é reenviado. Quando o problema some (por exemplo, o token voltou a funcionar), o alerta é fechado (`aberto = 0`, `resolvido_em`).

### `logs`
Registro técnico e de auditoria: quem aprovou o quê, erros de cron e respostas de erro da Meta. A limpeza apaga o que tem mais de 90 dias.

### `paginas_site`, `anuncios` e `visitas_diarias`
São do módulo de site (`10-site-dos-portais.md`). A contagem de visitas é agregada por dia, sem guardar IP, para não lidar com dado pessoal.

## Convenções

- Booleanos são `TINYINT(1)` com valor 0 ou 1.
- Listas pequenas ficam em colunas `TEXT` com JSON, sempre lidas e gravadas por funções do núcleo, nunca montadas à mão.
- Estados são strings curtas, validadas no PHP contra a lista deste documento.
- Exclusões em cascata vêm das chaves estrangeiras. Arquivos em `uploads/` são apagados pelo PHP.

## Migrações

Cada mudança de tabela vira um arquivo em `database/migracoes/AAAAMMDD_descricao.sql` (um comando por `;`). `app/Migracoes.php` roda os que faltam a cada acesso ao painel e anota o nome na tabela `migracoes` (`arquivo` PK, `aplicada_em`). Assim o banco acompanha o código que chega pelo git, sem phpMyAdmin. Comando que falha só porque a coluna ou a tabela já existe conta como feito (banco novo, criado pelo `schema.sql`, que já traz tudo).
