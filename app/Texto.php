<?php
declare(strict_types=1);

/** Funções de texto usadas na busca de notícias repetidas e nas palavras de filtro. */
final class Texto
{
    private const PALAVRAS_VAZIAS = [
        'a', 'o', 'as', 'os', 'um', 'uma', 'de', 'do', 'da', 'dos', 'das', 'em', 'no', 'na', 'nos', 'nas',
        'por', 'para', 'pra', 'com', 'sem', 'ao', 'aos', 'e', 'ou', 'que', 'se', 'sua', 'seu', 'apos', 'sobre',
    ];

    /**
     * Texto puro para Instagram e Facebook, que não interpretam HTML nem Markdown:
     * quebras viram linhas, item de lista vira "•", tags somem e entidades viram caracteres.
     */
    public static function paraRede(string $s): string
    {
        $s = str_replace("\r", '', $s);
        $s = preg_replace('/<!--.*?-->/s', '', $s) ?? $s;
        $s = preg_replace('/<br\s*\/?>/i', "\n", $s) ?? $s;
        $s = preg_replace('/<li\b[^>]*>\s*/i', '• ', $s) ?? $s;
        $s = preg_replace('/<\/li\s*>\s*/i', "\n", $s) ?? $s;
        $s = preg_replace('/<\/(p|div|h[1-6]|ul|ol|blockquote)\s*>/i', "\n\n", $s) ?? $s;
        $s = preg_replace('/<\/?[a-z][a-z0-9]*\b[^>]*>/i', '', $s) ?? $s;
        for ($i = 0; $i < 2; $i++) { // pega também o que veio codificado duas vezes (&amp;quot;)
            $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $s = str_replace("\u{00A0}", ' ', $s);
        $s = preg_replace('/(\*\*|__)(.+?)\1/su', '$2', $s) ?? $s; // negrito de Markdown
        $s = preg_replace('/^\s*#{1,6}\s+/mu', '', $s) ?? $s;     // título de Markdown
        $s = preg_replace('/[ \t]+\n/u', "\n", $s) ?? $s;
        $s = preg_replace("/\n{3,}/", "\n\n", $s) ?? $s;
        return trim($s);
    }

    /** Minúsculas e sem acento, sem depender de locale ou da extensão intl. */
    public static function semAcento(string $s): string
    {
        $s = mb_strtolower($s);
        return strtr($s, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);
    }

    /** Título para comparar notícias: sem acento, sem pontuação e sem palavras vazias. */
    public static function tituloNormalizado(string $titulo): string
    {
        return implode(' ', self::palavras($titulo));
    }

    /** @return string[] */
    public static function palavras(string $texto): array
    {
        $s = preg_replace('/[^a-z0-9]+/', ' ', self::semAcento($texto)) ?? '';
        $saida = [];
        foreach (explode(' ', trim($s)) as $p) {
            if ($p !== '' && !in_array($p, self::PALAVRAS_VAZIAS, true)) {
                $saida[$p] = $p;
            }
        }
        return array_values($saida);
    }

    /** Similaridade de Jaccard entre dois títulos já normalizados (0 a 1). */
    public static function jaccard(string $a, string $b): float
    {
        $x = array_filter(explode(' ', $a));
        $y = array_filter(explode(' ', $b));
        if (!$x || !$y) {
            return 0.0;
        }
        $x = array_unique($x);
        $y = array_unique($y);
        $uniao = count(array_unique(array_merge($x, $y)));
        return $uniao === 0 ? 0.0 : count(array_intersect($x, $y)) / $uniao;
    }

    /** Lista de termos separados por vírgula, ponto e vírgula ou quebra de linha, já sem acento. */
    public static function termos(?string $lista): array
    {
        $saida = [];
        foreach (preg_split('/[,;\n]+/', (string) $lista) ?: [] as $t) {
            $t = trim(self::semAcento($t));
            if ($t !== '') {
                $saida[] = $t;
            }
        }
        return $saida;
    }

    /** O texto contém pelo menos um dos termos (sem diferenciar maiúsculas nem acentos)? */
    public static function contemAlgum(string $texto, array $termos): bool
    {
        $t = self::semAcento($texto);
        foreach ($termos as $termo) {
            if ($termo !== '' && str_contains($t, $termo)) {
                return true;
            }
        }
        return false;
    }

    /** Espaços normalizados, inclusive o espaço sem quebra. */
    public static function limpar(string $s): string
    {
        $s = str_replace(["\xC2\xA0", "\xE2\x80\x8B"], ' ', $s);
        return trim(preg_replace('/[ \t\r\f\v]+/u', ' ', $s) ?? $s);
    }
}
