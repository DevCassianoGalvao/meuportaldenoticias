<?php
declare(strict_types=1);

/** Início comum dos endpoints JSON do painel: login, CSRF por cabeçalho X-CSRF e só POST. */

require __DIR__ . '/../../app/bootstrap.php';
cabecalhos_seguranca();

// qualquer falha vira uma resposta que o painel sabe mostrar; o detalhe técnico vai para o Registro
set_exception_handler(static function (Throwable $e): void {
    registrar_log('erro', 'api', basename($_SERVER['SCRIPT_NAME'] ?? '') . ': ' . $e->getMessage() . ' em ' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) {
        responder_erro('Erro no servidor: ' . mb_substr($e->getMessage(), 0, 200), 500);
    }
});
register_shutdown_function(static function (): void {
    $f = error_get_last();
    if ($f && in_array($f['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        registrar_log('erro', 'api', basename($_SERVER['SCRIPT_NAME'] ?? '') . ': ' . $f['message'] . ' em ' . basename($f['file']) . ':' . $f['line']);
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'erro' => 'Erro no servidor: ' . mb_substr($f['message'], 0, 200)], JSON_UNESCAPED_UNICODE);
        }
    }
});

if (Auth::usuario() === null) {
    responder_erro('Sua sessão expirou. Entre de novo.', 401);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder_erro('Use POST.', 405);
}
$csrf = $_SERVER['HTTP_X_CSRF'] ?? '';
if (!is_string($csrf) || !hash_equals(csrf_token(), $csrf)) {
    responder_erro('Sessão expirada. Recarregue a página e tente de novo.', 419);
}
