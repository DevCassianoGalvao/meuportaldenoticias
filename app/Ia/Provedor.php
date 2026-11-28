<?php
declare(strict_types=1);

namespace Ia;

/** Interface comum dos provedores de IA (docs/04-ia-jornalista.md). Uma chamada, sem novas tentativas: quem repete é Ia\Cliente. */
interface Provedor
{
    /**
     * @param array $esquema JSON Schema da resposta (o "title" diz qual é: ficha, versoes, teste)
     * @return array{dados:array, tokens_entrada:int, tokens_saida:int}
     * @throws ErroIa
     */
    public function gerarJson(string $sistema, string $usuario, array $esquema, int $maxTokens): array;

    public function nome(): string;

    public function modelo(): string;
}
