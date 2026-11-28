<?php
declare(strict_types=1);

/**
 * Faxina diária (docs/01-arquitetura.md). Agendar 1 vez por dia, de madrugada.
 * - fotos de pautas descartadas há mais de 7 dias (a linha da pauta fica, para o endereço não voltar);
 * - fotos de pautas que nunca foram usadas, com mais de 30 dias;
 * - cards de versões descartadas há mais de 7 dias;
 * - logs com mais de 90 dias, alertas fechados com mais de 90 dias, cache do site com mais de 1 dia,
 *   e-mails simulados com mais de 7 dias.
 */

require __DIR__ . '/../app/bootstrap.php';

Cron::iniciar('limpeza');
$cont = ['fotos' => 0, 'cards' => 0, 'logs' => 0, 'alertas' => 0, 'cache' => 0];
try {
    $limite7 = date('Y-m-d H:i:s', time() - 7 * 86400);
    $limite30 = date('Y-m-d H:i:s', time() - 30 * 86400);
    $limite90 = date('Y-m-d H:i:s', time() - 90 * 86400);

    // pautas descartadas (ou velhas e nunca trabalhadas) que ainda têm fotos
    $pautas = Db::all(
        "SELECT id FROM pautas WHERE imagens IS NOT NULL AND (
            (status = 'descartada' AND atualizado_em < ?) OR (status IN ('nova','erro') AND criado_em < ?))
         LIMIT 500",
        [$limite7, $limite30]
    );
    foreach ($pautas as $p) {
        if (microtime(true) > Cron::prazo()) {
            break;
        }
        $pid = (int) $p['id'];
        // fotos que alguma versão ainda usa (agendada ou publicada) ficam
        if (Db::val("SELECT 1 FROM versoes WHERE pauta_id = ? AND status IN ('agendada','publicada','parcial') AND foto_local IS NOT NULL", [$pid])) {
            continue;
        }
        apagar_pasta_upload('pautas/' . $pid);
        Db::update('pautas', ['imagens' => null], 'id = ?', [$pid]);
        Db::exec("UPDATE versoes SET foto_local = NULL WHERE pauta_id = ? AND status IN ('rascunho','descartada')", [$pid]);
        $cont['fotos']++;
    }

    // cards de versões descartadas
    foreach (Db::all("SELECT id, card_feed, card_story FROM versoes WHERE status = 'descartada' AND atualizado_em < ? AND (card_feed IS NOT NULL OR card_story IS NOT NULL) LIMIT 500", [$limite7]) as $v) {
        apagar_upload($v['card_feed']);
        apagar_upload($v['card_story']);
        Db::update('versoes', ['card_feed' => null, 'card_story' => null], 'id = ?', [(int) $v['id']]);
        $cont['cards']++;
    }

    $cont['logs'] = Db::exec('DELETE FROM logs WHERE criado_em < ?', [$limite90]);
    $cont['alertas'] = Db::exec('DELETE FROM alertas WHERE aberto = 0 AND criado_em < ?', [$limite90]);

    foreach (glob(PASTA_STORAGE . '/cache/site/*/*.html') ?: [] as $f) {
        if (filemtime($f) < time() - 86400 && @unlink($f)) {
            $cont['cache']++;
        }
    }
    $simulados = PASTA_STORAGE . '/logs/emails-simulados.log';
    if (is_file($simulados) && filemtime($simulados) < time() - 7 * 86400) {
        @unlink($simulados);
    }

    Cron::marcarExecucao('limpeza');
    registrar_log('info', 'cron:limpeza', sprintf('Fotos de %d pauta(s), cards de %d versão(ões), %d log(s), %d alerta(s) e %d página(s) de cache apagados.', $cont['fotos'], $cont['cards'], $cont['logs'], $cont['alertas'], $cont['cache']));
} catch (Throwable $e) {
    registrar_log('erro', 'cron:limpeza', $e->getMessage());
}
Cron::soltarTrava();
