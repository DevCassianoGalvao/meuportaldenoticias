<?php
declare(strict_types=1);

namespace Fotos;

/**
 * Busca de fotos na internet (botão "Buscar fotos" da Mesa e foto ilustrativa automática). O provedor fica em
 * Ajustes › IA › Busca de fotos. A busca não baixa nada: a foto só vem para o servidor quando é escolhida
 * (pelo dono, ou pelo sistema no caso do Pixabay, que tem licença livre). docs/03, seção 5.
 */
abstract class Busca
{
    public const PROVEDORES = ['' => 'Desligada', 'pixabay' => 'Pixabay (grátis)', 'brave' => 'Brave Search (pago)'];

    /**
     * @return array<int,array{imagem:string, miniatura:string, pagina:string, origem:string, titulo:string, largura:?int, altura:?int}>
     */
    abstract public function buscar(string $termos, ?int $pautaId = null): array;

    /** A busca é opcional: só existe quando o dono escolheu um provedor e colou a chave. */
    public static function ligada(): bool
    {
        return !empty(config('simular')['busca']) || ((string) cfg('busca_provedor', '') !== '' && (string) cfg('busca_chave', '') !== '');
    }

    /**
     * Só o Pixabay pode escolher sozinho a foto ilustrativa: as fotos dele têm licença livre.
     * As da busca na web têm dono e precisam do olho do editor.
     */
    public static function automatica(): bool
    {
        return !empty(config('simular')['busca']) || ((string) cfg('busca_provedor', '') === 'pixabay' && (string) cfg('busca_chave', '') !== '');
    }

    public static function provedor(): self
    {
        if (!empty(config('simular')['busca'])) {
            return new BuscaSimulada();
        }
        $nome = (string) cfg('busca_provedor', '');
        $chave = (string) cfg('busca_chave', '');
        if ($nome === '' || $chave === '') {
            throw new \RuntimeException('A busca de fotos é opcional e está desligada, então não gera custo. Use as fotos da própria matéria (pelo "Colar link") ou envie uma foto do computador.');
        }
        return match ($nome) {
            'pixabay' => new Pixabay($chave),
            'brave' => new Brave($chave),
            default => throw new \RuntimeException('Provedor de busca desconhecido.'),
        };
    }
}
