<?php
declare(strict_types=1);

namespace Fotos;

/**
 * Pixabay, banco de fotos gratuito. Docs: https://pixabay.com/api/docs/
 * Regras da API: guardar as respostas por 24 horas, baixar a foto para o servidor (nunca apontar para o Pixabay)
 * e mostrar de onde a foto veio. O crédito fica "Autor/Pixabay".
 */
final class Pixabay extends Busca
{
    private const VALIDADE_CACHE = 86400;

    public function __construct(private string $chave)
    {
    }

    /** Buscas usadas na última chamada (para a Mesa mostrar o que foi procurado). @var string[] */
    public array $consultasUsadas = [];

    /** Texto em português do dono ou da pauta: vira 2 ou 3 buscas em inglês antes de ir ao Pixabay. */
    public function buscar(string $termos, ?int $pautaId = null): array
    {
        $t = \Ia\TermosDeFoto::paraBanco($termos, $pautaId);
        return $this->buscarConsultas($t['consultas'], $t['idioma']);
    }

    /**
     * Uma busca por consulta, resultados intercalados (o 1º de cada, depois o 2º…), sem repetir foto.
     * @param string[] $consultas
     */
    public function buscarConsultas(array $consultas, string $idioma = 'en'): array
    {
        $this->consultasUsadas = array_values(array_filter(array_map('trim', $consultas)));
        $listas = [];
        foreach ($this->consultasUsadas as $c) {
            $listas[] = $this->consultar($c, $idioma);
        }
        $saida = [];
        $vistas = [];
        for ($i = 0; $i < 20 && count($saida) < 24; $i++) {
            foreach ($listas as $l) {
                if (isset($l[$i]) && !isset($vistas[$l[$i]['imagem']])) {
                    $vistas[$l[$i]['imagem']] = true;
                    $saida[] = $l[$i];
                }
            }
        }
        return $saida;
    }

    private function consultar(string $termos, string $idioma): array
    {
        $params = [
            'key' => $this->chave, 'q' => mb_substr($termos, 0, 100), 'lang' => $idioma === 'pt' ? 'pt' : 'en', 'image_type' => 'photo',
            'safesearch' => 'true', 'per_page' => 12, 'min_width' => 1080,
        ];
        $arquivoCache = PASTA_STORAGE . '/cache/pixabay-' . sha1(json_encode($params)) . '.json';
        $json = null;
        if (is_file($arquivoCache) && filemtime($arquivoCache) > time() - self::VALIDADE_CACHE) {
            $json = json_decode((string) file_get_contents($arquivoCache), true);
        }
        if (!is_array($json)) {
            $r = \Http::api('GET', 'https://pixabay.com/api/?' . http_build_query($params), [], null, 20);
            if ($r['status'] === 400 && stripos((string) ($r['corpo'] ?? ''), 'key') !== false || $r['status'] === 401 || $r['status'] === 403) {
                throw new \RuntimeException('O Pixabay recusou a chave. Confira em Ajustes › IA.');
            }
            if ($r['status'] === 429) {
                throw new \RuntimeException('O Pixabay pediu para esperar um minuto (limite de buscas).');
            }
            if ($r['status'] !== 200 || !is_array($r['json'])) {
                throw new \RuntimeException('O Pixabay respondeu com erro ' . $r['status'] . '.');
            }
            $json = $r['json'];
            @mkdir(dirname($arquivoCache), 0755, true);
            @file_put_contents($arquivoCache, json_encode($json));
        }
        $saida = [];
        foreach ($json['hits'] ?? [] as $h) {
            $imagem = (string) ($h['largeImageURL'] ?? '');
            if ($imagem === '' || !preg_match('~^https://~i', $imagem)) {
                continue;
            }
            $autor = trim((string) ($h['user'] ?? ''));
            $saida[] = [
                'imagem' => $imagem,
                'miniatura' => (string) ($h['webformatURL'] ?? $h['previewURL'] ?? $imagem),
                'pagina' => (string) ($h['pageURL'] ?? ''),
                'origem' => ($autor !== '' ? $autor . '/' : '') . 'Pixabay',
                'titulo' => (string) ($h['tags'] ?? ''),
                // largeImageURL tem até 1280 px de largura; a altura acompanha a proporção do original
                'largura' => isset($h['imageWidth']) ? min(1280, (int) $h['imageWidth']) : null,
                'altura' => isset($h['imageWidth'], $h['imageHeight']) && $h['imageWidth'] > 0
                    ? (int) round(min(1280, (int) $h['imageWidth']) * (int) $h['imageHeight'] / (int) $h['imageWidth']) : null,
            ];
        }
        return $saida;
    }
}
