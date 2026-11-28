<?php
declare(strict_types=1);

namespace Ia;

/** GPT, pela API Responses, com saída em JSON Schema estrito. */
final class OpenAi implements Provedor
{
    public function __construct(private string $chave, private string $modelo)
    {
    }

    public function nome(): string { return 'openai'; }

    public function modelo(): string { return $this->modelo; }

    public function gerarJson(string $sistema, string $usuario, array $esquema, int $maxTokens): array
    {
        $r = \Http::api('POST', 'https://api.openai.com/v1/responses', [
            'Authorization' => 'Bearer ' . $this->chave,
        ], [
            'model' => $this->modelo,
            'instructions' => $sistema,
            'input' => $usuario,
            'max_output_tokens' => $maxTokens,
            'text' => ['format' => [
                'type' => 'json_schema',
                'name' => (string) ($esquema['title'] ?? 'resposta'),
                'strict' => true,
                'schema' => Esquemas::semTitulo($esquema),
            ]],
        ], Cliente::TIMEOUT);

        if ($r['status'] !== 200) {
            throw ErroIa::deHttp('OpenAI', $r['status'], $r['json']);
        }
        $j = $r['json'] ?? [];
        $entrada = (int) ($j['usage']['input_tokens'] ?? 0);
        $saida = (int) ($j['usage']['output_tokens'] ?? 0);
        $texto = (string) ($j['output_text'] ?? '');
        if ($texto === '') {
            foreach ($j['output'] ?? [] as $item) {
                foreach ($item['content'] ?? [] as $c) {
                    if (($c['type'] ?? '') === 'output_text') {
                        $texto .= (string) $c['text'];
                    } elseif (($c['type'] ?? '') === 'refusal') {
                        throw new ErroIa('A IA se recusou a escrever esta pauta: ' . mb_substr((string) ($c['refusal'] ?? ''), 0, 200));
                    }
                }
            }
        }
        $dados = json_decode($texto, true);
        if (!is_array($dados)) {
            $e = new ErroIa(($j['status'] ?? '') === 'incomplete' ? 'A resposta da IA foi cortada no meio (texto longo demais).' : 'A IA não devolveu JSON válido.', ErroIa::JSON);
            $e->tokensEntrada = $entrada;
            $e->tokensSaida = $saida;
            throw $e;
        }
        return ['dados' => $dados, 'tokens_entrada' => $entrada, 'tokens_saida' => $saida];
    }
}
