<?php
declare(strict_types=1);

namespace Fotos;

/**
 * Busca de fotos na internet (botão "Buscar fotos" da Mesa). O provedor fica em Ajustes › IA › Busca de fotos.
 * Nada é baixado na busca: a foto só vem para o servidor quando o dono escolhe uma (docs/07, seção Fotos).
 */
abstract class Busca
{
    public const PROVEDORES = ['' => 'Desligada', 'brave' => 'Brave Search'];

    /**
     * @return array<int,array{imagem:string, miniatura:string, pagina:string, origem:string, titulo:string, largura:?int, altura:?int}>
     */
    abstract public function buscar(string $termos): array;

    /** A busca é opcional: só existe quando o dono escolheu um provedor e colou a chave. */
    public static function ligada(): bool
    {
        return !empty(config('simular')['busca']) || ((string) cfg('busca_provedor', '') !== '' && (string) cfg('busca_chave', '') !== '');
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
            'brave' => new Brave($chave),
            default => throw new \RuntimeException('Provedor de busca desconhecido.'),
        };
    }
}
