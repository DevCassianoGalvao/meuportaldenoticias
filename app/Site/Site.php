<?php
declare(strict_types=1);

namespace Site;

/**
 * Consultas e utilidades do site público dos portais (docs/10-site-dos-portais.md).
 * Conteúdo = versões do portal com site_publicada_em preenchido.
 */
final class Site
{
    public const POR_PAGINA = 15;
    public const POSICOES = ['topo' => 'Topo', 'lateral' => 'Lateral', 'meio_materia' => 'No meio da matéria', 'rodape' => 'Rodapé'];

    /** Portal pelo domínio (sem www e sem porta), ativo e com site ligado. */
    public static function portalPorHost(string $host): ?array
    {
        $host = strtolower(preg_replace('/:\d+$/', '', trim($host)) ?? '');
        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        if ($host === '' || !preg_match('/^[a-z0-9.-]+$/', $host)) {
            return null;
        }
        return \Db::one('SELECT * FROM portais WHERE dominio = ? AND tem_site = 1 AND ativo = 1 AND arquivado_em IS NULL', [$host]);
    }

    private const CAMPOS = "v.id, v.titulo_site, v.titulo_card, v.corpo_site, v.legenda, v.slug, v.foto_local, v.foto_credito, v.foto_foco,
        v.site_publicada_em, v.atualizado_em, COALESCE(e.slug, 'noticias') AS editoria_slug, COALESCE(e.nome, 'Notícias') AS editoria_nome";

    private static function base(): string
    {
        return 'FROM versoes v JOIN pautas pa ON pa.id = v.pauta_id LEFT JOIN editorias e ON e.id = pa.editoria_id
                WHERE v.portal_id = ? AND v.site_publicada_em IS NOT NULL AND v.slug IS NOT NULL';
    }

    public static function ultimas(int $portalId, int $limite = 15, int $pular = 0, ?string $editoria = null): array
    {
        $p = [$portalId];
        $cond = '';
        if ($editoria !== null) {
            $cond = " AND COALESCE(e.slug, 'noticias') = ?";
            $p[] = $editoria;
        }
        return \Db::all('SELECT ' . self::CAMPOS . ' ' . self::base() . $cond . ' ORDER BY v.site_publicada_em DESC LIMIT ' . (int) $limite . ' OFFSET ' . (int) $pular, $p);
    }

    public static function contar(int $portalId, ?string $editoria = null): int
    {
        $p = [$portalId];
        $cond = '';
        if ($editoria !== null) {
            $cond = " AND COALESCE(e.slug, 'noticias') = ?";
            $p[] = $editoria;
        }
        return (int) \Db::val('SELECT COUNT(*) ' . self::base() . $cond, $p);
    }

    public static function materia(int $portalId, string $editoria, string $slug): ?array
    {
        return \Db::one('SELECT ' . self::CAMPOS . ' ' . self::base() . " AND v.slug = ? AND COALESCE(e.slug, 'noticias') = ?", [$portalId, $slug, $editoria]);
    }

    /** Matéria pelo slug em qualquer editoria (para redirecionar se a editoria mudou). */
    public static function materiaPorSlug(int $portalId, string $slug): ?array
    {
        return \Db::one('SELECT ' . self::CAMPOS . ' ' . self::base() . ' AND v.slug = ?', [$portalId, $slug]);
    }

    /** Editorias com pelo menos uma matéria, das mais usadas para as menos. */
    public static function editorias(int $portalId): array
    {
        return \Db::all(
            "SELECT COALESCE(e.slug, 'noticias') AS slug, COALESCE(e.nome, 'Notícias') AS nome, COUNT(*) AS n " . self::base() .
            " GROUP BY COALESCE(e.slug, 'noticias'), COALESCE(e.nome, 'Notícias') ORDER BY n DESC",
            [$portalId]
        );
    }

    public static function nomeEditoria(string $slug): ?string
    {
        if ($slug === 'noticias') {
            return 'Notícias';
        }
        $n = \Db::val('SELECT nome FROM editorias WHERE slug = ?', [$slug]);
        return $n === null ? null : (string) $n;
    }

    public static function buscar(int $portalId, string $q): array
    {
        $termo = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        return \Db::all('SELECT ' . self::CAMPOS . ' ' . self::base() . " AND (v.titulo_site LIKE ? ESCAPE '!' OR v.corpo_site LIKE ? ESCAPE '!' OR v.legenda LIKE ? ESCAPE '!') ORDER BY v.site_publicada_em DESC LIMIT 50", [$portalId, $termo, $termo, $termo]);
    }

    public static function pagina(int $portalId, string $slug): ?array
    {
        return \Db::one('SELECT * FROM paginas_site WHERE portal_id = ? AND slug = ?', [$portalId, $slug]);
    }

    public static function paginas(int $portalId): array
    {
        return \Db::all('SELECT slug, titulo FROM paginas_site WHERE portal_id = ? ORDER BY id', [$portalId]);
    }

    /** Anúncios ativos e dentro do período, de uma posição (um sorteado se houver vários). */
    public static function anuncio(int $portalId, string $posicao): ?array
    {
        $hoje = date('Y-m-d');
        $lista = \Db::all(
            'SELECT * FROM anuncios WHERE portal_id = ? AND posicao = ? AND ativo = 1 AND (inicio IS NULL OR inicio <= ?) AND (fim IS NULL OR fim >= ?)',
            [$portalId, $posicao, $hoje, $hoje]
        );
        return $lista ? $lista[array_rand($lista)] : null;
    }

    /* ---------- URLs ---------- */

    public static function urlMateria(array $portal, array $m): string
    {
        return 'https://' . $portal['dominio'] . '/' . $m['editoria_slug'] . '/' . $m['slug'];
    }

    /** Domínio do portal que está sendo servido (site/index.php preenche). */
    public static string $dominio = '';

    /**
     * Endereço de um arquivo de uploads/ pelo domínio do próprio portal (/midia/...).
     * Assim nenhum site mostra o endereço do painel, que é o mesmo para todos e ligaria os portais entre si.
     */
    public static function urlMidia(string $rel): string
    {
        return self::$dominio !== '' ? 'https://' . self::$dominio . '/midia/' . $rel : url_publica('uploads/' . $rel);
    }

    public static function urlFoto(?string $local): ?string
    {
        return $local ? self::urlMidia($local) : null;
    }

    /**
     * Caminho do arquivo que /midia/{rel} pode entregar para este portal, ou null.
     * Só imagens, só dentro de uploads/ e só o que é deste portal: o logo e os anúncios dele,
     * as fotos de pautas que ele publicou no site e a imagem de compartilhamento das matérias dele.
     */
    public static function arquivoMidia(int $portalId, string $rel): ?string
    {
        if (!preg_match('~^[A-Za-z0-9/._-]{1,200}$~', $rel) || str_contains($rel, '..') || !preg_match('~\.(jpe?g|png|webp)$~i', $rel)) {
            return null;
        }
        $permitido = match (true) {
            (bool) preg_match('~^portais/(\d+)/~', $rel, $m) => (int) $m[1] === $portalId,
            (bool) preg_match('~^pautas/(\d+)/[^/]+$~', $rel, $m) => (bool) \Db::val(
                'SELECT 1 FROM versoes WHERE pauta_id = ? AND portal_id = ? AND site_publicada_em IS NOT NULL', [(int) $m[1], $portalId]),
            (bool) preg_match('~^og/(\d+)-[a-f0-9]{8}\.jpg$~', $rel, $m) => (bool) \Db::val(
                'SELECT 1 FROM versoes WHERE id = ? AND portal_id = ? AND site_publicada_em IS NOT NULL', [(int) $m[1], $portalId]),
            default => (bool) \Db::val('SELECT 1 FROM versoes WHERE foto_local = ? AND portal_id = ? AND site_publicada_em IS NOT NULL', [$rel, $portalId]),
        };
        if (!$permitido) {
            return null;
        }
        $base = realpath(PASTA_PAINEL . '/uploads');
        $arq = realpath(PASTA_PAINEL . '/uploads/' . $rel);
        return $base && $arq && str_starts_with($arq, $base . DIRECTORY_SEPARATOR) && is_file($arq) ? $arq : null;
    }

    public static function titulo(array $m): string
    {
        return (string) ($m['titulo_site'] ?: $m['titulo_card']);
    }

    /** Começo da legenda, para a meta description. */
    public static function resumo(array $m, int $max = 160): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($m['legenda'] ?: $m['corpo_site']))) ?? '');
        if (mb_strlen($t) <= $max) {
            return $t;
        }
        $corte = mb_substr($t, 0, $max);
        return rtrim(mb_substr($corte, 0, mb_strrpos($corte, ' ') ?: $max), ',;: ') . '…';
    }

    /** Corpo para o site: o HTML aprovado (lista branca) ou a legenda em parágrafos. */
    public static function corpo(array $m): array
    {
        $html = trim((string) $m['corpo_site']);
        if ($html === '') {
            $pars = preg_split("/\n\s*\n/", trim((string) $m['legenda'])) ?: [];
            return array_map(fn($p) => '<p>' . nl2br(e(trim($p)), false) . '</p>', array_filter($pars, fn($p) => trim($p) !== ''));
        }
        $html = \Ia\Jornalista::htmlPermitido($html);
        preg_match_all('#<(p|h2|ul|blockquote)>.*?</\1>#is', $html, $blocos);
        return $blocos[0] ?: ['<p>' . $html . '</p>'];
    }

    /* ---------- Imagem de compartilhamento 1200×630 ---------- */

    /** Recorta a foto da matéria em 1200×630 (respeitando o enquadramento) e devolve a URL pública. */
    public static function imagemOg(array $m): ?string
    {
        if (!$m['foto_local']) {
            return null;
        }
        $rel = 'og/' . (int) $m['id'] . '-' . substr(sha1($m['foto_local'] . $m['foto_foco']), 0, 8) . '.jpg';
        $destino = caminho_upload($rel);
        if (!is_file($destino)) {
            $origem = caminho_upload($m['foto_local']);
            $img = is_file($origem) ? @imagecreatefromjpeg($origem) : false;
            if (!$img) {
                return self::urlFoto($m['foto_local']);
            }
            [$fx, $fy] = array_map(fn($v) => (float) $v / 100, explode(' ', str_replace('%', '', (string) $m['foto_foco'])) + [0.5, 0.5]);
            $l = imagesx($img);
            $a = imagesy($img);
            $alvo = 1200 / 630;
            if ($l / $a > $alvo) {
                $cl = (int) round($a * $alvo); $ca = $a;
                $x = (int) round(($l - $cl) * $fx); $y = 0;
            } else {
                $cl = $l; $ca = (int) round($l / $alvo);
                $x = 0; $y = (int) round(($a - $ca) * $fy);
            }
            $novo = imagecreatetruecolor(1200, 630);
            imagecopyresampled($novo, $img, 0, 0, $x, $y, 1200, 630, $cl, $ca);
            @mkdir(dirname($destino), 0755, true);
            imagejpeg($novo, $destino, 85);
            imagedestroy($img);
            imagedestroy($novo);
        }
        return self::urlMidia($rel);
    }

    /* ---------- Cache de página (2 minutos) ---------- */

    public static function pastaCache(int $portalId): string
    {
        return PASTA_STORAGE . '/cache/site/' . $portalId;
    }

    public static function lerCache(int $portalId, string $chave): ?string
    {
        $arq = self::pastaCache($portalId) . '/' . sha1($chave) . '.html';
        return is_file($arq) && filemtime($arq) > time() - 120 ? (string) file_get_contents($arq) : null;
    }

    public static function gravarCache(int $portalId, string $chave, string $html): void
    {
        $dir = self::pastaCache($portalId);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/' . sha1($chave) . '.html', $html, LOCK_EX);
    }

    /** Apaga o cache do portal (matéria nova publicada, páginas ou anúncios editados). */
    public static function limparCache(int $portalId): void
    {
        foreach (glob(self::pastaCache($portalId) . '/*.html') ?: [] as $f) {
            @unlink($f);
        }
    }

    /* ---------- Contagem ---------- */

    public static function ehRobo(string $ua): bool
    {
        return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|preview|monitor|curl|wget|python|headless|lighthouse/i', $ua);
    }

    public static function contarVisita(int $portalId, int $versaoId): void
    {
        $dia = date('Y-m-d');
        if (\Db::exec('UPDATE visitas_diarias SET visualizacoes = visualizacoes + 1 WHERE portal_id = ? AND versao_id = ? AND dia = ?', [$portalId, $versaoId, $dia]) === 0) {
            try {
                \Db::insert('visitas_diarias', ['portal_id' => $portalId, 'versao_id' => $versaoId, 'dia' => $dia, 'visualizacoes' => 1]);
            } catch (\PDOException) {
                \Db::exec('UPDATE visitas_diarias SET visualizacoes = visualizacoes + 1 WHERE portal_id = ? AND versao_id = ? AND dia = ?', [$portalId, $versaoId, $dia]);
            }
        }
    }

    /* ---------- Páginas institucionais ---------- */

    /** Rascunhos das quatro páginas, criados ao ligar o site (só as que faltam). */
    public static function criarPaginasPadrao(array $portal): void
    {
        $nome = e($portal['nome']);
        $cidade = e(trim(($portal['cidade'] ?? '') . (!empty($portal['uf']) ? '/' . $portal['uf'] : '')));
        // e-mail do próprio domínio do portal: o do painel identificaria o dono e ligaria os portais entre si
        $email = !empty($portal['dominio']) ? e('contato@' . $portal['dominio']) : '[preencha com o e-mail de contato]';
        $paginas = [
            'sobre' => ['Sobre o ' . $portal['nome'], "<p>O $nome é um portal de notícias de $cidade. Publicamos o que acontece na cidade, com informação apurada e linguagem direta.</p><h2>Expediente</h2><p>Edição: [preencha com o nome do responsável].</p>"],
            'contato' => ['Contato', "<p>Fale com a redação do $nome pelo e-mail <strong>$email</strong>.</p><p>Envie sugestões de pauta, correções e pedidos de crédito de foto.</p>"],
            'privacidade' => ['Política de privacidade', "<p>Esta política explica como o $nome trata os dados de quem visita o site.</p><h2>Dados coletados</h2><p>Contamos visitas de forma agregada, sem guardar o endereço IP. Não pedimos cadastro.</p><h2>Cookies e anúncios</h2><p>O site pode exibir anúncios, inclusive do Google AdSense, que usa cookies para mostrar anúncios relevantes. Você pode desativar a personalização em adssettings.google.com.</p><h2>Contato</h2><p>Dúvidas sobre esta política: $email.</p>"],
            'anuncie' => ['Anuncie', "<p>Divulgue sua empresa para os leitores do $nome, no site e nas redes sociais.</p><p>Peça a tabela de preços pelo e-mail <strong>$email</strong>.</p>"],
        ];
        foreach ($paginas as $slug => [$titulo, $html]) {
            if (!\Db::val('SELECT 1 FROM paginas_site WHERE portal_id = ? AND slug = ?', [(int) $portal['id'], $slug])) {
                \Db::insert('paginas_site', ['portal_id' => (int) $portal['id'], 'slug' => $slug, 'titulo' => $titulo, 'conteudo' => $html, 'atualizado_em' => agora()]);
            }
        }
    }
}
