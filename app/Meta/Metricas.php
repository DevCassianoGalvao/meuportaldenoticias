<?php
declare(strict_types=1);

namespace Meta;

/**
 * Métricas dos posts e das contas (docs/06, "Métricas").
 * Cada post é lido cerca de 1 h, 6 h, 24 h e 72 h depois de publicado (Stories: 1 h, 6 h e 20 h).
 * Métrica recusada pela Meta (nome mudou) vai para o log uma vez por dia e as outras seguem.
 */
final class Metricas
{
    public const MARCOS_FEED = [1, 6, 24, 72];
    public const MARCOS_STORY = [1, 6, 20];

    /** Publicações com leitura vencida, das mais antigas para as mais novas. */
    public static function vencidas(int $limite = 20): array
    {
        $saida = [];
        $linhas = \Db::all(
            "SELECT u.*, (SELECT COUNT(*) FROM metricas_posts m WHERE m.publicacao_id = u.id) AS leituras
             FROM publicacoes u JOIN portais p ON p.id = u.portal_id
             WHERE u.status = 'publicado' AND u.post_id IS NOT NULL AND u.publicado_em >= ? AND p.arquivado_em IS NULL
             ORDER BY u.publicado_em",
            [date('Y-m-d H:i:s', time() - 75 * 3600)]
        );
        foreach ($linhas as $u) {
            $marcos = $u['rede'] === 'ig_story' ? self::MARCOS_STORY : self::MARCOS_FEED;
            $n = (int) $u['leituras'];
            if ($n < count($marcos) && strtotime((string) $u['publicado_em']) + $marcos[$n] * 3600 <= time()) {
                $saida[] = $u;
                if (count($saida) >= $limite) {
                    break;
                }
            }
        }
        return $saida;
    }

    public static function coletarPost(array $u): void
    {
        $portal = \Portais::obter((int) $u['portal_id']);
        $token = (string) descriptografar($portal['fb_page_token'] ?? null);
        $m = ['alcance' => null, 'visualizacoes' => null, 'curtidas' => null, 'comentarios' => null, 'compartilhamentos' => null, 'salvamentos' => null];
        try {
            if ($u['rede'] === 'fb') {
                $r = Cliente::chamar('metricas_fb', 'GET', $u['post_id'], ['fields' => 'reactions.summary(true).limit(0),comments.summary(true).limit(0),shares'], $token, (int) $portal['id']);
                $m['curtidas'] = (int) ($r['reactions']['summary']['total_count'] ?? 0);
                $m['comentarios'] = (int) ($r['comments']['summary']['total_count'] ?? 0);
                $m['compartilhamentos'] = (int) ($r['shares']['count'] ?? 0);
                try {
                    $i = Cliente::chamar('metricas_fb_alcance', 'GET', $u['post_id'] . '/insights', ['metric' => 'post_impressions_unique'], $token, (int) $portal['id']);
                    $m['alcance'] = self::valorInsight($i, 'post_impressions_unique');
                } catch (ErroMeta $e) {
                    self::avisarMetrica('fb post_impressions_unique', $e);
                }
            } else {
                $nomes = $u['rede'] === 'ig_story' ? ['reach', 'views', 'replies'] : ['reach', 'views', 'likes', 'comments', 'shares', 'saved'];
                $i = self::insightsComRecuo($u['post_id'], $nomes, $token, (int) $portal['id']);
                $m['alcance'] = $i['reach'] ?? null;
                $m['visualizacoes'] = $i['views'] ?? null;
                $m['curtidas'] = $i['likes'] ?? null;
                $m['comentarios'] = $i['comments'] ?? ($i['replies'] ?? null);
                $m['compartilhamentos'] = $i['shares'] ?? null;
                $m['salvamentos'] = $i['saved'] ?? null;
            }
        } catch (ErroMeta $e) {
            if ($e->tipo === 'token') {
                Conexao::marcarErro((int) $portal['id'], $e->getMessage());
            }
            if (in_array($e->tipo, ['rede', 'limite', 'token'], true)) {
                return; // tenta de novo na próxima execução
            }
            // post apagado ou métrica indisponível: registra uma leitura vazia para não insistir
        }
        \Db::insert('metricas_posts', ['publicacao_id' => (int) $u['id'], 'coletado_em' => agora()] + $m);
        $cache = ['metricas_em' => agora()];
        foreach (['alcance' => 'm_alcance', 'visualizacoes' => 'm_visualizacoes', 'curtidas' => 'm_curtidas', 'comentarios' => 'm_comentarios', 'compartilhamentos' => 'm_compartilhamentos', 'salvamentos' => 'm_salvamentos'] as $de => $para) {
            if ($m[$de] !== null) {
                $cache[$para] = $m[$de];
            }
        }
        \Db::update('publicacoes', $cache, 'id = ?', [(int) $u['id']]);
    }

    /** Pede as métricas juntas; se a Meta recusar uma, tenta uma a uma e registra a recusada. */
    private static function insightsComRecuo(string $postId, array $nomes, string $token, int $portalId): array
    {
        try {
            $r = Cliente::chamar('metricas_ig', 'GET', $postId . '/insights', ['metric' => implode(',', $nomes)], $token, $portalId);
            $saida = [];
            foreach ($nomes as $n) {
                $saida[$n] = self::valorInsight($r, $n);
            }
            return $saida;
        } catch (ErroMeta $e) {
            if ($e->tipo !== 'definitivo') {
                throw $e;
            }
        }
        $saida = [];
        foreach ($nomes as $n) {
            try {
                $r = Cliente::chamar('metricas_ig', 'GET', $postId . '/insights', ['metric' => $n], $token, $portalId);
                $saida[$n] = self::valorInsight($r, $n);
            } catch (ErroMeta $e) {
                if ($e->tipo !== 'definitivo') {
                    throw $e;
                }
                self::avisarMetrica('ig ' . $n, $e);
            }
        }
        return $saida;
    }

    private static function valorInsight(array $r, string $nome): ?int
    {
        foreach ($r['data'] ?? [] as $d) {
            if (($d['name'] ?? '') === $nome) {
                $v = $d['values'][0]['value'] ?? ($d['total_value']['value'] ?? null);
                return is_numeric($v) ? (int) $v : null;
            }
        }
        return null;
    }

    private static function avisarMetrica(string $nome, ErroMeta $e): void
    {
        $chave = 'metrica_aviso_' . md5($nome);
        if (cfg($chave) !== date('Y-m-d')) {
            cfg_salvar($chave, date('Y-m-d'));
            registrar_log('aviso', 'metricas', "A Meta recusou a métrica $nome: " . $e->getMessage());
        }
    }

    /** Seguidores do dia (uma vez por dia por portal). */
    public static function coletarContas(): int
    {
        $n = 0;
        $hoje = date('Y-m-d');
        foreach (\Db::all("SELECT * FROM portais WHERE fb_page_id IS NOT NULL AND conexao_status = 'ok' AND arquivado_em IS NULL") as $p) {
            if (\Db::val('SELECT 1 FROM metricas_contas WHERE portal_id = ? AND rede = ? AND dia = ?', [(int) $p['id'], 'fb', $hoje])) {
                continue;
            }
            $token = (string) descriptografar($p['fb_page_token']);
            try {
                $redes = ['fb' => $p['fb_page_id']];
                if ($p['ig_user_id']) {
                    $redes['ig'] = $p['ig_user_id'];
                }
                foreach ($redes as $rede => $alvo) {
                    $r = Cliente::chamar('seguidores', 'GET', $alvo, ['fields' => 'followers_count'], $token, (int) $p['id']);
                    \Db::exec('DELETE FROM metricas_contas WHERE portal_id = ? AND rede = ? AND dia = ?', [(int) $p['id'], $rede, $hoje]);
                    \Db::insert('metricas_contas', ['portal_id' => (int) $p['id'], 'rede' => $rede, 'dia' => $hoje, 'seguidores' => isset($r['followers_count']) ? (int) $r['followers_count'] : null, 'alcance' => null]);
                }
                $n++;
            } catch (ErroMeta $e) {
                if ($e->tipo === 'token') {
                    Conexao::marcarErro((int) $p['id'], $e->getMessage());
                }
            }
        }
        return $n;
    }
}
