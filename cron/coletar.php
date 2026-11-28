<?php
declare(strict_types=1);

/**
 * Coleta notícias das fontes. Agendar a cada 5 minutos (docs/11-hospedagem-e-instalacao.md).
 * Roda no máximo 45 segundos e só pela linha de comando.
 */

require __DIR__ . '/../app/bootstrap.php';

Cron::iniciar('coletar');
$inicio = microtime(true);

try {
    $r = Coletor::executar(Cron::prazo());
    Cron::marcarExecucao('coletar');
    Alertas::conferirAgendador();
    if ($r['pautas'] > 0 || $r['erros'] > 0) {
        registrar_log(
            $r['erros'] > 0 ? 'aviso' : 'info',
            'cron:coletar',
            sprintf('%d fonte(s), %d pauta(s) nova(s), %d ignorada(s), %d erro(s), %.1f s.', $r['fontes'], $r['pautas'], $r['ignoradas'], $r['erros'], microtime(true) - $inicio)
        );
    }
} catch (Throwable $e) {
    registrar_log('erro', 'cron:coletar', $e->getMessage());
}
Cron::soltarTrava();
