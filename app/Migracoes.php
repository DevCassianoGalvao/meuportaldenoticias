<?php
declare(strict_types=1);

/**
 * Aplica sozinho os arquivos de database/migracoes/*.sql que ainda não rodaram neste banco.
 * Assim, quando o código novo chega pelo git, o banco acompanha sem ninguém abrir o phpMyAdmin.
 * Cada arquivo roda uma vez; o nome fica anotado na tabela `migracoes`.
 * Um comando que falha porque a coluna ou a tabela já existe conta como feito (banco novo, criado pelo schema.sql).
 */
final class Migracoes
{
    public static function aplicar(?string $pasta = null): int
    {
        $pasta ??= dirname(__DIR__) . '/database/migracoes';
        $arquivos = glob($pasta . '/*.sql') ?: [];
        if (!$arquivos) {
            return 0;
        }
        sort($arquivos);
        $sqlite = (config('db')['driver'] ?? 'mysql') === 'sqlite';
        Db::exec('CREATE TABLE IF NOT EXISTS migracoes (arquivo VARCHAR(120) NOT NULL PRIMARY KEY, aplicada_em DATETIME NOT NULL)' . ($sqlite ? '' : ' DEFAULT CHARSET=utf8mb4'));
        $feitas = array_column(Db::all('SELECT arquivo FROM migracoes'), 'arquivo');
        $aplicadas = 0;
        foreach ($arquivos as $caminho) {
            $nome = basename($caminho);
            if (in_array($nome, $feitas, true)) {
                continue;
            }
            foreach (self::comandos((string) file_get_contents($caminho)) as $sql) {
                try {
                    Db::pdo()->exec($sql);
                } catch (PDOException $e) {
                    if (!self::jaExiste($e)) {
                        registrar_log('erro', 'banco', 'Falha na migração ' . $nome . ': ' . $e->getMessage());
                        throw $e;
                    }
                }
            }
            try {
                Db::insert('migracoes', ['arquivo' => $nome, 'aplicada_em' => agora()]);
                registrar_log('info', 'banco', 'Migração aplicada: ' . $nome);
                $aplicadas++;
            } catch (PDOException) {
                // outra requisição aplicou a mesma migração ao mesmo tempo
            }
        }
        return $aplicadas;
    }

    /** @return string[] */
    private static function comandos(string $conteudo): array
    {
        $sem = preg_replace('/^\s*--.*$/m', '', $conteudo) ?? $conteudo;
        return array_values(array_filter(array_map('trim', explode(';', $sem)), fn($c) => $c !== ''));
    }

    private static function jaExiste(PDOException $e): bool
    {
        $codigo = (int) ($e->errorInfo[1] ?? 0);
        return in_array($codigo, [1060, 1061, 1050], true) // MySQL: coluna, índice ou tabela duplicada
            || stripos($e->getMessage(), 'duplicate column') !== false
            || stripos($e->getMessage(), 'already exists') !== false;
    }
}
