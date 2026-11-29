-- Modelo do Story separado do feed (vazio = o mesmo do feed) e alinhamento do texto do card.
ALTER TABLE portais ADD COLUMN template_story VARCHAR(30) NULL;
ALTER TABLE portais ADD COLUMN alinhamento_card VARCHAR(10) NOT NULL DEFAULT 'esquerda';
