<?php
declare(strict_types=1);

namespace Meta;

/**
 * Erro da Graph API já classificado (docs/06-meta-instagram-facebook.md, "Erros e novas tentativas").
 * tipo: token | limite | cota | midia | rede | definitivo
 */
final class ErroMeta extends \RuntimeException
{
    public function __construct(string $mensagem, public readonly string $tipo, public readonly int $codigo = 0, public readonly int $subcodigo = 0)
    {
        parent::__construct($mensagem);
    }

    public static function daResposta(int $status, ?array $json): self
    {
        $e = $json['error'] ?? [];
        $codigo = (int) ($e['code'] ?? 0);
        $sub = (int) ($e['error_subcode'] ?? 0);
        $msg = trim((string) ($e['error_user_msg'] ?? $e['message'] ?? ''));
        $msg = $msg !== '' ? mb_substr($msg, 0, 400) : 'Erro ' . $status . ' sem mensagem.';
        $tipo = match (true) {
            in_array($codigo, [190, 102], true) => 'token',
            $sub === 2207042 => 'cota', // limite de 50 publicações em 24 h
            in_array($codigo, [4, 17, 32, 613, 80001, 80002, 80004], true) => 'limite',
            $codigo === 9004 || ($sub >= 2207000 && $sub <= 2207999) || (bool) preg_match('/media|image|imagem|download|fetch/i', $msg) && $codigo !== 100 => 'midia',
            $status >= 500 || $codigo === 1 || $codigo === 2 || !empty($e['is_transient']) => 'rede',
            default => 'definitivo',
        };
        return new self($msg, $tipo, $codigo, $sub);
    }
}
