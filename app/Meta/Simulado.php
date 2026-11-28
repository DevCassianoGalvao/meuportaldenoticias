<?php
declare(strict_types=1);

namespace Meta;

/**
 * Meta de mentira (config simular.meta = true), para testar sem publicar de verdade.
 * - Respostas gravadas: testes/respostas/meta/{operacao}.json, se existir.
 * - Erros forçados: testes/respostas/meta/erros.json => {"media_criar": {"code": 190, "message": "…", "vezes": 2}}
 *   ("vezes" = quantas chamadas falham antes de voltar a dar certo; sem "vezes", falha sempre).
 */
final class Simulado
{
    private const PASTA = RAIZ . '/testes/respostas/meta';

    public static function responder(string $op, string $caminho, array $params): array
    {
        self::talvezFalhar($op);
        $gravado = self::PASTA . '/' . basename($op) . '.json';
        if (is_file($gravado)) {
            return json_decode((string) file_get_contents($gravado), true) ?: [];
        }
        $id = (string) random_int(10_000_000, 99_999_999);
        registrar_log('info', 'meta', "Simulado: $op ($caminho)");
        return match ($op) {
            'token_curto', 'token_longo' => ['access_token' => 'SIMULADO-' . bin2hex(random_bytes(8)), 'token_type' => 'bearer', 'expires_in' => 5_184_000],
            'eu' => ['id' => '100', 'name' => 'Dono da Rede (simulado)'],
            'app' => ['id' => explode('?', $caminho)[0], 'name' => 'Rede de Portais (simulado)'],
            'permissoes' => ['data' => array_map(fn($p) => ['permission' => $p, 'status' => 'granted'], Conexao::PERMISSOES)],
            'contas' => ['data' => self::contas()],
            'ler_pagina' => ['id' => explode('?', $caminho)[0], 'name' => 'Página simulada'],
            'ler_ig' => ['id' => explode('?', $caminho)[0], 'username' => 'perfil_simulado'],
            'limite' => ['data' => [['quota_usage' => self::usoSimulado(), 'config' => ['quota_total' => 50, 'quota_duration' => 86400]]]],
            'media_criar' => ['id' => 'C' . $id],
            'media_status' => ['status_code' => 'FINISHED'],
            'media_publicar' => ['id' => '179' . $id],
            'ig_permalink' => ['permalink' => 'https://www.instagram.com/p/SIM' . $id . '/'],
            'fb_foto' => ['id' => $id, 'post_id' => '200_' . $id],
            'fb_permalink' => ['permalink_url' => 'https://www.facebook.com/200/posts/' . $id],
            'fb_recentes' => ['data' => []],
            'comentario' => ['id' => 'K' . $id],
            'metricas_ig' => ['data' => array_map(fn($n) => ['name' => $n, 'values' => [['value' => self::numero($caminho . $n, $n === 'reach' || $n === 'views' ? 4000 : 120)]]], explode(',', (string) ($params['metric'] ?? '')))],
            'metricas_fb' => ['reactions' => ['summary' => ['total_count' => self::numero($caminho . 'r', 150)]], 'comments' => ['summary' => ['total_count' => self::numero($caminho . 'c', 30)]], 'shares' => ['count' => self::numero($caminho . 's', 20)]],
            'metricas_fb_alcance' => ['data' => [['name' => 'post_impressions_unique', 'values' => [['value' => self::numero($caminho . 'a', 5000)]]]]],
            'seguidores' => ['followers_count' => 8000 + self::numero($caminho . date('Y-m-d'), 400)],
            default => ['id' => $id],
        };
    }

    /** Número estável para o mesmo post, que cresce com o tempo (para os gráficos parecerem reais). */
    private static function numero(string $semente, int $escala): int
    {
        $base = hexdec(substr(md5($semente), 0, 6)) % max(1, $escala);
        return (int) ($base + $escala * 0.2);
    }

    /** Cinco Páginas, a última sem Instagram comercial ligado. */
    private static function contas(): array
    {
        $saida = [];
        foreach ([['1001', 'Friburgo Agora', 'friburgoagora'], ['1002', 'Serra em Foco', 'serraemfoco'], ['1003', 'Lumiar News', 'lumiarnews'], ['1004', 'Nova Serra', 'novaserra'], ['1005', 'Página sem Instagram', null]] as [$id, $nome, $ig]) {
            $c = ['id' => $id, 'name' => $nome, 'access_token' => 'PAGINA-SIMULADA-' . $id, 'tasks' => ['ANALYZE', 'ADVERTISE', 'MODERATE', 'CREATE_CONTENT', 'MANAGE']];
            if ($ig) {
                $c['instagram_business_account'] = ['id' => '1784' . $id, 'username' => $ig, 'profile_picture_url' => ''];
            }
            $saida[] = $c;
        }
        return $saida;
    }

    private static function usoSimulado(): int
    {
        $f = self::PASTA . '/uso.txt';
        return is_file($f) ? (int) file_get_contents($f) : 0;
    }

    private static function talvezFalhar(string $op): void
    {
        $arq = self::PASTA . '/erros.json';
        if (!is_file($arq)) {
            return;
        }
        $erros = json_decode((string) file_get_contents($arq), true) ?: [];
        if (!isset($erros[$op])) {
            return;
        }
        $e = $erros[$op];
        if (isset($e['vezes'])) {
            $contador = PASTA_STORAGE . '/cache/meta-simulado-' . basename($op) . '.txt';
            $n = is_file($contador) ? (int) file_get_contents($contador) : 0;
            if ($n >= (int) $e['vezes']) {
                return;
            }
            file_put_contents($contador, (string) ($n + 1));
        }
        if (!empty($e['rede'])) {
            throw new ErroMeta('Não consegui falar com a Meta: tempo esgotado (simulado).', 'rede');
        }
        throw ErroMeta::daResposta((int) ($e['status'] ?? 400), ['error' => ['code' => (int) ($e['code'] ?? 100), 'error_subcode' => (int) ($e['subcode'] ?? 0), 'message' => (string) ($e['message'] ?? 'Erro simulado.')]]);
    }
}
