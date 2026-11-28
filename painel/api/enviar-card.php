<?php
declare(strict_types=1);

/**
 * Recebe o JPEG de um card gerado no navegador (docs/05-cards-e-templates.md, "Conversão em JPEG").
 * POST multipart: versao_id, formato (feed|story), arquivo. Cabeçalho X-CSRF.
 */

require __DIR__ . '/_inicio.php';

$formatos = ['feed' => [1080, 1350, 'card_feed'], 'story' => [1080, 1920, 'card_story']];
$formato = post('formato');
$versaoId = post_int('versao_id', 1, PHP_INT_MAX, 0);

if (!isset($formatos[$formato])) {
    responder_erro('Formato inválido.');
}
[$largura, $altura, $coluna] = $formatos[$formato];

$versao = $versaoId ? Db::one('SELECT id, portal_id, status, card_feed, card_story FROM versoes WHERE id = ?', [$versaoId]) : null;
if (!$versao) {
    responder_erro('Versão não encontrada.', 404);
}
// aprovada (indo para a agenda) ou agendada e editada antes de sair (o card é refeito)
$editavelNaFila = $versao['status'] === 'agendada'
    && !Db::val("SELECT 1 FROM publicacoes WHERE versao_id = ? AND status NOT IN ('fila','cancelado')", [$versaoId]);
if ($versao['status'] !== 'aprovada' && !$editavelNaFila) {
    responder_erro('Essa versão não está aprovada, então o card não pode ser enviado.', 409);
}

$f = $_FILES['arquivo'] ?? null;
if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    responder_erro('O arquivo do card não chegou.');
}
if ($f['size'] > 8 * 1024 * 1024) {
    responder_erro('O card passou de 8 MB.');
}
$info = @getimagesize($f['tmp_name']);
if (!$info || $info[2] !== IMAGETYPE_JPEG) {
    responder_erro('O card precisa ser um JPEG.');
}
if ($info[0] !== $largura || $info[1] !== $altura) {
    responder_erro("O card precisa ter {$largura}×{$altura} pixels e chegou com {$info[0]}×{$info[1]}.");
}

$img = @imagecreatefromjpeg($f['tmp_name']);
if (!$img) {
    responder_erro('Não consegui ler o JPEG do card.');
}

$pasta = 'portais/' . (int) $versao['portal_id'] . '/cards';
$dir = caminho_upload($pasta);
if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    responder_erro('Não consegui criar a pasta dos cards.', 500);
}
$nome = $versaoId . '-' . $formato . '-' . bin2hex(random_bytes(4)) . '.jpg';
imageinterlace($img, false);
$ok = imagejpeg($img, "$dir/$nome", 90);
imagedestroy($img);
if (!$ok) {
    responder_erro('Não consegui salvar o card.', 500);
}

$rel = "$pasta/$nome";
Db::update('versoes', [$coluna => $rel, 'atualizado_em' => agora()], 'id = ?', [$versaoId]);
apagar_upload($versao[$coluna] ?: null);

responder_json(['ok' => true, 'caminho' => $rel, 'url' => url_publica('uploads/' . $rel)]);
