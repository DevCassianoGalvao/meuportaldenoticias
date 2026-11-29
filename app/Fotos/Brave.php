<?php
declare(strict_types=1);

namespace Fotos;

/**
 * Brave Search, busca de imagens. Docs: https://api-dashboard.search.brave.com/app/documentation/image-search
 * Ainda não testado contra a API real (o ambiente de construção não alcança a internet).
 */
final class Brave extends Busca
{
    public function __construct(private string $chave)
    {
    }

    public function buscar(string $termos, ?int $pautaId = null): array
    {
        $url = 'https://api.search.brave.com/res/v1/images/search?' . http_build_query([
            'q' => $termos, 'count' => 20, 'country' => 'BR', 'search_lang' => 'pt-br', 'safesearch' => 'strict',
        ]);
        $r = \Http::api('GET', $url, ['X-Subscription-Token' => $this->chave], null, 20);
        if ($r['status'] === 401 || $r['status'] === 403) {
            throw new \RuntimeException('A chave da busca de fotos foi recusada. Confira em Ajustes › IA.');
        }
        if ($r['status'] === 429) {
            throw new \RuntimeException('A busca de fotos chegou ao limite do plano. Tente mais tarde.');
        }
        if ($r['status'] !== 200) {
            throw new \RuntimeException('A busca de fotos respondeu com erro ' . $r['status'] . '.');
        }
        $saida = [];
        foreach ($r['json']['results'] ?? [] as $i) {
            $imagem = (string) ($i['properties']['url'] ?? '');
            if ($imagem === '' || !preg_match('~^https?://~i', $imagem)) {
                continue;
            }
            $saida[] = [
                'imagem' => $imagem,
                'miniatura' => (string) ($i['thumbnail']['src'] ?? $imagem),
                'pagina' => (string) ($i['url'] ?? ''),
                'origem' => (string) ($i['source'] ?? \Url::host((string) ($i['url'] ?? $imagem))),
                'titulo' => (string) ($i['title'] ?? ''),
                'largura' => isset($i['properties']['width']) ? (int) $i['properties']['width'] : null,
                'altura' => isset($i['properties']['height']) ? (int) $i['properties']['height'] : null,
            ];
        }
        return $saida;
    }
}
