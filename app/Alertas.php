<?php
declare(strict_types=1);

/**
 * Alertas (docs/09, "Quando avisar"). Cada alerta fica no painel e sai por e-mail uma vez.
 * - Mesma chave aberta não abre de novo (anti-repetição). Fechado, pode abrir no futuro.
 * - O envio é feito pelo cron (enviarPendentes), para não atrasar telas.
 * - Teto de 20 e-mails por dia; depois disso, só no painel.
 * - "publicacao:{janela}" junta as falhas de 30 minutos e só sai quando a janela termina.
 */
final class Alertas
{
    public const TETO_DIARIO = 20;

    private const ASSUNTOS = [
        'token' => 'Conexão com a Meta perdida',
        'publicacao' => 'Publicações com erro',
        'fonte' => 'Fonte de notícias falhando',
        'cron' => 'O agendador parou',
        'ia' => 'Limite de gasto com IA',
        'iglimite' => 'Limite do Instagram',
        'pautas' => 'Pautas esperando você',
        'resumo' => 'Resumo do dia',
    ];

    /** Abre o alerta se não houver outro aberto com a mesma chave. Retorna true se abriu agora. */
    public static function abrir(string $chave, string $tipo, string $mensagem, ?int $portalId = null): bool
    {
        if (Db::val('SELECT 1 FROM alertas WHERE chave = ? AND aberto = 1', [$chave])) {
            return false;
        }
        Db::insert('alertas', [
            'chave' => $chave, 'tipo' => $tipo, 'portal_id' => $portalId,
            'mensagem' => mb_substr($mensagem, 0, 1000), 'aberto' => 1, 'criado_em' => agora(),
        ]);
        registrar_log('aviso', 'alertas', $mensagem, $portalId);
        return true;
    }

    /** Avisos que não ficam abertos no painel (pautas esperando, resumo): registra e manda uma vez por chave. */
    public static function informar(string $chave, string $tipo, string $mensagem): bool
    {
        if (Db::val('SELECT 1 FROM alertas WHERE chave = ?', [$chave])) {
            return false;
        }
        Db::insert('alertas', [
            'chave' => $chave, 'tipo' => $tipo, 'portal_id' => null, 'mensagem' => mb_substr($mensagem, 0, 1000),
            'aberto' => 0, 'criado_em' => agora(), 'resolvido_em' => agora(),
        ]);
        return true;
    }

    /** A condição passou: fecha o alerta, e ele pode abrir de novo no futuro. */
    public static function fechar(string $chave): void
    {
        Db::exec('UPDATE alertas SET aberto = 0, resolvido_em = ? WHERE chave = ? AND aberto = 1', [agora(), $chave]);
    }

    /** "Marcar como resolvido" no painel. */
    public static function resolver(int $id): void
    {
        Db::exec('UPDATE alertas SET aberto = 0, resolvido_em = ? WHERE id = ? AND aberto = 1', [agora(), $id]);
    }

    public static function abertos(?string $tipo = null): array
    {
        return $tipo === null
            ? Db::all('SELECT * FROM alertas WHERE aberto = 1 ORDER BY criado_em DESC')
            : Db::all('SELECT * FROM alertas WHERE aberto = 1 AND tipo = ? ORDER BY criado_em DESC', [$tipo]);
    }

    public static function enviadosHoje(): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM alertas WHERE enviado_em >= ?', [date('Y-m-d 00:00:00')]);
    }

    /** Manda por e-mail os alertas ainda não enviados (das últimas 6 horas). Retorna quantos saíram. */
    public static function enviarPendentes(): int
    {
        if (!self::emailConfigurado()) {
            return 0;
        }
        $enviados = 0;
        $pendentes = Db::all('SELECT * FROM alertas WHERE enviado_em IS NULL AND criado_em >= ? ORDER BY id', [date('Y-m-d H:i:s', time() - 6 * 3600)]);
        foreach ($pendentes as $a) {
            if ($a['tipo'] === 'publicacao' && !self::janelaFechou((string) $a['chave'])) {
                continue;
            }
            if (self::enviadosHoje() >= self::TETO_DIARIO) {
                registrar_log('aviso', 'alertas', 'Teto de ' . self::TETO_DIARIO . ' e-mails por dia atingido. Os próximos alertas ficam só no painel.');
                break;
            }
            // marca antes de enviar: se o envio travar no meio, não repete o e-mail
            Db::update('alertas', ['enviado_em' => agora()], 'id = ?', [(int) $a['id']]);
            try {
                $assunto = self::ASSUNTOS[$a['tipo']] ?? 'Aviso da Rede de Portais';
                if ($a['portal_id']) {
                    $assunto .= ': ' . (string) Db::val('SELECT nome FROM portais WHERE id = ?', [(int) $a['portal_id']]);
                }
                Email::enviar($assunto, str_replace(' | ', "\n", (string) $a['mensagem']), self::link((string) $a['tipo']));
                $enviados++;
            } catch (RuntimeException $e) {
                registrar_log('erro', 'email', 'Não consegui enviar o alerta "' . $a['chave'] . '": ' . $e->getMessage());
            }
        }
        return $enviados;
    }

    public static function emailConfigurado(): bool
    {
        return !empty(config('simular')['brevo']) || cfg('brevo_chave') !== null;
    }

    private static function link(string $tipo): string
    {
        return url_publica('index.php?p=' . match ($tipo) {
            'pautas' => 'mesa',
            'fonte' => 'fontes',
            'publicacao' => 'agenda',
            default => 'monitorar',
        });
    }

    /** publicacao:2026-11-28-17a → a janela das 17h00 às 17h29 já terminou? */
    private static function janelaFechou(string $chave): bool
    {
        if (!preg_match('/^publicacao:(\d{4}-\d{2}-\d{2})-(\d{2})([ab])$/', $chave, $m)) {
            return true;
        }
        $fim = strtotime($m[1] . ' ' . $m[2] . ':' . ($m[3] === 'a' ? '30' : '00') . ':00') + ($m[3] === 'b' ? 3600 : 0);
        return time() >= $fim;
    }

    /* ------------------------------------------------------------------ */
    /*  Regras conferidas pelo cron                                        */
    /* ------------------------------------------------------------------ */

    /** Agendador parado: publicar sem rodar há 10 min, coletar há 20 min. Fecha quando voltam. */
    public static function conferirAgendador(): void
    {
        foreach (['publicar' => 10, 'coletar' => 20] as $nome => $limite) {
            $ultimo = cfg('cron_ultimo_' . $nome);
            if ($ultimo === null) {
                continue; // nunca rodou: instalação nova
            }
            if (strtotime($ultimo) < time() - $limite * 60) {
                self::abrir('cron:' . $nome, 'cron', 'O agendador parou: "' . $nome . '" não roda desde ' . date('d/m H:i', strtotime($ultimo)) . '. Confira os Cron Jobs no cPanel.');
            } else {
                self::fechar('cron:' . $nome);
            }
        }
    }

    /** Pautas esperando: no máximo a cada 3 horas, das 7h às 22h, se ligado. */
    public static function conferirPautasEsperando(): void
    {
        if (cfg('alerta_pautas_esperando', '1') !== '1') {
            return;
        }
        $h = (int) date('G');
        if ($h < 7 || $h >= 22) {
            return;
        }
        $n = (int) Db::val("SELECT COUNT(*) FROM pautas WHERE status IN ('nova','em_revisao')");
        if ($n === 0) {
            return;
        }
        $bloco = intdiv($h - 7, 3);
        self::informar('pautas:' . date('Y-m-d') . ':' . $bloco, 'pautas', $n === 1 ? 'Há 1 pauta esperando na Mesa.' : "Há $n pautas esperando na Mesa.");
    }

    /** Resumo do dia às 21h, se ligado. */
    public static function conferirResumo(): void
    {
        if (cfg('alerta_resumo_diario', '1') !== '1' || (int) date('G') < 21) {
            return;
        }
        $chave = 'resumo:' . date('Y-m-d');
        if (Db::val('SELECT 1 FROM alertas WHERE chave = ?', [$chave])) {
            return;
        }
        $hoje = date('Y-m-d 00:00:00');
        $linhas = Db::all(
            "SELECT p.nome, COUNT(DISTINCT u.versao_id) AS posts, COALESCE(SUM(u.m_alcance), 0) AS alcance,
                    SUM(CASE WHEN u.status = 'erro' THEN 1 ELSE 0 END) AS erros
             FROM portais p LEFT JOIN publicacoes u ON u.portal_id = p.id AND u.agendada_para >= ? AND u.status IN ('publicado','erro')
             WHERE p.arquivado_em IS NULL GROUP BY p.id, p.nome ORDER BY p.nome",
            [$hoje]
        );
        $txt = [];
        $total = 0;
        foreach ($linhas as $l) {
            $total += (int) $l['posts'];
            $txt[] = $l['nome'] . ': ' . (int) $l['posts'] . ' notícia(s), alcance ' . number_format((int) $l['alcance'], 0, ',', '.') . ((int) $l['erros'] ? ', ' . (int) $l['erros'] . ' erro(s)' : '');
        }
        self::informar($chave, 'resumo', "Hoje a rede publicou $total notícia(s).\n" . implode("\n", $txt));
    }
}
