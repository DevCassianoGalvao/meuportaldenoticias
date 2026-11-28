<?php
declare(strict_types=1);

/**
 * Miniaturas da busca de fotos passam pelo servidor: a política de segurança do painel só deixa
 * o navegador carregar imagens do próprio painel. GET ?u=endereço. Só para quem está logado.
 */

require __DIR__ . '/../../app/bootstrap.php';
cabecalhos_seguranca();

if (Auth::usuario() === null) {
    http_response_code(401);
    exit;
}
$u = (string) ($_GET['u'] ?? '');
if (!preg_match('~^https?://~i', $u) || strlen($u) > 1000) {
    http_response_code(400);
    exit;
}
try {
    $r = Http::buscar($u, ['timeout' => 10, 'max_bytes' => 3 * 1024 * 1024, 'aceitar' => 'image/*']);
    $info = @getimagesizefromstring($r['corpo']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        throw new RuntimeException('não é imagem');
    }
    header('Content-Type: ' . $info['mime']);
    header('Cache-Control: private, max-age=3600');
    echo $r['corpo'];
} catch (RuntimeException) {
    http_response_code(404);
}
