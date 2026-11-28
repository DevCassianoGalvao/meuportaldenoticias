<?php
declare(strict_types=1);

/**
 * Gráficos em SVG desenhados pelo painel, sem biblioteca (docs/09). Uma série por gráfico, na cor lápis,
 * linha de 2 px, grade discreta, uma escala só. O detalhe ao passar o mouse vem de assets/js/monitorar.js.
 */

function numero_curto(int|float $n): string
{
    if ($n >= 1_000_000) {
        return number_format($n / 1_000_000, 1, ',', '') . ' mi';
    }
    if ($n >= 10_000) {
        return number_format($n / 1000, 0, ',', '') . ' mil';
    }
    if ($n >= 1000) {
        return number_format($n / 1000, 1, ',', '') . ' mil';
    }
    return number_format($n, 0, ',', '.');
}

/** Escala "redonda" para o eixo: 0 até um valor com 4 marcas. */
function escala_redonda(int $max): array
{
    if ($max <= 0) {
        return [0, 1, 2, 3, 4];
    }
    $passoBruto = $max / 4;
    $mag = 10 ** floor(log10($passoBruto));
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($m * $mag >= $passoBruto) {
            $passo = $m * $mag;
            break;
        }
    }
    return array_map(fn($i) => (int) round($i * $passo), range(0, 4));
}

/** Gráfico de linha por dia. $serie: ['Y-m-d' => valor]. */
function grafico_linha(array $serie, string $rotulo, bool $oculto = false, string $id = ''): string
{
    $L = 800; $A = 240; $esq = 64; $dir = 16; $topo = 12; $base = 28;
    $dias = array_keys($serie);
    $vals = array_values($serie);
    $n = count($vals);
    $marcas = escala_redonda((int) max($vals ?: [0]));
    $max = max(1, end($marcas));
    $x = fn(int $i) => $esq + ($n <= 1 ? ($L - $esq - $dir) / 2 : $i * ($L - $esq - $dir) / ($n - 1));
    $y = fn(float $v) => $topo + ($A - $topo - $base) * (1 - $v / $max);

    $s = '<svg class="grafico grafico--linha" viewBox="0 0 ' . $L . ' ' . $A . '" role="img" aria-label="' . e($rotulo) . '"'
        . ($oculto ? ' hidden' : '') . ($id ? ' data-serie="' . e($id) . '"' : '')
        . ' data-pontos="' . e(json_encode(array_map(fn($i) => ['x' => round($x($i), 1), 'y' => round($y($vals[$i]), 1), 'dia' => date('d/m', strtotime($dias[$i])), 'v' => number_format($vals[$i], 0, ',', '.')], array_keys($vals)))) . '">';
    foreach ($marcas as $m) {
        $yy = round($y($m), 1);
        $s .= '<line class="grafico__grade" x1="' . $esq . '" x2="' . ($L - $dir) . '" y1="' . $yy . '" y2="' . $yy . '"/>'
            . '<text class="grafico__eixo" x="' . ($esq - 8) . '" y="' . ($yy + 4) . '" text-anchor="end">' . e(numero_curto($m)) . '</text>';
    }
    $passoRotulo = max(1, (int) ceil($n / 8));
    foreach ($dias as $i => $d) {
        if ($i % $passoRotulo === 0 || $i === $n - 1) {
            $s .= '<text class="grafico__eixo" x="' . round($x($i), 1) . '" y="' . ($A - 8) . '" text-anchor="middle">' . e(date('d/m', strtotime($d))) . '</text>';
        }
    }
    $pts = implode(' ', array_map(fn($i) => round($x($i), 1) . ',' . round($y($vals[$i]), 1), array_keys($vals)));
    if ($n === 1) {
        $s .= '<circle class="grafico__ponto" cx="' . round($x(0), 1) . '" cy="' . round($y($vals[0]), 1) . '" r="5"/>';
    } else {
        $s .= '<polyline class="grafico__serie" points="' . $pts . '"/>';
    }
    $s .= '<line class="grafico__mira" x1="0" x2="0" y1="' . $topo . '" y2="' . ($A - $base) . '" hidden/>'
        . '<circle class="grafico__marca" r="5" hidden/>'
        . '<rect class="grafico__alvo" x="' . $esq . '" y="0" width="' . ($L - $esq - $dir) . '" height="' . $A . '"/>';
    return $s . '</svg>';
}

/** Minigráfico de linha para o placar (sem eixos; os números estão na própria tabela). */
function minigrafico(array $serie): string
{
    $L = 120; $A = 28;
    $vals = array_values($serie);
    $n = count($vals);
    $max = max(1, max($vals ?: [0]));
    if ($n < 2) {
        return '<svg class="mini" viewBox="0 0 ' . $L . ' ' . $A . '" aria-hidden="true"><circle cx="' . $L / 2 . '" cy="' . ($A - 3 - ($A - 6) * ($vals[0] ?? 0) / $max) . '" r="2.5"/></svg>';
    }
    $pts = [];
    foreach ($vals as $i => $v) {
        $pts[] = round(2 + $i * ($L - 4) / ($n - 1), 1) . ',' . round($A - 3 - ($A - 6) * $v / $max, 1);
    }
    return '<svg class="mini" viewBox="0 0 ' . $L . ' ' . $A . '" preserveAspectRatio="none" aria-hidden="true"><polyline points="' . implode(' ', $pts) . '"/></svg>';
}

/**
 * Barras horizontais ordenadas, com o valor escrito na ponta. Em HTML (não SVG) para o texto
 * manter o tamanho de leitura em qualquer largura. $linhas: [[rotulo, valor, detalhe]]
 */
function grafico_barras(array $linhas, string $rotulo): string
{
    if (!$linhas) {
        return '';
    }
    $max = max(1, max(array_column($linhas, 1)));
    $h = '<ul class="barras" aria-label="' . e($rotulo) . '">';
    foreach ($linhas as [$nome, $valor, $detalhe]) {
        $h .= '<li class="barras__linha" title="' . e($nome . ': ' . $detalhe) . '">'
            . '<span class="barras__rotulo">' . e($nome) . '</span>'
            . '<span class="barras__trilho"><span class="barras__barra" style="width:' . max(1, round($valor / $max * 100, 1)) . '%"></span>'
            . '<span class="barras__valor">' . e(numero_curto($valor)) . '</span></span>'
            . '<span class="so-leitor">' . e($detalhe) . '</span></li>';
    }
    return $h . '</ul>';
}
