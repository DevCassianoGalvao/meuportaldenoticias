<?php
declare(strict_types=1);

namespace Ia;

/** Erro de uma chamada de IA, com a mensagem pronta para o dono ler. */
final class ErroIa extends \RuntimeException
{
    public const TEMPORARIO = 'temporario';   // 429 ou 5xx: vale tentar de novo
    public const JSON = 'json';               // resposta fora do esquema: vale pedir de novo
    public const DEFINITIVO = 'definitivo';   // chave errada, modelo inexistente, limite atingido…

    public int $tokensEntrada = 0;
    public int $tokensSaida = 0;

    public function __construct(string $mensagem, public readonly string $tipo = self::DEFINITIVO)
    {
        parent::__construct($mensagem);
    }

    /** Converte a resposta HTTP de erro de qualquer provedor em mensagem clara. */
    public static function deHttp(string $provedor, int $status, ?array $json): self
    {
        $detalhe = (string) ($json['error']['message'] ?? $json['error']['status'] ?? $json['message'] ?? '');
        $detalhe = $detalhe !== '' ? ' (' . mb_substr($detalhe, 0, 200) . ')' : '';
        return match (true) {
            $status === 401 || $status === 403 => new self("A chave de $provedor foi recusada. Confira em Ajustes › IA.$detalhe"),
            $status === 404 => new self("O modelo configurado para $provedor não existe ou não está liberado para a sua chave. Confira o nome em Ajustes › IA.$detalhe"),
            $status === 400 => new self("$provedor recusou o pedido.$detalhe"),
            $status === 429 => new self("$provedor pediu para esperar (limite de uso ou de créditos).$detalhe", self::TEMPORARIO),
            $status >= 500 => new self("$provedor está com instabilidade (erro $status).$detalhe", self::TEMPORARIO),
            default => new self("$provedor respondeu com erro $status.$detalhe"),
        };
    }
}
