<?php
declare(strict_types=1);

/* ---------- Configuração ---------- */

function config(?string $chave = null, mixed $padrao = null): mixed
{
    $c = $GLOBALS['__config'] ?? [];
    return $chave === null ? $c : ($c[$chave] ?? $padrao);
}

/** Cache das configurações do banco, compartilhado entre cfg() e cfg_salvar(). */
function &cfg_cache(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (Db::all('SELECT chave, valor FROM configuracoes') as $l) {
                $cache[$l['chave']] = $l['valor'];
            }
        } catch (Throwable) {
            // banco ainda não instalado
        }
    }
    return $cache;
}

/** Configurações salvas no banco (tabela configuracoes). */
function cfg(string $chave, ?string $padrao = null): ?string
{
    $cache = &cfg_cache();
    if (!array_key_exists($chave, $cache) || $cache[$chave] === null || $cache[$chave] === '') {
        return $padrao;
    }
    $v = $cache[$chave];
    return str_starts_with($v, 'enc1:') ? descriptografar($v) : $v;
}

function cfg_salvar(string $chave, ?string $valor, bool $secreto = false): void
{
    $valor = ($secreto && $valor !== null && $valor !== '') ? criptografar($valor) : $valor;
    $existe = Db::val('SELECT COUNT(*) FROM configuracoes WHERE chave = ?', [$chave]);
    if ($existe) {
        Db::update('configuracoes', ['valor' => $valor, 'atualizado_em' => agora()], 'chave = ?', [$chave]);
    } else {
        Db::insert('configuracoes', ['chave' => $chave, 'valor' => $valor, 'atualizado_em' => agora()]);
    }
    $cache = &cfg_cache();
    $cache[$chave] = $valor;
}

/* ---------- Saída e URLs ---------- */

function e(mixed $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base_path(): string
{
    $d = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    // endpoints em painel/api/ apontam para a raiz do painel
    return preg_replace('#/api$#', '', $d) ?? $d;
}

function url(string $caminho = ''): string
{
    return base_path() . '/' . ltrim($caminho, '/');
}

/**
 * URL de um arquivo do painel (CSS, JS) com a data dele no fim (?v=…). Quando o arquivo muda,
 * o endereço muda, e o navegador e a Cloudflare deixam de usar a cópia antiga.
 */
function url_ativo(string $caminho): string
{
    $arq = PASTA_PAINEL . '/' . ltrim($caminho, '/');
    return url($caminho) . (is_file($arq) ? '?v=' . filemtime($arq) : '');
}

/** URL absoluta e pública (usada pelo Instagram para baixar o card). */
function url_publica(string $caminho): string
{
    return rtrim((string) config('url_base'), '/') . '/' . ltrim($caminho, '/');
}

function url_upload(?string $rel): ?string
{
    return $rel ? url('uploads/' . $rel) : null;
}

function caminho_upload(string $rel): string
{
    return PASTA_UPLOADS . '/' . ltrim($rel, '/');
}

function redirecionar(string $destino): never
{
    header('Location: ' . (str_starts_with($destino, 'http') || str_starts_with($destino, '/') ? $destino : url($destino)));
    exit;
}

/* ---------- Respostas JSON (painel/api) ---------- */

function responder_json(array $dados, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function responder_erro(string $mensagem, int $status = 422, array $extra = []): never
{
    responder_json(['ok' => false, 'erro' => $mensagem] + $extra, $status);
}

/* ---------- Mensagens rápidas ---------- */

function flash(string $tipo, string $msg): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'msg' => $msg];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Proteção CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_validar(): void
{
    $enviado = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    if (!is_string($enviado) || !hash_equals(csrf_token(), $enviado)) {
        http_response_code(419);
        exit('Sessão expirada. Volte, recarregue a página e tente de novo.');
    }
}

/* ---------- Entrada ---------- */

function post(string $k, string $padrao = ''): string
{
    $v = $_POST[$k] ?? $padrao;
    return is_string($v) ? trim($v) : $padrao;
}

function post_int(string $k, int $min, int $max, int $padrao): int
{
    $v = filter_var($_POST[$k] ?? null, FILTER_VALIDATE_INT);
    if ($v === false || $v === null) {
        return $padrao;
    }
    return max($min, min($max, $v));
}

function post_bool(string $k): int
{
    return !empty($_POST[$k]) ? 1 : 0;
}

function cor_valida(?string $hex, string $padrao): string
{
    return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) ? strtoupper($hex) : $padrao;
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}

function slugificar(string $s): string
{
    $s = mb_strtolower(trim($s));
    $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    $s = $t !== false ? $t : $s;
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    return trim($s, '-') ?: 'portal';
}

/* ---------- Criptografia de tokens e chaves ---------- */

function chave_cripto(): string
{
    return hash('sha256', (string) config('chave_app'), true);
}

function criptografar(string $texto): string
{
    $iv = random_bytes(12);
    $tag = '';
    $c = openssl_encrypt($texto, 'aes-256-gcm', chave_cripto(), OPENSSL_RAW_DATA, $iv, $tag);
    return 'enc1:' . base64_encode($iv . $tag . $c);
}

function descriptografar(?string $v): ?string
{
    if ($v === null || $v === '' || !str_starts_with($v, 'enc1:')) {
        return $v;
    }
    $b = base64_decode(substr($v, 5), true);
    if ($b === false || strlen($b) < 29) {
        return null;
    }
    $r = openssl_decrypt(substr($b, 28), 'aes-256-gcm', chave_cripto(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
    return $r === false ? null : $r;
}

/** Mostra só o final de um segredo, para o usuário saber que está salvo. */
function mascarar(?string $segredo): string
{
    if (!$segredo) {
        return '';
    }
    return '•••••• ' . mb_substr($segredo, -4);
}

/* ---------- Logs ---------- */

function registrar_log(string $nivel, string $contexto, string $mensagem, ?int $portalId = null): void
{
    try {
        Db::insert('logs', [
            'nivel' => $nivel,
            'contexto' => mb_substr($contexto, 0, 60),
            'portal_id' => $portalId,
            'mensagem' => mb_substr($mensagem, 0, 2000),
            'criado_em' => agora(),
        ]);
    } catch (Throwable $e) {
        error_log("[$nivel][$contexto] $mensagem");
    }
}

/* ---------- Uploads de imagem ---------- */

/**
 * Valida e salva uma imagem enviada. A imagem é sempre redesenhada pelo GD,
 * o que descarta qualquer código escondido no arquivo.
 * Retorna o caminho relativo dentro de /uploads, ou null se nada foi enviado.
 */
function salvar_imagem_enviada(string $campo, string $pasta, string $nomeBase, bool $manterTransparencia = true): ?string
{
    $f = $_FILES[$campo] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $img = carregar_imagem_enviada($f);
    $dir = caminho_upload($pasta);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Não consegui criar a pasta de uploads. Confira as permissões.');
    }
    $nome = $nomeBase . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    if ($manterTransparencia) {
        imagesavealpha($img, true);
        imagepng($img, "$dir/$nome.png", 6);
        $ext = 'png';
    } else {
        imagejpeg($img, "$dir/$nome.jpg", 90);
        $ext = 'jpg';
    }
    imagedestroy($img);
    return trim($pasta, '/') . "/$nome.$ext";
}

/** Abre um arquivo enviado como imagem GD (ou lança erro com mensagem amigável). */
function carregar_imagem_enviada(array $f): GdImage
{
    if (($f['error'] ?? 0) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Falha no envio do arquivo (código ' . (int) $f['error'] . ').');
    }
    if ($f['size'] > 10 * 1024 * 1024) {
        throw new RuntimeException('Imagem muito grande. O limite é 10 MB.');
    }
    $info = @getimagesize($f['tmp_name']);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        throw new RuntimeException('Envie uma imagem JPG, PNG ou WEBP.');
    }
    if ($info[0] * $info[1] > 40_000_000) {
        throw new RuntimeException('Imagem com resolução grande demais.');
    }
    $img = @imagecreatefromstring((string) file_get_contents($f['tmp_name']));
    if (!$img) {
        throw new RuntimeException('Não consegui ler essa imagem.');
    }
    if (!imageistruecolor($img)) {
        imagepalettetotruecolor($img);
    }
    imagealphablending($img, false);
    imagesavealpha($img, true);
    return $img;
}

function apagar_upload(?string $rel): void
{
    if (!$rel || str_contains($rel, '..')) {
        return;
    }
    $p = caminho_upload($rel);
    if (is_file($p)) {
        @unlink($p);
    }
}

/** Apaga uma pasta inteira, mas só se ela estiver dentro de /uploads. */
function apagar_pasta_upload(string $pastaRel): void
{
    $alvo = realpath(caminho_upload($pastaRel));
    $base = realpath(PASTA_UPLOADS);
    if (!$alvo || !$base || !str_starts_with($alvo, $base . DIRECTORY_SEPARATOR) || $alvo === $base) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($alvo, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($alvo);
}

function copiar_pasta_upload(string $origemRel, string $destinoRel): void
{
    $o = caminho_upload($origemRel);
    $d = caminho_upload($destinoRel);
    if (!is_dir($o)) {
        return;
    }
    if (!is_dir($d)) {
        mkdir($d, 0755, true);
    }
    foreach (scandir($o) ?: [] as $arq) {
        if ($arq !== '.' && $arq !== '..' && is_file("$o/$arq")) {
            copy("$o/$arq", "$d/$arq");
        }
    }
}

/* ---------- Painel: rotas, login e cabeçalhos ---------- */

/** URL de uma página do painel: rota('portal', ['id' => 3]) */
function rota(string $pagina, array $params = []): string
{
    return url('index.php?' . http_build_query(['p' => $pagina] + $params));
}

function exigir_login(): void
{
    if (Auth::usuario() === null) {
        redirecionar(rota('entrar'));
    }
}

function cabecalhos_seguranca(): void
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    // Estilos inline liberados porque cada portal pinta seus chips e cards com as próprias cores.
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; font-src 'self' data:; "
        . "style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; "
        . "frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
}

function tempo_relativo(?string $data): string
{
    if (!$data) {
        return 'nunca';
    }
    $dif = time() - (strtotime($data) ?: time());
    if ($dif < 60) {
        return 'agora há pouco';
    }
    if ($dif < 3600) {
        return 'há ' . intdiv($dif, 60) . ' min';
    }
    if ($dif < 86400) {
        return 'há ' . intdiv($dif, 3600) . ' h';
    }
    return 'há ' . intdiv($dif, 86400) . ' d';
}

function marcado(mixed $v): string
{
    return $v ? ' checked' : '';
}

function escolhido(mixed $a, mixed $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

/* ---------- IP de quem acessa ---------- */

/** Faixas da Cloudflare (cloudflare.com/ips, atualizada em 28/09/2023). */
const FAIXAS_CLOUDFLARE = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

/** O IP está dentro da faixa CIDR? Vale para IPv4 e IPv6. */
function ip_na_faixa(string $ip, string $faixa): bool
{
    [$rede, $bits] = explode('/', $faixa) + [1 => ''];
    $a = @inet_pton($ip);
    $b = @inet_pton($rede);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) {
        return false;
    }
    $bits = (int) $bits;
    $bytes = intdiv($bits, 8);
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
        return false;
    }
    $resto = $bits % 8;
    if ($resto === 0) {
        return true;
    }
    $mascara = (0xFF << (8 - $resto)) & 0xFF;
    return (ord($a[$bytes]) & $mascara) === (ord($b[$bytes]) & $mascara);
}

/**
 * IP de quem acessa. Atrás da Cloudflare, REMOTE_ADDR é o servidor dela, não a pessoa:
 * só nesse caso (conexão vinda de uma faixa da Cloudflare) vale o cabeçalho CF-Connecting-IP.
 */
function ip_cliente(): string
{
    $remoto = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $cf = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) && $remoto !== '') {
        foreach (FAIXAS_CLOUDFLARE as $faixa) {
            if (ip_na_faixa($remoto, $faixa)) {
                return $cf;
            }
        }
    }
    return $remoto !== '' ? $remoto : 'cli';
}

/** Aumenta o tempo máximo da requisição, se a hospedagem deixar (set_time_limit pode estar desligada). */
function tempo_limite(int $segundos): void
{
    if (function_exists('set_time_limit')) {
        @set_time_limit($segundos);
    }
}
