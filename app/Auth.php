<?php
declare(strict_types=1);

/**
 * Login do dono. Um usuário só, senha com password_hash, bloqueio por IP depois de 5 erros em 15 minutos.
 * Regras: docs/01-arquitetura.md (Segurança).
 */
final class Auth
{
    private const MAX_ERROS = 5;
    private const JANELA_MIN = 15;

    private static ?array $cache = null;

    public static function usuario(): ?array
    {
        $id = $_SESSION['uid'] ?? null;
        if (!$id) {
            return null;
        }
        if (self::$cache === null || (int) self::$cache['id'] !== (int) $id) {
            self::$cache = Db::one('SELECT id, nome, email FROM usuarios WHERE id = ?', [(int) $id]);
            if (self::$cache === null) {
                unset($_SESSION['uid']);
            }
        }
        return self::$cache;
    }

    /** Retorna null se entrou, ou a mensagem de erro para mostrar na tela. */
    public static function entrar(string $email, string $senha): ?string
    {
        $ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? 'cli') . (string) config('chave_app'));
        $limite = date('Y-m-d H:i:s', time() - self::JANELA_MIN * 60);
        Db::exec('DELETE FROM tentativas_login WHERE criado_em < ?', [$limite]);

        $recentes = Db::all('SELECT criado_em FROM tentativas_login WHERE ip_hash = ? ORDER BY criado_em DESC', [$ipHash]);
        if (count($recentes) >= self::MAX_ERROS) {
            $libera = strtotime($recentes[self::MAX_ERROS - 1]['criado_em']) + self::JANELA_MIN * 60;
            $min = max(1, (int) ceil(($libera - time()) / 60));
            return "Muitas tentativas. Tente de novo em $min min.";
        }

        $u = Db::one('SELECT id, senha_hash FROM usuarios WHERE email = ?', [mb_strtolower($email)]);
        // verifica sempre, para o tempo de resposta não revelar se o e-mail existe
        $hash = $u['senha_hash'] ?? password_hash('sem-usuario', PASSWORD_DEFAULT);
        $ok = password_verify($senha, $hash) && $u !== null;

        if (!$ok) {
            Db::insert('tentativas_login', ['ip_hash' => $ipHash, 'criado_em' => agora()]);
            return 'E-mail ou senha incorretos.';
        }

        Db::exec('DELETE FROM tentativas_login WHERE ip_hash = ?', [$ipHash]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int) $u['id'];
        Db::update('usuarios', ['ultimo_login' => agora()], 'id = ?', [(int) $u['id']]);
        self::$cache = null;
        return null;
    }

    public static function sair(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$cache = null;
    }

    public static function criarUsuario(string $nome, string $email, string $senha): int
    {
        return Db::insert('usuarios', [
            'nome' => $nome,
            'email' => mb_strtolower($email),
            'senha_hash' => password_hash($senha, PASSWORD_DEFAULT),
            'criado_em' => agora(),
        ]);
    }

    /** Retorna null se trocou, ou a mensagem de erro. */
    public static function trocarSenha(string $atual, string $nova, string $confirma): ?string
    {
        $u = self::usuario();
        $linha = $u ? Db::one('SELECT senha_hash FROM usuarios WHERE id = ?', [$u['id']]) : null;
        if (!$linha || !password_verify($atual, $linha['senha_hash'])) {
            return 'A senha atual não confere.';
        }
        if ($erro = self::validarSenhaNova($nova, $confirma)) {
            return $erro;
        }
        Db::update('usuarios', ['senha_hash' => password_hash($nova, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
        return null;
    }

    public static function validarSenhaNova(string $senha, string $confirma): ?string
    {
        if (mb_strlen($senha) < 10) {
            return 'Use uma senha com pelo menos 10 caracteres.';
        }
        if ($senha !== $confirma) {
            return 'A confirmação não é igual à senha.';
        }
        return null;
    }
}
