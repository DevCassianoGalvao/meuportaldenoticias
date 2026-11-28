<?php
declare(strict_types=1);

/** Botão "Testar conexão" de Ajustes › IA: chamada mínima ao provedor escolhido. */

require __DIR__ . '/_inicio.php';

$prov = post('provedor');
if (!isset(Ia\Cliente::PROVEDORES[$prov])) {
    responder_erro('Escolha um provedor da lista.');
}
tempo_limite(120);
try {
    $chave = trim((string) ($_POST['chave'] ?? ''));
    $modelo = trim((string) ($_POST['modelo'] ?? ''));
    if ($modelo !== '' && !preg_match('/^[A-Za-z0-9._:\/-]{2,80}$/', $modelo)) {
        responder_erro('O nome do modelo tem caracteres que não são aceitos.');
    }
    [$modelo, $ms] = Ia\Cliente::testar($prov, $chave !== '' ? $chave : null, $modelo !== '' ? $modelo : null);
    responder_json(['ok' => true, 'mensagem' => 'Conectado: ' . $modelo . ' respondeu em ' . number_format($ms / 1000, 1, ',', '') . ' s.'
        . ($chave !== '' ? ' Clique em "Salvar ajustes de IA" para guardar a chave.' : '')]);
} catch (RuntimeException $e) {
    responder_erro($e->getMessage(), 422);
}
