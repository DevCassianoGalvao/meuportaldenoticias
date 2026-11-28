<?php
declare(strict_types=1);

/**
 * Carregado no topo de toda página do painel, do site e de todo script do cron.
 * Estrutura de pastas: docs/01-arquitetura.md
 */

define('RAIZ', dirname(__DIR__));
define('PASTA_APP', RAIZ . '/app');
define('PASTA_PAINEL', RAIZ . '/painel');
define('PASTA_UPLOADS', PASTA_PAINEL . '/uploads');
define('PASTA_STORAGE', RAIZ . '/storage');
define('VERSAO', '0.1.0');

$__arquivoConfig = getenv('REDE_CONFIG') ?: RAIZ . '/config.php';
if (!is_file($__arquivoConfig)) {
    http_response_code(500);
    exit('Falta o arquivo config.php. Copie config.exemplo.php para config.php e preencha os dados do banco.');
}
$GLOBALS['__config'] = require $__arquivoConfig;

date_default_timezone_set($GLOBALS['__config']['fuso'] ?? 'America/Sao_Paulo');
mb_internal_encoding('UTF-8');

if (!empty($GLOBALS['__config']['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    ini_set('error_log', PASTA_STORAGE . '/logs/php-erros.log');
}

// Autoload: "Meta\Publicador" → app/Meta/Publicador.php ; "Portais" → app/Portais.php
spl_autoload_register(static function (string $classe): void {
    $arquivo = PASTA_APP . '/' . str_replace('\\', '/', $classe) . '.php';
    if (is_file($arquivo)) {
        require $arquivo;
    }
});

require PASTA_APP . '/helpers.php';
require PASTA_APP . '/Db.php';

// o site público dos portais não usa sessão (define SEM_SESSAO antes de carregar)
if (PHP_SAPI !== 'cli' && !defined('SEM_SESSAO') && session_status() === PHP_SESSION_NONE) {
    session_name('rede_painel');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
