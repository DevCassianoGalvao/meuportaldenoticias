<?php
declare(strict_types=1);

/**
 * Métricas dos posts e das contas, regras de alerta e envio dos e-mails pendentes (docs/09).
 * Agendar a cada 15 minutos. Roda no máximo 45 segundos e só pela linha de comando.
 */

require __DIR__ . '/../app/bootstrap.php';

Cron::iniciar('metricas');
try {
    $lidas = 0;
    foreach (Meta\Metricas::vencidas() as $u) {
        if (microtime(true) > Cron::prazo() - 10) {
            break;
        }
        Meta\Metricas::coletarPost($u);
        $lidas++;
    }
    if ((int) date('G') >= 6 && microtime(true) < Cron::prazo() - 10) {
        Meta\Metricas::coletarContas();
    }
    Alertas::conferirAgendador();
    Alertas::conferirPautasEsperando();
    Alertas::conferirResumo();
    $emails = Alertas::enviarPendentes();
    Cron::marcarExecucao('metricas');
    if ($lidas || $emails) {
        registrar_log('info', 'cron:metricas', "$lidas leitura(s) de métricas, $emails e-mail(s).");
    }
} catch (Throwable $e) {
    registrar_log('erro', 'cron:metricas', $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
}
Cron::soltarTrava();
