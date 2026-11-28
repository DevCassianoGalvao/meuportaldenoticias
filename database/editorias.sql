-- Carga inicial das editorias (lista única da rede, foco em portal de cidade — Nova Friburgo/RJ).
-- Pode ser editada depois pelo painel. "sensivel = 1" ativa regras extras de cuidado da IA e da Mesa.

INSERT IGNORE INTO editorias (nome, slug, descricao, sensivel, ordem) VALUES
('Cidade',                 'cidade',            'Cotidiano, serviços municipais, bairros, fatos gerais da cidade', 0, 10),
('Política',               'politica',          'Prefeitura, Câmara de Vereadores, deputados da região, eleições, decisões do poder público', 1, 20),
('Polícia',                'policia',           'Ocorrências, prisões, operações, investigações, crimes', 1, 30),
('Trânsito e Rodovias',    'transito',          'Acidentes, interdições, obras em vias, RJ-116, RJ-130, RJ-150, transporte público', 0, 40),
('Clima e Defesa Civil',   'clima',             'Previsão, frio, chuvas, alertas, deslizamentos, sirenes, avisos da Defesa Civil', 0, 50),
('Saúde',                  'saude',             'Hospitais, postos, vacinação, campanhas, surtos, atendimento público', 0, 60),
('Educação',               'educacao',          'Escolas, universidades, matrículas, calendário escolar, vestibular', 0, 70),
('Economia e Negócios',    'economia',          'Comércio, indústria, moda íntima, empresas que abrem ou fecham, preços', 0, 80),
('Empregos e Concursos',   'empregos',          'Vagas, cursos, concursos públicos, processos seletivos', 0, 90),
('Obras e Infraestrutura', 'obras',             'Obras públicas, pavimentação, contenção de encostas, saneamento', 0, 100),
('Utilidade Pública',      'utilidade-publica', 'Falta de água ou luz, horários, documentos, serviços, avisos à população', 0, 110),
('Meio Ambiente',          'meio-ambiente',     'Parques, unidades de conservação, rios, queimadas, coleta de lixo', 0, 120),
('Cultura e Agenda',       'cultura',           'Shows, festas, exposições, teatro, eventos, programação do fim de semana', 0, 130),
('Turismo e Gastronomia',  'turismo',           'Lumiar, São Pedro da Serra, Mury, roteiros, restaurantes, festivais', 0, 140),
('Esportes',               'esportes',          'Friburguense, esporte amador, corridas, competições na cidade', 0, 150),
('Distritos e Zona Rural', 'distritos',         'Comunidades dos distritos, agricultura, produção de hortaliças e flores', 0, 160),
('Região Serrana',         'regiao-serrana',    'Teresópolis, Petrópolis, Bom Jardim, Cantagalo, Cordeiro e vizinhos', 0, 170),
('Rio e Brasil',           'rio-e-brasil',      'Notícias do estado e do país com impacto na cidade', 0, 180),
('Falecimentos',           'falecimentos',      'Notas de pesar, velórios e sepultamentos', 1, 190),
('Animais',                'animais',           'Pets, resgates, adoção, causa animal, fauna silvestre', 0, 200),
('Gente e Comunidade',     'comunidade',        'Histórias de moradores, solidariedade, campanhas, conquistas', 0, 210),
('Curiosidades',           'curiosidades',      'Fatos inusitados, história da cidade, efemérides', 0, 220);
