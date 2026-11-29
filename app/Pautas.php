<?php
declare(strict_types=1);

/** Pautas (notícias à espera do dono): criação a partir de fontes, repetidas e pré-seleção de portais. */
final class Pautas
{
    public const SIMILARIDADE_MINIMA = 0.6;
    public const JANELA_REPETIDA_HORAS = 72;

    public static function existePorUrl(string $url): bool
    {
        return (bool) Db::val('SELECT 1 FROM pautas WHERE hash_url = ?', [Url::hash($url)]);
    }

    /**
     * Procura, nas pautas das últimas 72 horas, a que tem título mais parecido (Jaccard >= 0,6).
     * Pautas marcadas só como "vista" não têm título normalizado e ficam de fora.
     */
    public static function buscarParecida(string $tituloNormalizado): ?int
    {
        if ($tituloNormalizado === '') {
            return null;
        }
        $desde = date('Y-m-d H:i:s', time() - self::JANELA_REPETIDA_HORAS * 3600);
        $linhas = Db::all(
            'SELECT id, titulo_normalizado FROM pautas WHERE titulo_normalizado IS NOT NULL AND criado_em >= ? ORDER BY id DESC LIMIT 600',
            [$desde]
        );
        $melhor = null;
        $maior = self::SIMILARIDADE_MINIMA;
        foreach ($linhas as $l) {
            $s = Texto::jaccard($tituloNormalizado, (string) $l['titulo_normalizado']);
            if ($s >= $maior) {
                $maior = $s;
                $melhor = (int) $l['id'];
            }
        }
        return $melhor;
    }

    /**
     * Guarda só o endereço, para nunca mais olhar para ele (item antigo, bloqueado ou repetido).
     * Fica como "descartada" e não aparece na Mesa.
     */
    public static function marcarComoVista(int $fonteId, string $url, string $titulo, string $motivo): void
    {
        $hash = Url::hash($url);
        if (Db::val('SELECT 1 FROM pautas WHERE hash_url = ?', [$hash])) {
            return;
        }
        $agora = agora();
        Db::insert('pautas', [
            'origem' => 'fonte', 'fonte_id' => $fonteId, 'url' => mb_substr($url, 0, 700), 'hash_url' => $hash,
            'titulo_original' => mb_substr($titulo, 0, 500) ?: '(sem título)',
            'status' => 'descartada', 'erro' => mb_substr($motivo, 0, 500),
            'criado_em' => $agora, 'atualizado_em' => $agora,
        ]);
    }

    /**
     * Cria uma pauta nova vinda de uma fonte.
     * @param array{titulo:string,resumo:string,texto:string,data:?string,imagens:array} $m
     */
    public static function criarDeFonte(array $fonte, string $url, array $m, ?int $parecidaCom): int
    {
        $agora = agora();
        $editoriaId = $fonte['editoria_id'] !== null ? (int) $fonte['editoria_id'] : null;
        $marcados = self::portaisPreMarcados((int) $fonte['id'], $m['titulo'], $m['texto'], $editoriaId);
        return Db::insert('pautas', [
            'origem'             => 'fonte',
            'fonte_id'           => (int) $fonte['id'],
            'url'                => mb_substr($url, 0, 700),
            'hash_url'           => Url::hash($url),
            'titulo_normalizado' => mb_substr(Texto::tituloNormalizado($m['titulo']), 0, 300),
            'parecida_com'       => $parecidaCom,
            'titulo_original'    => mb_substr($m['titulo'], 0, 500),
            'resumo_original'    => $m['resumo'] !== '' ? $m['resumo'] : null,
            'texto_original'     => $m['texto'],
            'imagens'            => null,
            'editoria_id'        => $editoriaId,
            'portais_marcados'   => json_encode($marcados),
            'status'             => 'nova',
            'publicada_fonte_em' => $m['data'],
            'criado_em'          => $agora,
            'atualizado_em'      => $agora,
        ]);
    }

    /**
     * Portais que vêm marcados (docs/03-fluxo-editorial.md, seção 2): ativo, ligado à fonte,
     * com palavra exigida presente (se houver) e editoria aceita (ou aceita todas).
     * Editoria ainda desconhecida não barra o portal: a IA escolhe depois e a Mesa reavalia.
     * @return int[]
     */
    public static function portaisPreMarcados(?int $fonteId, string $titulo, string $texto, ?int $editoriaId): array
    {
        if (!$fonteId) {
            return [];
        }
        $ligacoes = Db::all(
            'SELECT p.id, p.editorias_aceitas, pf.palavras_exigidas
             FROM portal_fonte pf JOIN portais p ON p.id = pf.portal_id
             WHERE pf.fonte_id = ? AND p.ativo = 1 AND p.arquivado_em IS NULL
             ORDER BY p.id',
            [$fonteId]
        );
        $ids = [];
        foreach ($ligacoes as $l) {
            $termos = Texto::termos($l['palavras_exigidas']);
            if ($termos && !Texto::contemAlgum($titulo . "\n" . $texto, $termos)) {
                continue;
            }
            if ($editoriaId !== null && $l['editorias_aceitas'] !== null && $l['editorias_aceitas'] !== '') {
                $aceitas = json_decode((string) $l['editorias_aceitas'], true);
                if (is_array($aceitas) && !in_array($editoriaId, array_map('intval', $aceitas), true)) {
                    continue;
                }
            }
            $ids[] = (int) $l['id'];
        }
        return $ids;
    }

    /* ------------------------------------------------------------------ */
    /*  Pautas criadas na Mesa                                             */
    /* ------------------------------------------------------------------ */

    /**
     * "Escrever pauta": o dono escreve o texto (fiel) ou a ideia (desenvolver).
     * @param int[] $portalIds
     */
    public static function criarDitada(string $texto, string $modo, ?int $editoriaId, array $portalIds, ?string $tom, bool $urgente): int
    {
        $texto = trim(str_replace("\r", '', $texto));
        if (mb_strlen($texto) < 20) {
            throw new RuntimeException('Escreva pelo menos uma frase completa sobre a notícia.');
        }
        if (mb_strlen(trim(preg_replace('~(https?://|www\.)\S+~i', '', $texto) ?? '')) < 20) {
            throw new RuntimeException('O texto tem só um endereço de site. Use "Colar link" para o painel ler a matéria, ou escreva a notícia com as suas palavras.');
        }
        if (mb_strlen($texto) > 15000) {
            throw new RuntimeException('O texto passou de 15 mil caracteres. Encurte um pouco.');
        }
        $modo = $modo === 'desenvolver' ? 'desenvolver' : 'fiel';
        $primeiraLinha = trim(strtok($texto, "\n") ?: $texto);
        $titulo = mb_strlen($primeiraLinha) > 140 ? rtrim(mb_substr($primeiraLinha, 0, 137)) . '…' : $primeiraLinha;
        if ($editoriaId !== null && !Db::val('SELECT 1 FROM editorias WHERE id = ?', [$editoriaId])) {
            $editoriaId = null;
        }
        $agora = agora();
        $id = Db::insert('pautas', [
            'origem' => 'ditada', 'fonte_id' => null, 'url' => null, 'hash_url' => sha1(random_bytes(16)),
            'titulo_normalizado' => mb_substr(Texto::tituloNormalizado($titulo), 0, 300),
            'titulo_original' => mb_substr($titulo, 0, 500), 'texto_original' => null, 'instrucoes' => $texto,
            'modo_ditado' => $modo, 'editoria_id' => $editoriaId,
            'tom' => $tom && isset(Portais::TONS[$tom]) ? $tom : null, 'urgente' => $urgente ? 1 : 0,
            'portais_marcados' => json_encode(array_values(array_map('intval', $portalIds))),
            'status' => 'nova', 'criado_em' => $agora, 'atualizado_em' => $agora,
        ]);
        registrar_log('info', 'mesa', 'Pauta ditada criada (' . $modo . '): ' . mb_substr($titulo, 0, 120));
        return $id;
    }

    /** "Colar link": extrai a matéria na hora. Se o endereço já virou pauta, devolve a existente. @return array{id:int, nova:bool, fotos:int, candidatas:int} */
    public static function criarDeLink(string $url): array
    {
        $url = trim($url);
        if (!preg_match('~^https?://~i', $url)) {
            $url = 'https://' . $url;
        }
        $existente = Db::one('SELECT id, status, titulo_normalizado FROM pautas WHERE hash_url = ?', [Url::hash($url)]);
        if ($existente && !($existente['status'] === 'descartada' && $existente['titulo_normalizado'] === null)) {
            return ['id' => (int) $existente['id'], 'nova' => false, 'fotos' => 0, 'candidatas' => 0];
        }
        $resp = Http::buscar($url);
        $m = Extrator::materia($resp['corpo'], $resp['url'], $resp['tipo']);
        if ($m['titulo'] === '' || mb_strlen($m['texto']) < 80) {
            throw new RuntimeException('Não consegui ler a matéria desse endereço. Copie o texto e use "Escrever pauta".');
        }
        if ($existente) {
            Db::exec('DELETE FROM pautas WHERE id = ?', [(int) $existente['id']]); // era só um endereço "visto"
        }
        $agora = agora();
        $titulo = Texto::tituloNormalizado($m['titulo']);
        $id = Db::insert('pautas', [
            'origem' => 'link', 'fonte_id' => null, 'url' => mb_substr($url, 0, 700), 'hash_url' => Url::hash($url),
            'titulo_normalizado' => mb_substr($titulo, 0, 300), 'parecida_com' => self::buscarParecida($titulo),
            'titulo_original' => mb_substr($m['titulo'], 0, 500), 'resumo_original' => $m['resumo'] ?: null,
            'texto_original' => $m['texto'], 'portais_marcados' => '[]', 'status' => 'nova',
            'publicada_fonte_em' => $m['data'], 'criado_em' => $agora, 'atualizado_em' => $agora,
        ]);
        $imagens = [];
        if ($m['imagens']) {
            $imagens = Fotos::baixarDaPauta($id, $m['imagens'], $resp['url'], microtime(true) + 40);
            Db::update('pautas', ['imagens' => $imagens ? json_encode($imagens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null], 'id = ?', [$id]);
        }
        registrar_log('info', 'mesa', 'Pauta criada por link: ' . mb_substr($m['titulo'], 0, 120) . ' (fotos: ' . count($imagens) . ' de ' . count($m['imagens']) . ')');
        return ['id' => $id, 'nova' => true, 'fotos' => count($imagens), 'candidatas' => count($m['imagens'])];
    }

    public static function descartar(int $id): void
    {
        if (Db::val("SELECT 1 FROM publicacoes u JOIN versoes v ON v.id = u.versao_id WHERE v.pauta_id = ? AND u.status IN ('fila','enviando')", [$id])) {
            throw new RuntimeException('Esta pauta tem posts agendados. Cancele os agendamentos na Agenda antes de descartar.');
        }
        Db::update('pautas', ['status' => 'descartada', 'atualizado_em' => agora()], 'id = ?', [$id]);
    }

    public static function desfazerDescarte(int $id): void
    {
        Db::update('pautas', ['status' => 'nova', 'atualizado_em' => agora()], 'id = ? AND status = ?', [$id, 'descartada']);
        Versoes::atualizarStatusPauta($id);
    }
}
