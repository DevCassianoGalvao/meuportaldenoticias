<?php
declare(strict_types=1);

namespace Meta;

/**
 * Publica cada linha de publicacoes na rede certa (docs/06, "Publicação").
 * Chamado por cron/publicar.php. Cada chamada avança uma publicação o quanto der e grava o estado,
 * para que uma execução interrompida continue de onde parou sem publicar duas vezes.
 */
final class Publicador
{
    public const LIMITE_IG_SEGURO = 45;
    public const MAX_TENTATIVAS = 3;
    private const ESPERAS = [5, 15, 45]; // minutos entre novas tentativas

    /**
     * Publicações que este ciclo deve tocar: novas vencidas (urgentes primeiro), containers em processamento
     * e as que ficaram "enviando" sem progresso. Portais com conexão em erro ficam parados.
     */
    public static function fila(int $limite = 6): array
    {
        $agora = agora();
        // no modo simulado, portal sem conexão publica de mentira; com a conexão em erro, a fila para de qualquer jeito
        $conexao = Cliente::simulado() ? " AND p.conexao_status <> 'erro'" : " AND p.conexao_status = 'ok'";
        return \Db::all(
            "SELECT u.* FROM publicacoes u
             JOIN versoes v ON v.id = u.versao_id JOIN pautas pa ON pa.id = v.pauta_id JOIN portais p ON p.id = u.portal_id
             WHERE p.ativo = 1 AND p.arquivado_em IS NULL $conexao
               AND ((u.status = 'fila' AND u.agendada_para <= ?) OR u.status = 'enviando')
               AND (u.proxima_tentativa_em IS NULL OR u.proxima_tentativa_em <= ?)
             ORDER BY (u.status = 'enviando') DESC, pa.urgente DESC, u.agendada_para ASC
             LIMIT $limite",
            [$agora, $agora]
        );
    }

    /** Comentários que falharam e ainda podem ser tentados de novo. */
    public static function comentariosPendentes(int $limite = 6): array
    {
        return \Db::all(
            "SELECT * FROM publicacoes WHERE status = 'publicado' AND comentario_status = 'pendente' AND post_id IS NOT NULL
               AND (proxima_tentativa_em IS NULL OR proxima_tentativa_em <= ?) ORDER BY publicado_em LIMIT $limite",
            [agora()]
        );
    }

    /* ------------------------------------------------------------------ */

    public static function processar(array $u): void
    {
        $portal = \Portais::obter((int) $u['portal_id']);
        $versao = \Db::one('SELECT v.*, e.slug AS editoria_slug FROM versoes v JOIN pautas pa ON pa.id = v.pauta_id LEFT JOIN editorias e ON e.id = pa.editoria_id WHERE v.id = ?', [(int) $u['versao_id']]);
        if (!$portal || !$versao) {
            self::falhar($u, 'A versão ou o portal não existe mais.', true);
            return;
        }
        $token = (string) descriptografar($portal['fb_page_token']);
        if ($token === '' && !Cliente::simulado()) {
            \Db::update('publicacoes', ['proxima_tentativa_em' => date('Y-m-d H:i:s', time() + 900)], 'id = ?', [(int) $u['id']]);
            return;
        }
        // marca o início: se o processo morrer no meio, outra execução retoma depois de 10 minutos
        \Db::update('publicacoes', ['status' => 'enviando', 'proxima_tentativa_em' => date('Y-m-d H:i:s', time() + 600)], 'id = ?', [(int) $u['id']]);
        $u['status_anterior'] = $u['status'];

        try {
            match ($u['rede']) {
                'ig_feed', 'ig_story' => self::instagram($u, $portal, $versao, $token),
                'fb' => self::facebook($u, $portal, $versao, $token),
                default => throw new ErroMeta('Rede desconhecida: ' . $u['rede'], 'definitivo'),
            };
        } catch (ErroMeta $e) {
            self::tratarErro($u, $portal, $e);
        }
        self::atualizarVersao((int) $u['versao_id']);
    }

    /* ---------- Instagram ---------- */

    private static function instagram(array $u, array $portal, array $versao, string $token): void
    {
        $id = (int) $u['id'];
        $ig = (string) $portal['ig_user_id'];
        $story = $u['rede'] === 'ig_story';
        $container = $u['container_id'];

        if (!$container) {
            $uso = self::usoDoLimite($ig, $token, (int) $portal['id']);
            if ($uso >= self::LIMITE_IG_SEGURO) {
                \Db::update('publicacoes', ['status' => 'fila', 'proxima_tentativa_em' => date('Y-m-d H:i:s', time() + 3600)], 'id = ?', [$id]);
                \Alertas::abrir('iglimite:portal:' . $portal['id'] . ':' . date('Y-m-d'), 'iglimite', 'O Instagram do ' . $portal['nome'] . ' já fez ' . $uso . ' publicações em 24 horas (o limite da Meta é 50). As próximas foram adiadas em 1 hora.', (int) $portal['id']);
                return;
            }
            $imagem = (string) ($story ? $versao['card_story'] : $versao['card_feed']);
            if ($imagem === '') {
                throw new ErroMeta('O card ' . ($story ? 'do Story' : 'do feed') . ' não foi gerado. Abra a pauta na Mesa e aprove de novo.', 'definitivo');
            }
            $params = ['image_url' => url_publica('uploads/' . $imagem)];
            if ($story) {
                $params['media_type'] = 'STORIES';
            } else {
                $params['caption'] = self::legendaFinal($versao, $portal);
            }
            $r = Cliente::chamar('media_criar', 'POST', $ig . '/media', $params, $token, (int) $portal['id']);
            $container = (string) ($r['id'] ?? '');
            if ($container === '') {
                throw new ErroMeta('A Meta não devolveu o contêiner da publicação.', 'rede');
            }
            \Db::update('publicacoes', ['container_id' => $container], 'id = ?', [$id]);
        }

        // espera o Instagram processar a imagem (até 3 conferências de 3 s; depois fica para a próxima execução)
        $estado = '';
        for ($i = 0; $i < 3; $i++) {
            $s = Cliente::chamar('media_status', 'GET', $container, ['fields' => 'status_code'], $token, (int) $portal['id']);
            $estado = (string) ($s['status_code'] ?? '');
            if ($estado !== 'IN_PROGRESS') {
                break;
            }
            sleep(3);
        }
        if ($estado === 'IN_PROGRESS') {
            \Db::update('publicacoes', ['proxima_tentativa_em' => date('Y-m-d H:i:s', time() + 60)], 'id = ?', [$id]);
            return;
        }
        if ($estado === 'PUBLISHED') {
            // já tinha saído numa execução interrompida: não publica de novo
            self::marcarPublicado($u, null, null, $story ? null : 'erro');
            registrar_log('aviso', 'meta', 'Publicação ' . $id . ' já estava no ar (execução anterior interrompida). Sem o id do post, o primeiro comentário não foi feito.', (int) $portal['id']);
            return;
        }
        if ($estado === 'ERROR' || $estado === 'EXPIRED') {
            \Db::update('publicacoes', ['container_id' => null], 'id = ?', [$id]);
            throw new ErroMeta($estado === 'EXPIRED' ? 'O contêiner expirou antes de publicar.' : 'O Instagram não conseguiu processar o card.', 'midia');
        }

        $pub = Cliente::chamar('media_publicar', 'POST', $ig . '/media_publish', ['creation_id' => $container], $token, (int) $portal['id']);
        $postId = (string) ($pub['id'] ?? '');
        self::contarNoLimite($ig);
        $link = null;
        try {
            $l = Cliente::chamar('ig_permalink', 'GET', $postId, ['fields' => 'permalink'], $token, (int) $portal['id']);
            $link = $l['permalink'] ?? null;
        } catch (ErroMeta) {
            // sem link não é problema
        }
        self::marcarPublicado($u, $postId, $link, $story ? null : ($u['comentario_status'] ?? null));
        if (!$story && $u['comentario_status'] === 'pendente') {
            self::comentar(array_merge($u, ['post_id' => $postId, 'status' => 'publicado']), $portal, $versao, $token);
        }
    }

    /* ---------- Facebook ---------- */

    private static function facebook(array $u, array $portal, array $versao, string $token): void
    {
        $id = (int) $u['id'];
        $legenda = self::legendaFinal($versao, $portal);

        // uma tentativa anterior pode ter publicado sem a resposta chegar: confere os posts recentes antes de repetir
        if ((int) $u['tentativas'] > 0 || $u['status'] === 'enviando') {
            $achado = self::procurarNoFacebook($portal, $token, $legenda);
            if ($achado) {
                self::marcarPublicado($u, $achado['id'], $achado['permalink_url'] ?? null, $u['comentario_status']);
                if ($u['comentario_status'] === 'pendente') {
                    self::comentar(array_merge($u, ['post_id' => $achado['id']]), $portal, $versao, $token);
                }
                return;
            }
        }
        if (empty($versao['card_feed'])) {
            throw new ErroMeta('O card do feed não foi gerado. Abra a pauta na Mesa e aprove de novo.', 'definitivo');
        }
        $r = Cliente::chamar('fb_foto', 'POST', $portal['fb_page_id'] . '/photos', [
            'url' => url_publica('uploads/' . $versao['card_feed']), 'message' => $legenda, 'published' => true,
        ], $token, (int) $portal['id']);
        $postId = (string) ($r['post_id'] ?? $r['id'] ?? '');
        $link = null;
        try {
            $l = Cliente::chamar('fb_permalink', 'GET', $postId, ['fields' => 'permalink_url'], $token, (int) $portal['id']);
            $link = $l['permalink_url'] ?? null;
        } catch (ErroMeta) {
        }
        self::marcarPublicado($u, $postId, $link, $u['comentario_status']);
        if ($u['comentario_status'] === 'pendente') {
            self::comentar(array_merge($u, ['post_id' => $postId]), $portal, $versao, $token);
        }
    }

    private static function procurarNoFacebook(array $portal, string $token, string $legenda): ?array
    {
        try {
            $r = Cliente::chamar('fb_recentes', 'GET', $portal['fb_page_id'] . '/published_posts', ['fields' => 'id,message,permalink_url,created_time', 'limit' => 5], $token, (int) $portal['id']);
        } catch (ErroMeta) {
            return null;
        }
        $inicio = mb_substr($legenda, 0, 120);
        foreach ($r['data'] ?? [] as $p) {
            if (isset($p['message']) && mb_substr((string) $p['message'], 0, 120) === $inicio) {
                return $p;
            }
        }
        return null;
    }

    /* ---------- Primeiro comentário ---------- */

    public static function comentar(array $u, ?array $portal = null, ?array $versao = null, ?string $token = null): void
    {
        $portal ??= \Portais::obter((int) $u['portal_id']);
        $versao ??= \Db::one('SELECT * FROM versoes WHERE id = ?', [(int) $u['versao_id']]);
        $token ??= (string) descriptografar($portal['fb_page_token']);
        $texto = \Texto::paraRede((string) ($versao['primeiro_comentario'] ?? ''));
        if ($texto === '' || !(int) $portal['primeiro_comentario_ativo']) {
            \Db::update('publicacoes', ['comentario_status' => null], 'id = ?', [(int) $u['id']]);
            return;
        }
        try {
            $r = Cliente::chamar('comentario', 'POST', $u['post_id'] . '/comments', ['message' => $texto], $token, (int) $portal['id']);
            \Db::update('publicacoes', ['comentario_status' => 'ok', 'comentario_id' => (string) ($r['id'] ?? ''), 'proxima_tentativa_em' => null, 'tentativas' => 0], 'id = ?', [(int) $u['id']]);
        } catch (ErroMeta $e) {
            $tent = (int) \Db::val('SELECT tentativas FROM publicacoes WHERE id = ?', [(int) $u['id']]) + 1;
            $final = $tent >= self::MAX_TENTATIVAS || $e->tipo === 'token';
            \Db::update('publicacoes', [
                'comentario_status' => $final ? 'erro' : 'pendente', 'tentativas' => $tent,
                'proxima_tentativa_em' => $final ? null : date('Y-m-d H:i:s', time() + 300),
            ], 'id = ?', [(int) $u['id']]);
            registrar_log('aviso', 'meta', 'Primeiro comentário ' . ($final ? 'desistido' : 'falhou, tenta de novo') . ': ' . $e->getMessage(), (int) $portal['id']);
            if ($e->tipo === 'token') {
                Conexao::marcarErro((int) $portal['id'], $e->getMessage());
            }
        }
    }

    /* ---------- Legenda ---------- */

    /** legenda + linha fixa do portal + "Leia mais" (se tem site), cortada no último parágrafo que couber em 2.200. */
    public static function legendaFinal(array $versao, array $portal): string
    {
        $fim = '';
        if (trim((string) ($versao['foto_credito'] ?? '')) !== '') {
            $fim .= "\n\nFoto: " . trim((string) $versao['foto_credito']);
        }
        if (trim((string) $portal['assinatura_legenda']) !== '') {
            $fim .= "\n\n" . trim((string) $portal['assinatura_legenda']);
        }
        if ((int) $portal['tem_site'] && $portal['dominio'] && $versao['slug']) {
            $fim .= "\n\nLeia mais: https://" . $portal['dominio'] . '/' . ($versao['editoria_slug'] ?? 'noticias') . '/' . $versao['slug'];
        }
        $legenda = \Texto::paraRede((string) $versao['legenda']); // última barreira, vale para textos antigos
        $limite = 2200 - mb_strlen($fim);
        if (mb_strlen($legenda) > $limite) {
            $pars = preg_split("/\n\s*\n/", $legenda) ?: [];
            $corte = '';
            foreach ($pars as $p) {
                $tentativa = $corte === '' ? $p : $corte . "\n\n" . $p;
                if (mb_strlen($tentativa) > $limite) {
                    break;
                }
                $corte = $tentativa;
            }
            $legenda = $corte !== '' ? $corte : mb_substr($legenda, 0, $limite);
        }
        return $legenda . $fim;
    }

    /* ---------- Limite de 50 por dia ---------- */

    private static function usoDoLimite(string $ig, string $token, int $portalId): int
    {
        $cache = json_decode((string) cfg('iglimite_' . $ig, ''), true);
        if (is_array($cache) && ($cache['em'] ?? 0) > time() - 600) {
            return (int) $cache['uso'];
        }
        try {
            $r = Cliente::chamar('limite', 'GET', $ig . '/content_publishing_limit', ['fields' => 'quota_usage,config'], $token, $portalId);
            $uso = (int) ($r['data'][0]['quota_usage'] ?? 0);
        } catch (ErroMeta $e) {
            if ($e->tipo === 'token') {
                throw $e;
            }
            $uso = (int) ($cache['uso'] ?? 0); // sem a leitura, segue com o último valor conhecido
        }
        cfg_salvar('iglimite_' . $ig, json_encode(['em' => time(), 'uso' => $uso]));
        return $uso;
    }

    private static function contarNoLimite(string $ig): void
    {
        $cache = json_decode((string) cfg('iglimite_' . $ig, ''), true);
        if (is_array($cache)) {
            $cache['uso'] = (int) $cache['uso'] + 1;
            cfg_salvar('iglimite_' . $ig, json_encode($cache));
        }
    }

    /* ---------- Estados ---------- */

    private static function marcarPublicado(array $u, ?string $postId, ?string $link, ?string $comentario): void
    {
        \Db::update('publicacoes', [
            'status' => 'publicado', 'post_id' => $postId, 'permalink' => $link ? mb_substr($link, 0, 500) : null,
            'publicado_em' => agora(), 'erro' => null, 'proxima_tentativa_em' => null, 'tentativas' => 0,
            'comentario_status' => $comentario,
        ], 'id = ?', [(int) $u['id']]);
        // o site sai junto com a primeira publicação da versão
        if (\Db::exec('UPDATE versoes SET site_publicada_em = ? WHERE id = ? AND site_publicada_em IS NULL AND slug IS NOT NULL', [agora(), (int) $u['versao_id']])) {
            \Site\Site::limparCache((int) $u['portal_id']);
        }
        registrar_log('info', 'meta', 'Publicado: ' . $u['rede'] . ' (versão ' . $u['versao_id'] . ')' . ($link ? ' ' . $link : ''), (int) $u['portal_id']);
    }

    private static function tratarErro(array $u, array $portal, ErroMeta $e): void
    {
        $id = (int) $u['id'];
        $tent = (int) $u['tentativas'];
        switch ($e->tipo) {
            case 'token':
                \Db::update('publicacoes', ['status' => 'fila', 'proxima_tentativa_em' => null, 'erro' => $e->getMessage()], 'id = ?', [$id]);
                Conexao::marcarErro((int) $portal['id'], $e->getMessage());
                return;
            case 'limite':
                \Db::update('publicacoes', ['status' => $u['container_id'] ? 'enviando' : 'fila', 'proxima_tentativa_em' => date('Y-m-d H:i:s', time() + 900)], 'id = ?', [$id]);
                return;
            case 'cota':
                \Db::update('publicacoes', ['status' => 'fila', 'container_id' => null, 'proxima_tentativa_em' => date('Y-m-d H:i:s', time() + 3600)], 'id = ?', [$id]);
                \Alertas::abrir('iglimite:portal:' . $portal['id'] . ':' . date('Y-m-d'), 'iglimite', 'O Instagram do ' . $portal['nome'] . ' chegou ao limite de 50 publicações em 24 horas. As próximas foram adiadas.', (int) $portal['id']);
                return;
            case 'midia':
            case 'rede':
                $tent++;
                if ($tent >= self::MAX_TENTATIVAS) {
                    self::falhar($u, $e->getMessage(), false);
                    if ($e->tipo === 'midia') {
                        \Alertas::abrir('midia:' . date('Y-m-d'), 'publicacao', 'A Meta não conseguiu baixar o card. Confira se o painel está em HTTPS público (url_base em config.php). Último erro: ' . $e->getMessage());
                    }
                    return;
                }
                \Db::update('publicacoes', [
                    'status' => $u['container_id'] && $e->tipo === 'rede' ? 'enviando' : 'fila', 'tentativas' => $tent, 'erro' => $e->getMessage(),
                    'proxima_tentativa_em' => date('Y-m-d H:i:s', time() + self::ESPERAS[min($tent - 1, 2)] * 60),
                ], 'id = ?', [$id]);
                return;
            default:
                self::falhar($u, $e->getMessage(), false);
        }
    }

    private static function falhar(array $u, string $mensagem, bool $silencioso): void
    {
        \Db::update('publicacoes', ['status' => 'erro', 'erro' => mb_substr($mensagem, 0, 1000), 'proxima_tentativa_em' => null, 'comentario_status' => null], 'id = ?', [(int) $u['id']]);
        registrar_log('erro', 'meta', 'Publicação ' . $u['id'] . ' (' . $u['rede'] . ') falhou: ' . $mensagem, (int) $u['portal_id']);
        if (!$silencioso) {
            $nome = (string) \Db::val('SELECT nome FROM portais WHERE id = ?', [(int) $u['portal_id']]);
            $rede = ['ig_feed' => 'feed do Instagram', 'ig_story' => 'Stories', 'fb' => 'Facebook'][$u['rede']] ?? $u['rede'];
            // agrupado por janela de 30 minutos (o e-mail entra na fase 6)
            $janela = date('Y-m-d-H') . (date('i') < 30 ? 'a' : 'b');
            if (!\Alertas::abrir('publicacao:' . $janela, 'publicacao', 'Publicação falhou: ' . $nome . ', ' . $rede . '. ' . $mensagem, (int) $u['portal_id'])) {
                $atual = (string) \Db::val('SELECT mensagem FROM alertas WHERE chave = ? AND aberto = 1', ['publicacao:' . $janela]);
                \Db::exec('UPDATE alertas SET mensagem = ? WHERE chave = ? AND aberto = 1', [mb_substr($atual . ' | ' . $nome . ', ' . $rede . ': ' . mb_substr($mensagem, 0, 120), 0, 1000), 'publicacao:' . $janela]);
            }
        }
    }

    /** publicada / parcial / erro conforme as redes da versão; depois o estado da pauta. */
    public static function atualizarVersao(int $versaoId): void
    {
        $st = array_column(\Db::all("SELECT status FROM publicacoes WHERE versao_id = ? AND status <> 'cancelado'", [$versaoId]), 'status');
        if (!$st || array_intersect($st, ['fila', 'enviando'])) {
            return;
        }
        $pub = count(array_filter($st, fn($s) => $s === 'publicado'));
        $novo = $pub === count($st) ? 'publicada' : ($pub > 0 ? 'parcial' : 'erro');
        \Db::update('versoes', ['status' => $novo, 'atualizado_em' => agora()], 'id = ?', [$versaoId]);
        \Versoes::atualizarStatusPauta((int) \Db::val('SELECT pauta_id FROM versoes WHERE id = ?', [$versaoId]));
    }

    /** "Tentar de novo" na Agenda: volta para a fila as redes com erro desta versão. */
    public static function tentarDeNovo(int $versaoId): int
    {
        $n = \Db::exec("UPDATE publicacoes SET status = 'fila', tentativas = 0, erro = NULL, proxima_tentativa_em = NULL, container_id = NULL, agendada_para = ? WHERE versao_id = ? AND status = 'erro'", [agora(), $versaoId]);
        if ($n) {
            \Db::update('versoes', ['status' => 'agendada', 'atualizado_em' => agora()], 'id = ?', [$versaoId]);
            \Versoes::atualizarStatusPauta((int) \Db::val('SELECT pauta_id FROM versoes WHERE id = ?', [$versaoId]));
        }
        return $n;
    }
}
