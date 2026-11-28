<?php
declare(strict_types=1);

/** Botão "Testar conexão" de Ajustes › IA: chamada mínima ao provedor escolhido. */

require __DIR__ . '/_inicio.php';

$prov = post('provedor');
if (!isset(Ia\Cliente::PROVEDORES[$prov])) {
    responder_erro('Escolha um provedor da lista.');
}
@set_time_limit(120);
try {
    [$modelo, $ms] = Ia\Cliente::testar($prov);
    responder_json(['ok' => true, 'mensagem' => 'Conectado: ' . $modelo . ' respondeu em ' . number_format($ms / 1000, 1, ',', '') . ' s.']);
} catch (RuntimeException $e) {
    responder_erro($e->getMessage(), 502);
}
