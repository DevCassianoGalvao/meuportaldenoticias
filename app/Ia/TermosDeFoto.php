<?php
declare(strict_types=1);

namespace Ia;

/**
 * Converte o assunto de uma pauta ("Bolsa Atleta de Friburgo abre inscrições") em buscas curtas em inglês para
 * banco de fotos ("athlete training", "runner track"). O acervo do Pixabay é marcado em inglês, e uma frase inteira
 * em português traz fotos sem relação. Uma chamada pequena à IA, guardada em cache; sem IA, usa as palavras
 * principais em português.
 */
final class TermosDeFoto
{
    private const PALAVRAS_VAZIAS = ['a', 'o', 'as', 'os', 'de', 'da', 'do', 'das', 'dos', 'e', 'em', 'no', 'na', 'nos', 'nas', 'um', 'uma',
        'para', 'por', 'com', 'sem', 'que', 'se', 'ao', 'aos', 'à', 'às', 'é', 'são', 'foi', 'será', 'abre', 'abrem', 'tem', 'têm', 'após',
        'sobre', 'entre', 'até', 'mais', 'menos', 'nesta', 'neste', 'nessa', 'nesse', 'segunda-feira', 'terça-feira', 'quarta-feira',
        'quinta-feira', 'sexta-feira', 'sábado', 'domingo', 'hoje', 'amanhã', 'friburgo', 'nova', 'rj', 'cidade', 'município'];

    /** Nome da editoria em inglês, como última busca (nunca nas editorias sensíveis). */
    public const EDITORIAS = [
        'cidade' => 'city street', 'transito' => 'traffic road', 'clima' => 'heavy rain', 'saude' => 'health care',
        'educacao' => 'school classroom', 'economia' => 'shop commerce', 'empregos' => 'job interview', 'obras' => 'road construction',
        'utilidade-publica' => 'public service', 'meio-ambiente' => 'nature forest', 'cultura' => 'concert stage', 'turismo' => 'mountain village',
        'esportes' => 'sports', 'distritos' => 'farm vegetables', 'regiao-serrana' => 'mountains', 'animais' => 'dog cat',
        'comunidade' => 'community people', 'curiosidades' => 'old town',
    ];

    /**
     * @return array{consultas: string[], idioma: string} idioma "en" (traduzido) ou "pt" (sem IA)
     */
    public static function paraBanco(string $texto, ?int $pautaId = null): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
        if ($texto === '') {
            return ['consultas' => [], 'idioma' => 'pt'];
        }
        $arq = PASTA_STORAGE . '/cache/termos-foto-' . sha1(mb_strtolower($texto)) . '.json';
        if (is_file($arq)) {
            $c = json_decode((string) file_get_contents($arq), true);
            if (is_array($c) && !empty($c['consultas'])) {
                return ['consultas' => $c['consultas'], 'idioma' => 'en'];
            }
        }
        try {
            $d = Cliente::chamar('termos_foto', $pautaId,
                'Você ajuda um jornal a achar foto ilustrativa num banco de fotos gratuito (Pixabay), cujo acervo é marcado em inglês.',
                "Assunto da notícia (português): {$texto}\n\n"
                . "Escreva de 2 a 3 buscas curtas em inglês, de 1 a 3 palavras cada, que tragam fotos genéricas que ilustrem o assunto. "
                . "Pense no que aparece na foto (pessoas, objetos, lugares, ações), não em nomes próprios, siglas, cidades ou programas do governo. "
                . "Exemplos: \"Bolsa Atleta abre inscrições\" -> [\"athlete training\", \"runner track\", \"sports competition\"]; "
                . "\"Procura por testes de HIV cresce\" -> [\"blood test\", \"medical laboratory\", \"red ribbon\"]; "
                . "\"Ponte interditada para obras\" -> [\"bridge construction\", \"road closed\"].",
                Esquemas::termosFoto(), 200);
            $consultas = array_slice(array_values(array_filter(array_map(
                fn($t) => mb_substr(trim((string) $t), 0, 60), (array) ($d['consultas'] ?? [])))), 0, 3);
            if ($consultas) {
                @mkdir(dirname($arq), 0755, true);
                @file_put_contents($arq, json_encode(['consultas' => $consultas]));
                return ['consultas' => $consultas, 'idioma' => 'en'];
            }
        } catch (\Throwable $e) {
            registrar_log('aviso', 'fotos', 'Não consegui traduzir os termos da foto: ' . $e->getMessage());
        }
        return ['consultas' => [self::palavrasPrincipais($texto)], 'idioma' => 'pt'];
    }

    /** "Bolsa Atleta de Friburgo abre inscrições na segunda-feira" -> "bolsa atleta inscrições" */
    public static function palavrasPrincipais(string $texto): string
    {
        $palavras = preg_split('/[^\p{L}\p{N}-]+/u', mb_strtolower($texto)) ?: [];
        $boas = array_values(array_filter($palavras, fn($p) => mb_strlen($p) > 2 && !in_array($p, self::PALAVRAS_VAZIAS, true)));
        return implode(' ', array_slice($boas, 0, 3));
    }
}
