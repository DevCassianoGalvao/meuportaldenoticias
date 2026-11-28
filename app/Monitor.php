<?php
declare(strict_types=1);

/** Consultas da tela Monitorar (docs/09). Tudo por período: hoje, 7 ou 30 dias. */
final class Monitor
{
    public const PERIODOS = ['hoje' => 'Hoje', '7' => '7 dias', '30' => '30 dias'];

    /** [início, lista de dias Y-m-d] */
    public static function periodo(string $p): array
    {
        $dias = $p === 'hoje' ? 1 : ((int) $p ?: 7);
        $inicio = date('Y-m-d 00:00:00', strtotime('-' . ($dias - 1) . ' days'));
        $lista = [];
        for ($i = $dias - 1; $i >= 0; $i--) {
            $lista[] = date('Y-m-d', strtotime("-$i days"));
        }
        return [$inicio, $lista];
    }

    /** Placar por portal. */
    public static function placar(string $inicio, array $dias, ?int $soPortal = null): array
    {
        $portais = Db::all('SELECT id, nome, logo, cor_primaria, ig_usuario FROM portais WHERE arquivado_em IS NULL' . ($soPortal ? ' AND id = ' . (int) $soPortal : '') . ' ORDER BY nome');
        $saida = [];
        foreach ($portais as $p) {
            $pid = (int) $p['id'];
            $t = Db::one(
                "SELECT COUNT(DISTINCT CASE WHEN status = 'publicado' THEN versao_id END) AS posts,
                        COALESCE(SUM(m_alcance), 0) AS alcance, COALESCE(SUM(m_curtidas), 0) AS curtidas,
                        COALESCE(SUM(m_comentarios), 0) AS comentarios, COALESCE(SUM(m_compartilhamentos), 0) AS compart,
                        SUM(CASE WHEN status = 'erro' THEN 1 ELSE 0 END) AS erros
                 FROM publicacoes WHERE portal_id = ? AND COALESCE(publicado_em, agendada_para) >= ? AND status IN ('publicado','erro')",
                [$pid, $inicio]
            );
            $porDia = array_fill_keys($dias, 0);
            foreach (Db::all("SELECT SUBSTR(publicado_em, 1, 10) AS dia, COALESCE(SUM(m_alcance), 0) AS a FROM publicacoes WHERE portal_id = ? AND status = 'publicado' AND publicado_em >= ? GROUP BY SUBSTR(publicado_em, 1, 10)", [$pid, $inicio]) as $l) {
                if (isset($porDia[$l['dia']])) {
                    $porDia[$l['dia']] = (int) $l['a'];
                }
            }
            $seg = self::seguidores($pid, substr($inicio, 0, 10));
            $saida[] = [
                'id' => $pid, 'nome' => $p['nome'], 'portal' => $p,
                'posts' => (int) $t['posts'], 'alcance' => (int) $t['alcance'],
                'alcance_post' => (int) $t['posts'] ? (int) round((int) $t['alcance'] / (int) $t['posts']) : 0,
                'curtidas' => (int) $t['curtidas'], 'comentarios' => (int) $t['comentarios'], 'compart' => (int) $t['compart'],
                'erros' => (int) $t['erros'], 'seguidores' => $seg[0], 'seguidores_delta' => $seg[1], 'por_dia' => $porDia,
            ];
        }
        return $saida;
    }

    /** [seguidores atuais (IG + FB), variação desde o início do período] */
    private static function seguidores(int $portalId, string $diaInicio): array
    {
        $atual = Db::val('SELECT SUM(seguidores) FROM metricas_contas WHERE portal_id = ? AND dia = (SELECT MAX(dia) FROM metricas_contas WHERE portal_id = ?)', [$portalId, $portalId]);
        if ($atual === null) {
            return [null, null];
        }
        $antes = Db::val('SELECT SUM(seguidores) FROM metricas_contas WHERE portal_id = ? AND dia = (SELECT MIN(dia) FROM metricas_contas WHERE portal_id = ? AND dia >= ?)', [$portalId, $portalId, $diaInicio]);
        return [(int) $atual, $antes === null ? null : (int) $atual - (int) $antes];
    }

    /** Alcance da rede por dia, total e por portal. @return array{total:array<string,int>, portais:array<int,array<string,int>>} */
    public static function alcancePorDia(array $placar, array $dias): array
    {
        $total = array_fill_keys($dias, 0);
        $porPortal = [];
        foreach ($placar as $l) {
            $porPortal[$l['id']] = $l['por_dia'];
            foreach ($l['por_dia'] as $d => $v) {
                $total[$d] += $v;
            }
        }
        return ['total' => $total, 'portais' => $porPortal];
    }

    public static function melhoresPosts(string $inicio, ?int $soPortal = null, int $limite = 10): array
    {
        return Db::all(
            "SELECT u.id, u.rede, u.permalink, u.publicado_em, u.m_alcance, u.m_curtidas, u.m_comentarios, u.m_compartilhamentos,
                    v.titulo_card, v.card_feed, p.nome AS portal
             FROM publicacoes u JOIN versoes v ON v.id = u.versao_id JOIN portais p ON p.id = u.portal_id
             WHERE u.status = 'publicado' AND u.publicado_em >= ? AND u.m_alcance IS NOT NULL" . ($soPortal ? ' AND u.portal_id = ' . (int) $soPortal : '') . "
             ORDER BY u.m_alcance DESC LIMIT $limite",
            [$inicio]
        );
    }

    /** Alcance médio por notícia em cada editoria. */
    public static function editorias(string $inicio, ?int $soPortal = null): array
    {
        $linhas = Db::all(
            "SELECT COALESCE(e.nome, 'Sem editoria') AS editoria, COUNT(DISTINCT u.versao_id) AS posts, COALESCE(SUM(u.m_alcance), 0) AS alcance
             FROM publicacoes u JOIN versoes v ON v.id = u.versao_id JOIN pautas pa ON pa.id = v.pauta_id LEFT JOIN editorias e ON e.id = pa.editoria_id
             WHERE u.status = 'publicado' AND u.publicado_em >= ?" . ($soPortal ? ' AND u.portal_id = ' . (int) $soPortal : '') . "
             GROUP BY COALESCE(e.nome, 'Sem editoria')",
            [$inicio]
        );
        foreach ($linhas as &$l) {
            $l['media'] = (int) $l['posts'] ? (int) round((int) $l['alcance'] / (int) $l['posts']) : 0;
        }
        unset($l);
        usort($linhas, fn($a, $b) => $b['media'] <=> $a['media']);
        return $linhas;
    }

    /** Números por rede de um portal (detalhe). */
    public static function porRede(int $portalId, string $inicio): array
    {
        return Db::all(
            "SELECT rede, COUNT(*) AS posts, COALESCE(SUM(m_alcance), 0) AS alcance, COALESCE(SUM(m_curtidas), 0) AS curtidas,
                    COALESCE(SUM(m_comentarios), 0) AS comentarios, COALESCE(SUM(m_compartilhamentos), 0) AS compart
             FROM publicacoes WHERE portal_id = ? AND status = 'publicado' AND publicado_em >= ? GROUP BY rede ORDER BY rede",
            [$portalId, $inicio]
        );
    }

    /* ---------- Saúde ---------- */

    public static function saude(): array
    {
        $agora = time();
        $crons = [];
        foreach (['coletar' => [5, 20], 'publicar' => [1, 10], 'metricas' => [15, 45], 'tokens' => [1440, 1560]] as $nome => [$freq, $limite]) {
            $u = cfg('cron_ultimo_' . $nome);
            $crons[$nome] = ['ultimo' => $u, 'parado' => $u === null || strtotime($u) < $agora - $limite * 60, 'freq' => $freq];
        }
        $fila = Db::all(
            "SELECT p.nome, COUNT(DISTINCT u.versao_id) AS n FROM publicacoes u JOIN portais p ON p.id = u.portal_id
             WHERE u.status = 'fila' AND u.agendada_para <= ? GROUP BY p.nome ORDER BY p.nome",
            [date('Y-m-d H:i:s', $agora + 86400)]
        );
        $limiteIg = Db::all(
            "SELECT p.nome, COUNT(u.id) AS n FROM portais p LEFT JOIN publicacoes u ON u.portal_id = p.id AND u.rede IN ('ig_feed','ig_story') AND u.status = 'publicado' AND u.publicado_em >= ?
             WHERE p.arquivado_em IS NULL AND p.ig_user_id IS NOT NULL GROUP BY p.id, p.nome ORDER BY p.nome",
            [date('Y-m-d H:i:s', $agora - 86400)]
        );
        $mes = date('Y-m-01 00:00:00');
        return [
            'conexoes' => Db::all('SELECT id, nome, conexao_status, conexao_erro, ig_usuario, fb_page_nome FROM portais WHERE arquivado_em IS NULL ORDER BY nome'),
            'fontes' => Db::all('SELECT id, nome, erros_seguidos, ultimo_erro FROM fontes WHERE erros_seguidos > 0 AND ativo = 1 ORDER BY erros_seguidos DESC'),
            'fila' => $fila,
            'limite_ig' => $limiteIg,
            'crons' => $crons,
            'ia' => [
                'gasto' => Ia\Cliente::gastoDoMes(),
                'limite' => Ia\Cliente::limiteMensal(),
                'por_provedor' => Db::all('SELECT provedor, tarefa, COUNT(*) AS chamadas, SUM(tokens_entrada) AS entrada, SUM(tokens_saida) AS saida, SUM(custo_usd) AS custo, SUM(1 - sucesso) AS falhas FROM uso_ia WHERE criado_em >= ? GROUP BY provedor, tarefa ORDER BY provedor, tarefa', [$mes]),
            ],
            'alertas' => Alertas::abertos(),
        ];
    }
}
