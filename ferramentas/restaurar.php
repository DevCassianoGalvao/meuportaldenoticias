<?php
declare(strict_types=1);

/**
 * Restaura um backup do banco gerado por cron/backup.php. Só pelo terminal do cPanel:
 *   php ferramentas/restaurar.php storage/backups/rede-AAAA-MM-DD-HHMMSS.sql.gz --confirmo
 * Apaga os dados atuais e carrega os do arquivo. As fotos e cards (painel/uploads) não entram:
 * para eles, use o backup de arquivos do cPanel.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Só pelo terminal.');
}
require __DIR__ . '/../app/bootstrap.php';

$arquivo = $argv[1] ?? '';
if ($arquivo === '' || !is_file($arquivo)) {
    fwrite(STDERR, "Informe o arquivo: php ferramentas/restaurar.php storage/backups/rede-....sql.gz --confirmo\n");
    exit(1);
}
if (!in_array('--confirmo', $argv, true)) {
    fwrite(STDERR, "Isto APAGA os dados atuais do banco e coloca os do arquivo " . basename($arquivo) . ".\nPara seguir, repita o comando com --confirmo no final.\n");
    exit(1);
}
try {
    $n = Backup::restaurar($arquivo);
    registrar_log('aviso', 'backup', 'Banco restaurado a partir de ' . basename($arquivo) . " ($n comandos).");
    echo "Pronto: $n bloco(s) de dados restaurado(s) de " . basename($arquivo) . ".\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
