<?php
declare(strict_types=1);

/** Normalização e junção de URLs. A mesma regra vale para fontes, pautas e fotos. */
final class Url
{
    private const PARAMETROS_IGNORADOS = ['fbclid', 'gclid', 'amp', 'ref', 'igshid', 'mc_cid', 'mc_eid'];

    /** Host em minúsculas, sem #fragmento, sem utm_*, fbclid, gclid e amp, sem barra final. */
    public static function normalizar(string $url): string
    {
        $url = trim($url);
        $p = parse_url($url);
        if (!$p || empty($p['host'])) {
            return $url;
        }
        $esquema = strtolower($p['scheme'] ?? 'http');
        $host = strtolower($p['host']);
        $porta = isset($p['port']) && !in_array((int) $p['port'], [80, 443], true) ? ':' . (int) $p['port'] : '';
        $caminho = $p['path'] ?? '/';
        $caminho = rtrim($caminho, '/');
        if (str_ends_with($caminho, '/amp')) {
            $caminho = substr($caminho, 0, -4);
        }

        $consulta = '';
        if (!empty($p['query'])) {
            parse_str($p['query'], $params);
            foreach (array_keys($params) as $k) {
                $kl = strtolower((string) $k);
                if (str_starts_with($kl, 'utm_') || in_array($kl, self::PARAMETROS_IGNORADOS, true)) {
                    unset($params[$k]);
                }
            }
            ksort($params);
            $consulta = $params ? '?' . http_build_query($params) : '';
        }
        return $esquema . '://' . $host . $porta . $caminho . $consulta;
    }

    public static function hash(string $url): string
    {
        return sha1(self::normalizar($url));
    }

    /** Resolve um endereço relativo em relação à página onde ele apareceu. */
    public static function resolver(string $base, string $rel): ?string
    {
        $rel = trim(html_entity_decode($rel, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($rel === '' || preg_match('~^(javascript|mailto|tel|data|#)~i', $rel)) {
            return null;
        }
        if (str_starts_with($rel, '//')) {
            $b = parse_url($base);
            return ($b['scheme'] ?? 'https') . ':' . $rel;
        }
        if (preg_match('~^https?://~i', $rel)) {
            return self::semFragmento($rel);
        }
        $b = parse_url($base);
        if (!$b || empty($b['host'])) {
            return null;
        }
        $origem = ($b['scheme'] ?? 'https') . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($rel, '/')) {
            return self::semFragmento($origem . $rel);
        }
        if (str_starts_with($rel, '?')) {
            return self::semFragmento($origem . ($b['path'] ?? '/') . $rel);
        }
        $dir = preg_replace('~/[^/]*$~', '/', $b['path'] ?? '/') ?: '/';
        $caminho = $dir . $rel;
        // resolve ./ e ../
        $partes = [];
        foreach (explode('/', explode('?', $caminho)[0]) as $seg) {
            if ($seg === '..') {
                array_pop($partes);
            } elseif ($seg !== '.') {
                $partes[] = $seg;
            }
        }
        $consulta = str_contains($caminho, '?') ? '?' . explode('?', $caminho, 2)[1] : '';
        return self::semFragmento($origem . implode('/', $partes) . $consulta);
    }

    private static function semFragmento(string $u): string
    {
        $pos = strpos($u, '#');
        return $pos === false ? $u : substr($u, 0, $pos);
    }

    public static function host(string $url): string
    {
        $h = strtolower((string) parse_url($url, PHP_URL_HOST));
        return str_starts_with($h, 'www.') ? substr($h, 4) : $h;
    }

    /** Mesmo site (ignora "www.")? */
    public static function mesmoSite(string $a, string $b): bool
    {
        $x = self::host($a);
        return $x !== '' && $x === self::host($b);
    }
}
