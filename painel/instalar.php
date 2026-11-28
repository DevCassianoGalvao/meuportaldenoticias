<?php
declare(strict_types=1);

/**
 * Instalador. Confere o ambiente, cria as tabelas, carrega as editorias e cria o usuário do dono.
 * Depois de usado, grava storage/instalado.lock e não funciona mais.
 * Passo a passo: docs/11-hospedagem-e-instalacao.md
 */

// primeira visita, sem config.php: a instalação começa criando a configuração
if (!getenv('REDE_CONFIG') && !is_file(__DIR__ . '/../config.php')) {
    header('Location: configurar.php');
    exit;
}
require __DIR__ . '/../app/bootstrap.php';
cabecalhos_seguranca();

$trava = PASTA_STORAGE . '/instalado.lock';
$jaInstalado = is_file($trava);

/** Divide um arquivo .sql em comandos, ignorando comentários "--". */
function dividir_sql(string $sql): array
{
    $sql = preg_replace('/--[^\n]*/', '', $sql) ?? $sql;
    return array_values(array_filter(array_map('trim', explode(';', $sql)), fn($c) => $c !== ''));
}

function checagens(): array
{
    $c = [];
    $c[] = ['PHP 8.1 ou superior', version_compare(PHP_VERSION, '8.1.0', '>='), 'Versão atual: ' . PHP_VERSION . '. Troque em "Selecionar versão do PHP" no cPanel.'];
    foreach (['pdo_mysql', 'curl', 'gd', 'mbstring', 'openssl', 'dom', 'simplexml', 'fileinfo', 'iconv', 'intl'] as $ext) {
        $c[] = ["Extensão $ext", extension_loaded($ext), 'Ative em "Selecionar versão do PHP" › Extensões.'];
    }
    foreach ([PASTA_UPLOADS, PASTA_STORAGE, PASTA_STORAGE . '/logs'] as $pasta) {
        if (!is_dir($pasta)) {
            @mkdir($pasta, 0755, true);
        }
        $c[] = ['Escrita em ' . str_replace(RAIZ . '/', '', $pasta), is_writable($pasta), 'Dê permissão 755 à pasta no Gerenciador de Arquivos.'];
    }
    $c[] = ['Endereço do painel com HTTPS', str_starts_with((string) config('url_base'), 'https://'),
        'Ajuste url_base em config.php e instale o certificado. O Instagram e o login do Facebook exigem HTTPS.'];
    try {
        Db::pdo();
        $c[] = ['Conexão com o banco', true, ''];
    } catch (Throwable $e) {
        $c[] = ['Conexão com o banco', false, 'Confira nome, usuário e senha em config.php.'];
    }
    return $c;
}

$erros = [];
$checagens = [];
$tudoOk = false;
$concluido = false;

if (!$jaInstalado) {
    $checagens = checagens();
    $tudoOk = !in_array(false, array_column($checagens, 1), true);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_validar();
        $nome = post('nome');
        $email = post('email');
        $senha = $_POST['senha'] ?? '';
        $confirma = $_POST['confirma'] ?? '';

        if (!$tudoOk) {
            $erros['geral'] = 'Resolva os itens marcados antes de instalar.';
        }
        if ($nome === '') {
            $erros['nome'] = 'Informe seu nome.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros['email'] = 'Informe um e-mail válido.';
        }
        if ($e = Auth::validarSenhaNova((string) $senha, (string) $confirma)) {
            $erros['senha'] = $e;
        }
        // prova de que quem instala tem acesso ao servidor: a senha do banco, que só está no config.php
        $senhaBanco = (string) (config('db')['senha'] ?? '');
        if ((config('db')['driver'] ?? 'mysql') !== 'sqlite' && !hash_equals($senhaBanco, (string) ($_POST['senha_banco'] ?? ''))) {
            $erros['senha_banco'] = 'A senha do banco não confere com a do config.php.';
        }

        if (!$erros) {
            try {
                foreach (['schema.sql', 'editorias.sql'] as $arquivo) {
                    foreach (dividir_sql((string) file_get_contents(RAIZ . '/database/' . $arquivo)) as $comando) {
                        Db::pdo()->exec($comando);
                    }
                }
                Auth::criarUsuario($nome, $email, (string) $senha);
                cfg_salvar('alerta_email_destino', $email);
                cfg_salvar('ia_provedor', 'anthropic');
                cfg_salvar('ia_modelo_anthropic', 'claude-haiku-5-5');
                cfg_salvar('ia_modelo_openai', 'gpt-6-luna');
                cfg_salvar('ia_modelo_gemini', 'gemini-3.1-flash-lite');
                file_put_contents($trava, agora());
                $concluido = true;
            } catch (Throwable $e) {
                registrar_log('erro', 'instalador', $e->getMessage());
                $erros['geral'] = 'Não consegui criar as tabelas: ' . $e->getMessage()
                    . ' Se o banco já tinha tabelas de outra instalação, esvazie-o e tente de novo.';
            }
        }
    }
}

$php = '/usr/local/bin/php';
$raiz = RAIZ;
$crons = [
    '* * * * *'    => 'publicar',
    '*/5 * * * *'  => 'coletar',
    '*/15 * * * *' => 'metricas',
    '10 7 * * *'   => 'tokens',
    '30 3 * * *'   => 'limpeza',
    '0 4 * * 0'    => 'backup',
];
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Instalar, Rede de Portais</title>
<link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/icone.svg')) ?>">
<link rel="stylesheet" href="<?= e(url_ativo('assets/css/base.css')) ?>">
<link rel="stylesheet" href="<?= e(url_ativo('assets/css/componentes.css')) ?>">
</head>
<body class="entrada">
<main class="entrada__caixa entrada__caixa--larga">
    <h1 class="entrada__marca">Instalar a Rede de Portais</h1>

<?php if ($jaInstalado || $concluido): ?>
    <p class="aviso aviso--ok" role="status">
        <?= $concluido ? 'Instalação concluída.' : 'O sistema já está instalado.' ?>
        Por segurança, o instalador está travado.
    </p>
    <?php if ($concluido): ?>
        <h2 class="entrada__sub">Agende o cron no cPanel</h2>
        <p class="ajuda">Em Cron Jobs, crie uma linha para cada comando. Se o caminho do PHP for diferente, troque <code><?= e($php) ?></code>.</p>
        <pre class="codigo"><?php foreach ($crons as $quando => $nome): ?><?= e("$quando  $php $raiz/cron/$nome.php >/dev/null 2>&1") . "\n" ?><?php endforeach; ?></pre>
        <p class="ajuda">Para o painel se atualizar sozinho com o GitHub, acrescente também esta linha (troque o caminho do git se o cPanel mostrar outro):</p>
        <pre class="codigo"><?= e("*/10 * * * *  cd $raiz && /usr/local/cpanel/3rdparty/bin/git pull --ff-only -q >/dev/null 2>&1") ?></pre>
    <?php endif; ?>
    <a class="botao botao--primario" href="<?= e(rota('entrar')) ?>">Entrar no painel</a>

<?php else: ?>
    <?php if (isset($erros['geral'])): ?>
        <p class="aviso aviso--erro" role="alert"><?= e($erros['geral']) ?></p>
    <?php endif; ?>

    <h2 class="entrada__sub">1. Ambiente</h2>
    <ul class="checagens">
        <?php foreach ($checagens as [$rotulo, $ok, $dica]): ?>
            <li class="checagens__item checagens__item--<?= $ok ? 'ok' : 'erro' ?>">
                <span class="etiqueta etiqueta--<?= $ok ? 'ok' : 'erro' ?>"><?= $ok ? 'Certo' : 'Resolver' ?></span>
                <span><?= e($rotulo) ?><?php if (!$ok && $dica): ?><br><small class="ajuda"><?= e($dica) ?></small><?php endif; ?></span>
            </li>
        <?php endforeach; ?>
    </ul>

    <h2 class="entrada__sub">2. Seu acesso</h2>
    <form method="post" class="formulario" novalidate>
        <?= csrf_campo() ?>
        <div class="campo<?= isset($erros['nome']) ? ' campo--erro' : '' ?>">
            <label for="nome">Seu nome</label>
            <input id="nome" name="nome" value="<?= e(post('nome')) ?>" autocomplete="name" required>
            <?php if (isset($erros['nome'])): ?><p class="campo__erro"><?= e($erros['nome']) ?></p><?php endif; ?>
        </div>
        <div class="campo<?= isset($erros['email']) ? ' campo--erro' : '' ?>">
            <label for="email">E-mail</label>
            <input id="email" name="email" type="email" value="<?= e(post('email')) ?>" autocomplete="email" required>
            <p class="campo__ajuda">Também recebe os alertas do sistema.</p>
            <?php if (isset($erros['email'])): ?><p class="campo__erro"><?= e($erros['email']) ?></p><?php endif; ?>
        </div>
        <div class="campo<?= isset($erros['senha_banco']) ? ' campo--erro' : '' ?>">
            <label for="senha_banco">Senha do banco de dados</label>
            <input id="senha_banco" name="senha_banco" type="password" autocomplete="off" required aria-describedby="senha_banco-ajuda">
            <p class="campo__ajuda" id="senha_banco-ajuda">A mesma que está em config.php. Garante que só quem tem acesso ao servidor consegue instalar.</p>
            <?php if (isset($erros['senha_banco'])): ?><p class="campo__erro"><?= e($erros['senha_banco']) ?></p><?php endif; ?>
        </div>
        <div class="campo<?= isset($erros['senha']) ? ' campo--erro' : '' ?>">
            <label for="senha">Senha</label>
            <input id="senha" name="senha" type="password" autocomplete="new-password" required>
            <p class="campo__ajuda">Pelo menos 10 caracteres.</p>
            <?php if (isset($erros['senha'])): ?><p class="campo__erro"><?= e($erros['senha']) ?></p><?php endif; ?>
        </div>
        <div class="campo">
            <label for="confirma">Repita a senha</label>
            <input id="confirma" name="confirma" type="password" autocomplete="new-password" required>
        </div>
        <button class="botao botao--primario" type="submit"<?= $tudoOk ? '' : ' disabled' ?>>Instalar</button>
    </form>
<?php endif; ?>
</main>
</body>
</html>
