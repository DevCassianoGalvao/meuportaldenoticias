<?php
declare(strict_types=1);

/**
 * Regras comuns a todo script de cron (docs/01-arquitetura.md):
 * só roda pela linha de comando, usa trava (flock) para não rodar duas vezes ao mesmo tempo,
 * para de pegar trabalho novo aos 45 segundos e registra o horário da última execução.
 */
final class Cron
{
    public const LIMITE_SEGUNDOS = 45;

    /** @var resource|null */
    private static $trava = null;
    private static float $inicio = 0.0;

    /** Para scripts de cron: recusa o navegador e sai se já houver outro igual rodando. */
    public static function iniciar(string $nome): void
    {
        if (PHP_SAPI !== 'cli') {
            http_response_code(403);
            exit('Este script só roda pelo agendador do servidor.');
        }
        if (!self::pegarTrava($nome)) {
            exit(0);
        }
    }

    /** Trava por nome. Também serve ao botão "Coletar agora" do painel, que divide a trava com o cron. */
    public static function pegarTrava(string $nome): bool
    {
        $dir = PASTA_STORAGE . '/travas';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $f = fopen($dir . '/' . preg_replace('/[^a-z0-9_-]/i', '', $nome) . '.lock', 'c');
        if (!$f || !flock($f, LOCK_EX | LOCK_NB)) {
            return false;
        }
        self::$trava = $f;
        self::$inicio = microtime(true);
        return true;
    }

    public static function soltarTrava(): void
    {
        if (self::$trava) {
            flock(self::$trava, LOCK_UN);
            fclose(self::$trava);
            self::$trava = null;
        }
    }

    /** Instante (microtime) em que o trabalho novo deve parar. */
    public static function prazo(int $segundos = self::LIMITE_SEGUNDOS): float
    {
        return (self::$inicio ?: microtime(true)) + $segundos;
    }

    public static function marcarExecucao(string $nome): void
    {
        cfg_salvar('cron_ultimo_' . $nome, agora());
    }
}
