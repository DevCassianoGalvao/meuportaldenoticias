<?php
declare(strict_types=1);

/**
 * Publica no Instagram e no Facebook o que está na fila com horário vencido (docs/06).
 * Agendar a cada minuto. Roda no máximo 45 segundos e só pela linha de comando.
 */

require __DIR__ . '/../app/bootstrap.php';

Cron::iniciar('publicar');
$prazo = Cron::prazo();
$feitas = 0;

try {
    // rodadas curtas até acabar a fila ou o tempo
    $vistas = [];
    while (microtime(true) < $prazo - 8) {
        $lote = array_filter(Meta\Publicador::fila(), fn($u) => !isset($vistas[(int) $u['id']]));
        if (!$lote) {
            break;
        }
        foreach ($lote as $u) {
            if (microtime(true) > $prazo - 8) {
                break 2;
            }
            $vistas[(int) $u['id']] = true;
            Meta\Publicador::processar($u);
            $feitas++;
        }
    }
    foreach (Meta\Publicador::comentariosPendentes() as $u) {
        if (microtime(true) > $prazo - 4) {
            break;
        }
        Meta\Publicador::comentar($u);
    }
    Cron::marcarExecucao('publicar');
    // alertas novos (falha de publicação, conexão) saem em até um minuto
    Alertas::conferirAgendador();
    Alertas::enviarPendentes();
    if ($feitas) {
        registrar_log('info', 'cron:publicar', $feitas . ' publicação(ões) processada(s).');
    }
} catch (Throwable $e) {
    registrar_log('erro', 'cron:publicar', $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
}
Cron::soltarTrava();
