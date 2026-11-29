# 01 — Arquitetura

## Visão de componentes

```
┌───────────────────────────── Hospedagem cPanel ─────────────────────────────┐
│                                                                             │
│  painel.SEUDOMINIO  ──►  /rede/painel   (painel + mídia pública /uploads)   │
│  portal-a.com.br    ──►  /rede/site     (site dos portais que têm site)     │
│  portal-b.com.br    ──►  /rede/site                                         │
│                                                                             │
│  Cron do cPanel     ──►  /rede/cron/*.php                                   │
│                                                                             │
│  /rede/app   núcleo PHP compartilhado (banco, IA, Meta, coleta, e-mail…)    │
│  MySQL       um banco só para a rede toda                                   │
└─────────────────────────────────────────────────────────────────────────────┘
          │ HTTPS de saída                                     ▲ HTTPS de entrada
          ▼                                                    │
  Provedores de IA · Graph API da Meta · Brevo · busca de imagens · sites das fontes
                                                               │
                                            A Meta baixa os cards de /uploads
```

## Estrutura de pastas

Tudo fica em `/home/USUARIO/rede/`, **fora** do `public_html`. Só `painel/` e `site/` são raízes de domínio. Todo o resto é inacessível pelo navegador.

```
rede/
├── .htaccess                  manda todo endereço para painel/ quando esta pasta é a raiz do domínio
├── config.php                 ← criado por painel/configurar.php ou a partir de config.exemplo.php (não vai para o Git)
├── config.exemplo.php
├── app/                       ← núcleo (classes e funções)
│   ├── bootstrap.php          carrega config, sessão, autoload simples
│   ├── helpers.php            e(), url(), csrf, cripto, uploads, logs, cfg()
│   ├── Db.php                 PDO
│   ├── Auth.php               login, sessão, limite de tentativas
│   ├── Portais.php            CRUD, duplicar, arquivar, excluir
│   ├── Editorias.php
│   ├── Fontes.php             cadastro de fontes e regras fonte→portal
│   ├── Coletor.php            lê RSS/HTML, extrai matéria e fotos
│   ├── Extrator.php           extração de texto e imagens de uma página (DOM)
│   ├── Pautas.php             criação, deduplicação, estados, pré-seleção de portais
│   ├── Url.php                normalização e junção de endereços
│   ├── Texto.php              título normalizado, Jaccard, termos sem acento
│   ├── Cron.php               trava (flock), prazo de 45 s, horário da última execução
│   ├── Ia/
│   │   ├── Provedor.php       interface comum
│   │   ├── Anthropic.php
│   │   ├── OpenAi.php
│   │   ├── Gemini.php
│   │   ├── Jornalista.php     monta prompts, valida JSON, registra uso
│   │   └── Verificador.php    confere números e nomes contra a fonte
│   ├── Fotos.php              baixa, recorta, distribui fotos entre versões; busca externa
│   ├── Agenda.php             calcula horários escalonados
│   ├── Meta/
│   │   ├── Cliente.php        chamadas HTTP à Graph API, erros, versões
│   │   ├── Conexao.php        OAuth, troca de tokens, lista de Páginas/IG
│   │   ├── Publicador.php     feed, stories, facebook, 1º comentário
│   │   └── Metricas.php       insights
│   ├── Email.php              Brevo
│   ├── Alertas.php            regras de quando avisar e anti-repetição
│   ├── Http.php               wrapper cURL (timeout, retries, user-agent, modo simulado)
│   ├── Versoes.php            gerar, editar, fotos e bloqueios das versões
│   ├── Monitor.php            consultas da tela Monitorar
│   ├── Backup.php             cópia e restauração do banco sem mysqldump
│   ├── Ajuda.php              lê os tópicos de ajuda/ e converte o Markdown pequeno em HTML
│   └── Site/                  roteamento e consultas do site público
├── ajuda/                     textos da central de ajuda (NN-slug.md), fora da raiz pública
├── cron/
│   ├── coletar.php            a cada 5 min
│   ├── publicar.php           a cada 1–2 min
│   ├── metricas.php           a cada 15 min
│   ├── tokens.php             1x por dia (verifica validade dos tokens da Meta)
│   ├── limpeza.php            1x por dia (arquivos e logs antigos)
│   └── backup.php             1x por semana (cópia do banco em storage/backups/)
├── database/
│   ├── schema.sql
│   ├── editorias.sql          carga inicial das editorias
│   └── migracoes/             mudanças de tabela, aplicadas sozinhas por app/Migracoes.php
├── painel/                    ← raiz do subdomínio do painel
│   ├── index.php              roteador do painel (?p=mesa, ?p=portais…)
│   ├── instalar.php           instalador (se trava depois de usado)
│   ├── paginas/               uma página por tela (mesa.php, portais.php…)
│   ├── api/                   endpoints JSON usados pelo JS (salvar-versao.php, enviar-card.php…)
│   ├── assets/
│   │   ├── css/  js/  img/
│   │   ├── fontes/            tipografias do painel; fontes/cards/ tem as dos cards (woff)
│   │   ├── templates/         base.css + os 5 templates de card (CSS)
│   │   └── vendor/            html-to-image (MIT) e licença
│   └── uploads/               mídia pública: logos, fotos, cards (sem execução de PHP)
├── site/                      ← raiz dos domínios dos portais com site
│   ├── index.php              identifica o portal pelo domínio
│   └── tema/
├── storage/                   logs, cache, travas do cron (bloqueado por .htaccess)
├── testes/
│   └── respostas/             respostas gravadas para o modo simulado das integrações
└── ferramentas/               scripts só de desenvolvimento (ex.: gerar_fontes.py). Não rodam na hospedagem.
```

> **Por que `uploads/` fica no painel:** o Instagram exige uma URL pública para baixar a imagem. Os cards ficam em `https://painel.SEUDOMINIO/uploads/...`. O site dos portais usa as mesmas URLs absolutas.

## Roteamento do painel

`painel/index.php?p=NOME` carrega `painel/paginas/NOME.php`, com lista branca de nomes permitidos. Todas as páginas usam o mesmo layout (`paginas/_layout.php`). Endpoints chamados pelo JavaScript ficam em `painel/api/*.php`, respondem JSON e exigem login e CSRF (cabeçalho `X-CSRF`).

Sem reescrita de URL obrigatória no painel, para funcionar em qualquer cPanel. O site público usa `.htaccess` com `mod_rewrite` (ver `10-site-dos-portais.md`).

## Cron

Configurado em "Cron Jobs" no cPanel:

| Script | Frequência | O que faz |
|---|---|---|
| `cron/coletar.php` | `*/5 * * * *` | Lê as fontes que já passaram do intervalo e cria pautas novas |
| `cron/publicar.php` | `* * * * *` (ou `*/2`) | Publica o que está na fila com horário vencido |
| `cron/metricas.php` | `*/15 * * * *` | Atualiza métricas dos posts das últimas 72 h |
| `cron/tokens.php` | `10 7 * * *` | Testa os tokens da Meta e avisa se algum falhou |
| `cron/limpeza.php` | `30 3 * * *` | Apaga fotos de pautas descartadas há mais de 7 dias e logs com mais de 90 dias |
| `cron/backup.php` | `0 4 * * 0` | Cópia dos dados do banco em `storage/backups/` (fica com as 4 últimas) |

Comando: `/usr/local/bin/php /home/USUARIO/rede/cron/publicar.php >/dev/null 2>&1`. O caminho do PHP pode variar; o instalador mostra o certo.

Regras de todo script de cron:
- Abre uma trava com `flock` em `storage/travas/NOME.lock` e sai se já houver outro rodando.
- Para de pegar trabalho novo aos 45 segundos de execução.
- Recusa rodar pelo navegador (`PHP_SAPI !== 'cli'` → 403).
- Registra início, fim e erros com `registrar_log('info'|'erro', 'cron:NOME', ...)`.

## Modo simulado das integrações

`config.php` → `'simular' => ['meta' => true, 'ia' => false, 'http' => false, ...]` (`http` é o acesso às fontes e fotos; ver `07-fontes-e-coleta.md`). Com a chave ligada, a classe de integração não faz a chamada real: lê a resposta de `testes/respostas/{servico}/{operacao}.json` e registra no log. Serve para desenvolver e testar telas sem gastar créditos ou postar de verdade.

## Segurança

- **Login:** um usuário só, com senha `password_hash`. Depois de 5 tentativas erradas por IP em 15 minutos, o login trava por 15 minutos. A sessão é regenerada no login e o cookie é `HttpOnly`, `SameSite=Lax` e `Secure`.
- **CSRF** em todo POST e em todo `fetch` que altera dados.
- **Segredos:** `config.php` fica fora da raiz pública. Chaves de IA, token da Meta e chave do Brevo ficam criptografados no banco com AES-256-GCM, usando uma chave derivada de `chave_app`.
- **Uploads:**
  - As imagens são redesenhadas pelo GD antes de salvar.
  - `uploads/.htaccess` desliga a execução de PHP e a listagem de pastas.
  - Nomes de arquivo são sempre gerados pelo sistema.
- **Fotos baixadas da internet:**
  - Só por `http` ou `https`, portas 80 e 443, com limite de 12 MB e timeout de 15 segundos.
  - IPs internos são bloqueados (proteção contra SSRF) em cada endereço e em cada redirecionamento: 127.0.0.0/8, 10/8, 172.16/12, 192.168/16, 169.254/16, 100.64/10, ::1, fc00::/7 e fe80::/10. O IP conferido é o que a conexão usa.
  - O conteúdo precisa ser uma imagem válida.
- **Cabeçalhos do painel:** `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin` e uma `Content-Security-Policy` que só libera scripts, fontes e conexões do próprio painel (mais `data:` e `blob:` em `img-src`, por causa da conversão de cards). Estilos inline ficam liberados (`style-src 'self' 'unsafe-inline'`) porque cada portal pinta seus chips e miniaturas com as próprias cores; scripts inline continuam proibidos.

## Padrões de código

- Classes em `app/` com métodos estáticos simples ou instâncias leves. Sem injeção de dependência.
- Carregamento: `bootstrap.php` registra um `spl_autoload_register` que mapeia `Meta\Publicador` → `app/Meta/Publicador.php`.
- Respostas JSON: `responder_json(['ok' => true, ...])` e `responder_erro('mensagem', 422)`.
- Validação de entrada com os helpers `post()`, `post_int()`, `post_bool()` e `cor_valida()`.
- HTTP de saída sempre por `Http::get/post/json`, com timeout de 20 segundos, 2 novas tentativas em erro 5xx ou de rede, e user-agent `MeuPortalDeNoticias/VERSAO`.
