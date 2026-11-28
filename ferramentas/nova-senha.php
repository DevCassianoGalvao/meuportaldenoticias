<?php
declare(strict_types=1);

/**
 * Cria uma senha nova para quem esqueceu a sua. Só pelo terminal do cPanel:
 *   php ferramentas/nova-senha.php seu@email.com
 * Mostra a senha uma vez. Entre com ela e troque em Ajustes › Senha.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Só pelo terminal.');
}
require __DIR__ . '/../app/bootstrap.php';

$email = mb_strtolower(trim((string) ($argv[1] ?? '')));
if ($email === '') {
    fwrite(STDERR, "Informe o e-mail do usuário: php ferramentas/nova-senha.php seu@email.com\n");
    exit(1);
}
$u = Db::one('SELECT id FROM usuarios WHERE email = ?', [$email]);
if (!$u) {
    fwrite(STDERR, "Não há usuário com o e-mail $email.\n");
    exit(1);
}
$senha = rtrim(strtr(base64_encode(random_bytes(12)), '+/', 'kx'), '=');
Db::update('usuarios', ['senha_hash' => password_hash($senha, PASSWORD_DEFAULT)], 'id = ?', [(int) $u['id']]);
Db::exec('DELETE FROM tentativas_login');
registrar_log('aviso', 'login', 'Senha trocada pelo terminal (ferramentas/nova-senha.php).');
echo "Senha nova: $senha\nEntre no painel com ela e troque em Ajustes › Senha.\n";
