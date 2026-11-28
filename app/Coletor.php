<?php
declare(strict_types=1);

/**
 * Coleta de notícias das fontes (docs/07-fontes-e-coleta.md, seção Coleta).
 * Chamado por cron/coletar.php e pelo botão "Coletar agora".
 *
 * Limites: até 8 fontes e 10 pautas novas por execução, 5 itens na primeira coleta de uma fonte,
 * itens com mais de 48 horas são ignorados.
 */
final class Coletor
{
    public const MAX_FONTES = 8;
    public const MAX_PAUTAS = 10;
    public const ITENS_PRIMEIRA_COLETA = 5;
    public const IDADE_MAXIMA_HORAS = 48;
    public const ERROS_PARA_ALERTA = 5;
    public const TENTATIVAS_POR_MATERIA = 3;

    /**
     * @param int|null $fonteId  só esta fonte, ignorando intervalo (botão "Coletar agora")
     * @return array{fontes:int,pautas:int,ignoradas:int,erros:int,detalhes:array<int,array>}
     */
    public static function executar(?float $prazo = null, ?int $fonteId = null): array
    {
        $prazo ??= Cron::prazo();
        $resumo = ['fontes' => 0, 'pautas' => 0, 'ignoradas' => 0, 'erros' => 0, 'detalhes' => []];

        if ($fonteId !== null) {
            $f = Fontes::obter($fonteId);
            $fontes = $f ? [$f] : [];
        } else {
            $fontes = self::selecionarFontes();
        }

        $restantes = self::MAX_PAUTAS;
        foreach ($fontes as $fonte) {
            if (microtime(true) > $prazo - 3 || $restantes <= 0) {
                break;
            }
            $r = self::coletarFonte($fonte, $prazo, $restantes);
            $restantes -= $r['novas'];
            $resumo['fontes']++;
            $resumo['pautas'] += $r['novas'];
            $resumo['ignoradas'] += $r['ignoradas'];
            $resumo['erros'] += $r['erro'] !== null ? 1 : 0;
            $resumo['detalhes'][] = ['fonte' => $fonte['nome']] + $r;
        }
        return $resumo;
    }

    /**
     * Fontes ativas com pelo menos um portal ativo ligado, já vencidas pelo intervalo,
     * das mais atrasadas para as mais recentes (as que nunca coletaram vão primeiro).
     * @return array<int,array>
     */
    public static function selecionarFontes(): array
    {
        $candidatas = Db::all(
            'SELECT f.* FROM fontes f
             WHERE f.ativo = 1
               AND EXISTS (SELECT 1 FROM portal_fonte pf JOIN portais p ON p.id = pf.portal_id
                           WHERE pf.fonte_id = f.id AND p.ativo = 1 AND p.arquivado_em IS NULL)
             ORDER BY (f.ultima_coleta IS NULL) DESC, f.ultima_coleta ASC'
        );
        $agora = time();
        $vencidas = array_filter($candidatas, function ($f) use ($agora) {
            $intervalo = max(Fontes::INTERVALO_MINIMO, (int) $f['intervalo_min']) * 60;
            return $f['ultima_coleta'] === null || strtotime((string) $f['ultima_coleta']) <= $agora - $intervalo;
        });
        return array_slice(array_values($vencidas), 0, self::MAX_FONTES);
    }

    /**
     * Coleta uma fonte. Nunca lança erro: o resultado vai no retorno e no cadastro da fonte.
     * @return array{novas:int,ignoradas:int,erro:?string,pendentes:int}
     */
    public static function coletarFonte(array $fonte, float $prazo, int $limitePautas = self::MAX_PAUTAS): array
    {
        $r = ['novas' => 0, 'ignoradas' => 0, 'erro' => null, 'pendentes' => 0];
        $fonteId = (int) $fonte['id'];
        $primeiraColeta = $fonte['ultimo_sucesso'] === null;

        try {
            $itens = Fontes::buscarItens($fonte, (int) max(5, min(Http::TIMEOUT, $prazo - microtime(true) - 1)));
        } catch (Throwable $e) {
            self::registrarErro($fonte, $e instanceof RuntimeException ? $e->getMessage() : 'Erro inesperado: ' . $e->getMessage());
            $r['erro'] = $e->getMessage();
            return $r;
        }

        // 1) filtros baratos: já vista, antiga, bloqueada
        $limiteIdade = time() - self::IDADE_MAXIMA_HORAS * 3600;
        $bloqueio = Texto::termos($fonte['palavras_bloqueio']);
        $novos = [];
        foreach ($itens as $item) {
            if (Pautas::existePorUrl($item['url'])) {
                continue;
            }
            if ($item['data'] !== null && strtotime($item['data']) < $limiteIdade) {
                continue; // fica de fora a cada coleta, sem gravar nada
            }
            if ($bloqueio && Texto::contemAlgum($item['titulo'], $bloqueio)) {
                Pautas::marcarComoVista($fonteId, $item['url'], $item['titulo'], 'Bloqueada por palavra do filtro da fonte.');
                $r['ignoradas']++;
                continue;
            }
            $novos[] = $item;
        }

        // 2) primeira coleta: só os mais recentes, o resto vira "visto" para nunca inundar a Mesa depois
        if ($primeiraColeta && count($novos) > self::ITENS_PRIMEIRA_COLETA) {
            foreach (array_slice($novos, self::ITENS_PRIMEIRA_COLETA) as $item) {
                Pautas::marcarComoVista($fonteId, $item['url'], $item['titulo'], 'Ignorada na primeira coleta da fonte.');
                $r['ignoradas']++;
            }
            $novos = array_slice($novos, 0, self::ITENS_PRIMEIRA_COLETA);
        }

        // 3) abre cada matéria
        $tentadas = 0;
        $falhas = 0;
        $ultimaFalha = '';
        foreach ($novos as $i => $item) {
            if ($r['novas'] >= $limitePautas || microtime(true) > $prazo - 3) {
                $r['pendentes'] = count($novos) - $i;
                break;
            }
            $tentadas++;
            try {
                $res = self::processarItem($fonte, $item, $prazo);
            } catch (Throwable $e) {
                $res = ['status' => 'falha', 'mensagem' => $e->getMessage()];
                registrar_log('erro', 'coleta', 'Erro ao processar ' . $item['url'] . ': ' . $e->getMessage());
            }
            if ($res['status'] === 'criada') {
                $r['novas']++;
            } elseif ($res['status'] === 'ignorada') {
                $r['ignoradas']++;
            } else {
                $falhas++;
                $ultimaFalha = (string) $res['mensagem'];
                self::contarFalha($fonteId, $item, $ultimaFalha);
            }
        }

        // 4) resultado da fonte
        if ($tentadas > 0 && $falhas === $tentadas) {
            $msg = 'Li a lista, mas não consegui abrir as matérias: ' . $ultimaFalha;
            self::registrarErro($fonte, $msg);
            $r['erro'] = $msg;
        } else {
            self::registrarSucesso($fonte);
        }
        return $r;
    }

    /**
     * @return array{status:string,mensagem?:string} status: criada | ignorada | falha
     */
    private static function processarItem(array $fonte, array $item, float $prazo): array
    {
        $fonteId = (int) $fonte['id'];
        $urlItem = $item['url'];
        $timeout = (int) max(4, min(Http::TIMEOUT, $prazo - microtime(true) - 1));

        $m = null;
        $erroPagina = '';
        $urlFinal = $urlItem;
        try {
            $resp = Http::buscar($urlItem, ['timeout' => $timeout]);
            $m = Extrator::materia($resp['corpo'], $resp['url'], $resp['tipo']);
            $urlFinal = $resp['url'];
        } catch (RuntimeException $e) {
            $erroPagina = $e->getMessage();
        }

        // título: no RSS vale o do feed (já vem limpo); em página, vale o da matéria
        $tituloLista = $item['titulo'];
        $tituloPagina = $m['titulo'] ?? '';
        $titulo = ($fonte['tipo'] === 'rss' && mb_strlen($tituloLista) >= 10) || $tituloPagina === '' ? $tituloLista : $tituloPagina;

        $texto = $m['texto'] ?? '';
        if (mb_strlen($texto) < 80 && mb_strlen($item['texto']) >= 80) {
            $texto = $item['texto'];            // conteúdo completo do feed
        }
        if (mb_strlen($texto) < 80 && mb_strlen($item['resumo']) >= 80) {
            $texto = $item['resumo'];
        }
        if (mb_strlen($texto) < 80) {
            return ['status' => 'falha', 'mensagem' => $erroPagina !== '' ? $erroPagina : 'A matéria veio sem texto suficiente.'];
        }

        $data = $m['data'] ?? $item['data'];
        if ($data !== null && strtotime($data) < time() - self::IDADE_MAXIMA_HORAS * 3600) {
            Pautas::marcarComoVista($fonteId, $urlItem, $titulo, 'Matéria com mais de 48 horas.');
            return ['status' => 'ignorada'];
        }

        // mesma matéria sob outro endereço (redirecionamento ou canonical)
        foreach (array_filter([$urlFinal, $m['canonica'] ?? null]) as $outra) {
            if (Url::hash($outra) !== Url::hash($urlItem) && Pautas::existePorUrl($outra)) {
                Pautas::marcarComoVista($fonteId, $urlItem, $titulo, 'Repetida: já coletada por outro endereço.');
                return ['status' => 'ignorada'];
            }
        }

        $dados = [
            'titulo' => $titulo, 'resumo' => $m['resumo'] ?? $item['resumo'], 'texto' => $texto, 'data' => $data,
        ];
        $parecida = Pautas::buscarParecida(Texto::tituloNormalizado($titulo));
        try {
            $pautaId = Pautas::criarDeFonte($fonte, $urlItem, $dados + ['imagens' => []], $parecida);
        } catch (PDOException $e) {
            // outra execução criou a mesma pauta no mesmo instante (índice único)
            return ['status' => 'ignorada'];
        }

        // fotos: da matéria e do feed, sem repetir
        $candidatas = array_merge($m['imagens'] ?? [], $item['imagens']);
        $vistas = [];
        $candidatas = array_values(array_filter($candidatas, function ($c) use (&$vistas) {
            $k = Url::normalizar($c['url']);
            return isset($vistas[$k]) ? false : ($vistas[$k] = true);
        }));
        $imagens = [];
        if ($candidatas) {
            $imagens = Fotos::baixarDaPauta($pautaId, $candidatas, $urlFinal, $prazo);
            Db::update('pautas', ['imagens' => $imagens ? json_encode($imagens, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null], 'id = ?', [$pautaId]);
        }
        registrar_log('info', 'coleta', 'Pauta ' . $pautaId . ' criada: ' . mb_substr($titulo, 0, 120) . ' (' . count($imagens) . ' foto(s))');
        return ['status' => 'criada'];
    }

    /* ------------------------------------------------------------------ */
    /*  Estado da fonte                                                    */
    /* ------------------------------------------------------------------ */

    private static function registrarSucesso(array $fonte): void
    {
        $agora = agora();
        Db::update('fontes', ['ultima_coleta' => $agora, 'ultimo_sucesso' => $agora, 'erros_seguidos' => 0, 'ultimo_erro' => null], 'id = ?', [(int) $fonte['id']]);
        Alertas::fechar('fonte:' . (int) $fonte['id']);
    }

    private static function registrarErro(array $fonte, string $mensagem): void
    {
        $id = (int) $fonte['id'];
        Db::exec(
            'UPDATE fontes SET ultima_coleta = ?, erros_seguidos = erros_seguidos + 1, ultimo_erro = ? WHERE id = ?',
            [agora(), mb_substr($mensagem, 0, 500), $id]
        );
        registrar_log('aviso', 'coleta', 'Fonte "' . $fonte['nome'] . '": ' . $mensagem);
        $erros = (int) Db::val('SELECT erros_seguidos FROM fontes WHERE id = ?', [$id]);
        if ($erros >= self::ERROS_PARA_ALERTA) {
            Alertas::abrir('fonte:' . $id, 'fonte', 'A fonte "' . $fonte['nome'] . '" falhou ' . $erros . ' vezes seguidas. Último erro: ' . $mensagem);
        }
    }

    /**
     * Uma matéria que falha várias vezes seguidas deixa de ser tentada (vira "vista"),
     * para não gastar requisições com um link quebrado a cada coleta.
     */
    private static function contarFalha(int $fonteId, array $item, string $mensagem): void
    {
        $arq = PASTA_STORAGE . '/cache/falhas-coleta.json';
        $dados = is_file($arq) ? (json_decode((string) file_get_contents($arq), true) ?: []) : [];
        $h = Url::hash($item['url']);
        $dados[$h] = ($dados[$h] ?? 0) + 1;
        if ($dados[$h] >= self::TENTATIVAS_POR_MATERIA) {
            Pautas::marcarComoVista($fonteId, $item['url'], $item['titulo'], 'Não consegui abrir a matéria: ' . $mensagem);
            registrar_log('aviso', 'coleta', 'Matéria abandonada depois de ' . $dados[$h] . ' tentativas: ' . $item['url'] . ' (' . $mensagem . ')');
            unset($dados[$h]);
        }
        if (count($dados) > 500) {
            $dados = array_slice($dados, -300, null, true);
        }
        if (!is_dir(dirname($arq))) {
            @mkdir(dirname($arq), 0755, true);
        }
        @file_put_contents($arq, json_encode($dados), LOCK_EX);
    }
}
