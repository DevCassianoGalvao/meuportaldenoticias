<?php
declare(strict_types=1);

/**
 * Cadastro de fontes de notícia e ligação delas com os portais (docs/07-fontes-e-coleta.md).
 * Uma fonte é um RSS/Atom ou uma página HTML com lista de notícias. Várias portais podem usar a mesma fonte.
 */
final class Fontes
{
    public const INTERVALO_MINIMO = 10;
    public const MAX_URLS_POR_VEZ = 5;
    public const TIPOS = ['rss' => 'RSS', 'html' => 'Página'];

    public static function obter(int $id): ?array
    {
        return Db::one('SELECT * FROM fontes WHERE id = ?', [$id]);
    }

    /** Todas as fontes com os portais ligados (ativos e arquivados ficam de fora). */
    public static function listar(): array
    {
        $fontes = Db::all(
            'SELECT f.*, e.nome AS editoria_nome,
                (SELECT COUNT(*) FROM pautas p WHERE p.fonte_id = f.id AND p.status <> ?) AS total_pautas
             FROM fontes f LEFT JOIN editorias e ON e.id = f.editoria_id
             ORDER BY f.nome',
            ['descartada']
        );
        $ligacoes = Db::all(
            'SELECT pf.fonte_id, p.id, p.nome FROM portal_fonte pf JOIN portais p ON p.id = pf.portal_id
             WHERE p.arquivado_em IS NULL ORDER BY p.nome'
        );
        $porFonte = [];
        foreach ($ligacoes as $l) {
            $porFonte[(int) $l['fonte_id']][] = ['id' => (int) $l['id'], 'nome' => $l['nome']];
        }
        foreach ($fontes as &$f) {
            $f['portais'] = $porFonte[(int) $f['id']] ?? [];
        }
        return $fontes;
    }

    /** Fontes ligadas a um portal, com as palavras exigidas da ligação. */
    public static function doPortal(int $portalId): array
    {
        return Db::all(
            'SELECT f.*, pf.palavras_exigidas FROM portal_fonte pf JOIN fontes f ON f.id = pf.fonte_id
             WHERE pf.portal_id = ? ORDER BY f.nome',
            [$portalId]
        );
    }

    /* ------------------------------------------------------------------ */
    /*  Detectar o tipo ao cadastrar                                       */
    /* ------------------------------------------------------------------ */

    /**
     * Baixa a URL e decide: RSS/Atom, página com feed declarado, ou página HTML.
     * @return array{tipo:string,url:string,nome:string,aviso:?string}
     * @throws RuntimeException
     */
    public static function detectar(string $url): array
    {
        $url = trim($url);
        $r = Http::buscar($url, ['timeout' => 12]);

        if (Extrator::pareceFeed($r['corpo'])) {
            $feed = Extrator::feed($r['corpo'], $r['url'], $r['tipo']);
            return ['tipo' => 'rss', 'url' => $r['url'], 'nome' => $feed['nome'] ?: self::nomePeloEndereco($r['url']), 'aviso' => $feed['itens'] ? null : 'O feed está vazio no momento.'];
        }

        $dom = Extrator::documentoHtml($r['corpo'], $r['tipo']);
        $nome = self::nomeDoSite($dom) ?: self::nomePeloEndereco($r['url']);

        $candidatos = [];
        if ($declarado = Extrator::feedDeclarado($dom, $r['url'])) {
            $candidatos[] = $declarado;
        }
        if (!$candidatos && preg_match('~/wp-(content|json)/~', $r['corpo'])) {
            $candidatos[] = (string) Url::resolver($r['url'], '/feed/');
        }
        foreach ($candidatos as $c) {
            try {
                $f = Http::buscar($c, ['timeout' => 12]);
                if (Extrator::pareceFeed($f['corpo'])) {
                    $feed = Extrator::feed($f['corpo'], $f['url'], $f['tipo']);
                    if ($feed['itens']) {
                        return ['tipo' => 'rss', 'url' => $f['url'], 'nome' => $nome, 'aviso' => null];
                    }
                }
            } catch (RuntimeException) {
                // sem feed utilizável: segue como página
            }
        }

        $itens = Extrator::lista($r['corpo'], $r['url'], [], $r['tipo']);
        return [
            'tipo'  => 'html',
            'url'   => $r['url'],
            'nome'  => $nome,
            'aviso' => $itens ? null : 'Não encontrei notícias nessa página. Abra a fonte e ajuste os seletores.',
        ];
    }

    private static function nomeDoSite(DOMDocument $dom): string
    {
        $xp = new DOMXPath($dom);
        $m = $xp->query('//meta[@property="og:site_name"][@content]');
        if ($m && $m->length) {
            return Texto::limpar($m->item(0)->getAttribute('content'));
        }
        $t = $xp->query('//title');
        if ($t && $t->length) {
            $partes = preg_split('/\s+[\|\-–—]\s+/u', Texto::limpar($t->item(0)->textContent)) ?: [];
            return end($partes) ?: '';
        }
        return '';
    }

    private static function nomePeloEndereco(string $url): string
    {
        return Url::host($url);
    }

    /* ------------------------------------------------------------------ */
    /*  Ler itens (usado pelo teste e pela coleta)                         */
    /* ------------------------------------------------------------------ */

    /**
     * Itens da lista da fonte, do mais novo para o mais velho quando há data.
     * @return array<int,array{titulo:string,url:string,data:?string,resumo:string,texto:string,imagens:array}>
     * @throws RuntimeException
     */
    public static function buscarItens(array $fonte, int $timeout = Http::TIMEOUT): array
    {
        $r = Http::buscar((string) $fonte['url'], ['timeout' => $timeout]);
        if (($fonte['tipo'] ?? 'rss') === 'rss') {
            if (!Extrator::pareceFeed($r['corpo'])) {
                throw new RuntimeException('O endereço não devolveu um feed RSS. Pode ter mudado.');
            }
            $itens = Extrator::feed($r['corpo'], $r['url'], $r['tipo'])['itens'];
        } else {
            $itens = array_map(
                fn($i) => $i + ['resumo' => '', 'texto' => '', 'imagens' => []],
                Extrator::lista($r['corpo'], $r['url'], $fonte, $r['tipo'])
            );
        }
        // mais novos primeiro; sem data, mantém a ordem da página
        $posicao = 0;
        foreach ($itens as &$i) {
            $i['_pos'] = $posicao++;
        }
        unset($i);
        usort($itens, function ($a, $b) {
            if ($a['data'] && $b['data'] && $a['data'] !== $b['data']) {
                return strcmp($b['data'], $a['data']);
            }
            return $a['_pos'] <=> $b['_pos'];
        });
        foreach ($itens as &$i) {
            unset($i['_pos']);
        }
        return $itens;
    }

    /**
     * Para o botão "Testar fonte": os 10 primeiros itens que seriam coletados.
     * Aceita uma fonte ainda não salva (tipo e seletores da tela).
     * @return array{total:int, itens:array<int,array{titulo:string,url:string,data:?string}>}
     */
    public static function testar(array $fonte): array
    {
        $itens = self::buscarItens($fonte, 15);
        return [
            'total' => count($itens),
            'itens' => array_map(fn($i) => ['titulo' => $i['titulo'], 'url' => $i['url'], 'data' => $i['data']], array_slice($itens, 0, 10)),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Cadastro por texto (uma URL por linha) e ligações com portais      */
    /* ------------------------------------------------------------------ */

    /**
     * Cadastra as URLs coladas e liga aos portais informados (ids).
     * @return array{adicionadas:array<int,string>, reaproveitadas:array<int,string>, jaLigadas:array<int,string>, erros:array<int,string>, sobrou:int}
     */
    public static function adicionarPorTexto(string $texto, array $portalIds = []): array
    {
        $saida = ['adicionadas' => [], 'reaproveitadas' => [], 'jaLigadas' => [], 'erros' => [], 'sobrou' => 0];
        $urls = [];
        foreach (preg_split('/[\r\n]+/', $texto) ?: [] as $linha) {
            $linha = trim($linha);
            if ($linha === '') {
                continue;
            }
            if (!preg_match('~^https?://~i', $linha)) {
                $linha = 'https://' . $linha;
            }
            $urls[Url::normalizar($linha)] = $linha;
        }
        $urls = array_values($urls);
        if (count($urls) > self::MAX_URLS_POR_VEZ) {
            $saida['sobrou'] = count($urls) - self::MAX_URLS_POR_VEZ;
            $urls = array_slice($urls, 0, self::MAX_URLS_POR_VEZ);
        }
        @set_time_limit(150);

        foreach ($urls as $url) {
            try {
                if (mb_strlen($url) > 700) {
                    throw new RuntimeException('O endereço é longo demais.');
                }
                $criada = false;
                $fonte = Db::one('SELECT * FROM fontes WHERE hash_url = ?', [Url::hash($url)]);
                if (!$fonte) {
                    $d = self::detectar($url);
                    $fonte = Db::one('SELECT * FROM fontes WHERE hash_url = ?', [Url::hash($d['url'])]);
                    if (!$fonte) {
                        $id = Db::insert('fontes', [
                            'nome' => mb_substr($d['nome'], 0, 160) ?: Url::host($d['url']),
                            'url' => $d['url'], 'hash_url' => Url::hash($d['url']), 'tipo' => $d['tipo'],
                            'intervalo_min' => 15, 'ativo' => 1, 'criado_em' => agora(),
                        ]);
                        registrar_log('info', 'fontes', 'Fonte cadastrada: ' . $d['nome'] . ' (' . $d['tipo'] . ')');
                        $fonte = self::obter($id);
                        $criada = true;
                        $saida['adicionadas'][] = $fonte['nome'] . ' (' . self::TIPOS[$d['tipo']] . ')' . ($d['aviso'] ? ' — ' . $d['aviso'] : '');
                    }
                }
                $novaLigacao = false;
                foreach ($portalIds as $pid) {
                    $novaLigacao = self::ligar((int) $pid, (int) $fonte['id']) || $novaLigacao;
                }
                if (!$criada) {
                    $saida[$novaLigacao ? 'reaproveitadas' : 'jaLigadas'][] = $fonte['nome'];
                }
            } catch (RuntimeException $e) {
                $saida['erros'][] = $url . ': ' . $e->getMessage();
            }
        }
        return $saida;
    }

    /** Mensagens para mostrar ao dono depois de adicionar fontes: lista de [tipo do aviso, texto]. */
    public static function mensagensDoCadastro(array $r): array
    {
        $m = [];
        foreach ($r['adicionadas'] as $x) {
            $m[] = [str_contains($x, ' — ') ? 'atencao' : 'ok', 'Fonte adicionada: ' . $x];
        }
        foreach ($r['reaproveitadas'] as $x) {
            $m[] = ['ok', 'Essa fonte já existia e foi ligada ao portal: ' . $x . '.'];
        }
        foreach ($r['jaLigadas'] as $x) {
            $m[] = ['atencao', 'Essa fonte já estava na lista: ' . $x . '.'];
        }
        foreach ($r['erros'] as $x) {
            $m[] = ['erro', 'Não consegui adicionar ' . $x];
        }
        if ($r['sobrou'] > 0) {
            $m[] = ['atencao', 'Adicionei só os ' . self::MAX_URLS_POR_VEZ . ' primeiros endereços. Cole os outros ' . $r['sobrou'] . ' de novo.'];
        }
        return $m;
    }

    /** Liga uma fonte a um portal. Retorna false se já estava ligada. */
    public static function ligar(int $portalId, int $fonteId): bool
    {
        if (Db::val('SELECT 1 FROM portal_fonte WHERE portal_id = ? AND fonte_id = ?', [$portalId, $fonteId])) {
            return false;
        }
        Db::insert('portal_fonte', ['portal_id' => $portalId, 'fonte_id' => $fonteId, 'palavras_exigidas' => null]);
        return true;
    }

    /**
     * Salva as palavras exigidas e remove as ligações marcadas. Só mexe em ligações deste portal.
     * @param array<int|string,string> $palavras fonte_id => palavras
     * @param array<int|string,mixed> $remover lista de fonte_id
     */
    public static function salvarLigacoes(int $portalId, array $palavras, array $remover): void
    {
        $remover = array_map('intval', $remover);
        foreach (Db::all('SELECT fonte_id FROM portal_fonte WHERE portal_id = ?', [$portalId]) as $l) {
            $fid = (int) $l['fonte_id'];
            if (in_array($fid, $remover, true)) {
                Db::exec('DELETE FROM portal_fonte WHERE portal_id = ? AND fonte_id = ?', [$portalId, $fid]);
                continue;
            }
            if (array_key_exists($fid, $palavras) || array_key_exists((string) $fid, $palavras)) {
                $p = trim((string) ($palavras[$fid] ?? $palavras[(string) $fid]));
                Db::update('portal_fonte', ['palavras_exigidas' => $p !== '' ? mb_substr($p, 0, 500) : null], 'portal_id = ? AND fonte_id = ?', [$portalId, $fid]);
            }
        }
    }

    /** Liga uma fonte a vários portais de uma vez (tela Fontes). */
    public static function ligarAPortais(int $fonteId, array $portalIds): void
    {
        foreach ($portalIds as $pid) {
            if (Portais::obter((int) $pid)) {
                self::ligar((int) $pid, $fonteId);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Editar e excluir                                                   */
    /* ------------------------------------------------------------------ */

    /** @return array{0:array,1:array} [dados, erros] */
    public static function lerFormulario(): array
    {
        $erros = [];
        $d = [
            'nome'              => post('nome'),
            'tipo'              => post('tipo', 'rss'),
            'seletor_item'      => post('seletor_item'),
            'seletor_link'      => post('seletor_link'),
            'seletor_titulo'    => post('seletor_titulo'),
            'editoria_id'       => post_int('editoria_id', 0, 65535, 0) ?: null,
            'intervalo_min'     => post_int('intervalo_min', 1, 1440, 15),
            'palavras_bloqueio' => post('palavras_bloqueio'),
            'ativo'             => post_bool('ativo'),
        ];
        if ($d['nome'] === '' || mb_strlen($d['nome']) > 160) {
            $erros['nome'] = 'Informe o nome da fonte, com até 160 caracteres.';
        }
        if (!isset(self::TIPOS[$d['tipo']])) {
            $d['tipo'] = 'rss';
        }
        foreach (['seletor_item' => 'do item', 'seletor_link' => 'do link', 'seletor_titulo' => 'do título'] as $campo => $rotulo) {
            if (mb_strlen($d[$campo]) > 255) {
                $erros[$campo] = 'O seletor ' . $rotulo . ' pode ter até 255 caracteres.';
            } elseif ($d[$campo] !== '' && Extrator::seletorParaXpath($d[$campo]) === null) {
                $erros[$campo] = 'O seletor ' . $rotulo . ' não é válido. Use tag, .classe, #id ou tag.classe, separados por espaço quando um estiver dentro do outro.';
            }
        }
        if ($d['intervalo_min'] < self::INTERVALO_MINIMO) {
            $erros['intervalo_min'] = 'O intervalo mínimo é de ' . self::INTERVALO_MINIMO . ' minutos, para não sobrecarregar o site.';
        }
        if (mb_strlen($d['palavras_bloqueio']) > 500) {
            $erros['palavras_bloqueio'] = 'As palavras de bloqueio podem ter até 500 caracteres.';
        }
        if ($d['editoria_id'] !== null && !Db::val('SELECT 1 FROM editorias WHERE id = ?', [$d['editoria_id']])) {
            $d['editoria_id'] = null;
        }
        foreach (['seletor_item', 'seletor_link', 'seletor_titulo', 'palavras_bloqueio'] as $c) {
            if ($d[$c] === '') {
                $d[$c] = null;
            }
        }
        return [$d, $erros];
    }

    public static function atualizar(int $id, array $d): void
    {
        Db::update('fontes', $d, 'id = ?', [$id]);
        registrar_log('info', 'fontes', 'Fonte editada: ' . $d['nome']);
    }

    /** Alterna o ativo. Ao reativar, zera os erros para a coleta tentar de novo. */
    public static function alternarAtiva(int $id): bool
    {
        $f = self::obter($id);
        if (!$f) {
            return false;
        }
        $novo = $f['ativo'] ? 0 : 1;
        $campos = ['ativo' => $novo];
        if ($novo) {
            $campos += ['erros_seguidos' => 0, 'ultimo_erro' => null, 'ultima_coleta' => null];
            Alertas::fechar('fonte:' . $id);
        }
        Db::update('fontes', $campos, 'id = ?', [$id]);
        return (bool) $novo;
    }

    /** As pautas já criadas ficam, só perdem o vínculo com a fonte. */
    public static function excluir(int $id): void
    {
        $f = self::obter($id);
        if (!$f) {
            return;
        }
        Db::exec('DELETE FROM fontes WHERE id = ?', [$id]);
        Alertas::fechar('fonte:' . $id);
        registrar_log('aviso', 'fontes', 'Fonte excluída: ' . $f['nome']);
    }

    /** Estado para mostrar na tela: [rótulo, tipo da etiqueta]. */
    public static function estado(array $f): array
    {
        if (!(int) $f['ativo']) {
            return ['Pausada', ''];
        }
        if ((int) $f['erros_seguidos'] >= 5) {
            return ['Falhando', 'erro'];
        }
        if ((int) $f['erros_seguidos'] > 0) {
            return ['Com erro', 'atencao'];
        }
        if ($f['ultimo_sucesso'] === null) {
            return ['Ainda não coletou', 'lapis'];
        }
        return ['Funcionando', 'ok'];
    }
}
