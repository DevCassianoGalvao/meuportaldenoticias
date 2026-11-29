<?php
declare(strict_types=1);

/**
 * Mesa: fila de pautas e pauta aberta com a folha de contato (docs/08-painel-e-design.md, tela 2).
 * Ações rápidas vão por painel/api/pauta.php (assets/js/mesa.js). Aqui só "Escrever pauta" e "Colar link".
 */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (post('acao') === 'escrever') {
            // Só um endereço de site no lugar do texto: lê a matéria, como no "Colar link".
            if (preg_match('~^(https?://|www\.)\S+$~i', trim(post('texto')))) {
                tempo_limite(90);
                $r = Pautas::criarDeLink(trim(post('texto')));
                flash('atencao', 'Você colou um endereço, então abri a matéria pelo "Colar link".' . ($r['nova'] && $r['fotos'] === 0 ? ' Ela veio sem foto: envie uma do computador.' : ' Marque os portais e gere as versões.'));
                redirecionar(rota('mesa', ['pauta' => $r['id']]));
            }
            $id = Pautas::criarDitada(
                post('texto'), post('modo'), post_int('editoria_id', 0, 65535, 0) ?: null,
                array_map('intval', (array) ($_POST['portais'] ?? [])), post('tom') ?: null, post_bool('urgente') === 1
            );
            flash('ok', 'Pauta criada. Confira os portais e clique em "Gerar versões".');
            redirecionar(rota('mesa', ['pauta' => $id]));
        }
        if (post('acao') === 'colar_link') {
            tempo_limite(90);
            $r = Pautas::criarDeLink(post('url'));
            if (!$r['nova']) {
                flash('atencao', 'Esse endereço já virou pauta. Abri a pauta que existe.');
            } elseif ($r['fotos'] > 0) {
                flash('ok', 'Matéria lida, com ' . $r['fotos'] . ($r['fotos'] === 1 ? ' foto' : ' fotos') . '. Marque os portais e gere as versões.');
            } elseif ($r['candidatas'] > 0) {
                flash('atencao', 'Matéria lida, mas não consegui usar a foto dela (o site bloqueou o download ou a imagem é pequena demais). Envie uma foto do computador.');
            } else {
                flash('atencao', 'Matéria lida, mas a página não tem foto que eu consiga usar. Envie uma foto do computador.');
            }
            redirecionar(rota('mesa', ['pauta' => $r['id']]));
        }
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
    }
    redirecionar(rota('mesa'));
}

/* ---------- Fila ---------- */

$abas = ['novas' => ['Novas', ['nova', 'gerando']], 'revisao' => ['Em revisão', ['em_revisao']], 'agendadas' => ['Agendadas', ['aprovada']], 'erro' => ['Com erro', ['erro']]];
$aba = isset($abas[$_GET['aba'] ?? '']) ? $_GET['aba'] : 'novas';
$filtroEditoria = (int) ($_GET['editoria'] ?? 0);
$filtroFonte = (int) ($_GET['fonte'] ?? 0);
$pautaId = (int) ($_GET['pauta'] ?? 0);

$contagem = [];
foreach ($abas as $k => [, $st]) {
    $contagem[$k] = (int) Db::val('SELECT COUNT(*) FROM pautas WHERE status IN (' . implode(',', array_fill(0, count($st), '?')) . ')', $st);
}
$cond = 'pa.status IN (' . implode(',', array_fill(0, count($abas[$aba][1]), '?')) . ')';
$params = $abas[$aba][1];
if ($filtroEditoria) {
    $cond .= ' AND pa.editoria_id = ?';
    $params[] = $filtroEditoria;
}
if ($filtroFonte) {
    $cond .= ' AND pa.fonte_id = ?';
    $params[] = $filtroFonte;
}
$fila = Db::all(
    "SELECT pa.id, pa.titulo_original, pa.origem, pa.status, pa.urgente, pa.parecida_com, pa.criado_em, pa.ficha,
            f.nome AS fonte_nome, e.nome AS editoria_nome, e.sensivel
     FROM pautas pa LEFT JOIN fontes f ON f.id = pa.fonte_id LEFT JOIN editorias e ON e.id = pa.editoria_id
     WHERE $cond ORDER BY pa.urgente DESC, pa.criado_em DESC LIMIT 150",
    $params
);
$idsFila = array_map(fn($l) => (int) $l['id'], $fila);

$editorias = Db::all('SELECT id, nome, slug, sensivel FROM editorias WHERE ativo = 1 ORDER BY ordem, nome');
$fontesFiltro = Db::all('SELECT id, nome FROM fontes ORDER BY nome');
$portaisAtivos = Portais::listar();

$origemTexto = fn(array $p) => match ($p['origem']) {
    'ditada' => 'Escrita por você',
    'link' => 'Link colado',
    default => (string) ($p['fonte_nome'] ?? 'Fonte removida'),
};
$urlFila = fn(array $extra = []) => rota('mesa', array_filter(['aba' => $aba, 'editoria' => $filtroEditoria ?: null, 'fonte' => $filtroFonte ?: null] + $extra));

/* ---------- Pauta aberta ---------- */

$pauta = $pautaId ? Db::one('SELECT pa.*, f.nome AS fonte_nome FROM pautas pa LEFT JOIN fontes f ON f.id = pa.fonte_id WHERE pa.id = ?', [$pautaId]) : null;
if ($pautaId && !$pauta) {
    flash('erro', 'Essa pauta não existe mais.');
    redirecionar($urlFila());
}

$dadosTela = null;
if ($pauta) {
    $ficha = json_decode((string) $pauta['ficha'], true) ?: null;
    $fotos = array_values(array_filter(json_decode((string) $pauta['imagens'], true) ?: [], fn($i) => !empty($i['local'])));
    $versoes = Versoes::daPauta((int) $pauta['id']);
    $marcados = array_map('intval', json_decode((string) $pauta['portais_marcados'], true) ?: []);
    $comVersao = array_map(fn($v) => (int) $v['portal_id'], $versoes);
    $editoriaPauta = $pauta['editoria_id'] ? Db::one('SELECT * FROM editorias WHERE id = ?', [(int) $pauta['editoria_id']]) : null;
    $parecida = $pauta['parecida_com'] ? Db::one('SELECT pa.id, pa.titulo_original, f.nome AS fonte_nome, pa.origem FROM pautas pa LEFT JOIN fontes f ON f.id = pa.fonte_id WHERE pa.id = ?', [(int) $pauta['parecida_com']]) : null;
    $ligacoes = [];
    if ($pauta['fonte_id']) {
        foreach (Db::all('SELECT portal_id, palavras_exigidas FROM portal_fonte WHERE fonte_id = ?', [(int) $pauta['fonte_id']]) as $l) {
            $ligacoes[(int) $l['portal_id']] = $l['palavras_exigidas'];
        }
    }
    $gerando = $pauta['status'] === 'gerando' && strtotime((string) $pauta['atualizado_em']) > time() - 300;

    $portaisPorId = [];
    foreach ($portaisAtivos as $p) {
        $portaisPorId[(int) $p['id']] = $p;
    }
    $versoesTela = [];
    foreach ($versoes as $v) {
        $p = $portaisPorId[(int) $v['portal_id']] ?? Portais::obter((int) $v['portal_id']);
        $versoesTela[] = Versoes::paraTela($v) + [
            'portal_nome' => $p['nome'], 'visual' => Cards::visualDoPortal($p), 'tem_site' => (bool) $p['tem_site'],
            'postar_story' => (bool) $p['postar_ig_story'], 'postar_feed' => (bool) ($p['postar_ig_feed'] || $p['postar_fb']),
        ];
    }
    $dadosTela = [
        'pauta' => ['id' => (int) $pauta['id'], 'urgente' => (bool) $pauta['urgente'], 'editoria' => $editoriaPauta['nome'] ?? 'Cidade', 'status' => $pauta['status']],
        'versoes' => $versoesTela,
        'fotos' => array_map(fn($f) => ['local' => $f['local'], 'url' => url_upload($f['local']), 'origem' => $f['origem'] ?? 'fonte', 'legenda' => $f['legenda'] ?? '', 'credito' => $f['credito'] ?? ($f['url'] ? Url::host((string) $f['url']) : '')], $fotos),
        'termos' => implode(', ', $ficha['termos_busca_imagem'] ?? []) ?: mb_substr((string) $pauta['titulo_original'], 0, 80),
        'tons' => Portais::TONS,
        'api' => url('api/pauta.php'), 'apiCard' => url('api/enviar-card.php'), 'apiMiniatura' => url('api/miniatura.php'),
        'csrf' => csrf_token(), 'urlFila' => $urlFila(), 'urlAgenda' => rota('agenda'),
    ];
}

$simuladoIa = !empty(config('simular')['ia']);
$titulo_pagina = $pauta ? mb_substr((string) $pauta['titulo_original'], 0, 60) : 'Mesa';
$estilos_extras = ['assets/css/cards-fontes.css', 'assets/templates/base.css', ...array_map(fn($t) => "assets/templates/$t.css", array_keys(Cards::TEMPLATES)), 'assets/css/mesa.css'];
$scripts_extras = ['assets/vendor/html-to-image/html-to-image.js', 'assets/js/cards.js', 'assets/js/mesa.js'];
$statusVersao = ['rascunho' => ['Rascunho', ''], 'aprovada' => ['Aprovada', 'lapis'], 'agendada' => ['Agendada', 'lapis'], 'publicada' => ['Publicada', 'ok'], 'parcial' => ['Publicada em parte', 'atencao'], 'erro' => ['Com erro', 'erro']];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Mesa</h1>
        <p><?= $contagem['novas'] + $contagem['revisao'] ?> pauta<?= $contagem['novas'] + $contagem['revisao'] === 1 ? '' : 's' ?> esperando você.</p>
    </div>
    <div class="cabecalho__acoes">
        <button class="botao" type="button" data-abrir="dlg-link">Colar link</button>
        <button class="botao botao--primario" type="button" data-abrir="dlg-escrever">Escrever pauta</button>
    </div>
</header>

<?php if ($simuladoIa): ?>
    <p class="aviso aviso--atencao">A IA está em modo simulado: os textos são de teste e não devem ser publicados. Desligue em config.php.</p>
<?php endif; ?>

<div class="mesa<?= $pauta ? ' mesa--com-pauta' : '' ?>">
    <!-- Fila -->
    <section class="fila painel" aria-label="Fila de pautas">
        <nav class="fila__abas" aria-label="Situação das pautas">
            <?php foreach ($abas as $k => [$rotulo]): ?>
                <a class="fila__aba<?= $k === $aba ? ' fila__aba--ativa' : '' ?>" href="<?= e(rota('mesa', ['aba' => $k])) ?>"<?= $k === $aba ? ' aria-current="page"' : '' ?>>
                    <?= e($rotulo) ?><?php if ($contagem[$k]): ?> <span class="fila__contagem"><?= $contagem[$k] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <form class="fila__filtros" method="get">
            <input type="hidden" name="p" value="mesa"><input type="hidden" name="aba" value="<?= e($aba) ?>">
            <label class="so-leitor" for="f-editoria">Editoria</label>
            <select id="f-editoria" name="editoria" data-enviar-ao-mudar>
                <option value="">Todas as editorias</option>
                <?php foreach ($editorias as $ed): ?><option value="<?= (int) $ed['id'] ?>"<?= escolhido($filtroEditoria, (int) $ed['id']) ?>><?= e($ed['nome']) ?></option><?php endforeach; ?>
            </select>
            <label class="so-leitor" for="f-fonte">Fonte</label>
            <select id="f-fonte" name="fonte" data-enviar-ao-mudar>
                <option value="">Todas as fontes</option>
                <?php foreach ($fontesFiltro as $f): ?><option value="<?= (int) $f['id'] ?>"<?= escolhido($filtroFonte, (int) $f['id']) ?>><?= e($f['nome']) ?></option><?php endforeach; ?>
            </select>
            <noscript><button class="botao botao--pequeno" type="submit">Filtrar</button></noscript>
        </form>

        <?php if (!$fila): ?>
            <div class="vazio vazio--fila">
                <?php if ($aba === 'novas'): ?>
                    <h2>Nenhuma pauta nova</h2>
                    <?php $ultima = cfg('cron_ultimo_coletar'); ?>
                    <p><?= $ultima ? 'A última coleta foi ' . e(tempo_relativo($ultima)) . '. ' : '' ?>Escreva uma pauta ou cole o link de uma matéria.</p>
                <?php elseif ($aba === 'revisao'): ?>
                    <h2>Nada em revisão</h2><p>As pautas com versões geradas e ainda não aprovadas aparecem aqui.</p>
                <?php elseif ($aba === 'agendadas'): ?>
                    <h2>Nada agendado</h2><p>Depois de aprovar, a pauta fica aqui até tudo sair. Os horários estão na Agenda.</p>
                <?php else: ?>
                    <h2>Nenhuma pauta com erro</h2><p>Se a IA falhar ao gerar as versões, a pauta aparece aqui com o motivo.</p>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <ol class="fila__lista">
            <?php foreach ($fila as $item):
                $fichaItem = json_decode((string) $item['ficha'], true) ?: [];
                $sens = (int) $item['sensivel'] || !empty($fichaItem['sensivel']); ?>
                <li>
                    <a class="fila__item<?= (int) $item['id'] === $pautaId ? ' fila__item--aberta' : '' ?>" href="<?= e($urlFila(['pauta' => $item['id']])) ?>"<?= (int) $item['id'] === $pautaId ? ' aria-current="true"' : '' ?> data-fila-item>
                        <span class="fila__titulo"><?= e($item['titulo_original']) ?></span>
                        <span class="fila__meta"><?= e($origemTexto($item)) ?>, <?= e(tempo_relativo($item['criado_em'])) ?><?= $item['editoria_nome'] ? ', ' . e($item['editoria_nome']) : '' ?></span>
                        <?php if ($item['urgente'] || $item['parecida_com'] || $sens || $item['status'] === 'gerando'): ?>
                            <span class="chips">
                                <?= $item['urgente'] ? etiqueta('Urgente', 'erro') : '' ?>
                                <?= $item['status'] === 'gerando' ? etiqueta('Gerando', 'lapis') : '' ?>
                                <?= $item['parecida_com'] ? etiqueta('Parece repetida', 'atencao') : '' ?>
                                <?= $sens ? etiqueta('Sensível', 'atencao') : '' ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <!-- Pauta aberta -->
    <section class="pauta painel" aria-label="Pauta aberta">
    <?php if (!$pauta): ?>
        <div class="vazio">
            <h2>Escolha uma pauta na fila</h2>
            <p>Ou escreva uma pauta agora: você dá o texto ou a ideia, e a IA escreve as versões de cada portal.</p>
            <button class="botao botao--primario" type="button" data-abrir="dlg-escrever">Escrever pauta</button>
        </div>
    <?php else: ?>
        <a class="pauta__voltar" href="<?= e($urlFila()) ?>">Voltar para a fila</a>
        <header class="pauta__cabeca">
            <h2 class="pauta__titulo"><?= e($pauta['titulo_original']) ?></h2>
            <p class="pauta__meta">
                <?= e($origemTexto($pauta)) ?>, <?= e(tempo_relativo($pauta['criado_em'])) ?><?= $editoriaPauta ? ', ' . e($editoriaPauta['nome']) : '' ?>
                <?php if ($pauta['url']): ?><br><a href="<?= e($pauta['url']) ?>" target="_blank" rel="noopener noreferrer">Abrir o original</a><?php endif; ?>
            </p>
            <div class="chips">
                <?= ($editoriaPauta['sensivel'] ?? 0) || !empty($ficha['sensivel']) ? etiqueta('Sensível' . (!empty($ficha['motivo_sensivel']) ? ': ' . $ficha['motivo_sensivel'] : ''), 'atencao') : '' ?>
                <?= $pauta['origem'] === 'ditada' ? etiqueta($pauta['modo_ditado'] === 'desenvolver' ? 'Ditada: desenvolver' : 'Ditada: fiel', 'lapis') : '' ?>
            </div>
            <?php if (!in_array($pauta['status'], ['publicada', 'descartada'], true)): ?>
                <label class="opcao pauta__urgente">
                    <input type="checkbox" data-tarja-urgente<?= marcado($pauta['urgente']) ?>>
                    <span class="opcao__texto">Tarja "Urgente" no card <span class="ajuda" data-tarja-status role="status"></span></span>
                </label>
            <?php endif; ?>
        </header>

        <?php if ($pauta['erro'] && in_array($pauta['status'], ['erro', 'em_revisao', 'nova'], true)): ?>
            <p class="aviso aviso--erro">Não consegui gerar as versões: <?= e($pauta['erro']) ?></p>
        <?php endif; ?>
        <?php if ($parecida): ?>
            <p class="aviso aviso--atencao">Parece a mesma notícia de <a href="<?= e($urlFila(['pauta' => $parecida['id']])) ?>"><?= e($parecida['titulo_original']) ?></a> (<?= e($origemTexto($parecida)) ?>).</p>
        <?php endif; ?>
        <?php if (!empty($ficha['sugestao_descartar'])): ?>
            <p class="aviso aviso--atencao">A IA sugere descartar: <?= e($ficha['sugestao_descartar']) ?></p>
        <?php endif; ?>

        <details class="original">
            <summary><?= $pauta['origem'] === 'ditada' ? 'Seu texto' : 'Texto original' ?></summary>
            <div class="original__texto"><?php foreach (preg_split('/\n\s*\n/', (string) ($pauta['origem'] === 'ditada' ? $pauta['instrucoes'] : $pauta['texto_original'])) ?: [] as $par): ?><p><?= e(trim($par)) ?></p><?php endforeach; ?></div>
        </details>

        <div class="fotos" data-fotos-pauta>
            <div class="fotos__cabeca">
                <h3>Fotos</h3>
                <div class="acoes">
                    <?php if (Fotos\Busca::ligada()): ?><button class="botao botao--pequeno" type="button" data-buscar-fotos>Buscar fotos</button><?php endif; ?>
                    <label class="botao botao--pequeno botao--arquivo">Enviar foto<input type="file" accept="image/jpeg,image/png,image/webp" data-enviar-foto hidden></label>
                </div>
            </div>
            <?php if ($fotos): ?>
                <ul class="fotos__lista">
                    <?php foreach ($fotos as $f): ?>
                        <li class="fotos__item">
                            <img src="<?= e(url_upload($f['local'])) ?>" alt="<?= e($f['legenda'] ?? '') ?>" loading="lazy">
                            <span><?= e(['busca' => 'Busca', 'upload' => 'Enviada'][$f['origem'] ?? ''] ?? 'Fonte') ?></span>
                            <?php if ($versoes): ?><button class="link-botao" type="button" data-foto-todas="<?= e($f['local']) ?>">Usar em todas</button><?php endif; ?>
                            <button class="link-botao link-botao--perigo" type="button" data-foto-remover="<?= e($f['local']) ?>">Remover</button>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="ajuda"><?= Fotos\Busca::automatica() ? 'Esta pauta não tem foto. Ao gerar as versões, o painel busca uma foto ilustrativa no Pixabay. Você também pode enviar uma do computador.' : (Fotos\Busca::ligada() ? 'Esta pauta não tem foto. Busque uma na internet ou envie do computador.' : 'Esta pauta não tem foto. Envie uma do computador, ou ligue o Pixabay em Ajustes › IA para o painel buscar uma foto ilustrativa sozinho.') ?></p>
            <?php endif; ?>
        </div>

        <form class="geracao" data-gerar>
            <fieldset class="geracao__portais">
                <legend>Portais</legend>
                <?php if (!$portaisAtivos): ?><p class="ajuda">Nenhum portal ativo. Crie um em Portais.</p><?php endif; ?>
                <div class="marcas">
                <?php foreach ($portaisAtivos as $p):
                    $pid = (int) $p['id'];
                    $motivo = isset($ligacoes[$pid]) ? 'Pela fonte ' . $pauta['fonte_nome'] . ($ligacoes[$pid] ? ' (palavras: ' . $ligacoes[$pid] . ')' : '') : 'Marcado por você'; ?>
                    <label class="marca" title="<?= in_array($pid, $marcados, true) ? e($motivo) : '' ?>">
                        <input type="checkbox" name="portais[]" value="<?= $pid ?>"<?= marcado(in_array($pid, $marcados, true) || in_array($pid, $comVersao, true)) ?>>
                        <span class="marca__cor" style="background:<?= e(cor_valida($p['cor_primaria'], '#5A6670')) ?>"></span><?= e($p['nome']) ?>
                    </label>
                <?php endforeach; ?>
                </div>
            </fieldset>
            <div class="grade-campos grade-campos--3">
                <div class="campo">
                    <label for="g-tom">Tom</label>
                    <select id="g-tom" name="tom">
                        <option value="">O de cada portal</option>
                        <?php foreach (Portais::TONS as $k => $r): ?><option value="<?= e($k) ?>"<?= escolhido($pauta['tom'], $k) ?>><?= e($r) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label for="g-editoria">Editoria</label>
                    <select id="g-editoria" name="editoria_id" data-editoria>
                        <option value="">A IA escolhe</option>
                        <?php foreach ($editorias as $ed): ?><option value="<?= (int) $ed['id'] ?>"<?= escolhido((int) $pauta['editoria_id'], (int) $ed['id']) ?>><?= e($ed['nome']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <?php if ($pauta['origem'] !== 'ditada'): ?>
                <div class="campo">
                    <label for="g-instrucoes">Orientação extra para a IA</label>
                    <input id="g-instrucoes" name="instrucoes" maxlength="2000" value="<?= e($pauta['instrucoes'] ?? '') ?>" placeholder="Opcional. Ex.: destaque o desvio do trânsito">
                </div>
                <?php endif; ?>
            </div>
            <div class="acoes">
                <button class="botao <?= $versoes ? '' : 'botao--primario' ?>" type="submit" data-rotulo-ocupado="Gerando versões…"<?= $gerando ? ' disabled' : '' ?>>
                    <?= $versoes ? 'Reescrever todas' : 'Gerar versões' ?>
                </button>
                <span class="ajuda" data-status-geracao role="status"><?= $gerando ? 'As versões estão sendo geradas. Recarregue a página em alguns segundos.' : ($versoes ? 'Reescrever troca os textos de todas as versões não agendadas. As fotos escolhidas ficam.' : 'Leva de 20 segundos a 1 minuto.') ?></span>
            </div>
        </form>

        <?php if ($versoes): ?>
            <section class="folha" aria-label="Versões por portal">
                <div class="folha__grade" data-folha>
                    <?php foreach ($versoesTela as $vt): [$rotSt, $tipoSt] = $statusVersao[$vt['status']] ?? ['', '']; $selecionavel = in_array($vt['status'], ['rascunho', 'aprovada'], true); ?>
                        <figure class="copia" data-versao="<?= $vt['id'] ?>">
                            <button class="copia__abrir" type="button" data-abrir-versao="<?= $vt['id'] ?>" aria-label="Editar a versão de <?= e($vt['portal_nome']) ?>">
                                <span class="copia__palco" data-palco></span>
                            </button>
                            <figcaption class="copia__legenda">
                                <label class="copia__marca">
                                    <input type="checkbox" data-selecionar value="<?= $vt['id'] ?>"<?= $selecionavel ? ' checked' : ' disabled' ?>>
                                    <span><?= e($vt['portal_nome']) ?></span>
                                </label>
                                <span class="chips">
                                    <?= etiqueta($rotSt . ($vt['horario'] ? ' ' . date('d/m H\hi', strtotime($vt['horario'])) : ''), $tipoSt) ?>
                                </span>
                                <span class="copia__bloqueios" data-bloqueios></span>
                            </figcaption>
                        </figure>
                    <?php endforeach; ?>
                </div>
                <div class="folha__acoes">
                    <button class="botao botao--primario" type="button" data-aprovar>Aprovar e agendar</button>
                    <button class="botao botao--perigo" type="button" data-aprovar data-urgente>Postar agora</button>
                    <button class="botao" type="button" data-descartar>Descartar pauta</button>
                    <p class="folha__motivo" data-motivo role="status"></p>
                </div>
            </section>
        <?php else: ?>
            <div class="folha__acoes">
                <button class="botao" type="button" data-descartar>Descartar pauta</button>
            </div>
        <?php endif; ?>
        <script type="application/json" id="mesa-dados"><?= json_encode($dadosTela, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <?php endif; ?>
    </section>
</div>

<?php if ($pauta): require __DIR__ . '/_mesa_gaveta.php'; endif; ?>

<!-- Escrever pauta -->
<dialog class="dialogo dialogo--largo" id="dlg-escrever" aria-labelledby="dlg-escrever-t">
    <form method="post">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="escrever">
        <div class="dialogo__corpo">
            <h2 id="dlg-escrever-t">Escrever pauta</h2>
            <fieldset class="grupo grupo--linha">
                <legend>Como a IA deve usar seu texto</legend>
                <label class="opcao"><input type="radio" name="modo" value="fiel" checked><span class="opcao__texto">Fiel<small>Reorganiza e reescreve o que você escreveu, sem acrescentar fatos.</small></span></label>
                <label class="opcao"><input type="radio" name="modo" value="desenvolver"><span class="opcao__texto">Desenvolver<small>Você dá a ideia e a IA escreve a matéria. O que faltar vira [confirmar: …].</small></span></label>
            </fieldset>
            <div class="campo">
                <label for="d-texto">Texto ou ideia</label>
                <textarea id="d-texto" name="texto" rows="7" required maxlength="15000" placeholder="Feira de flores no sábado na Praça do Suspiro, das 9h às 17h, entrada gratuita."></textarea>
            </div>
            <div class="grade-campos">
                <div class="campo">
                    <label for="d-editoria">Editoria</label>
                    <select id="d-editoria" name="editoria_id">
                        <option value="">A IA escolhe</option>
                        <?php foreach ($editorias as $ed): ?><option value="<?= (int) $ed['id'] ?>"><?= e($ed['nome']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="campo">
                    <label for="d-tom">Tom</label>
                    <select id="d-tom" name="tom">
                        <option value="">O de cada portal</option>
                        <?php foreach (Portais::TONS as $k => $r): ?><option value="<?= e($k) ?>"><?= e($r) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php if ($portaisAtivos): ?>
            <fieldset class="grupo">
                <legend>Portais</legend>
                <div class="marcas">
                <?php foreach ($portaisAtivos as $p): ?>
                    <label class="marca"><input type="checkbox" name="portais[]" value="<?= (int) $p['id'] ?>" checked><span class="marca__cor" style="background:<?= e(cor_valida($p['cor_primaria'], '#5A6670')) ?>"></span><?= e($p['nome']) ?></label>
                <?php endforeach; ?>
                </div>
            </fieldset>
            <?php endif; ?>
            <?= opcao('urgente', 'Urgente', [], 'A tarja do card vira "Urgente". Para publicar em seguida, use "Postar agora" na aprovação.') ?>
        </div>
        <div class="dialogo__rodape">
            <button class="botao" type="button" data-fechar>Cancelar</button>
            <button class="botao botao--primario" type="submit">Criar pauta</button>
        </div>
    </form>
</dialog>

<!-- Colar link -->
<dialog class="dialogo" id="dlg-link" aria-labelledby="dlg-link-t">
    <form method="post">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="colar_link">
        <div class="dialogo__corpo">
            <h2 id="dlg-link-t">Colar link</h2>
            <div class="campo">
                <label for="l-url">Endereço da matéria</label>
                <input id="l-url" name="url" type="url" required maxlength="700" placeholder="https://">
                <p class="campo__ajuda">O sistema lê o título, o texto e as fotos, como faz com as fontes.</p>
            </div>
        </div>
        <div class="dialogo__rodape">
            <button class="botao" type="button" data-fechar>Cancelar</button>
            <button class="botao botao--primario" type="submit" data-ocupar="Lendo a matéria…">Ler matéria</button>
        </div>
    </form>
</dialog>
