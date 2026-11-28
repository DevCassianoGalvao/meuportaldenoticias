<?php
declare(strict_types=1);

/**
 * Ações de fonte chamadas pelo JavaScript (POST, login e CSRF exigidos em _inicio.php).
 *   acao=testar  id=…  [tipo, seletor_item, seletor_link, seletor_titulo]  → 10 primeiros itens
 *   acao=coletar id=…                                                      → coleta essa fonte agora
 */

require __DIR__ . '/_inicio.php';

$acao = post('acao');
$id = post_int('id', 0, PHP_INT_MAX, 0);
$fonte = $id ? Fontes::obter($id) : null;
if (!$fonte) {
    responder_erro('Essa fonte não existe mais.', 404);
}

try {
    if ($acao === 'testar') {
        // a tela de edição manda os valores ainda não salvos, para testar antes de gravar
        foreach (['tipo', 'seletor_item', 'seletor_link', 'seletor_titulo'] as $campo) {
            if (isset($_POST[$campo])) {
                $fonte[$campo] = trim((string) $_POST[$campo]);
            }
        }
        if (!isset(Fontes::TIPOS[$fonte['tipo']])) {
            $fonte['tipo'] = 'rss';
        }
        responder_json(['ok' => true] + Fontes::testar($fonte));
    }

    if ($acao === 'coletar') {
        @set_time_limit(75);
        if (!Cron::pegarTrava('coletar')) {
            responder_erro('Já existe uma coleta em andamento. Tente de novo em um minuto.', 409);
        }
        try {
            $r = Coletor::executar(microtime(true) + 45, $id);
            Cron::marcarExecucao('coletar');
        } finally {
            Cron::soltarTrava();
        }
        $d = $r['detalhes'][0] ?? ['novas' => 0, 'ignoradas' => 0, 'erro' => null, 'pendentes' => 0];
        responder_json([
            'ok'        => $d['erro'] === null,
            'novas'     => (int) $d['novas'],
            'ignoradas' => (int) $d['ignoradas'],
            'pendentes' => (int) $d['pendentes'],
            'erro'      => $d['erro'],
        ]);
    }

    responder_erro('Ação desconhecida.', 400);
} catch (RuntimeException $e) {
    responder_erro($e->getMessage(), 422);
} catch (Throwable $e) {
    registrar_log('erro', 'api:fonte', $e->getMessage());
    responder_erro('Não consegui concluir. Veja os registros em Monitorar.', 500);
}
