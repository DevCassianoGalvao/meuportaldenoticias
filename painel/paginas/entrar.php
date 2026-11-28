<?php
declare(strict_types=1);

$erro = null;
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = post('email');
    $erro = Auth::entrar($email, (string) ($_POST['senha'] ?? ''));
    if ($erro === null) {
        redirecionar(rota('mesa'));
    }
}
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Entrar, Rede de Portais</title>
<link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/icone.svg')) ?>">
<link rel="stylesheet" href="<?= e(url_ativo('assets/css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(url_ativo('assets/css/componentes.css')) ?>">
</head>
<body class="entrada">
<main class="entrada__caixa">
    <h1 class="entrada__marca">Rede de Portais<small>Entre para abrir a mesa.</small></h1>
    <?php if ($erro): ?><p class="aviso aviso--erro" role="alert"><?= e($erro) ?></p><br><?php endif; ?>
    <form method="post" class="formulario">
        <?= csrf_campo() ?>
        <div class="campo">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="username" required autofocus>
        </div>
        <div class="campo">
            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" autocomplete="current-password" required>
        </div>
        <button class="botao botao--primario" type="submit">Entrar</button>
    </form>
</main>
</body>
</html>
