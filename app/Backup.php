<?php
declare(strict_types=1);

/**
 * Cópia do banco sem depender do mysqldump (que nem toda hospedagem libera): gera um .sql.gz só com os dados,
 * tabela por tabela, em blocos. A estrutura vem de database/schema.sql. Restaurar: ferramentas/restaurar.php.
 */
final class Backup
{
    /** Na ordem certa para as chaves estrangeiras. */
    public const TABELAS = [
        'usuarios', 'configuracoes', 'editorias', 'portais', 'fontes', 'portal_fonte', 'pautas', 'versoes', 'publicacoes',
        'metricas_posts', 'metricas_contas', 'uso_ia', 'alertas', 'paginas_site', 'anuncios', 'visitas_diarias', 'logs', 'tentativas_login',
    ];
    public const MANTER = 4;

    public static function pasta(): string
    {
        return PASTA_STORAGE . '/backups';
    }

    /** Gera o arquivo e apaga os antigos (fica com os 4 últimos). Retorna o caminho. */
    public static function gerar(?float $prazo = null): string
    {
        $dir = self::pasta();
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            throw new RuntimeException('Não consegui criar storage/backups.');
        }
        if (!is_file($dir . '/.htaccess')) {
            file_put_contents($dir . '/.htaccess', "Require all denied\n");
        }
        $arquivo = $dir . '/rede-' . date('Y-m-d-His') . '.sql.gz';
        $tmp = $arquivo . '.parcial';
        $gz = gzopen($tmp, 'wb6');
        if (!$gz) {
            throw new RuntimeException('Não consegui gravar o arquivo de backup.');
        }
        $pdo = Db::pdo();
        gzwrite($gz, "-- Rede de Portais: cópia dos dados em " . date('Y-m-d H:i:s') . "\n-- Estrutura: database/schema.sql\n");
        foreach (self::TABELAS as $t) {
            $total = (int) Db::val("SELECT COUNT(*) FROM $t");
            gzwrite($gz, "\n-- tabela $t ($total linhas)\n");
            $ultimo = 0;
            $bloco = 500;
            for ($pulo = 0; $pulo < $total; $pulo += $bloco) {
                if ($prazo !== null && microtime(true) > $prazo) {
                    gzclose($gz);
                    @unlink($tmp);
                    throw new RuntimeException('O backup passou do tempo. Rode pelo terminal: php cron/backup.php');
                }
                $linhas = Db::all("SELECT * FROM $t LIMIT $bloco OFFSET $pulo");
                if (!$linhas) {
                    break;
                }
                $cols = array_keys($linhas[0]);
                $valores = [];
                foreach ($linhas as $l) {
                    $valores[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), $l)) . ')';
                }
                gzwrite($gz, 'INSERT INTO ' . $t . ' (' . implode(',', $cols) . ") VALUES\n" . implode(",\n", $valores) . ";\n");
                $ultimo += count($linhas);
            }
        }
        gzwrite($gz, "\n-- fim\n");
        gzclose($gz);
        rename($tmp, $arquivo);
        @chmod($arquivo, 0640);

        $todos = glob($dir . '/rede-*.sql.gz') ?: [];
        sort($todos);
        foreach (array_slice($todos, 0, max(0, count($todos) - self::MANTER)) as $velho) {
            @unlink($velho);
        }
        return $arquivo;
    }

    /**
     * Restaura um arquivo gerado por gerar(): apaga os dados atuais e carrega os do arquivo.
     * As tabelas precisam existir (database/schema.sql). Retorna o número de comandos executados.
     */
    public static function restaurar(string $arquivo): int
    {
        $conteudo = @gzdecode((string) file_get_contents($arquivo));
        if ($conteudo === false || !str_contains($conteudo, '-- fim')) {
            throw new RuntimeException('Arquivo de backup ilegível ou incompleto.');
        }
        $pdo = Db::pdo();
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $pdo->exec($mysql ? 'SET FOREIGN_KEY_CHECKS = 0' : 'PRAGMA foreign_keys = OFF');
        $n = 0;
        try {
            $pdo->beginTransaction();
            foreach (array_reverse(self::TABELAS) as $t) {
                $pdo->exec("DELETE FROM $t");
            }
            // cada INSERT termina em ");\n" no fim da linha; os textos com quebra de linha ficam entre aspas
            foreach (self::comandos($conteudo) as $cmd) {
                $pdo->exec($cmd);
                $n++;
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new RuntimeException('A restauração falhou e nada foi alterado: ' . $e->getMessage());
        } finally {
            $pdo->exec($mysql ? 'SET FOREIGN_KEY_CHECKS = 1' : 'PRAGMA foreign_keys = ON');
        }
        return $n;
    }

    /** Separa os INSERTs respeitando aspas (um ";" dentro de um texto não encerra o comando). */
    private static function comandos(string $sql): array
    {
        $saida = [];
        $atual = '';
        $aspas = false;
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $c = $sql[$i];
            if ($aspas) {
                $atual .= $c;
                if ($c === '\\' && $i + 1 < $len) {
                    $atual .= $sql[++$i];
                } elseif ($c === "'") {
                    if ($i + 1 < $len && $sql[$i + 1] === "'") {
                        $atual .= $sql[++$i];
                    } else {
                        $aspas = false;
                    }
                }
                continue;
            }
            if ($c === "'") {
                $aspas = true;
                $atual .= $c;
            } elseif ($c === '-' && substr($sql, $i, 3) === '-- ' && trim($atual) === '') {
                $fim = strpos($sql, "\n", $i);
                $i = $fim === false ? $len : $fim;
            } elseif ($c === ';') {
                if (trim($atual) !== '') {
                    $saida[] = trim($atual);
                }
                $atual = '';
            } else {
                $atual .= $c;
            }
        }
        if (trim($atual) !== '') {
            $saida[] = trim($atual);
        }
        return $saida;
    }
}
