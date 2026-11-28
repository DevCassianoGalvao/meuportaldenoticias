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
        $explicacao = self::explicar($codigo, $sub, $tipo);
        return new self($explicacao !== null ? $explicacao . ' (Meta: ' . $msg . ')' : $msg, $tipo, $codigo, $sub);
    }

    /** Os erros mais comuns em palavras do dono, com o que fazer. A mensagem da Meta vai junto, entre parênteses. */
    private static function explicar(int $codigo, int $sub, string $tipo): ?string
    {
        return match (true) {
            $codigo === 190 && $sub === 460 => 'A senha do Facebook foi trocada e a conexão deixou de valer. Conecte de novo pelo assistente de conexão.',
            $codigo === 190 && in_array($sub, [463, 467], true) => 'A conexão com a Meta venceu. Conecte de novo pelo assistente de conexão.',
            $codigo === 190 && $sub === 458 => 'O app foi removido da sua conta do Facebook. Conecte de novo pelo assistente de conexão.',
            $codigo === 190 && in_array($sub, [459, 464], true) => 'O Facebook pede uma confirmação na sua conta. Entre no Facebook, resolva o aviso e conecte de novo.',
            $tipo === 'token' => 'A conexão com a Meta deixou de valer. Conecte de novo pelo assistente de conexão.',
            $codigo === 10 || ($codigo >= 200 && $codigo <= 299) => 'Falta uma permissão para esta ação. Conecte de novo pelo assistente e deixe todas as permissões ligadas.',
            $tipo === 'cota' => 'A conta chegou ao limite de 50 publicações em 24 horas. O post sai mais tarde.',
            $tipo === 'midia' => 'A Meta não conseguiu baixar o card. Confira se o painel abre com https fora da sua rede.',
            $codigo === 368 => 'A Meta bloqueou esta ação por um tempo, por parecer repetida demais. Espere algumas horas.',
            $codigo === 100 && $sub === 33 => 'A Página ou o Instagram não foi encontrado, ou falta permissão. Confira a ligação do portal no assistente de conexão.',
            default => null,
        };
    }
}
