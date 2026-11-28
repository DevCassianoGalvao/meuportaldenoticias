<?php
declare(strict_types=1);

namespace Meta;

/**
 * Chamadas à Graph API (docs/06). Todo erro vira ErroMeta classificado e vai para o log, sem o token.
 * Com config simular.meta ligado, quem responde é Meta\Simulado.
 */
final class Cliente
{
    public const TIMEOUT = 40;

    public static function simulado(): bool
    {
        return !empty(config('simular')['meta']);
    }

    public static function versao(): string
    {
        $v = (string) cfg('meta_versao_api', 'v25.0');
        return preg_match('/^v\d{1,2}\.\d$/', $v) ? $v : 'v25.0';
    }

    /**
     * @param string $operacao nome curto, usado no log e no modo simulado (ex.: media_criar)
     * @return array resposta decodificada
     * @throws ErroMeta
     */
    public static function chamar(string $operacao, string $metodo, string $caminho, array $params = [], ?string $token = null, ?int $portalId = null): array
    {
        if (self::simulado()) {
            return Simulado::responder($operacao, $caminho, $params);
        }
        $url = 'https://graph.facebook.com/' . self::versao() . '/' . ltrim($caminho, '/');
        $cab = $token ? ['Authorization' => 'Bearer ' . $token] : [];
        if ($metodo === 'GET' && $params) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params);
        }
        try {
            $r = \Http::api($metodo, $url, $cab, $metodo === 'GET' ? null : $params, self::TIMEOUT);
        } catch (\RuntimeException $e) {
            registrar_log('aviso', 'meta', "$operacao: falha de rede: " . $e->getMessage(), $portalId);
            throw new ErroMeta('Não consegui falar com a Meta: ' . $e->getMessage(), 'rede');
        }
        if ($r['status'] >= 200 && $r['status'] < 300 && is_array($r['json']) && !isset($r['json']['error'])) {
            return $r['json'];
        }
        $erro = ErroMeta::daResposta($r['status'], $r['json']);
        registrar_log('aviso', 'meta', "$operacao: [{$erro->tipo}] código {$erro->codigo}/{$erro->subcodigo}: " . $erro->getMessage(), $portalId);
        throw $erro;
    }
}
