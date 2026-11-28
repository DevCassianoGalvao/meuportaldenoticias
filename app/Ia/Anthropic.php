<?php
declare(strict_types=1);

namespace Ia;

/** Claude, pela API Messages. O JSON é forçado com uma ferramenta "responder" obrigatória. */
final class Anthropic implements Provedor
{
    public function __construct(private string $chave, private string $modelo)
    {
    }

    public function nome(): string { return 'anthropic'; }

    public function modelo(): string { return $this->modelo; }

    public function gerarJson(string $sistema, string $usuario, array $esquema, int $maxTokens): array
    {
        $r = \Http::api('POST', 'https://api.anthropic.com/v1/messages', [
            'x-api-key' => $this->chave,
            'anthropic-version' => '2023-06-01',
        ], [
            'model' => $this->modelo,
            'max_tokens' => $maxTokens,
            'system' => $sistema,
            'messages' => [['role' => 'user', 'content' => $usuario]],
            'tools' => [[
                'name' => 'responder',
                'description' => 'Entrega a resposta no formato pedido.',
                'input_schema' => Esquemas::semTitulo($esquema),
            ]],
            'tool_choice' => ['type' => 'tool', 'name' => 'responder'],
        ], Cliente::TIMEOUT);

        if ($r['status'] !== 200) {
            throw ErroIa::deHttp('Anthropic', $r['status'], $r['json']);
        }
        $j = $r['json'] ?? [];
        $entrada = (int) ($j['usage']['input_tokens'] ?? 0);
        $saida = (int) ($j['usage']['output_tokens'] ?? 0);
        foreach ($j['content'] ?? [] as $bloco) {
            if (($bloco['type'] ?? '') === 'tool_use' && is_array($bloco['input'] ?? null)) {
                return ['dados' => $bloco['input'], 'tokens_entrada' => $entrada, 'tokens_saida' => $saida];
            }
        }
        $e = new ErroIa(($j['stop_reason'] ?? '') === 'max_tokens' ? 'A resposta da IA foi cortada no meio (texto longo demais).' : 'A IA não devolveu a resposta no formato pedido.', ErroIa::JSON);
        $e->tokensEntrada = $entrada;
        $e->tokensSaida = $saida;
        throw $e;
    }
}
