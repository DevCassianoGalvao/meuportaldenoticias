<?php
declare(strict_types=1);

namespace Ia;

/**
 * Confere as versões geradas contra a fonte, sem IA (docs/04-ia-jornalista.md, "Verificador").
 * Cada aviso: {codigo, tipo: aviso|bloqueio, texto, conferido}. "bloqueio" não pode ser marcado como conferido:
 * só some quando o texto for corrigido (marcadores [confirmar: …]).
 */
final class Verificador
{
    private const PROIBIDAS = ['bandido', 'bandida', 'bandidos', 'marginal', 'marginais', 'meliante', 'meliantes', 'vagabundo', 'vagabunda', 'vagabundos'];
    private const CONECTORES = ['de', 'da', 'do', 'dos', 'das', 'e'];

    /**
     * @param array<int,array> $versoes portal_id => versão (titulo_card, legenda, primeiro_comentario, titulo_site, corpo_site)
     * @param string $referencia texto da fonte + ficha (ou o texto do editor, nas ditadas)
     * @param string[] $ignorarNomes nomes que podem aparecer sem estar na fonte (portais, cidade)
     * @return array<int,array<int,array>> portal_id => avisos
     */
    public static function verificar(array $versoes, string $referencia, bool $sensivel, array $ignorarNomes = []): array
    {
        $ref = \Texto::semAcento($referencia);
        $refNumeros = self::numeros($referencia);
        foreach (self::numeros(date('j n Y d m')) as $n) {
            $refNumeros[$n] = true; // a data de hoje pode aparecer ("nesta sexta-feira (28)")
        }
        $ignorar = array_map(fn($n) => \Texto::semAcento($n), $ignorarNomes);

        $saida = [];
        foreach ($versoes as $pid => $v) {
            $avisos = [];
            $texto = self::textoDaVersao($v);

            // 1. números
            $faltando = [];
            foreach (self::numerosComForma($texto) as $forma => $nucleo) {
                if (!isset($refNumeros[$nucleo])) {
                    $faltando[$forma] = true;
                }
            }
            foreach (array_keys($faltando) as $n) {
                $avisos[] = self::aviso('numero:' . $n, 'Número não encontrado na fonte: ' . $n);
            }

            // 2. nomes
            foreach (self::nomes($texto) as $nome) {
                $n = \Texto::semAcento($nome);
                if (str_contains($ref, $n) || in_array($n, $ignorar, true)) {
                    continue;
                }
                // aceita se todas as palavras longas aparecem na fonte (ordem diferente, "Prefeitura de X")
                $palavras = array_filter(explode(' ', $n), fn($p) => mb_strlen($p) > 3);
                $todas = $palavras && !array_filter($palavras, fn($p) => !preg_match('/\b' . preg_quote($p, '/') . '\b/u', $ref));
                if (!$todas) {
                    $avisos[] = self::aviso('nome:' . $n, 'Nome não encontrado na fonte: ' . $nome);
                }
            }

            // 3. marcadores
            if (preg_match_all('/\[confirmar:\s*([^\]]*)\]/iu', $texto, $m)) {
                foreach (array_unique($m[1]) as $falta) {
                    $avisos[] = ['codigo' => 'confirmar:' . \Texto::semAcento($falta), 'tipo' => 'bloqueio', 'texto' => 'Falta confirmar: ' . trim($falta) . '. Troque o marcador pelo dado certo.', 'conferido' => false];
                }
            }

            // 4. vocabulário proibido em editoria sensível
            if ($sensivel) {
                foreach (self::PROIBIDAS as $p) {
                    if (preg_match('/\b' . $p . '\b/u', \Texto::semAcento($texto))) {
                        $avisos[] = self::aviso('palavra:' . $p, 'Palavra a evitar em tema sensível: "' . $p . '". Prefira "suspeito" ou "detido".');
                    }
                }
            }

            // 5. tamanho
            $tt = mb_strlen((string) $v['titulo_card']);
            if ($tt > 90) {
                $avisos[] = self::aviso('tamanho:titulo', "Título com $tt caracteres (o limite é 90).");
            }
            $tl = mb_strlen((string) $v['legenda']);
            if ($tl < 300 || $tl > 2000) {
                $avisos[] = self::aviso('tamanho:legenda', "Legenda com $tl caracteres (o ideal fica entre 300 e 2.000).");
            }
            $saida[$pid] = $avisos;
        }

        // 6. repetição entre versões: um aviso por versão, com os portais que repetem o trecho
        $trechos = [];
        foreach ($versoes as $pid => $v) {
            $trechos[$pid] = self::trechos8((string) $v['legenda'] . ' ' . (string) $v['titulo_card']);
        }
        $repetidas = [];
        $ids = array_keys($versoes);
        foreach ($ids as $i => $a) {
            foreach (array_slice($ids, $i + 1) as $b) {
                $iguais = array_intersect_key($trechos[$a], $trechos[$b]);
                if ($iguais) {
                    $exemplo = reset($iguais);
                    $repetidas[$a]['outros'][] = $b;
                    $repetidas[$a]['exemplo'] ??= $exemplo;
                    $repetidas[$b]['outros'][] = $a;
                    $repetidas[$b]['exemplo'] ??= $exemplo;
                }
            }
        }
        foreach ($repetidas as $pid => $r) {
            sort($r['outros']);
            $n = count($r['outros']);
            $saida[$pid][] = self::aviso(
                'repetida:' . implode(',', $r['outros']),
                'Trecho igual ao de ' . ($n === 1 ? 'outra versão' : "$n outras versões") . ': "' . $r['exemplo'] . '…"',
                ['outros_portais' => $r['outros']]
            );
        }
        return $saida;
    }

    /** Mantém "conferido" dos avisos que continuam iguais depois de uma edição. */
    public static function mesclar(array $novos, array $antigos): array
    {
        $conferidos = [];
        foreach ($antigos as $a) {
            if (!empty($a['conferido'])) {
                $conferidos[$a['codigo']] = true;
            }
        }
        foreach ($novos as &$n) {
            if ($n['tipo'] === 'aviso' && isset($conferidos[$n['codigo']])) {
                $n['conferido'] = true;
            }
        }
        return $novos;
    }

    private static function aviso(string $codigo, string $texto, array $extra = []): array
    {
        return ['codigo' => $codigo, 'tipo' => 'aviso', 'texto' => $texto, 'conferido' => false] + $extra;
    }

    private static function textoDaVersao(array $v): string
    {
        return implode("\n", [
            (string) ($v['titulo_card'] ?? ''), (string) ($v['legenda'] ?? ''), (string) ($v['primeiro_comentario'] ?? ''),
            (string) ($v['titulo_site'] ?? ''), strip_tags((string) ($v['corpo_site'] ?? '')),
        ]);
    }

    /**
     * Núcleos numéricos de um texto: "R$ 2,3 milhões" → "2,3"; "9h" e "9:00" → "9"; "1.200" → "1200".
     * @return array<string,bool>
     */
    private static function numeros(string $t): array
    {
        $saida = [];
        foreach (self::numerosComForma($t) as $nucleo) {
            $saida[$nucleo] = true;
        }
        // componentes soltos também valem ("29/11" na fonte cobre "29" no texto)
        if (preg_match_all('/\d+/', $t, $m)) {
            foreach ($m[0] as $n) {
                $saida[ltrim($n, '0') ?: '0'] = true;
            }
        }
        return $saida;
    }

    /** @return array<string,string> forma como aparece => núcleo normalizado */
    private static function numerosComForma(string $t): array
    {
        $saida = [];
        if (!preg_match_all('/(?:R\$\s?)?\d[\d.]*(?:,\d+)?(?:\s?(?:%|h(?:\d{2})?\b|:\d{2}))?/u', $t, $m)) {
            return [];
        }
        foreach ($m[0] as $forma) {
            $forma = trim($forma);
            $nucleo = preg_replace('/^R\$\s?/u', '', $forma) ?? $forma;
            $nucleo = preg_replace('/\s?(%|h\d*|:\d{2})$/u', '', $nucleo) ?? $nucleo;
            if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $nucleo)) {
                $nucleo = str_replace('.', '', $nucleo); // 1.200 → 1200
            }
            $nucleo = rtrim($nucleo, '.');
            if ($nucleo === '' || !preg_match('/\d/', $nucleo)) {
                continue;
            }
            if (preg_match('/^\d+$/', $nucleo)) {
                $nucleo = ltrim($nucleo, '0') ?: '0';
            }
            $saida[$forma] = $nucleo;
        }
        return $saida;
    }

    /** Sequências de 2+ palavras com inicial maiúscula, fora do começo de frase. @return string[] */
    private static function nomes(string $texto): array
    {
        $achados = [];
        foreach (preg_split('/(?<=[.!?:])\s+|\n+/u', $texto) ?: [] as $frase) {
            $palavras = preg_split('/\s+/u', trim($frase)) ?: [];
            $seq = [];
            foreach ($palavras as $i => $bruta) {
                $p = trim($bruta, ",;()\"'“”‘’!?.:");
                $maiuscula = $p !== '' && preg_match('/^\p{Lu}/u', $p) && $i > 0;
                if ($maiuscula) {
                    $seq[] = $p;
                } elseif ($seq && in_array(mb_strtolower($p), self::CONECTORES, true) && $p === $bruta) {
                    $seq[] = $p;
                } else {
                    self::fecharSequencia($seq, $achados);
                    $seq = [];
                }
                if ($maiuscula && preg_match('/[,;)\.:]$/', $bruta)) {
                    self::fecharSequencia($seq, $achados);
                    $seq = [];
                }
            }
            self::fecharSequencia($seq, $achados);
        }
        return array_values(array_unique($achados));
    }

    private static function fecharSequencia(array $seq, array &$achados): void
    {
        while ($seq && in_array(mb_strtolower((string) end($seq)), self::CONECTORES, true)) {
            array_pop($seq);
        }
        $fortes = array_filter($seq, fn($p) => !in_array(mb_strtolower($p), self::CONECTORES, true));
        if (count($fortes) >= 2) {
            $achados[] = implode(' ', $seq);
        }
    }

    /** @return array<string,string> chave normalizada => trecho original (8 palavras) */
    private static function trechos8(string $t): array
    {
        $palavras = preg_split('/\s+/u', trim(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $t) ?? '')) ?: [];
        $saida = [];
        for ($i = 0; $i + 8 <= count($palavras); $i++) {
            $trecho = implode(' ', array_slice($palavras, $i, 8));
            $saida[\Texto::semAcento($trecho)] = $trecho;
        }
        return $saida;
    }
}
