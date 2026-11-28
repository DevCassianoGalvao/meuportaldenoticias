<?php
declare(strict_types=1);

/**
 * Confere uma vez por dia a conexão de cada portal com a Meta (docs/06, "Validade").
 * Também avisa quando o token de usuário (usado só para listar contas) está perto de vencer.
 */

require __DIR__ . '/../app/bootstrap.php';

Cron::iniciar('tokens');
try {
    $ok = 0;
    $falhas = 0;
    foreach (Db::all("SELECT id FROM portais WHERE fb_page_id IS NOT NULL AND arquivado_em IS NULL") as $p) {
        if (microtime(true) > Cron::prazo() - 5) {
            break;
        }
        Meta\Conexao::testar((int) $p['id']) ? $ok++ : $falhas++;
    }
    $expira = cfg('meta_token_expira');
    if ($expira && strtotime($expira) < time() + 7 * 86400) {
        Alertas::abrir('meta:usuario', 'token', 'A conexão com o Facebook usada para listar contas vence em ' . date('d/m', strtotime($expira)) . '. As publicações continuam; para ligar Páginas novas, clique em "Conectar com Facebook" em Ajustes › Meta.');
    }
    Cron::marcarExecucao('tokens');
    registrar_log($falhas ? 'aviso' : 'info', 'cron:tokens', "$ok portal(is) conectado(s), $falhas com problema.");
} catch (Throwable $e) {
    registrar_log('erro', 'cron:tokens', $e->getMessage());
}
Cron::soltarTrava();
