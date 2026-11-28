<?php
declare(strict_types=1);

namespace Ia;

/**
 * Faz as chamadas de IA com as regras comuns (docs/04-ia-jornalista.md, "Comportamento comum"):
 * teto mensal, uma nova tentativa em 429/5xx (depois de 3 s), uma nova tentativa com JSON inválido,
 * e uma linha em uso_ia por chamada, com custo estimado.
 */
final class Cliente
{
    public const TIMEOUT = 90;
    public const PROVEDORES = ['anthropic' => 'Anthropic', 'openai' => 'OpenAI', 'gemini' => 'Gemini'];
    public const MODELOS_PADRAO = ['anthropic' => 'claude-haiku-5-5', 'openai' => 'gpt-6-luna', 'gemini' => 'gemini-3.1-flash-lite'];

    /** Provedor configurado em Ajustes, ou o simulado quando config simular.ia está ligado. */
    public static function provedor(?string $nome = null, ?string $chaveTeste = null, ?string $modeloTeste = null): Provedor
    {
        $nome ??= (string) cfg('ia_provedor', 'anthropic');
        if (!isset(self::PROVEDORES[$nome])) {
            $nome = 'anthropic';
        }
        $modelo = $modeloTeste ?: (string) cfg('ia_modelo_' . $nome, self::MODELOS_PADRAO[$nome]);
        if (!empty(config('simular')['ia'])) {
            return new Simulado($nome, $modelo);
        }
        $chave = $chaveTeste ?: (string) cfg('ia_chave_' . $nome, '');
        if ($chave === '') {
            throw new ErroIa('Falta a chave de API de ' . self::PROVEDORES[$nome] . '. Cole a chave em Ajustes › IA.');
        }
        return match ($nome) {
            'openai' => new OpenAi($chave, $modelo),
            'gemini' => new Gemini($chave, $modelo),
            default  => new Anthropic($chave, $modelo),
        };
    }

    /**
     * @return array dados já decodificados
     * @throws ErroIa
     */
    public static function chamar(string $tarefa, ?int $pautaId, string $sistema, string $usuario, array $esquema, int $maxTokens, ?Provedor $p = null): array
    {
        self::conferirTeto();
        $p ??= self::provedor();
        $tentativaTemporaria = false;
        $tentativaJson = false;
        while (true) {
            $inicio = microtime(true);
            try {
                $r = $p->gerarJson($sistema, $usuario, $esquema, $maxTokens);
                self::registrar($p, $tarefa, $pautaId, $r['tokens_entrada'], $r['tokens_saida'], $inicio, null);
                return $r['dados'];
            } catch (ErroIa $e) {
                self::registrar($p, $tarefa, $pautaId, $e->tokensEntrada, $e->tokensSaida, $inicio, $e->getMessage());
                if ($e->tipo === ErroIa::TEMPORARIO && !$tentativaTemporaria) {
                    $tentativaTemporaria = true;
                    sleep(3);
                    continue;
                }
                if ($e->tipo === ErroIa::JSON && !$tentativaJson) {
                    $tentativaJson = true;
                    $usuario .= "\n\nSua resposta anterior não era JSON válido conforme o esquema. Responda de novo apenas com o JSON.";
                    continue;
                }
                throw $e;
            } catch (\RuntimeException $e) {
                // falha de rede (Http::api)
                self::registrar($p, $tarefa, $pautaId, 0, 0, $inicio, $e->getMessage());
                if (!$tentativaTemporaria) {
                    $tentativaTemporaria = true;
                    sleep(3);
                    continue;
                }
                throw new ErroIa('Não consegui falar com ' . (self::PROVEDORES[$p->nome()] ?? $p->nome()) . ': ' . $e->getMessage(), ErroIa::TEMPORARIO);
            }
        }
    }

    /** Custo do mês corrente em US$. */
    public static function gastoDoMes(): float
    {
        return (float) \Db::val('SELECT COALESCE(SUM(custo_usd), 0) FROM uso_ia WHERE criado_em >= ?', [date('Y-m-01 00:00:00')]);
    }

    public static function limiteMensal(): ?float
    {
        $v = cfg('ia_limite_mensal_usd');
        return $v !== null && is_numeric($v) && (float) $v > 0 ? (float) $v : null;
    }

    /** Recusa a chamada com 100% do teto. Com 80% abre o alerta (o e-mail entra na fase 6). */
    public static function conferirTeto(): void
    {
        $limite = self::limiteMensal();
        if ($limite === null) {
            return;
        }
        $gasto = self::gastoDoMes();
        $mes = date('Y-m');
        if ($gasto >= $limite) {
            \Alertas::abrir("ia:$mes:100", 'ia', sprintf('Limite mensal de IA atingido: US$ %.2f de US$ %.2f.', $gasto, $limite));
            throw new ErroIa('Limite mensal de IA atingido. Aumente o limite em Ajustes › IA.');
        }
        if ($gasto >= 0.8 * $limite) {
            \Alertas::abrir("ia:$mes:80", 'ia', sprintf('A IA já gastou 80%% do limite do mês: US$ %.2f de US$ %.2f.', $gasto, $limite));
        }
    }

    public static function custo(string $modelo, int $entrada, int $saida): float
    {
        $precos = json_decode((string) cfg('ia_precos', '{}'), true) ?: [];
        $p = $precos[$modelo] ?? null;
        if (!is_array($p)) {
            return 0.0;
        }
        return ($entrada * (float) ($p['entrada'] ?? 0) + $saida * (float) ($p['saida'] ?? 0)) / 1_000_000;
    }

    private static function registrar(Provedor $p, string $tarefa, ?int $pautaId, int $entrada, int $saida, float $inicio, ?string $erro): void
    {
        try {
            \Db::insert('uso_ia', [
                'provedor' => $p->nome(), 'modelo' => mb_substr($p->modelo(), 0, 80), 'tarefa' => $tarefa, 'pauta_id' => $pautaId,
                'tokens_entrada' => $entrada, 'tokens_saida' => $saida,
                'custo_usd' => round(self::custo($p->modelo(), $entrada, $saida), 6),
                'duracao_ms' => (int) round((microtime(true) - $inicio) * 1000),
                'sucesso' => $erro === null ? 1 : 0, 'erro' => $erro !== null ? mb_substr($erro, 0, 500) : null,
                'criado_em' => agora(),
            ]);
        } catch (\Throwable $e) {
            registrar_log('erro', 'ia', 'Não consegui registrar o uso: ' . $e->getMessage());
        }
    }

    /** Botão "Testar conexão": chamada mínima. Retorna [modelo, ms]. */
    /** "Testar conexão": usa a chave e o modelo digitados, se vierem, sem salvar nada. */
    public static function testar(?string $nome = null, ?string $chave = null, ?string $modelo = null): array
    {
        $p = self::provedor($nome, $chave, $modelo);
        $inicio = microtime(true);
        $d = self::chamar('teste', null, 'Você testa a conexão. Responda só o pedido.', 'Responda com a palavra "ok" no campo resposta.', Esquemas::teste(), 50, $p);
        if (!isset($d['resposta'])) {
            throw new ErroIa('A IA respondeu, mas fora do formato esperado.');
        }
        return [$p->modelo(), (int) round((microtime(true) - $inicio) * 1000)];
    }
}
