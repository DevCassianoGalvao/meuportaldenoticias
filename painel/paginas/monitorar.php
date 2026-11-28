<?php
declare(strict_types=1);

/** Monitorar: placar por portal, alcance por dia, melhores posts, editorias e saúde do sistema (docs/09). */

require __DIR__ . '/_graficos.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('acao') === 'resolver') {
    Alertas::resolver(post_int('id', 0, PHP_INT_MAX, 0));
    flash('ok', 'Alerta marcado como resolvido.');
    redirecionar(rota('monitorar') . '#saude');
}

$periodo = isset(Monitor::PERIODOS[$_GET['periodo'] ?? '']) ? $_GET['periodo'] : '7';
$soPortal = (int) ($_GET['portal'] ?? 0) ?: null;
[$inicio, $dias] = Monitor::periodo((string) $periodo);
$placar = Monitor::placar($inicio, $dias);
$portalDetalhe = null;
if ($soPortal) {
    foreach ($placar as $l) {
        if ($l['id'] === $soPortal) {
            $portalDetalhe = $l;
        }
    }
    if (!$portalDetalhe) {
        redirecionar(rota('monitorar', ['periodo' => $periodo]));
    }
}
$serieDia = Monitor::alcancePorDia($placar, $dias);
$melhores = Monitor::melhoresPosts($inicio, $soPortal);
$editorias = Monitor::editorias($inicio, $soPortal);
$saude = $soPortal ? null : Monitor::saude();

$totPosts = array_sum(array_column($placar, 'posts'));
$totAlcance = array_sum(array_column($placar, 'alcance'));
$totErros = array_sum(array_column($placar, 'erros'));
$comPosts = array_filter($placar, fn($l) => $l['posts'] > 0);
$mediaRede = $totPosts ? $totAlcance / $totPosts : 0;
$descPeriodo = ['hoje' => 'Hoje', '7' => 'Nos últimos 7 dias', '30' => 'Nos últimos 30 dias'][$periodo];
$redeNome = ['ig_feed' => 'Feed do Instagram', 'ig_story' => 'Stories', 'fb' => 'Facebook'];
$fmt = fn(?int $n) => $n === null ? '–' : number_format($n, 0, ',', '.');

$titulo_pagina = $portalDetalhe ? 'Monitorar: ' . $portalDetalhe['nome'] : 'Monitorar';
$estilos_extras = ['assets/css/monitorar.css'];
$scripts_extras = ['assets/js/monitorar.js'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1><?= $portalDetalhe ? e($portalDetalhe['nome']) : 'Monitorar' ?></h1>
        <p>
            <?php if ($portalDetalhe): ?>
                <?= e($descPeriodo) ?>: <?= $fmt($portalDetalhe['posts']) ?> notícia<?= $portalDetalhe['posts'] === 1 ? '' : 's' ?>, alcance de <?= e(numero_curto($portalDetalhe['alcance'])) ?> pessoas, <?= $portalDetalhe['erros'] ?> erro<?= $portalDetalhe['erros'] === 1 ? '' : 's' ?>.
            <?php else: ?>
                <?= e($descPeriodo) ?>: <?= $fmt($totPosts) ?> notícia<?= $totPosts === 1 ? '' : 's' ?> em <?= count($comPosts) ?> portal<?= count($comPosts) === 1 ? '' : 'is' ?>, alcance de <?= e(numero_curto($totAlcance)) ?> pessoas, <?= $totErros ?> erro<?= $totErros === 1 ? '' : 's' ?>.
            <?php endif; ?>
        </p>
    </div>
    <div class="cabecalho__acoes">
        <?php if ($portalDetalhe): ?><a class="botao" href="<?= e(rota('monitorar', ['periodo' => $periodo])) ?>">Voltar para a rede</a><?php endif; ?>
        <nav class="filtro" aria-label="Período">
            <?php foreach (Monitor::PERIODOS as $k => $r): ?>
                <a class="filtro__opcao<?= $k === $periodo ? ' filtro__opcao--ativo' : '' ?>" href="<?= e(rota('monitorar', array_filter(['periodo' => $k, 'portal' => $soPortal]))) ?>"<?= $k === $periodo ? ' aria-current="page"' : '' ?>><?= e($r) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>

<?php if (!$soPortal && $saude['alertas']): ?>
    <p class="aviso aviso--erro"><?= count($saude['alertas']) ?> alerta<?= count($saude['alertas']) === 1 ? '' : 's' ?> aberto<?= count($saude['alertas']) === 1 ? '' : 's' ?>. <a href="#saude">Ver na Saúde do sistema</a>.</p>
<?php endif; ?>

<?php if (!$soPortal): ?>
<!-- 1. Placar -->
<section class="painel bloco" aria-labelledby="placar-t">
    <h2 class="bloco__titulo" id="placar-t">Placar por portal</h2>
    <p class="ajuda bloco__ajuda">Clique no portal para ver o detalhe. Alcance por post abaixo da metade da média da rede fica destacado.</p>
    <div class="tabela-rolagem">
    <table class="tabela tabela--cartoes placar" data-ordenavel>
        <thead>
            <tr>
                <th scope="col" data-ordem="texto">Portal</th>
                <th scope="col" class="numeros" data-ordem="numero">Posts</th>
                <th scope="col" class="numeros" data-ordem="numero">Alcance</th>
                <th scope="col" class="numeros" data-ordem="numero">Alcance por post</th>
                <th scope="col" class="numeros" data-ordem="numero">Curtidas</th>
                <th scope="col" class="numeros" data-ordem="numero">Comentários</th>
                <th scope="col" class="numeros" data-ordem="numero">Compart.</th>
                <th scope="col" class="numeros" data-ordem="numero">Seguidores</th>
                <th scope="col" class="numeros" data-ordem="numero">Erros</th>
                <th scope="col">Alcance diário</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($placar as $l): $fraco = $l['posts'] > 0 && $mediaRede > 0 && $l['alcance_post'] < $mediaRede / 2; ?>
            <tr>
                <td data-valor="<?= e($l['nome']) ?>"><a class="portal__nome" href="<?= e(rota('monitorar', ['periodo' => $periodo, 'portal' => $l['id']])) ?>"><?= e($l['nome']) ?></a></td>
                <td class="numeros" data-rotulo="Posts" data-valor="<?= $l['posts'] ?>"><?= $fmt($l['posts']) ?></td>
                <td class="numeros" data-rotulo="Alcance" data-valor="<?= $l['alcance'] ?>"><?= $fmt($l['alcance']) ?></td>
                <td class="numeros<?= $fraco ? ' placar__fraco' : '' ?>" data-rotulo="Alcance por post" data-valor="<?= $l['alcance_post'] ?>"><?= $fmt($l['alcance_post']) ?><?= $fraco ? '<span class="so-leitor"> (abaixo da metade da média)</span>' : '' ?></td>
                <td class="numeros" data-rotulo="Curtidas" data-valor="<?= $l['curtidas'] ?>"><?= $fmt($l['curtidas']) ?></td>
                <td class="numeros" data-rotulo="Comentários" data-valor="<?= $l['comentarios'] ?>"><?= $fmt($l['comentarios']) ?></td>
                <td class="numeros" data-rotulo="Compart." data-valor="<?= $l['compart'] ?>"><?= $fmt($l['compart']) ?></td>
                <td class="numeros" data-rotulo="Seguidores" data-valor="<?= (int) $l['seguidores'] ?>"><?= $fmt($l['seguidores']) ?><?php if ($l['seguidores_delta']): ?> <small class="<?= $l['seguidores_delta'] > 0 ? 'texto-ok' : 'texto-erro' ?>">(<?= $l['seguidores_delta'] > 0 ? '+' : '' ?><?= $fmt($l['seguidores_delta']) ?>)</small><?php endif; ?></td>
                <td class="numeros<?= $l['erros'] ? ' texto-erro' : '' ?>" data-rotulo="Erros" data-valor="<?= $l['erros'] ?>"><?= $l['erros'] ?></td>
                <td data-rotulo="Alcance diário"><?= minigrafico($l['por_dia']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</section>
<?php else: ?>
<!-- Detalhe do portal: por rede -->
<section class="painel bloco" aria-labelledby="redes-t">
    <h2 class="bloco__titulo" id="redes-t">Por rede</h2>
    <?php $porRede = Monitor::porRede($soPortal, $inicio); ?>
    <?php if (!$porRede): ?><p class="ajuda">Nada publicado neste período.</p><?php else: ?>
    <div class="tabela-rolagem"><table class="tabela tabela--cartoes">
        <thead><tr><th scope="col">Rede</th><th scope="col" class="numeros">Posts</th><th scope="col" class="numeros">Alcance</th><th scope="col" class="numeros">Curtidas</th><th scope="col" class="numeros">Comentários</th><th scope="col" class="numeros">Compart.</th></tr></thead>
        <tbody>
        <?php foreach ($porRede as $r): ?>
            <tr><td><?= e($redeNome[$r['rede']] ?? $r['rede']) ?></td><td class="numeros" data-rotulo="Posts"><?= $fmt((int) $r['posts']) ?></td><td class="numeros" data-rotulo="Alcance"><?= $fmt((int) $r['alcance']) ?></td><td class="numeros" data-rotulo="Curtidas"><?= $fmt((int) $r['curtidas']) ?></td><td class="numeros" data-rotulo="Comentários"><?= $fmt((int) $r['comentarios']) ?></td><td class="numeros" data-rotulo="Compart."><?= $fmt((int) $r['compart']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php endif; ?>

<!-- 2. Alcance por dia -->
<section class="painel bloco" aria-labelledby="alcance-t">
    <div class="bloco__cabeca">
        <h2 class="bloco__titulo" id="alcance-t">Alcance <?= $portalDetalhe ? 'do portal' : 'da rede' ?> por dia</h2>
        <?php if (!$soPortal && count($placar) > 1): ?>
            <label class="so-leitor" for="serie-alcance">Mostrar</label>
            <select id="serie-alcance" data-trocar-serie>
                <option value="total">Toda a rede</option>
                <?php foreach ($placar as $l): ?><option value="p<?= $l['id'] ?>"><?= e($l['nome']) ?></option><?php endforeach; ?>
            </select>
        <?php endif; ?>
    </div>
    <div class="grafico-caixa" data-grafico>
        <?php if ($soPortal): ?>
            <?= grafico_linha($portalDetalhe['por_dia'], 'Alcance de ' . $portalDetalhe['nome'] . ' por dia', false, 'total') ?>
        <?php else: ?>
            <?= grafico_linha($serieDia['total'], 'Alcance da rede por dia', false, 'total') ?>
            <?php foreach ($serieDia['portais'] as $pid => $s): ?><?= grafico_linha($s, 'Alcance por dia', true, 'p' . $pid) ?><?php endforeach; ?>
        <?php endif; ?>
        <div class="dica" data-dica hidden></div>
    </div>
    <details class="tabela-dados">
        <summary>Ver os números em tabela</summary>
        <table class="tabela"><thead><tr><th scope="col">Dia</th><th scope="col" class="numeros">Alcance</th></tr></thead><tbody>
        <?php foreach (($soPortal ? $portalDetalhe['por_dia'] : $serieDia['total']) as $d => $v): ?><tr><td><?= e(date('d/m', strtotime($d))) ?></td><td class="numeros"><?= $fmt($v) ?></td></tr><?php endforeach; ?>
        </tbody></table>
    </details>
</section>

<div class="monitor-duas">
    <!-- 3. Melhores posts -->
    <section class="painel bloco" aria-labelledby="melhores-t">
        <h2 class="bloco__titulo" id="melhores-t">Melhores posts</h2>
        <?php if (!$melhores): ?>
            <p class="ajuda">Ainda sem métricas neste período. Elas chegam cerca de 1 hora depois de cada post.</p>
        <?php else: ?>
        <ol class="melhores">
            <?php foreach ($melhores as $m): ?>
                <li class="melhores__item">
                    <?php if ($m['card_feed']): ?><img src="<?= e(url_upload($m['card_feed'])) ?>" alt="" width="48" height="60" loading="lazy"><?php else: ?><span class="melhores__sem"></span><?php endif; ?>
                    <div>
                        <p class="melhores__titulo"><?php if ($m['permalink']): ?><a href="<?= e($m['permalink']) ?>" target="_blank" rel="noopener noreferrer"><?= e($m['titulo_card']) ?></a><?php else: ?><?= e($m['titulo_card']) ?><?php endif; ?></p>
                        <p class="ajuda"><?= e($m['portal']) ?>, <?= e($redeNome[$m['rede']] ?? $m['rede']) ?>, <?= e(date('d/m H:i', strtotime((string) $m['publicado_em']))) ?></p>
                        <p class="melhores__numeros">Alcance <?= $fmt((int) $m['m_alcance']) ?>, curtidas <?= $fmt($m['m_curtidas'] !== null ? (int) $m['m_curtidas'] : null) ?>, comentários <?= $fmt($m['m_comentarios'] !== null ? (int) $m['m_comentarios'] : null) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    </section>

    <!-- 4. Editorias -->
    <section class="painel bloco" aria-labelledby="editorias-t">
        <h2 class="bloco__titulo" id="editorias-t">Alcance médio por editoria</h2>
        <?php if (!$editorias): ?>
            <p class="ajuda">Ainda sem posts publicados neste período.</p>
        <?php else: ?>
            <?= grafico_barras(array_map(fn($e) => [$e['editoria'], $e['media'], number_format($e['media'], 0, ',', '.') . ' por notícia, ' . $e['posts'] . ' notícia(s)'], $editorias), 'Alcance médio por notícia em cada editoria') ?>
            <p class="ajuda">Alcance médio de cada notícia, somando as redes. Use para decidir o que priorizar.</p>
        <?php endif; ?>
    </section>
</div>

<?php if ($saude): ?>
<!-- 5. Saúde -->
<section class="painel bloco" id="saude" aria-labelledby="saude-t">
    <h2 class="bloco__titulo" id="saude-t">Saúde do sistema</h2>

    <?php if ($saude['alertas']): ?>
        <h3 class="saude__sub">Alertas abertos</h3>
        <ul class="saude__lista">
            <?php foreach ($saude['alertas'] as $a): ?>
                <li class="saude__alerta">
                    <span><?= e($a['mensagem']) ?> <small class="ajuda"><?= e(tempo_relativo($a['criado_em'])) ?><?= $a['enviado_em'] ? ', enviado por e-mail' : '' ?></small></span>
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="resolver"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="botao botao--pequeno" type="submit">Marcar como resolvido</button></form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <div class="saude__grade">
        <div>
            <h3 class="saude__sub">Agendador</h3>
            <?php $parado = array_filter($saude['crons'], fn($c) => $c['parado'] && $c['ultimo'] !== null); ?>
            <?php if ($parado): ?><p class="aviso aviso--erro">O agendador parou. Confira os Cron Jobs no cPanel.</p><?php endif; ?>
            <ul class="saude__lista">
                <?php foreach ($saude['crons'] as $nome => $c): ?>
                    <li><?= etiqueta($c['ultimo'] === null ? 'Nunca rodou' : ($c['parado'] ? 'Parado' : 'Rodando'), $c['ultimo'] === null ? 'atencao' : ($c['parado'] ? 'erro' : 'ok')) ?> <?= e($nome) ?>, última vez <?= e(tempo_relativo($c['ultimo'])) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div>
            <h3 class="saude__sub">Conexões com a Meta</h3>
            <ul class="saude__lista">
                <?php foreach ($saude['conexoes'] as $c): $tipo = ['ok' => ['Conectado', 'ok'], 'erro' => ['Erro', 'erro']][$c['conexao_status']] ?? ['Sem conexão', 'atencao']; ?>
                    <li><?= etiqueta($tipo[0], $tipo[1]) ?> <a href="<?= e(rota('portal', ['id' => $c['id']])) ?>#redes"><?= e($c['nome']) ?></a><?= $c['ig_usuario'] ? ' (@' . e($c['ig_usuario']) . ')' : '' ?><?php if ($c['conexao_status'] === 'erro' && $c['conexao_erro']): ?><br><small class="texto-erro"><?= e($c['conexao_erro']) ?></small><?php endif; ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div>
            <h3 class="saude__sub">Limite do Instagram (últimas 24 horas)</h3>
            <?php if (!$saude['limite_ig']): ?><p class="ajuda">Nenhum Instagram conectado.</p><?php else: ?>
            <ul class="saude__lista">
                <?php foreach ($saude['limite_ig'] as $l): $n = (int) $l['n']; ?>
                    <li><span class="medidor" style="--uso: <?= min(100, $n * 2) ?>%"><span class="so-leitor"><?= $n ?> de 50</span></span> <?= e($l['nome']) ?>: <?= $n ?> de 50</li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
        <div>
            <h3 class="saude__sub">Fila das próximas 24 horas</h3>
            <?php if (!$saude['fila']): ?><p class="ajuda">Nada agendado.</p><?php else: ?>
            <ul class="saude__lista"><?php foreach ($saude['fila'] as $f): ?><li><?= e($f['nome']) ?>: <?= (int) $f['n'] ?> notícia<?= (int) $f['n'] === 1 ? '' : 's' ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </div>
        <div>
            <h3 class="saude__sub">Fontes com problema</h3>
            <?php if (!$saude['fontes']): ?><p class="ajuda">Todas as fontes estão funcionando.</p><?php else: ?>
            <ul class="saude__lista"><?php foreach ($saude['fontes'] as $f): ?><li><a href="<?= e(rota('fonte', ['id' => $f['id']])) ?>"><?= e($f['nome']) ?></a>: <?= (int) $f['erros_seguidos'] ?> erro(s) seguido(s)<br><small class="texto-erro"><?= e($f['ultimo_erro']) ?></small></li><?php endforeach; ?></ul>
            <?php endif; ?>
        </div>
        <div>
            <h3 class="saude__sub">IA neste mês</h3>
            <?php $ia = $saude['ia']; ?>
            <p>US$ <?= number_format($ia['gasto'], 2, ',', '.') ?><?= $ia['limite'] ? ' de US$ ' . number_format($ia['limite'], 2, ',', '.') : ' (sem limite definido)' ?></p>
            <?php if ($ia['limite']): ?><span class="medidor medidor--largo" style="--uso: <?= min(100, (int) round($ia['gasto'] / $ia['limite'] * 100)) ?>%"></span><?php endif; ?>
            <?php if ($ia['por_provedor']): ?>
            <div class="tabela-rolagem"><table class="tabela tabela--compacta">
                <thead><tr><th scope="col">Provedor</th><th scope="col">Tarefa</th><th scope="col" class="numeros">Chamadas</th><th scope="col" class="numeros">Tokens</th><th scope="col" class="numeros">US$</th></tr></thead>
                <tbody><?php foreach ($ia['por_provedor'] as $u): ?><tr><td><?= e($u['provedor']) ?></td><td><?= e($u['tarefa']) ?></td><td class="numeros"><?= (int) $u['chamadas'] ?><?= (int) $u['falhas'] ? ' <small class="texto-erro">(' . (int) $u['falhas'] . ' falha)</small>' : '' ?></td><td class="numeros"><?= e(numero_curto((int) $u['entrada'] + (int) $u['saida'])) ?></td><td class="numeros"><?= number_format((float) $u['custo'], 2, ',', '.') ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>
