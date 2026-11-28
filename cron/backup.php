<?php
declare(strict_types=1);

/** Cópia semanal do banco em storage/backups/ (fica com as 4 últimas). docs/11-hospedagem-e-instalacao.md */

require __DIR__ . '/../app/bootstrap.php';

Cron::iniciar('backup');
try {
    // pelo cron, o limite é generoso: o backup é a única tarefa desta execução
    $arq = Backup::gerar(microtime(true) + 600);
    Cron::marcarExecucao('backup');
    registrar_log('info', 'cron:backup', 'Backup gerado: ' . basename($arq) . ' (' . round(filesize($arq) / 1024) . ' KB).');
    if (PHP_SAPI === 'cli' && in_array('--mostrar', $argv ?? [], true)) {
        echo $arq, "\n";
    }
} catch (Throwable $e) {
    registrar_log('erro', 'cron:backup', $e->getMessage());
    Alertas::abrir('backup:' . date('Y-m-d'), 'cron', 'O backup semanal do banco falhou: ' . $e->getMessage());
}
Cron::soltarTrava();
