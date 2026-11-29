<?php
declare(strict_types=1);

namespace Fotos;

/** Modo simulado (config simular.busca): devolve as fotos de exemplo do painel. */
final class BuscaSimulada extends Busca
{
    public function buscar(string $termos, ?int $pautaId = null): array
    {
        $saida = [];
        foreach (['exemplo-1.jpg', 'exemplo-2.jpg'] as $n) {
            $saida[] = [
                'imagem' => 'simulado:' . $n, 'miniatura' => url('assets/img/' . $n), 'pagina' => '',
                'origem' => 'exemplo do painel', 'titulo' => $termos, 'largura' => 1800, 'altura' => 1350,
            ];
        }
        return $saida;
    }
}
