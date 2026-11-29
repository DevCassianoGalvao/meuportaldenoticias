<?php
declare(strict_types=1);

use Ia\Jornalista;
use Ia\Verificador;

/**
 * Versões de uma pauta (uma por portal): gerar com a IA, editar, conferir avisos, fotos e bloqueios de aprovação.
 * Fluxo: docs/03-fluxo-editorial.md, seções 3 a 5.
 */
final class Versoes
{
    private const FOCOS = ['50% 50%', '50% 35%', '45% 50%', '55% 50%', '50% 60%', '40% 45%', '60% 45%', '50% 42%'];
    private const EDITAVEIS = ['titulo_card', 'legenda', 'primeiro_comentario', 'titulo_site', 'corpo_site', 'foto_foco', 'foto_credito'];

    public static function daPauta(int $pautaId, bool $incluirDescartadas = false): array
    {
        return Db::all(
            'SELECT v.*, p.nome AS portal_nome FROM versoes v JOIN portais p ON p.id = v.portal_id
             WHERE v.pauta_id = ?' . ($incluirDescartadas ? '' : " AND v.status <> 'descartada'") . ' ORDER BY p.nome',
            [$pautaId]
        );
    }

    public static function obter(int $id): ?array
    {
        return Db::one('SELECT * FROM versoes WHERE id = ?', [$id]);
    }

    /** Portais ativos pelos ids, na ordem do nome. */
    public static function portais(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        return Db::all('SELECT * FROM portais WHERE ativo = 1 AND arquivado_em IS NULL AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY nome', $ids);
    }

    /* ------------------------------------------------------------------ */
    /*  Gerar                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * "Gerar versões" e "Reescrever todas": ficha (reaproveitada se já existir), redação, verificação e fotos.
     * Versões já agendadas ficam como estão; as de portais desmarcados viram "descartada".
     * @return int número de versões geradas
     */
    public static function gerar(int $pautaId, array $portalIds, bool $refazerFicha = false): int
    {
        $pauta = Db::one('SELECT * FROM pautas WHERE id = ?', [$pautaId]);
        if (!$pauta) {
            throw new RuntimeException('Essa pauta não existe mais.');
        }
        $portais = self::portais($portalIds);
        if (!$portais) {
            throw new RuntimeException('Marque pelo menos um portal.');
        }
        $travadas = array_map('intval', array_column(Db::all("SELECT portal_id FROM versoes WHERE pauta_id = ? AND status IN ('agendada','publicada','parcial')", [$pautaId]), 'portal_id'));
        $portaisGerar = array_values(array_filter($portais, fn($p) => !in_array((int) $p['id'], $travadas, true)));

        Db::update('pautas', ['status' => 'gerando', 'erro' => null, 'portais_marcados' => json_encode(array_map('intval', array_column($portais, 'id'))), 'atualizado_em' => agora()], 'id = ?', [$pautaId]);
        try {
            $ficha = self::ficha($pauta, $refazerFicha);
            $pauta['ficha'] = json_encode($ficha, JSON_UNESCAPED_UNICODE);
            $titulosTravados = array_column(Db::all("SELECT titulo_card FROM versoes WHERE pauta_id = ? AND status IN ('agendada','publicada','parcial')", [$pautaId]), 'titulo_card');
            $geradas = $portaisGerar ? Jornalista::redigir($pauta, $ficha, $portaisGerar, $titulosTravados, ($pauta['origem'] === 'ditada' ? 'ditar' : 'redigir')) : [];
            if ($geradas) {
                self::fotoIlustrativaSeFaltar($pauta, $ficha, count($geradas));
            }

            Db::transacao(function () use ($pautaId, $pauta, $ficha, $geradas, $portais) {
                foreach ($geradas as $pid => $v) {
                    self::gravar($pautaId, $pid, $v);
                }
                // portais que saíram da seleção
                $marcados = array_map('intval', array_column($portais, 'id'));
                foreach (Db::all("SELECT id, portal_id FROM versoes WHERE pauta_id = ? AND status IN ('rascunho','aprovada')", [$pautaId]) as $v) {
                    if (!in_array((int) $v['portal_id'], $marcados, true)) {
                        Db::update('versoes', ['status' => 'descartada', 'atualizado_em' => agora()], 'id = ?', [(int) $v['id']]);
                    }
                }
                self::distribuirFotos($pautaId, array_keys($geradas));
                self::verificarPauta($pautaId);
                $eds = Jornalista::editorias();
                $edId = $eds[$ficha['editoria_slug']]['id'] ?? null;
                Db::update('pautas', ['editoria_id' => $edId ?? $pauta['editoria_id'], 'atualizado_em' => agora()], 'id = ?', [$pautaId]);
            });
            self::atualizarStatusPauta($pautaId);
            registrar_log('info', 'mesa', 'Pauta ' . $pautaId . ': ' . count($geradas) . ' versões geradas.');
            return count($geradas);
        } catch (Throwable $e) {
            $temVersoes = (int) Db::val("SELECT COUNT(*) FROM versoes WHERE pauta_id = ? AND status <> 'descartada'", [$pautaId]);
            Db::update('pautas', ['status' => $temVersoes ? 'em_revisao' : 'erro', 'erro' => mb_substr($e->getMessage(), 0, 500), 'atualizado_em' => agora()], 'id = ?', [$pautaId]);
            registrar_log('erro', 'mesa', 'Pauta ' . $pautaId . ': ' . $e->getMessage());
            throw $e;
        }
    }

    /** Ficha guardada, ou nova extração (fonte, link e ditada "desenvolver"), ou o texto do dono (ditada "fiel"). */
    public static function ficha(array $pauta, bool $refazer = false): array
    {
        $guardada = json_decode((string) ($pauta['ficha'] ?? ''), true);
        if (is_array($guardada) && $guardada && !$refazer) {
            return $guardada;
        }
        if ($pauta['origem'] === 'ditada' && ($pauta['modo_ditado'] ?? 'fiel') === 'fiel') {
            $slug = $pauta['editoria_id'] ? Db::val('SELECT slug FROM editorias WHERE id = ?', [(int) $pauta['editoria_id']]) : null;
            $ficha = Jornalista::fichaFiel($pauta, $slug ? (string) $slug : null);
        } else {
            $ficha = Jornalista::extrair($pauta, $pauta['origem'] === 'ditada' ? 'ditar' : 'extrair');
            // na ditada, a editoria escolhida pelo dono vale mais que a da IA
            if ($pauta['origem'] === 'ditada' && $pauta['editoria_id']) {
                $ficha['editoria_slug'] = (string) Db::val('SELECT slug FROM editorias WHERE id = ?', [(int) $pauta['editoria_id']]) ?: $ficha['editoria_slug'];
            }
        }
        Db::update('pautas', ['ficha' => json_encode($ficha, JSON_UNESCAPED_UNICODE), 'atualizado_em' => agora()], 'id = ?', [(int) $pauta['id']]);
        return $ficha;
    }

    private static function gravar(int $pautaId, int $portalId, array $v): void
    {
        $agora = agora();
        $existe = Db::one('SELECT id, slug FROM versoes WHERE pauta_id = ? AND portal_id = ?', [$pautaId, $portalId]);
        $dados = [
            'titulo_card' => $v['titulo_card'], 'legenda' => $v['legenda'], 'primeiro_comentario' => $v['primeiro_comentario'] ?: null,
            'titulo_site' => $v['titulo_site'], 'corpo_site' => $v['corpo_site'],
            'slug' => $v['slug'] ? self::slugUnico($portalId, $v['slug'], $existe ? (int) $existe['id'] : null) : null,
            'tom_usado' => $v['tom_usado'], 'alertas' => null, 'status' => 'rascunho',
            'card_feed' => null, 'card_story' => null, 'aprovada_em' => null, 'atualizado_em' => $agora,
        ];
        if ($existe) {
            Db::update('versoes', $dados, 'id = ?', [(int) $existe['id']]);
        } else {
            Db::insert('versoes', $dados + ['pauta_id' => $pautaId, 'portal_id' => $portalId, 'criado_em' => $agora]);
        }
    }

    private static function slugUnico(int $portalId, string $slug, ?int $ignorar): string
    {
        $slug = mb_substr(slugificar($slug), 0, 180);
        $base = $slug;
        $n = 2;
        while (Db::val('SELECT 1 FROM versoes WHERE portal_id = ? AND slug = ? AND id <> ?', [$portalId, $slug, (int) $ignorar])) {
            $slug = $base . '-' . $n++;
        }
        return $slug;
    }

    /** "Reescrever esta versão". */
    public static function refazer(int $versaoId, ?string $tom = null): void
    {
        $v = self::editavel($versaoId);
        $pauta = Db::one('SELECT * FROM pautas WHERE id = ?', [(int) $v['pauta_id']]);
        $portal = Portais::obter((int) $v['portal_id']);
        if ($tom !== null && isset(Portais::TONS[$tom])) {
            $pauta['tom'] = $tom;
        }
        $ficha = self::ficha($pauta);
        $outros = array_column(Db::all("SELECT titulo_card FROM versoes WHERE pauta_id = ? AND id <> ? AND status <> 'descartada'", [(int) $v['pauta_id'], $versaoId]), 'titulo_card');
        $nova = Jornalista::refazer($pauta, $ficha, $portal, $v, $outros);
        $foto = ['foto_local' => $v['foto_local'], 'foto_origem_url' => $v['foto_origem_url'], 'foto_origem_tipo' => $v['foto_origem_tipo'], 'foto_foco' => $v['foto_foco']];
        self::gravar((int) $v['pauta_id'], (int) $v['portal_id'], $nova);
        Db::update('versoes', $foto, 'id = ?', [$versaoId]);
        self::verificarPauta((int) $v['pauta_id']);
        self::atualizarStatusPauta((int) $v['pauta_id']);
    }

    /* ------------------------------------------------------------------ */
    /*  Editar                                                             */
    /* ------------------------------------------------------------------ */

    /** Versão que ainda pode mudar: rascunho, aprovada ou agendada com tudo ainda na fila. */
    public static function editavel(int $versaoId): array
    {
        $v = self::obter($versaoId);
        if (!$v) {
            throw new RuntimeException('Essa versão não existe mais.');
        }
        if (in_array($v['status'], ['publicada', 'parcial', 'descartada'], true)) {
            throw new RuntimeException('Esta versão já foi publicada e não pode mais ser editada aqui.');
        }
        if ($v['status'] === 'agendada' && Db::val("SELECT 1 FROM publicacoes WHERE versao_id = ? AND status NOT IN ('fila','cancelado')", [$versaoId])) {
            throw new RuntimeException('A publicação desta versão já começou. Edite direto no Instagram ou no Facebook.');
        }
        return $v;
    }

    /** Salva a edição manual e refaz os avisos (mantendo os já conferidos). Retorna a versão atualizada. */
    public static function salvarEdicao(int $versaoId, array $campos): array
    {
        $v = self::editavel($versaoId);
        $dados = [];
        foreach (self::EDITAVEIS as $c) {
            if (array_key_exists($c, $campos)) {
                $dados[$c] = is_string($campos[$c]) ? trim($campos[$c]) : $campos[$c];
            }
        }
        foreach (['titulo_card', 'legenda', 'primeiro_comentario'] as $c) {
            if (isset($dados[$c]) && is_string($dados[$c])) {
                $dados[$c] = Texto::paraRede($dados[$c]);
            }
        }
        if (isset($dados['titulo_card'])) {
            $dados['titulo_card'] = rtrim(preg_replace('/\s+/u', ' ', $dados['titulo_card']) ?? '', '.');
            if ($dados['titulo_card'] === '') {
                throw new RuntimeException('O título do card não pode ficar vazio.');
            }
            $dados['titulo_card'] = mb_substr($dados['titulo_card'], 0, 200);
        }
        if (isset($dados['legenda']) && $dados['legenda'] === '') {
            throw new RuntimeException('A legenda não pode ficar vazia.');
        }
        if (isset($dados['legenda']) && mb_strlen($dados['legenda']) > 2200) {
            throw new RuntimeException('A legenda passou de 2.200 caracteres, o limite do Instagram.');
        }
        if (isset($dados['primeiro_comentario'])) {
            $dados['primeiro_comentario'] = mb_substr($dados['primeiro_comentario'], 0, 500) ?: null;
        }
        if (isset($dados['corpo_site'])) {
            $dados['corpo_site'] = Jornalista::htmlPermitido((string) $dados['corpo_site']) ?: null;
        }
        if (array_key_exists('foto_credito', $dados)) {
            $c = preg_replace('~^(?:fotos?|cr[ée]dito)\s*:\s*~iu', '', Texto::limpar((string) $dados['foto_credito'])) ?? '';
            $dados['foto_credito'] = mb_substr($c, 0, 120) ?: null;
        }
        if (isset($dados['foto_foco']) && !preg_match('/^\d{1,3}% \d{1,3}%$/', (string) $dados['foto_foco'])) {
            unset($dados['foto_foco']);
        }
        $mudouCard = isset($dados['titulo_card']) && $dados['titulo_card'] !== $v['titulo_card']
            || isset($dados['foto_foco']) && $dados['foto_foco'] !== $v['foto_foco'];
        if ($mudouCard && $v['status'] === 'aprovada') {
            $dados['card_feed'] = null;
            $dados['card_story'] = null;
        }
        $dados['atualizado_em'] = agora();
        Db::update('versoes', $dados, 'id = ?', [$versaoId]);
        self::verificarPauta((int) $v['pauta_id']);
        return self::obter($versaoId);
    }

    public static function conferirAviso(int $versaoId, string $codigo): void
    {
        $v = self::editavel($versaoId);
        $avisos = json_decode((string) $v['alertas'], true) ?: [];
        foreach ($avisos as &$a) {
            if ($a['codigo'] === $codigo && $a['tipo'] === 'aviso') {
                $a['conferido'] = true;
            }
        }
        Db::update('versoes', ['alertas' => json_encode($avisos, JSON_UNESCAPED_UNICODE)], 'id = ?', [$versaoId]);
    }

    /** Roda o verificador em todas as versões ativas da pauta (a repetição depende das irmãs). */
    public static function verificarPauta(int $pautaId): void
    {
        $pauta = Db::one('SELECT * FROM pautas WHERE id = ?', [$pautaId]);
        $versoes = Db::all("SELECT * FROM versoes WHERE pauta_id = ? AND status IN ('rascunho','aprovada','agendada')", [$pautaId]);
        if (!$pauta || !$versoes) {
            return;
        }
        $ficha = json_decode((string) $pauta['ficha'], true) ?: [];
        $referencia = $pauta['origem'] === 'ditada'
            ? (string) $pauta['instrucoes']
            : $pauta['titulo_original'] . "\n" . $pauta['resumo_original'] . "\n" . $pauta['texto_original'] . "\n" . json_encode($ficha, JSON_UNESCAPED_UNICODE);
        foreach (json_decode((string) $pauta['imagens'], true) ?: [] as $im) {
            $referencia .= "\n" . ($im['legenda'] ?? '');
        }
        $sensivel = !empty($ficha['sensivel']) || ($pauta['editoria_id'] && Db::val('SELECT sensivel FROM editorias WHERE id = ?', [(int) $pauta['editoria_id']]));
        $ignorar = array_merge(array_column(Db::all('SELECT nome, cidade FROM portais'), 'nome'), array_column(Db::all('SELECT DISTINCT cidade FROM portais'), 'cidade'), ['Nova Friburgo', 'Região Serrana', 'Rio de Janeiro']);

        $porPortal = [];
        foreach ($versoes as $v) {
            $porPortal[(int) $v['portal_id']] = $v;
        }
        $resultado = Verificador::verificar($porPortal, $referencia, (bool) $sensivel, array_filter($ignorar));
        foreach ($porPortal as $pid => $v) {
            $antigos = json_decode((string) $v['alertas'], true) ?: [];
            $novos = Verificador::mesclar($resultado[$pid] ?? [], $antigos);
            Db::update('versoes', ['alertas' => json_encode($novos, JSON_UNESCAPED_UNICODE)], 'id = ?', [(int) $v['id']]);
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Fotos                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Sem nenhuma foto da matéria (a página não tinha, ou o site bloqueou o download): busca fotos ilustrativas
     * no Pixabay, se estiver ligado, com as buscas em inglês da ficha e, por último, a editoria (menos nas sensíveis).
     */
    private static function fotoIlustrativaSeFaltar(array $pauta, array $ficha, int $versoes): void
    {
        $pautaId = (int) $pauta['id'];
        $imagens = json_decode((string) Db::val('SELECT imagens FROM pautas WHERE id = ?', [$pautaId]), true) ?: [];
        if (array_filter($imagens, fn($i) => !empty($i['local'])) || !\Fotos\Busca::automatica()) {
            return;
        }
        tempo_limite(120);
        $consultas = array_values((array) ($ficha['termos_banco_imagem'] ?? []));
        if (!$consultas) {
            // ficha antiga, sem as buscas em inglês
            $assunto = implode(', ', (array) ($ficha['termos_busca_imagem'] ?? [])) ?: (string) $pauta['titulo_original'];
            $t = \Ia\TermosDeFoto::paraBanco($assunto, $pautaId);
            $consultas = $t['idioma'] === 'en' ? $t['consultas'] : [];
        }
        $slug = (string) ($ficha['editoria_slug'] ?? '');
        $editoria = Jornalista::editorias()[$slug] ?? null;
        if (isset(\Ia\TermosDeFoto::EDITORIAS[$slug]) && empty($ficha['sensivel']) && empty($editoria['sensivel'])) {
            $consultas[] = \Ia\TermosDeFoto::EDITORIAS[$slug];
        }
        foreach (Fotos::ilustrativas($pautaId, $consultas, min(3, $versoes), microtime(true) + 25) as $item) {
            self::acrescentarFotoNaPauta($pautaId, $item);
        }
    }

    /** Rodízio das fotos da pauta entre as versões sem foto; com uma foto só, varia o enquadramento. */
    public static function distribuirFotos(int $pautaId, array $portalIds): void
    {
        $imagens = array_values(array_filter(json_decode((string) Db::val('SELECT imagens FROM pautas WHERE id = ?', [$pautaId]), true) ?: [], fn($i) => !empty($i['local'])));
        if (!$imagens || !$portalIds) {
            return;
        }
        $ordem = $portalIds;
        sort($ordem);
        foreach (array_values($ordem) as $i => $pid) {
            $v = Db::one('SELECT id, foto_local FROM versoes WHERE pauta_id = ? AND portal_id = ?', [$pautaId, (int) $pid]);
            if (!$v || !empty($v['foto_local'])) {
                // já tem foto (escolhida antes ou mantida ao reescrever): fica a do dono
                continue;
            }
            $foto = $imagens[$i % count($imagens)];
            $foco = count($imagens) === 1 ? self::FOCOS[$i % count(self::FOCOS)] : '50% 50%';
            Db::update('versoes', [
                'foto_local' => $foto['local'], 'foto_origem_url' => $foto['url'] ?? null,
                'foto_credito' => mb_substr((string) ($foto['credito'] ?? ''), 0, 255) ?: null,
                'foto_origem_tipo' => ($foto['origem'] ?? 'fonte') === 'busca' ? 'busca' : (($foto['origem'] ?? '') === 'upload' ? 'upload' : 'fonte'),
                'foto_foco' => $foco,
            ], 'id = ?', [(int) $v['id']]);
        }
    }

    /** Usa na versão uma foto que já está na pauta. */
    public static function usarFoto(int $versaoId, string $local): void
    {
        $v = self::editavel($versaoId);
        $imagens = json_decode((string) Db::val('SELECT imagens FROM pautas WHERE id = ?', [(int) $v['pauta_id']]), true) ?: [];
        foreach ($imagens as $im) {
            if (($im['local'] ?? null) === $local) {
                $tipo = in_array($im['origem'] ?? 'fonte', ['busca', 'upload'], true) ? $im['origem'] : 'fonte';
                $dados = ['foto_local' => $local, 'foto_origem_url' => $im['url'] ?? null, 'foto_origem_tipo' => $tipo, 'foto_foco' => '50% 50%',
                    'foto_credito' => mb_substr((string) ($im['credito'] ?? ''), 0, 255) ?: null, 'atualizado_em' => agora()];
                if ($v['status'] === 'aprovada') {
                    $dados += ['card_feed' => null, 'card_story' => null];
                }
                Db::update('versoes', $dados, 'id = ?', [$versaoId]);
                return;
            }
        }
        throw new RuntimeException('Essa foto não faz parte da pauta.');
    }

    /** Versões em que ainda dá para trocar a foto sem refazer cards já agendados. */
    private const SEM_AGENDA = ['rascunho', 'aprovada', 'erro'];

    /**
     * "Usar em todas": põe a mesma foto em todas as versões da pauta que ainda não foram agendadas.
     * @return array{trocadas:int, agendadas:int}
     */
    public static function usarFotoEmTodas(int $pautaId, string $local): array
    {
        $trocadas = 0;
        $agendadas = 0;
        foreach (Db::all('SELECT id, status FROM versoes WHERE pauta_id = ?', [$pautaId]) as $v) {
            if (in_array($v['status'], self::SEM_AGENDA, true)) {
                self::usarFoto((int) $v['id'], $local);
                $trocadas++;
            } elseif ($v['status'] === 'agendada') {
                $agendadas++;
            }
        }
        return ['trocadas' => $trocadas, 'agendadas' => $agendadas];
    }

    /**
     * Tira uma foto da lista da pauta. As versões não agendadas que usavam essa foto passam para a primeira foto
     * que sobrar (ou ficam sem foto). Recusa se uma versão agendada ou publicada usa a foto: o card dela já existe.
     * O arquivo só é apagado quando nenhuma versão aponta para ele.
     * @return int versões que trocaram de foto
     */
    public static function removerFotoDaPauta(int $pautaId, string $local): int
    {
        $imagens = json_decode((string) Db::val('SELECT imagens FROM pautas WHERE id = ?', [$pautaId]), true) ?: [];
        $restantes = array_values(array_filter($imagens, fn($i) => ($i['local'] ?? null) !== $local));
        if (count($restantes) === count($imagens)) {
            throw new RuntimeException('Essa foto não faz parte da pauta.');
        }
        $usando = Db::all('SELECT id, status FROM versoes WHERE pauta_id = ? AND foto_local = ?', [$pautaId, $local]);
        foreach ($usando as $v) {
            if (!in_array($v['status'], self::SEM_AGENDA, true) && $v['status'] !== 'descartada') {
                throw new RuntimeException('Uma versão já agendada ou publicada usa esta foto. Troque a foto dessa versão antes de remover.');
            }
        }
        $substituta = null;
        foreach ($restantes as $r) {
            if (!empty($r['local'])) {
                $substituta = $r;
                break;
            }
        }
        $trocadas = 0;
        Db::transacao(function () use ($pautaId, $restantes, $usando, $substituta, &$trocadas) {
            Db::update('pautas', ['imagens' => $restantes ? json_encode($restantes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, 'atualizado_em' => agora()], 'id = ?', [$pautaId]);
            foreach ($usando as $v) {
                if ($v['status'] === 'descartada') {
                    continue;
                }
                if ($substituta) {
                    self::usarFoto((int) $v['id'], $substituta['local']);
                } else {
                    Db::update('versoes', ['foto_local' => null, 'foto_origem_url' => null, 'foto_origem_tipo' => null, 'foto_credito' => null,
                        'card_feed' => null, 'card_story' => null, 'atualizado_em' => agora()], 'id = ?', [(int) $v['id']]);
                }
                $trocadas++;
            }
        });
        if (!Db::val('SELECT 1 FROM versoes WHERE foto_local = ?', [$local])) {
            $arq = PASTA_UPLOADS . '/' . $local;
            if (str_starts_with($local, 'pautas/' . $pautaId . '/') && is_file($arq)) {
                @unlink($arq);
            }
        }
        registrar_log('info', 'mesa', 'Pauta ' . $pautaId . ': foto removida (' . $local . ').');
        return $trocadas;
    }

    /** Acrescenta uma foto à lista da pauta (busca ou envio) e devolve o item. */
    public static function acrescentarFotoNaPauta(int $pautaId, array $item): array
    {
        $imagens = json_decode((string) Db::val('SELECT imagens FROM pautas WHERE id = ?', [$pautaId]), true) ?: [];
        $imagens[] = $item;
        Db::update('pautas', ['imagens' => json_encode($imagens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'atualizado_em' => agora()], 'id = ?', [$pautaId]);
        return $item;
    }

    /** Dados de uma versão para a Mesa (cards, gaveta e bloqueios). */
    public static function paraTela(array $v): array
    {
        $horario = $v['status'] === 'agendada' || $v['status'] === 'publicada' || $v['status'] === 'parcial'
            ? Db::val("SELECT MIN(agendada_para) FROM publicacoes WHERE versao_id = ? AND status <> 'cancelado'", [(int) $v['id']])
            : null;
        return [
            'id' => (int) $v['id'], 'portal_id' => (int) $v['portal_id'], 'status' => $v['status'],
            'titulo_card' => $v['titulo_card'], 'legenda' => $v['legenda'], 'primeiro_comentario' => (string) $v['primeiro_comentario'],
            'titulo_site' => $v['titulo_site'], 'corpo_site' => $v['corpo_site'], 'tom_usado' => $v['tom_usado'],
            'foto' => $v['foto_local'] ? url_upload($v['foto_local']) : null, 'foto_local' => $v['foto_local'],
            'foto_origem_tipo' => $v['foto_origem_tipo'], 'foto_origem_url' => $v['foto_origem_url'], 'foto_foco' => $v['foto_foco'],
            'foto_credito' => $v['foto_credito'] ?? null,
            'alertas' => json_decode((string) $v['alertas'], true) ?: [],
            'bloqueios' => self::bloqueios([$v])[(int) $v['id']] ?? [],
            'horario' => $horario,
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  Bloqueios e estados                                                */
    /* ------------------------------------------------------------------ */

    /**
     * Motivos que impedem aprovar cada versão (docs/03, seção 4). O título que não cabe no card é conferido no navegador.
     * @return array<int,string[]> versao_id => motivos
     */
    public static function bloqueios(array $versoes): array
    {
        $simularMeta = !empty(config('simular')['meta']);
        $saida = [];
        foreach ($versoes as $v) {
            $m = [];
            $avisos = json_decode((string) $v['alertas'], true) ?: [];
            $faltaConfirmar = count(array_filter($avisos, fn($a) => $a['tipo'] === 'bloqueio'));
            $semConferir = count(array_filter($avisos, fn($a) => $a['tipo'] === 'aviso' && empty($a['conferido'])));
            if ($faltaConfirmar) {
                $m[] = $faltaConfirmar === 1 ? 'Falta confirmar 1 dado' : "Falta confirmar $faltaConfirmar dados";
            }
            if ($semConferir) {
                $m[] = $semConferir === 1 ? 'Falta conferir 1 alerta' : "Falta conferir $semConferir alertas";
            }
            if (empty($v['foto_local'])) {
                $m[] = 'Sem foto';
            }
            if (!$simularMeta) {
                $con = Db::val('SELECT conexao_status FROM portais WHERE id = ?', [(int) $v['portal_id']]);
                if ($con !== 'ok') {
                    $m[] = 'Portal sem conexão com Instagram e Facebook';
                }
            }
            $saida[(int) $v['id']] = $m;
        }
        return $saida;
    }

    /** nova/em_revisao/aprovada/publicada conforme as versões. Não mexe em pautas descartadas. */
    public static function atualizarStatusPauta(int $pautaId): void
    {
        $status = Db::val('SELECT status FROM pautas WHERE id = ?', [$pautaId]);
        if ($status === null || $status === 'descartada') {
            return;
        }
        $contagem = [];
        foreach (Db::all('SELECT status, COUNT(*) AS n FROM versoes WHERE pauta_id = ? GROUP BY status', [$pautaId]) as $l) {
            $contagem[$l['status']] = (int) $l['n'];
        }
        $pendentes = ($contagem['rascunho'] ?? 0) + ($contagem['aprovada'] ?? 0);
        $agendadas = $contagem['agendada'] ?? 0;
        $publicadas = ($contagem['publicada'] ?? 0) + ($contagem['parcial'] ?? 0);
        $comErro = $contagem['erro'] ?? 0;
        $novo = match (true) {
            $pendentes > 0 => 'em_revisao',
            $agendadas > 0 || $comErro > 0 => 'aprovada', // com erro de publicação: fica em Agendadas, para "Tentar de novo"

            $publicadas > 0 => 'publicada',
            default => 'nova',
        };
        Db::update('pautas', ['status' => $novo, 'atualizado_em' => agora()], 'id = ?', [$pautaId]);
    }
}
