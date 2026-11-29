<?php
declare(strict_types=1);

/**
 * Catálogo de modelos de card e tipografias. O visual fica em painel/assets/templates/*.css,
 * a montagem em painel/assets/js/cards.js. Especificação: docs/05-cards-e-templates.md
 */
final class Cards
{
    public const TEMPLATES = [
        'faixa'    => ['Faixa', 'Foto em tela cheia com faixa sólida na cor principal embaixo.'],
        'degrade'  => ['Degradê', 'Foto em tela cheia escurecendo para baixo, título grande sobre ela.'],
        'moldura'  => ['Moldura', 'Foto numa janela com filete colorido, título no fundo de apoio.'],
        'manchete' => ['Manchete', 'Título grande no topo, na cor principal, e foto embaixo.'],
        'plantao'  => ['Plantão', 'Barra no topo e título numa caixa branca sobre a foto.'],
    ];

    /** slug => [nome no painel, família CSS em cards-fontes.css] */
    public const FONTES_TITULO = [
        'anton'               => ['Anton (condensada, impacto)', 'Card Anton'],
        'roboto-condensed'    => ['Roboto Condensed (condensada, neutra)', 'Card Roboto Condensed'],
        'open-sans-condensed' => ['Open Sans Condensed (condensada, legível)', 'Card Open Sans Condensed'],
        'archivo-black'       => ['Archivo Black (larga e pesada)', 'Card Archivo Black'],
        'montserrat'          => ['Montserrat (geométrica, moderna)', 'Card Montserrat'],
        'poppins'             => ['Poppins (geométrica, amigável)', 'Card Poppins'],
        'fira-sans'           => ['Fira Sans Black (forte, jornalística)', 'Card Fira Sans Black'],
        'inter'               => ['Inter Black (neutra, pesada)', 'Card Inter Black'],
        'bitter'              => ['Bitter (serifa de jornal)', 'Card Bitter'],
        'lora'                => ['Lora (serifa elegante)', 'Card Lora'],
    ];

    public const FONTES_APOIO = [
        'source-sans' => ['Source Sans 3', 'Card Source Sans'],
        'inter'       => ['Inter', 'Card Inter'],
        'roboto'      => ['Roboto', 'Card Roboto'],
        'open-sans'   => ['Open Sans', 'Card Open Sans'],
        'fira-sans'   => ['Fira Sans', 'Card Fira Sans'],
    ];

    public static function familiaTitulo(string $slug): string
    {
        return (self::FONTES_TITULO[$slug] ?? self::FONTES_TITULO['anton'])[1];
    }

    public static function familiaApoio(string $slug): string
    {
        return (self::FONTES_APOIO[$slug] ?? self::FONTES_APOIO['source-sans'])[1];
    }

    /** Dados visuais do portal no formato que cards.js espera (vai para um atributo data-*). */
    public static function visualDoPortal(array $p): array
    {
        return [
            'template'      => isset(self::TEMPLATES[$p['template'] ?? '']) ? $p['template'] : 'faixa',
            'templateStory' => isset(self::TEMPLATES[$p['template_story'] ?? '']) ? $p['template_story'] : null,
            'alinhamento'   => ($p['alinhamento_card'] ?? '') === 'centro' ? 'centro' : 'esquerda',
            'corPrimaria'   => $p['cor_primaria'] ?? '#C8102E',
            'corSecundaria' => $p['cor_secundaria'] ?? '#14213D',
            'corTexto'      => $p['cor_texto'] ?? '#FFFFFF',
            'fonteTitulo'   => self::familiaTitulo((string) ($p['tipografia_titulo'] ?? 'anton')),
            'fonteApoio'    => self::familiaApoio((string) ($p['tipografia_apoio'] ?? 'source-sans')),
            'caixaAlta'     => (bool) ($p['titulo_caixa_alta'] ?? true),
            'chamada'       => (string) ($p['chamada_card'] ?? ''),
            'mostrarData'   => (bool) ($p['mostrar_data'] ?? true),
            'logo'          => !empty($p['logo']) ? url_upload($p['logo']) : null,
            'logoNegativo'  => !empty($p['logo_negativo']) ? url_upload($p['logo_negativo']) : null,
            'perfil'        => !empty($p['ig_usuario']) ? '@' . $p['ig_usuario'] : (string) ($p['nome'] ?? ''),
            'nome'          => (string) ($p['nome'] ?? ''),
        ];
    }
}
