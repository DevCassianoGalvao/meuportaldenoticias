<?php
declare(strict_types=1);

/** Início comum dos endpoints JSON do painel: login, CSRF por cabeçalho X-CSRF e só POST. */

require __DIR__ . '/../../app/bootstrap.php';
cabecalhos_seguranca();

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
