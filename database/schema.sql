-- ============================================================================
--  Meu Portal de Notícias — estrutura do banco
--  MySQL 5.7+ / MariaDB 10.3+ · utf8mb4 · InnoDB
--  Executado pelo painel/instalar.php. Descrição campo a campo: docs/02-banco-de-dados.md
--  Datas são sempre gravadas pelo PHP (fuso America/Sao_Paulo).
-- ============================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Acesso e configuração
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS usuarios (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome          VARCHAR(120) NOT NULL,
  email         VARCHAR(190) NOT NULL,
  senha_hash    VARCHAR(255) NOT NULL,
  ultimo_login  DATETIME NULL,
  criado_em     DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tentativas_login (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ip_hash    CHAR(64) NOT NULL,
  criado_em  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_tentativas (ip_hash, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chave/valor. Segredos ficam criptografados (prefixo "enc1:").
CREATE TABLE IF NOT EXISTS configuracoes (
  chave          VARCHAR(80) NOT NULL,
  valor          MEDIUMTEXT NULL,
  atualizado_em  DATETIME NOT NULL,
  PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Editorias (lista única da rede)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS editorias (
  id         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome       VARCHAR(80)  NOT NULL,
  slug       VARCHAR(80)  NOT NULL,
  descricao  VARCHAR(255) NULL,           -- ajuda a IA a classificar
  sensivel   TINYINT(1)   NOT NULL DEFAULT 0, -- regras extras de cuidado (polícia, falecimentos…)
  ordem      SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  ativo      TINYINT(1)   NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uk_editorias_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Portais
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS portais (
  id                         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome                       VARCHAR(120) NOT NULL,
  slug                       VARCHAR(80)  NOT NULL,
  ativo                      TINYINT(1)   NOT NULL DEFAULT 1,
  arquivado_em               DATETIME NULL,
  cidade                     VARCHAR(120) NULL,
  uf                         CHAR(2) NULL,
  descricao                  VARCHAR(500) NULL,

  -- Identidade visual e card
  cor_primaria               CHAR(7) NOT NULL DEFAULT '#C8102E',
  cor_secundaria             CHAR(7) NOT NULL DEFAULT '#14213D',
  cor_texto                  CHAR(7) NOT NULL DEFAULT '#FFFFFF',
  logo                       VARCHAR(255) NULL,    -- caminho em uploads/
  logo_negativo              VARCHAR(255) NULL,    -- versão para fundo escuro (opcional)
  template                   VARCHAR(30) NOT NULL DEFAULT 'faixa',
  template_story             VARCHAR(30) NULL,     -- modelo só do Story; vazio = o mesmo do feed
  alinhamento_card           VARCHAR(10) NOT NULL DEFAULT 'esquerda', -- esquerda | centro
  tipografia_titulo          VARCHAR(40) NOT NULL DEFAULT 'anton',
  tipografia_apoio           VARCHAR(40) NOT NULL DEFAULT 'source-sans',
  titulo_caixa_alta          TINYINT(1) NOT NULL DEFAULT 1,
  chamada_card               VARCHAR(60) NULL,     -- ex.: "Leia na legenda"
  mostrar_data               TINYINT(1) NOT NULL DEFAULT 1,

  -- Redação
  tom_voz                    VARCHAR(30) NOT NULL DEFAULT 'informativo',
  instrucoes_ia              TEXT NULL,            -- orientações extras do dono para este portal
  assinatura_legenda         VARCHAR(300) NULL,    -- linha fixa no fim da legenda (opcional)
  primeiro_comentario_ativo  TINYINT(1) NOT NULL DEFAULT 1,
  editorias_aceitas          TEXT NULL,            -- JSON com ids; NULL = todas

  -- Agenda
  posts_dia_max              SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  hora_inicio                TIME NOT NULL DEFAULT '07:00:00',
  hora_fim                   TIME NOT NULL DEFAULT '22:00:00',
  intervalo_min              SMALLINT UNSIGNED NOT NULL DEFAULT 45, -- minutos entre posts do mesmo portal
  postar_ig_feed             TINYINT(1) NOT NULL DEFAULT 1,
  postar_ig_story            TINYINT(1) NOT NULL DEFAULT 1,
  postar_fb                  TINYINT(1) NOT NULL DEFAULT 1,

  -- Conexão Meta
  fb_page_id                 VARCHAR(40) NULL,
  fb_page_nome               VARCHAR(160) NULL,
  fb_page_token              TEXT NULL,            -- criptografado
  ig_user_id                 VARCHAR(40) NULL,
  ig_usuario                 VARCHAR(80) NULL,     -- @ sem a arroba
  ig_foto_url                VARCHAR(700) NULL,
  conexao_status             VARCHAR(20) NOT NULL DEFAULT 'nao_conectado', -- nao_conectado | ok | erro
  conexao_erro               VARCHAR(500) NULL,
  conexao_verificada_em      DATETIME NULL,

  -- Site (opcional)
  tem_site                   TINYINT(1) NOT NULL DEFAULT 0,
  dominio                    VARCHAR(190) NULL,
  site_slogan                VARCHAR(160) NULL,
  adsense_cliente            VARCHAR(40) NULL,     -- ca-pub-XXXX
  analytics_id               VARCHAR(40) NULL,     -- G-XXXX

  criado_em                  DATETIME NOT NULL,
  atualizado_em              DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_portais_slug (slug),
  UNIQUE KEY uk_portais_dominio (dominio),
  KEY idx_portais_ativo (ativo, arquivado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Fontes e regras fonte → portal
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS fontes (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nome               VARCHAR(160) NOT NULL,
  url                VARCHAR(700) NOT NULL,
  hash_url           CHAR(40) NOT NULL,                 -- sha1 da URL normalizada
  tipo               VARCHAR(10) NOT NULL DEFAULT 'rss', -- rss | html
  seletor_item       VARCHAR(255) NULL,                 -- só para html (CSS simples)
  seletor_link       VARCHAR(255) NULL,
  seletor_titulo     VARCHAR(255) NULL,
  editoria_id        SMALLINT UNSIGNED NULL,            -- editoria sugerida para tudo que vier dela
  intervalo_min      SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  palavras_bloqueio  VARCHAR(500) NULL,                 -- descarta pauta se o título contiver
  ativo              TINYINT(1) NOT NULL DEFAULT 1,
  ultima_coleta      DATETIME NULL,
  ultimo_sucesso     DATETIME NULL,
  erros_seguidos     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  ultimo_erro        VARCHAR(500) NULL,
  criado_em          DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_fontes_hash (hash_url),
  CONSTRAINT fk_fontes_editoria FOREIGN KEY (editoria_id) REFERENCES editorias(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A regra: pauta vinda da fonte X já chega com os portais ligados a X marcados.
CREATE TABLE IF NOT EXISTS portal_fonte (
  portal_id          INT UNSIGNED NOT NULL,
  fonte_id           INT UNSIGNED NOT NULL,
  palavras_exigidas  VARCHAR(500) NULL,   -- se preenchido, só pré-marca o portal quando o título/texto contiver alguma
  PRIMARY KEY (portal_id, fonte_id),
  CONSTRAINT fk_pf_portal FOREIGN KEY (portal_id) REFERENCES portais(id) ON DELETE CASCADE,
  CONSTRAINT fk_pf_fonte  FOREIGN KEY (fonte_id)  REFERENCES fontes(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Pautas, versões e publicações
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS pautas (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  origem              VARCHAR(10) NOT NULL DEFAULT 'fonte',  -- fonte | link | ditada
  fonte_id            INT UNSIGNED NULL,
  url                 VARCHAR(700) NULL,
  hash_url            CHAR(40) NOT NULL,                      -- sha1 da URL normalizada (ditada: sha1 aleatório)
  titulo_normalizado  VARCHAR(300) NULL,                      -- para achar a mesma notícia em fontes diferentes
  parecida_com        INT UNSIGNED NULL,                      -- id de pauta recente com título muito parecido (aviso)
  titulo_original     VARCHAR(500) NOT NULL,
  resumo_original     TEXT NULL,
  texto_original      MEDIUMTEXT NULL,
  imagens             TEXT NULL,                              -- JSON: [{url, local, largura, altura, legenda, origem}]
  ficha               MEDIUMTEXT NULL,                        -- JSON: ficha de fatos extraída pela IA (docs/04)
  editoria_id         SMALLINT UNSIGNED NULL,
  tom                 VARCHAR(30) NULL,                       -- sobrepõe o tom dos portais nesta pauta
  instrucoes          TEXT NULL,                              -- ditada: a ideia/texto do dono; outras: orientação extra
  modo_ditado         VARCHAR(12) NULL,                       -- fiel | desenvolver
  urgente             TINYINT(1) NOT NULL DEFAULT 0,
  portais_marcados    TEXT NULL,                              -- JSON com ids escolhidos (pré-marcados pelas regras)
  status              VARCHAR(20) NOT NULL DEFAULT 'nova',
                      -- nova | gerando | em_revisao | aprovada | publicada | descartada | erro
  erro                VARCHAR(500) NULL,
  publicada_fonte_em  DATETIME NULL,
  criado_em           DATETIME NOT NULL,
  atualizado_em       DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_pautas_hash (hash_url),
  KEY idx_pautas_status (status, criado_em),
  KEY idx_pautas_titulo (titulo_normalizado(120)),
  CONSTRAINT fk_pautas_fonte    FOREIGN KEY (fonte_id)    REFERENCES fontes(id)    ON DELETE SET NULL,
  CONSTRAINT fk_pautas_editoria FOREIGN KEY (editoria_id) REFERENCES editorias(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS versoes (
  id                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  pauta_id             INT UNSIGNED NOT NULL,
  portal_id            INT UNSIGNED NOT NULL,
  titulo_card          VARCHAR(200) NOT NULL,
  legenda              TEXT NOT NULL,
  primeiro_comentario  VARCHAR(500) NULL,
  titulo_site          VARCHAR(300) NULL,
  corpo_site           MEDIUMTEXT NULL,
  slug                 VARCHAR(200) NULL,
  foto_local           VARCHAR(255) NULL,       -- caminho em uploads/ (sempre local, mesma origem do painel)
  foto_origem_url      VARCHAR(700) NULL,       -- de onde a foto veio
  foto_origem_tipo     VARCHAR(10) NULL,        -- fonte | busca | upload
  foto_credito         VARCHAR(255) NULL,       -- só preenchido se o dono quiser creditar
  foto_foco            VARCHAR(20) NOT NULL DEFAULT '50% 50%', -- object-position do recorte
  card_feed            VARCHAR(255) NULL,       -- JPEG 1080×1350
  card_story           VARCHAR(255) NULL,       -- JPEG 1080×1920
  tom_usado            VARCHAR(30) NULL,
  alertas              TEXT NULL,               -- JSON: avisos do verificador
  status               VARCHAR(20) NOT NULL DEFAULT 'rascunho',
                       -- rascunho | aprovada | agendada | publicada | parcial | erro | descartada
  aprovada_em          DATETIME NULL,
  site_publicada_em    DATETIME NULL,
  criado_em            DATETIME NOT NULL,
  atualizado_em        DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_versao (pauta_id, portal_id),
  KEY idx_versoes_portal (portal_id, status),
  KEY idx_versoes_site (portal_id, site_publicada_em),
  KEY idx_versoes_slug (portal_id, slug(120)),
  CONSTRAINT fk_versoes_pauta  FOREIGN KEY (pauta_id)  REFERENCES pautas(id)  ON DELETE CASCADE,
  CONSTRAINT fk_versoes_portal FOREIGN KEY (portal_id) REFERENCES portais(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS publicacoes (
  id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  versao_id              INT UNSIGNED NOT NULL,
  portal_id              INT UNSIGNED NOT NULL,
  rede                   VARCHAR(10) NOT NULL,             -- ig_feed | ig_story | fb
  agendada_para          DATETIME NOT NULL,
  status                 VARCHAR(12) NOT NULL DEFAULT 'fila', -- fila | enviando | publicado | erro | cancelado
  container_id           VARCHAR(60) NULL,                 -- Instagram: container criado, aguardando processar
  post_id                VARCHAR(80) NULL,
  permalink              VARCHAR(500) NULL,
  comentario_status      VARCHAR(12) NULL,                 -- pendente | ok | erro | (NULL = não se aplica)
  comentario_id          VARCHAR(80) NULL,
  tentativas             TINYINT UNSIGNED NOT NULL DEFAULT 0,
  proxima_tentativa_em   DATETIME NULL,
  erro                   VARCHAR(1000) NULL,
  publicado_em           DATETIME NULL,
  -- últimas métricas (cache para o dashboard; histórico em metricas_posts)
  m_alcance              INT UNSIGNED NULL,
  m_visualizacoes        INT UNSIGNED NULL,
  m_curtidas             INT UNSIGNED NULL,
  m_comentarios          INT UNSIGNED NULL,
  m_compartilhamentos    INT UNSIGNED NULL,
  m_salvamentos          INT UNSIGNED NULL,
  metricas_em            DATETIME NULL,
  criado_em              DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_publicacao (versao_id, rede),
  KEY idx_pub_fila (status, agendada_para),
  KEY idx_pub_portal (portal_id, publicado_em),
  CONSTRAINT fk_pub_versao FOREIGN KEY (versao_id) REFERENCES versoes(id) ON DELETE CASCADE,
  CONSTRAINT fk_pub_portal FOREIGN KEY (portal_id) REFERENCES portais(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Métricas e consumo
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS metricas_posts (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  publicacao_id       INT UNSIGNED NOT NULL,
  coletado_em         DATETIME NOT NULL,
  alcance             INT UNSIGNED NULL,
  visualizacoes       INT UNSIGNED NULL,
  curtidas            INT UNSIGNED NULL,
  comentarios         INT UNSIGNED NULL,
  compartilhamentos   INT UNSIGNED NULL,
  salvamentos         INT UNSIGNED NULL,
  PRIMARY KEY (id),
  KEY idx_mp_pub (publicacao_id, coletado_em),
  CONSTRAINT fk_mp_pub FOREIGN KEY (publicacao_id) REFERENCES publicacoes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS metricas_contas (
  portal_id    INT UNSIGNED NOT NULL,
  rede         VARCHAR(10) NOT NULL,   -- ig | fb
  dia          DATE NOT NULL,
  seguidores   INT UNSIGNED NULL,
  alcance      INT UNSIGNED NULL,
  PRIMARY KEY (portal_id, rede, dia),
  CONSTRAINT fk_mc_portal FOREIGN KEY (portal_id) REFERENCES portais(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS uso_ia (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provedor         VARCHAR(20) NOT NULL,   -- anthropic | openai | gemini
  modelo           VARCHAR(80) NOT NULL,
  tarefa           VARCHAR(30) NOT NULL,   -- extrair | redigir | ditar | classificar | refazer | termos_foto
  pauta_id         INT UNSIGNED NULL,
  tokens_entrada   INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_saida     INT UNSIGNED NOT NULL DEFAULT 0,
  custo_usd        DECIMAL(10,6) NOT NULL DEFAULT 0,
  duracao_ms       INT UNSIGNED NOT NULL DEFAULT 0,
  sucesso          TINYINT(1) NOT NULL DEFAULT 1,
  erro             VARCHAR(500) NULL,
  criado_em        DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_uso_data (criado_em),
  CONSTRAINT fk_uso_pauta FOREIGN KEY (pauta_id) REFERENCES pautas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Alertas e logs
-- ---------------------------------------------------------------------------

-- Evita mandar o mesmo e-mail repetidas vezes.
CREATE TABLE IF NOT EXISTS alertas (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  chave         VARCHAR(120) NOT NULL,   -- ex.: "token:portal:3", "fonte:12"
  tipo          VARCHAR(30) NOT NULL,
  portal_id     INT UNSIGNED NULL,
  mensagem      VARCHAR(1000) NOT NULL,
  aberto        TINYINT(1) NOT NULL DEFAULT 1,
  enviado_em    DATETIME NULL,
  criado_em     DATETIME NOT NULL,
  resolvido_em  DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_alertas_chave (chave, aberto)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS logs (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nivel      VARCHAR(10) NOT NULL DEFAULT 'info',  -- info | aviso | erro
  contexto   VARCHAR(60) NOT NULL,
  portal_id  INT UNSIGNED NULL,
  mensagem   VARCHAR(2000) NOT NULL,
  criado_em  DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_logs_data (criado_em),
  KEY idx_logs_nivel (nivel, criado_em),
  KEY idx_logs_portal (portal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Site dos portais (módulo opcional)
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS paginas_site (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  portal_id      INT UNSIGNED NOT NULL,
  slug           VARCHAR(80) NOT NULL,     -- sobre | contato | privacidade | anuncie | ...
  titulo         VARCHAR(160) NOT NULL,
  conteudo       MEDIUMTEXT NOT NULL,      -- HTML simples gerado pelo editor do painel
  atualizado_em  DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_pagina (portal_id, slug),
  CONSTRAINT fk_pag_portal FOREIGN KEY (portal_id) REFERENCES portais(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS anuncios (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  portal_id    INT UNSIGNED NOT NULL,
  nome         VARCHAR(120) NOT NULL,      -- para o dono identificar (ex.: "Pizzaria do Zé — topo")
  posicao      VARCHAR(20) NOT NULL,       -- topo | lateral | meio_materia | rodape
  tipo         VARCHAR(10) NOT NULL DEFAULT 'imagem', -- imagem | codigo
  imagem       VARCHAR(255) NULL,
  link         VARCHAR(700) NULL,
  codigo       TEXT NULL,                  -- HTML do AdSense/parceiro
  ativo        TINYINT(1) NOT NULL DEFAULT 1,
  inicio       DATE NULL,
  fim          DATE NULL,
  impressoes   INT UNSIGNED NOT NULL DEFAULT 0,
  cliques      INT UNSIGNED NOT NULL DEFAULT 0,
  criado_em    DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_anuncios (portal_id, posicao, ativo),
  CONSTRAINT fk_anu_portal FOREIGN KEY (portal_id) REFERENCES portais(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visitas_diarias (
  portal_id      INT UNSIGNED NOT NULL,
  versao_id      INT UNSIGNED NOT NULL DEFAULT 0,  -- 0 = páginas que não são matéria (capa, editoria…)
  dia            DATE NOT NULL,
  visualizacoes  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (portal_id, versao_id, dia),
  CONSTRAINT fk_vis_portal FOREIGN KEY (portal_id) REFERENCES portais(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Migrações já aplicadas (app/Migracoes.php)
CREATE TABLE IF NOT EXISTS migracoes (
  arquivo     VARCHAR(120) NOT NULL PRIMARY KEY,
  aplicada_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
