<?php
declare(strict_types=1);

namespace Ia;

/** Gemini, pela API generateContent, com responseSchema (subconjunto OpenAPI do JSON Schema). */
final class Gemini implements Provedor
{
    public function __construct(private string $chave, private string $modelo)
    {
    }

    public function nome(): string { return 'gemini'; }

    public function modelo(): string { return $this->modelo; }

    public function gerarJson(string $sistema, string $usuario, array $esquema, int $maxTokens): array
    {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($this->modelo) . ':generateContent';
        $r = \Http::api('POST', $url, ['x-goog-api-key' => $this->chave], [
            'systemInstruction' => ['parts' => [['text' => $sistema]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $usuario]]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => Esquemas::paraOpenApi(Esquemas::semTitulo($esquema)),
                'maxOutputTokens' => $maxTokens,
                'temperature' => 0.7,
            ],
        ], Cliente::TIMEOUT);

        if ($r['status'] !== 200) {
            throw ErroIa::deHttp('Gemini', $r['status'], $r['json']);
        }
        $j = $r['json'] ?? [];
        $entrada = (int) ($j['usageMetadata']['promptTokenCount'] ?? 0);
        $saida = (int) ($j['usageMetadata']['candidatesTokenCount'] ?? 0) + (int) ($j['usageMetadata']['thoughtsTokenCount'] ?? 0);
        $cand = $j['candidates'][0] ?? [];
        $texto = '';
        foreach ($cand['content']['parts'] ?? [] as $p) {
            $texto .= (string) ($p['text'] ?? '');
        }
        $dados = json_decode($texto, true);
        if (!is_array($dados)) {
            $motivo = (string) ($cand['finishReason'] ?? ($j['promptFeedback']['blockReason'] ?? ''));
            $msg = match ($motivo) {
                'MAX_TOKENS' => 'A resposta da IA foi cortada no meio (texto longo demais).',
                'SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST' => 'O Gemini bloqueou esta pauta pelos filtros de segurança dele. Tente outro provedor.',
                default => 'A IA não devolveu JSON válido.',
            };
            $e = new ErroIa($msg, in_array($motivo, ['SAFETY', 'PROHIBITED_CONTENT', 'BLOCKLIST'], true) ? ErroIa::DEFINITIVO : ErroIa::JSON);
            $e->tokensEntrada = $entrada;
            $e->tokensSaida = $saida;
            throw $e;
        }
        return ['dados' => $dados, 'tokens_entrada' => $entrada, 'tokens_saida' => $saida];
    }
}
