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

    public static function provedor(): self
    {
        if (!empty(config('simular')['busca'])) {
            return new BuscaSimulada();
        }
        $nome = (string) cfg('busca_provedor', '');
        $chave = (string) cfg('busca_chave', '');
        if ($nome === '' || $chave === '') {
            throw new \RuntimeException('A busca de fotos está desligada. Escolha o provedor e cole a chave em Ajustes › IA.');
        }
        return match ($nome) {
            'brave' => new Brave($chave),
            default => throw new \RuntimeException('Provedor de busca desconhecido.'),
        };
    }
}
