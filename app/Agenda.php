<?php
declare(strict_types=1);

/**
 * Horários escalonados das publicações (docs/03-fluxo-editorial.md, seções 6 a 8).
 * Cada versão aprovada vira até 3 linhas em publicacoes: ig_feed, ig_story (+2 min) e fb (+1 a 4 min).
 */
final class Agenda
{
    private const ATIVAS = ['fila', 'enviando', 'publicado'];

    /**
     * Agenda as versões (todas já aprovadas e com os cards enviados).
     * @param int[] $versaoIds
     * @return array<int,array{versao_id:int,portal_id:int,portal:string,horario:string,redes:string[],aviso:?string}>
     */
    public static function agendar(array $versaoIds, bool $urgente): array
    {
        $versoes = [];
        foreach ($versaoIds as $id) {
            $v = Db::one('SELECT v.*, p.nome AS portal_nome FROM versoes v JOIN portais p ON p.id = v.portal_id WHERE v.id = ?', [(int) $id]);
            if (!$v || $v['status'] !== 'aprovada') {
                continue;
            }
            $portal = Portais::obter((int) $v['portal_id']);
            if (!self::cardsCompletos($v, $portal)) {
                throw new RuntimeException('Os cards de ' . $portal['nome'] . ' ainda não chegaram ao servidor. Tente aprovar de novo.');
            }
            $versoes[] = [$v, $portal];
        }
        if (!$versoes) {
            throw new RuntimeException('Nenhuma versão aprovada para agendar.');
        }
        shuffle($versoes);

        $agora = new DateTimeImmutable();
        $inicio = $agora->modify($urgente ? '+2 minutes' : '+5 minutes');
        $acumulado = 0;
        $plano = [];
        return Db::transacao(function () use ($versoes, $urgente, $inicio, &$acumulado, &$plano, $agora) {
            foreach ($versoes as [$v, $p]) {
                $acumulado += $urgente ? random_int(1, 3) : random_int(5, 20);
                $t = $inicio->modify("+$acumulado minutes");
                $aviso = null;
                if (!$urgente) {
                    $t = self::encaixar($p, $t);
                } elseif (self::postsNoDia($p, $t) >= (int) $p['posts_dia_max']) {
                    $aviso = 'Passa do limite de ' . (int) $p['posts_dia_max'] . ' posts por dia deste portal.';
                }
                $t = $t->modify('+' . random_int(0, 59) . ' seconds');
                $redes = self::criarPublicacoes($v, $p, $t);
                Db::update('versoes', ['status' => 'agendada', 'atualizado_em' => agora()], 'id = ?', [(int) $v['id']]);
                $plano[] = ['versao_id' => (int) $v['id'], 'portal_id' => (int) $p['id'], 'portal' => $p['nome'], 'horario' => $t->format('Y-m-d H:i:s'), 'redes' => $redes, 'aviso' => $aviso];
            }
            $pautaId = (int) $versoes[0][0]['pauta_id'];
            if ($urgente) {
                Db::update('pautas', ['urgente' => 1], 'id = ?', [$pautaId]);
            }
            Versoes::atualizarStatusPauta($pautaId);
            usort($plano, fn($a, $b) => strcmp($a['horario'], $b['horario']));
            registrar_log('info', 'agenda', 'Pauta ' . $pautaId . ($urgente ? ' (urgente)' : '') . ': ' . count($plano) . ' portais agendados.');
            return $plano;
        });
    }

    /** Os cards que as redes do portal pedem estão salvos? */
    public static function cardsCompletos(array $v, array $p): bool
    {
        $precisaFeed = (int) $p['postar_ig_feed'] || (int) $p['postar_fb'];
        return (!$precisaFeed || !empty($v['card_feed'])) && (!(int) $p['postar_ig_story'] || !empty($v['card_story']));
    }

    /** Janela, intervalo mínimo e posts por dia (pauta não urgente). */
    private static function encaixar(array $p, DateTimeImmutable $t): DateTimeImmutable
    {
        $ultimo = self::ultimoHorario($p);
        if ($ultimo) {
            $minimo = $ultimo->modify('+' . (int) $p['intervalo_min'] . ' minutes');
            if ($minimo > $t) {
                $t = $minimo;
            }
        }
        for ($i = 0; $i < 30; $i++) {
            if (!self::naJanela($p, $t)) {
                $t = self::proximaAbertura($p, $t);
                continue;
            }
            if (self::postsNoDia($p, $t) >= (int) $p['posts_dia_max']) {
                $t = self::proximaAbertura($p, $t->setTime(23, 59, 59));
                continue;
            }
            break;
        }
        return $t;
    }

    private static function naJanela(array $p, DateTimeImmutable $t): bool
    {
        $h = $t->format('H:i:s');
        return $h >= (string) $p['hora_inicio'] && $h <= (string) $p['hora_fim'];
    }

    /** Hoje no início da janela (se ainda não abriu) ou amanhã, mais 0 a 15 min. */
    private static function proximaAbertura(array $p, DateTimeImmutable $t): DateTimeImmutable
    {
        [$h, $m] = array_map('intval', explode(':', (string) $p['hora_inicio']));
        $hoje = $t->setTime($h, $m, 0);
        $base = $t < $hoje ? $hoje : $hoje->modify('+1 day');
        return $base->modify('+' . random_int(0, 15) . ' minutes');
    }

    /** Horário principal (o primeiro) de cada versão ativa do portal. @return array<int,string> versao_id => horário */
    private static function horariosDoPortal(int $portalId): array
    {
        $saida = [];
        foreach (Db::all(
            "SELECT versao_id, MIN(agendada_para) AS t FROM publicacoes WHERE portal_id = ? AND status IN ('fila','enviando','publicado') AND agendada_para >= ? GROUP BY versao_id",
            [$portalId, date('Y-m-d 00:00:00', time() - 86400)]
        ) as $l) {
            $saida[(int) $l['versao_id']] = (string) $l['t'];
        }
        return $saida;
    }

    private static function ultimoHorario(array $p): ?DateTimeImmutable
    {
        $h = self::horariosDoPortal((int) $p['id']);
        return $h ? new DateTimeImmutable(max($h)) : null;
    }

    public static function postsNoDia(array $p, DateTimeImmutable $t): int
    {
        $dia = $t->format('Y-m-d');
        return count(array_filter(self::horariosDoPortal((int) $p['id']), fn($h) => str_starts_with($h, $dia)));
    }

    /** @return string[] redes criadas */
    private static function criarPublicacoes(array $v, array $p, DateTimeImmutable $t): array
    {
        $linhas = [];
        if ((int) $p['postar_ig_feed']) {
            $linhas['ig_feed'] = $t;
        }
        if ((int) $p['postar_ig_story']) {
            $linhas['ig_story'] = $t->modify('+2 minutes');
        }
        if ((int) $p['postar_fb']) {
            $linhas['fb'] = $t->modify('+' . random_int(1, 4) . ' minutes');
        }
        $temComentario = (int) $p['primeiro_comentario_ativo'] && trim((string) $v['primeiro_comentario']) !== '';
        foreach ($linhas as $rede => $quando) {
            $existe = Db::one('SELECT id FROM publicacoes WHERE versao_id = ? AND rede = ?', [(int) $v['id'], $rede]);
            $dados = [
                'agendada_para' => $quando->format('Y-m-d H:i:s'), 'status' => 'fila', 'tentativas' => 0, 'erro' => null,
                'proxima_tentativa_em' => null, 'container_id' => null,
                'comentario_status' => $rede !== 'ig_story' && $temComentario ? 'pendente' : null,
            ];
            if ($existe) {
                Db::update('publicacoes', $dados, 'id = ?', [(int) $existe['id']]);
            } else {
                Db::insert('publicacoes', $dados + ['versao_id' => (int) $v['id'], 'portal_id' => (int) $p['id'], 'rede' => $rede, 'criado_em' => agora()]);
            }
        }
        return array_keys($linhas);
    }

    /* ------------------------------------------------------------------ */
    /*  Depois de agendado                                                 */
    /* ------------------------------------------------------------------ */

    /** "Mudar horário": move todas as redes da versão, mantendo o espaço entre elas. */
    public static function mudarHorario(int $versaoId, string $novo): string
    {
        $t = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $novo) ?: DateTimeImmutable::createFromFormat('Y-m-d H:i', $novo);
        if (!$t) {
            throw new RuntimeException('Use uma data e hora válidas.');
        }
        if ($t < new DateTimeImmutable('+1 minute')) {
            throw new RuntimeException('Escolha um horário no futuro.');
        }
        $pubs = Db::all('SELECT id, agendada_para, status FROM publicacoes WHERE versao_id = ? AND status <> ? ORDER BY agendada_para', [$versaoId, 'cancelado']);
        if (!$pubs) {
            throw new RuntimeException('Essa versão não está agendada.');
        }
        foreach ($pubs as $p) {
            if ($p['status'] !== 'fila') {
                throw new RuntimeException('A publicação desta versão já começou. Não dá mais para mudar o horário.');
            }
        }
        $base = new DateTimeImmutable($pubs[0]['agendada_para']);
        $diferenca = $t->getTimestamp() - $base->getTimestamp();
        Db::transacao(function () use ($pubs, $diferenca) {
            foreach ($pubs as $p) {
                Db::update('publicacoes', ['agendada_para' => date('Y-m-d H:i:s', strtotime($p['agendada_para']) + $diferenca)], 'id = ?', [(int) $p['id']]);
            }
        });
        return $t->format('Y-m-d H:i:s');
    }

    /** "Cancelar": tira da fila o que ainda não saiu. A versão volta para a Mesa, para revisar ou descartar. */
    public static function cancelar(int $versaoId): void
    {
        $v = Versoes::obter($versaoId);
        if (!$v) {
            throw new RuntimeException('Essa versão não existe mais.');
        }
        $n = Db::exec("UPDATE publicacoes SET status = 'cancelado' WHERE versao_id = ? AND status = 'fila'", [$versaoId]);
        if (!$n) {
            throw new RuntimeException('Não há nada na fila para cancelar nesta versão.');
        }
        $saiu = (int) Db::val("SELECT COUNT(*) FROM publicacoes WHERE versao_id = ? AND status IN ('enviando','publicado')", [$versaoId]);
        Db::update('versoes', ['status' => $saiu ? 'parcial' : 'rascunho', 'card_feed' => $saiu ? $v['card_feed'] : null, 'card_story' => $saiu ? $v['card_story'] : null, 'atualizado_em' => agora()], 'id = ?', [$versaoId]);
        Versoes::atualizarStatusPauta((int) $v['pauta_id']);
        registrar_log('info', 'agenda', 'Publicação cancelada (versão ' . $versaoId . ').', (int) $v['portal_id']);
    }

    /** Publicações de um intervalo, para a tela Agenda. */
    public static function doPeriodo(string $de, string $ate): array
    {
        return Db::all(
            "SELECT u.*, v.titulo_card, v.legenda, v.card_feed, v.card_story, v.pauta_id, v.status AS versao_status, p.nome AS portal_nome, p.cor_primaria
             FROM publicacoes u JOIN versoes v ON v.id = u.versao_id JOIN portais p ON p.id = u.portal_id
             WHERE u.agendada_para >= ? AND u.agendada_para < ? AND u.status <> 'cancelado'
             ORDER BY u.agendada_para",
            [$de, $ate]
        );
    }
}
