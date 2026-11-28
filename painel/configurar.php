<?php
declare(strict_types=1);

/**
 * Primeiro passo da instalação: cria o config.php pelo navegador (docs/11, seção 5).
 * Só funciona enquanto o config.php não existe. O banco tem de ser o do próprio servidor (localhost):
 * quem não tem a senha do banco desta conta não consegue usar esta tela para tomar o painel.
 * Não usa o bootstrap, porque ele depende do config.php.
 */

const RAIZ_REDE = __DIR__ . '/..';
$arquivoConfig = RAIZ_REDE . '/config.php';

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

if (is_file($arquivoConfig)) {
    header('Location: instalar.php');
    exit;
}

session_name('rede_configurar');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'cookie_secure' => !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https']);
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));

$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$host = strtolower(preg_replace('/[^a-z0-9.:-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '');
$urlSugerida = 'https://' . $host;

$v = ['nome' => '', 'usuario' => '', 'url_base' => $urlSugerida];
$erros = [];
$chaveCriada = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $erros['geral'] = 'A página expirou. Recarregue e tente de novo.';
    }
    foreach (['nome', 'usuario', 'url_base'] as $c) {
        $v[$c] = trim((string) ($_POST[$c] ?? ''));
    }
    $senha = (string) ($_POST['senha'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $v['nome'])) {
        $erros['nome'] = 'Use o nome exato do banco, como aparece no cPanel (ex.: usuario_rede).';
    }
    if (!preg_match('/^[A-Za-z0-9_]{1,80}$/', $v['usuario'])) {
        $erros['usuario'] = 'Use o nome exato do usuário do banco, como aparece no cPanel.';
    }
    if ($senha === '') {
        $erros['senha'] = 'Informe a senha do usuário do banco.';
    }
    $v['url_base'] = rtrim($v['url_base'], '/');
    if (!preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}$#i', $v['url_base'])) {
        $erros['url_base'] = 'Use o endereço do painel com https e sem barra no final, como https://meuportaldenoticias.online.';
    }
    if (!is_writable(RAIZ_REDE)) {
        $erros['geral'] = 'O painel não tem permissão para criar o config.php na pasta da rede. Crie o arquivo pelo Gerenciador de Arquivos, copiando config.exemplo.php.';
    }
    if (!$erros) {
        try {
            new PDO('mysql:host=localhost;dbname=' . $v['nome'] . ';charset=utf8mb4', $v['usuario'], $senha, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
        } catch (Throwable) {
            sleep(2); // atrasa quem tenta adivinhar a senha
            $erros['senha'] = 'Não consegui entrar no banco com esses dados. Confira o nome do banco, o usuário, a senha e se o usuário foi adicionado ao banco com todos os privilégios.';
        }
    }
    if (!$erros) {
        $chaveCriada = bin2hex(random_bytes(32));
        $config = [
            'db' => ['driver' => 'mysql', 'host' => 'localhost', 'nome' => $v['nome'], 'usuario' => $v['usuario'], 'senha' => $senha, 'charset' => 'utf8mb4'],
            'url_base' => $v['url_base'],
            'fuso' => 'America/Sao_Paulo',
            'chave_app' => $chaveCriada,
            'debug' => false,
            'simular' => ['meta' => false, 'ia' => false, 'brevo' => false, 'busca' => false, 'http' => false],
        ];
        $conteudo = "<?php\n// Criado pelo instalador em " . date('d/m/Y H:i') . ". Veja config.exemplo.php para a explicação de cada item.\n"
            . "// chave_app: NUNCA troque. Se ela mudar, as chaves e conexões salvas deixam de abrir.\n"
            . 'return ' . var_export($config, true) . ";\n";
        $tmp = $arquivoConfig . '.tmp';
        if (@file_put_contents($tmp, $conteudo, LOCK_EX) === false || !@rename($tmp, $arquivoConfig)) {
            @unlink($tmp);
            $chaveCriada = null;
            $erros['geral'] = 'Não consegui gravar o config.php. Crie o arquivo pelo Gerenciador de Arquivos, copiando config.exemplo.php.';
        } else {
            @chmod($arquivoConfig, 0600);
            unset($_SESSION['csrf']);
        }
    }
}
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Configurar, Rede de Portais</title>
<link rel="icon" type="image/svg+xml" href="assets/img/icone.svg">
<link rel="stylesheet" href="assets/css/base.css">
<link rel="stylesheet" href="assets/css/componentes.css">
</head>
<body class="entrada">
<main class="entrada__caixa entrada__caixa--larga">
    <h1 class="entrada__marca">Instalar a Rede de Portais</h1>

<?php if ($chaveCriada): ?>
    <p class="aviso aviso--ok" role="status">Configuração criada. O painel já fala com o banco.</p>
    <h2 class="entrada__sub">Guarde a chave de segurança</h2>
    <p>Ela protege as chaves e conexões salvas no painel e fica no arquivo <code>config.php</code>. Copie para o seu gerenciador de senhas. Se um dia o servidor for refeito, use a mesma chave, senão as conexões salvas deixam de abrir.</p>
    <pre class="codigo"><?= $e($chaveCriada) ?></pre>
    <p><a class="botao botao--primario" href="instalar.php">Continuar a instalação</a></p>
<?php else: ?>
    <?php if (!$https): ?>
        <p class="aviso aviso--atencao">Esta página não está em HTTPS. Se o certificado ainda não foi instalado, instale antes de continuar: a senha do banco passaria aberta pela internet.</p>
    <?php endif; ?>
    <?php if (isset($erros['geral'])): ?>
        <p class="aviso aviso--erro" role="alert"><?= $e($erros['geral']) ?></p>
    <?php endif; ?>
    <p>Primeiro, ligue o painel ao banco de dados. Crie o banco e o usuário no cPanel, em <strong>Bancos de dados MySQL®</strong>, e adicione o usuário ao banco com <strong>todos os privilégios</strong>.</p>

    <form method="post" class="formulario" novalidate>
        <input type="hidden" name="csrf" value="<?= $e($_SESSION['csrf']) ?>">
        <?php foreach ([['nome', 'Nome do banco', 'text', 'Como aparece no cPanel, com o prefixo da conta (ex.: usuario_rede).'], ['usuario', 'Usuário do banco', 'text', 'Também com o prefixo da conta.']] as [$c, $rot, $tipo, $ajuda]): ?>
            <div class="campo<?= isset($erros[$c]) ? ' campo--erro' : '' ?>">
                <label for="<?= $c ?>"><?= $e($rot) ?></label>
                <input id="<?= $c ?>" name="<?= $c ?>" type="<?= $tipo ?>" value="<?= $e($v[$c]) ?>" autocomplete="off" required>
                <p class="campo__ajuda"><?= $e($ajuda) ?></p>
                <?php if (isset($erros[$c])): ?><p class="campo__erro"><?= $e($erros[$c]) ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>
        <div class="campo<?= isset($erros['senha']) ? ' campo--erro' : '' ?>">
            <label for="senha">Senha do usuário do banco</label>
            <input id="senha" name="senha" type="password" autocomplete="off" required>
            <?php if (isset($erros['senha'])): ?><p class="campo__erro"><?= $e($erros['senha']) ?></p><?php endif; ?>
        </div>
        <div class="campo<?= isset($erros['url_base']) ? ' campo--erro' : '' ?>">
            <label for="url_base">Endereço do painel</label>
            <input id="url_base" name="url_base" value="<?= $e($v['url_base']) ?>" autocomplete="off" required>
            <p class="campo__ajuda">Com https e sem barra no final. É por ele que o Instagram baixa os cards.</p>
            <?php if (isset($erros['url_base'])): ?><p class="campo__erro"><?= $e($erros['url_base']) ?></p><?php endif; ?>
        </div>
        <button class="botao botao--primario" type="submit">Salvar e conferir o banco</button>
    </form>
    <p class="ajuda">O painel cria sozinho a chave de segurança e grava tudo no arquivo <code>config.php</code>, fora do alcance do navegador.</p>
<?php endif; ?>
</main>
</body>
</html>
