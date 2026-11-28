<?php
declare(strict_types=1);

/** Agenda: linha do tempo do dia, uma faixa por portal (docs/08-painel-e-design.md, tela 3). */

$dia = (string) ($_GET['dia'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia) || !strtotime($dia)) {
    $dia = date('Y-m-d');
}
$inicio = $dia . ' 00:00:00';
$fim = date('Y-m-d 00:00:00', strtotime($dia . ' +1 day'));
$publicacoes = Agenda::doPeriodo($inicio, $fim);

// agrupa as redes de cada versão: um bloco por versão, no horário do primeiro post
$porVersao = [];
foreach ($publicacoes as $u) {
    $vid = (int) $u['versao_id'];
    if (!isset($porVersao[$vid])) {
        $porVersao[$vid] = [
            'versao_id' => $vid, 'pauta_id' => (int) $u['pauta_id'], 'portal_id' => (int) $u['portal_id'], 'portal' => $u['portal_nome'],
            'cor' => cor_valida($u['cor_primaria'], '#5A6670'), 'titulo' => $u['titulo_card'], 'legenda' => $u['legenda'],
            'card' => $u['card_feed'] ? url_upload($u['card_feed']) : ($u['card_story'] ? url_upload($u['card_story']) : null),
            'horario' => $u['agendada_para'], 'redes' => [],
        ];
    }
    $porVersao[$vid]['redes'][] = ['rede' => $u['rede'], 'status' => $u['status'], 'horario' => $u['agendada_para'], 'erro' => $u['erro'], 'link' => $u['permalink']];
}
$blocos = array_values($porVersao);
usort($blocos, fn($a, $b) => strcmp($a['horario'], $b['horario']));

$portais = Portais::listar();
$faixas = [];
foreach ($portais as $p) {
    $faixas[(int) $p['id']] = ['nome' => $p['nome'], 'cor' => cor_valida($p['cor_primaria'], '#5A6670'), 'inicio' => substr((string) $p['hora_inicio'], 0, 5), 'fim' => substr((string) $p['hora_fim'], 0, 5), 'blocos' => []];
}
foreach ($blocos as $b) {
    $faixas[$b['portal_id']] ??= ['nome' => $b['portal'], 'cor' => $b['cor'], 'inicio' => '00:00', 'fim' => '23:59', 'blocos' => []];
    $faixas[$b['portal_id']]['blocos'][] = $b;
}

$minutos = fn(string $hhmm) => (int) substr($hhmm, 0, 2) * 60 + (int) substr($hhmm, 3, 2);
$posicao = fn(string $dt) => round($minutos(substr($dt, 11, 5)) / 1440 * 100, 3);
$redeNome = ['ig_feed' => 'Feed', 'ig_story' => 'Stories', 'fb' => 'Facebook'];
$statusNome = ['fila' => ['Na fila', 'lapis'], 'enviando' => ['Enviando', 'lapis'], 'publicado' => ['Publicado', 'ok'], 'erro' => ['Erro', 'erro']];
$ehHoje = $dia === date('Y-m-d');
$diasSemana = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
$rotuloDia = ($ehHoje ? 'Hoje, ' : '') . $diasSemana[(int) date('w', strtotime($dia))] . ', ' . date('d/m', strtotime($dia));

$estilos_extras = ['assets/css/agenda.css'];
$scripts_extras = ['assets/js/agenda.js'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Agenda</h1>
        <p><?= count($blocos) ?> notícia<?= count($blocos) === 1 ? '' : 's' ?> neste dia.</p>
    </div>
    <div class="cabecalho__acoes">
        <nav class="filtro" aria-label="Escolher o dia">
            <a class="filtro__opcao" href="<?= e(rota('agenda', ['dia' => date('Y-m-d', strtotime($dia . ' -1 day'))])) ?>">Dia anterior</a>
            <a class="filtro__opcao filtro__opcao--ativo" href="<?= e(rota('agenda', ['dia' => date('Y-m-d')])) ?>"><?= e($rotuloDia) ?></a>
            <a class="filtro__opcao" href="<?= e(rota('agenda', ['dia' => date('Y-m-d', strtotime($dia . ' +1 day'))])) ?>">Próximo dia</a>
        </nav>
    </div>
</header>

<section class="painel agenda" data-agenda data-api="<?= e(url('api/pauta.php')) ?>" data-csrf="<?= e(csrf_token()) ?>">
<?php if (!$faixas): ?>
    <div class="vazio"><h2>Nenhum portal ativo</h2><p>Crie um portal para ver a agenda dele aqui.</p></div>
<?php else: ?>
    <div class="linha" style="--agora: <?= $ehHoje ? $posicao(date('Y-m-d H:i')) : -10 ?>%">
        <div class="linha__regua" aria-hidden="true">
            <?php for ($h = 0; $h < 24; $h += 3): ?><span style="left: <?= round($h / 24 * 100, 3) ?>%"><?= sprintf('%02dh', $h) ?></span><?php endfor; ?>
        </div>
        <?php foreach ($faixas as $f): ?>
            <div class="faixa">
                <div class="faixa__nome"><span class="marca__cor" style="background:<?= e($f['cor']) ?>"></span><?= e($f['nome']) ?></div>
                <div class="faixa__trilho">
                    <span class="faixa__janela" style="left: <?= round($minutos($f['inicio']) / 1440 * 100, 3) ?>%; right: <?= round(100 - $minutos($f['fim']) / 1440 * 100, 3) ?>%" title="Janela de <?= e($f['inicio']) ?> às <?= e($f['fim']) ?>"></span>
                    <?php foreach ($f['blocos'] as $b):
                        $erro = (bool) array_filter($b['redes'], fn($r) => $r['status'] === 'erro');
                        $publicado = !array_filter($b['redes'], fn($r) => $r['status'] !== 'publicado'); ?>
                        <button class="post<?= $erro ? ' post--erro' : ($publicado ? ' post--publicado' : '') ?>" type="button" style="left: <?= $posicao($b['horario']) ?>%"
                                data-post="<?= (int) $b['versao_id'] ?>" aria-label="<?= e(date('H:i', strtotime($b['horario'])) . ', ' . $b['portal'] . ': ' . $b['titulo']) ?>">
                            <?= e(date('H:i', strtotime($b['horario']))) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <h2 class="secao-titulo agenda__lista-titulo">Em ordem de horário</h2>
    <?php if (!$blocos): ?>
        <p class="ajuda agenda__vazio">Nada agendado neste dia. Aprove uma pauta na Mesa para ela aparecer aqui.</p>
    <?php else: ?>
    <ol class="lista-posts">
        <?php foreach ($blocos as $b): ?>
            <li class="lista-posts__item">
                <button class="lista-posts__botao" type="button" data-post="<?= (int) $b['versao_id'] ?>">
                    <span class="lista-posts__hora"><?= e(date('H:i', strtotime($b['horario']))) ?></span>
                    <span class="lista-posts__portal"><span class="marca__cor" style="background:<?= e($b['cor']) ?>"></span><?= e($b['portal']) ?></span>
                    <span class="lista-posts__titulo"><?= e($b['titulo']) ?></span>
                    <span class="chips">
                        <?php foreach ($b['redes'] as $r): [$rs, $ts] = $statusNome[$r['status']] ?? [$r['status'], '']; ?>
                            <?= etiqueta(($redeNome[$r['rede']] ?? $r['rede']) . ': ' . $rs, $ts) ?>
                        <?php endforeach; ?>
                    </span>
                </button>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php endif; ?>
<?php endif; ?>
</section>

<?php foreach ($blocos as $b): $naFila = !array_filter($b['redes'], fn($r) => $r['status'] !== 'fila'); ?>
<dialog class="dialogo dialogo--largo" id="post-<?= (int) $b['versao_id'] ?>" aria-labelledby="post-<?= (int) $b['versao_id'] ?>-t">
    <div class="dialogo__corpo detalhe">
        <h2 id="post-<?= (int) $b['versao_id'] ?>-t"><?= e($b['portal']) ?></h2>
        <div class="detalhe__grade">
            <?php if ($b['card']): ?><img class="detalhe__card" src="<?= e($b['card']) ?>" alt="Card do post"><?php endif; ?>
            <div class="detalhe__texto">
                <p class="detalhe__titulo"><?= e($b['titulo']) ?></p>
                <ul class="detalhe__redes">
                    <?php foreach ($b['redes'] as $r): [$rs, $ts] = $statusNome[$r['status']] ?? [$r['status'], '']; ?>
                        <li><?= e($redeNome[$r['rede']] ?? $r['rede']) ?>, <?= e(date('d/m H:i', strtotime($r['horario']))) ?> <?= etiqueta($rs, $ts) ?>
                            <?php if ($r['link']): ?><a href="<?= e($r['link']) ?>" target="_blank" rel="noopener noreferrer">Abrir post</a><?php endif; ?>
                            <?php if ($r['erro']): ?><br><span class="texto-erro"><?= e($r['erro']) ?></span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <details><summary>Legenda</summary><p class="detalhe__legenda"><?= nl2br(e($b['legenda'])) ?></p></details>
            </div>
        </div>
        <?php if ($naFila): ?>
            <div class="detalhe__acoes">
                <label for="h-<?= (int) $b['versao_id'] ?>">Novo horário</label>
                <input id="h-<?= (int) $b['versao_id'] ?>" type="datetime-local" value="<?= e(str_replace(' ', 'T', substr($b['horario'], 0, 16))) ?>" data-novo-horario>
                <button class="botao" type="button" data-mudar="<?= (int) $b['versao_id'] ?>">Mudar horário</button>
                <button class="botao botao--perigo" type="button" data-cancelar="<?= (int) $b['versao_id'] ?>">Cancelar</button>
                <a class="botao" href="<?= e(rota('mesa', ['aba' => 'agendadas', 'pauta' => $b['pauta_id']])) ?>">Editar na Mesa</a>
            </div>
            <p class="ajuda" data-resultado role="status"></p>
        <?php endif; ?>
    </div>
    <?php if (array_filter($b['redes'], fn($r) => $r['status'] === 'erro')): ?>
        <div class="dialogo__corpo detalhe__acoes">
            <button class="botao botao--primario" type="button" data-tentar="<?= (int) $b['versao_id'] ?>">Tentar de novo</button>
            <p class="ajuda" data-resultado role="status"></p>
        </div>
    <?php endif; ?>
    <div class="dialogo__rodape"><button class="botao botao--primario" type="button" data-fechar>Fechar</button></div>
</dialog>
<?php endforeach; ?>
