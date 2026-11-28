<?php
declare(strict_types=1);

/**
 * Acesso ao banco via PDO. Todas as consultas usam parâmetros (proteção contra SQL injection).
 */
final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = config('db');
            $opcoes = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];
            if (($c['driver'] ?? 'mysql') === 'sqlite') {
                // usado só em testes locais
                self::$pdo = new PDO('sqlite:' . $c['arquivo'], null, null, $opcoes);
                self::$pdo->exec('PRAGMA foreign_keys = ON');
            } else {
                $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $c['host'], $c['nome'], $c['charset'] ?? 'utf8mb4');
                self::$pdo = new PDO($dsn, $c['usuario'], $c['senha'], $opcoes);
                self::$pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
            }
        }
        return self::$pdo;
    }

    public static function query(string $sql, array $p = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute(array_values($p));
        return $st;
    }

    public static function all(string $sql, array $p = []): array
    {
        return self::query($sql, $p)->fetchAll();
    }

    public static function one(string $sql, array $p = []): ?array
    {
        $r = self::query($sql, $p)->fetch();
        return $r === false ? null : $r;
    }

    public static function val(string $sql, array $p = []): mixed
    {
        $r = self::query($sql, $p)->fetchColumn();
        return $r === false ? null : $r;
    }

    public static function exec(string $sql, array $p = []): int
    {
        return self::query($sql, $p)->rowCount();
    }

    /** Nomes de colunas vêm sempre do código (listas fixas), nunca do usuário. */
    public static function insert(string $tabela, array $dados): int
    {
        $cols = array_keys($dados);
        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $tabela,
            implode(', ', $cols),
            implode(', ', array_fill(0, count($cols), '?'))
        );
        self::query($sql, array_values($dados));
        return (int) self::pdo()->lastInsertId();
    }

    public static function update(string $tabela, array $dados, string $where, array $p = []): int
    {
        $sets = implode(', ', array_map(fn($c) => "$c = ?", array_keys($dados)));
        return self::exec("UPDATE $tabela SET $sets WHERE $where", array_merge(array_values($dados), $p));
    }

    public static function transacao(callable $fn): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $r = $fn();
            $pdo->commit();
            return $r;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
