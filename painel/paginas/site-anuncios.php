<?php
declare(strict_types=1);

/** Anúncios do site de um portal: imagem com link (conta cliques e impressões) ou código (AdSense, parceiros). docs/10 */

$portal = Portais::obter((int) ($_GET['id'] ?? post_int('portal_id', 0, PHP_INT_MAX, 0)));
if (!$portal) {
    flash('erro', 'Esse portal não existe mais.');
    redirecionar(rota('portais'));
}
$pid = (int) $portal['id'];
$erros = [];
$valores = ['id' => 0, 'nome' => '', 'posicao' => 'lateral', 'tipo' => 'imagem', 'link' => '', 'codigo' => '', 'inicio' => '', 'fim' => '', 'ativo' => 1, 'imagem' => null];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = post('acao');
    $id = post_int('id', 0, PHP_INT_MAX, 0);
    $atual = $id ? Db::one('SELECT * FROM anuncios WHERE id = ? AND portal_id = ?', [$id, $pid]) : null;
    if ($acao === 'excluir' && $atual) {
        Db::exec('DELETE FROM anuncios WHERE id = ?', [$id]);
        apagar_upload($atual['imagem']);
        Site\Site::limparCache($pid);
        flash('ok', 'Anúncio excluído.');
        redirecionar(rota('site-anuncios', ['id' => $pid]));
    }
    if ($acao === 'salvar') {
        $d = [
            'nome' => post('nome'), 'posicao' => post('posicao'), 'tipo' => post('tipo') === 'codigo' ? 'codigo' : 'imagem',
            'link' => post('link') ?: null, 'codigo' => (string) ($_POST['codigo'] ?? '') ?: null,
            'inicio' => post('inicio') ?: null, 'fim' => post('fim') ?: null, 'ativo' => post_bool('ativo'),
        ];
        if ($d['nome'] === '' || mb_strlen($d['nome']) > 120) {
            $erros['nome'] = 'Dê um nome ao anúncio, com até 120 caracteres.';
        }
        if (!isset(Site\Site::POSICOES[$d['posicao']])) {
            $erros['posicao'] = 'Escolha a posição.';
        }
        foreach (['inicio', 'fim'] as $c) {
            if ($d[$c] !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d[$c])) {
                $erros[$c] = 'Use uma data válida.';
            }
        }
        if ($d['tipo'] === 'imagem') {
            $d['codigo'] = null;
            if ($d['link'] === null || !preg_match('~^https?://~i', $d['link']) || mb_strlen($d['link']) > 700) {
                $erros['link'] = 'Informe o link completo, começando com https://.';
            }
            if ((empty($_FILES['imagem']) || $_FILES['imagem']['error'] === UPLOAD_ERR_NO_FILE) && empty($atual['imagem'])) {
                $erros['imagem'] = 'Envie a imagem do anúncio.';
            }
        } else {
            $d['link'] = null;
            if ($d['codigo'] === null || mb_strlen($d['codigo']) > 20000) {
                $erros['codigo'] = 'Cole o código do anúncio.';
            }
        }
        if (!$erros) {
            try {
                if ($atual) {
                    Db::update('anuncios', $d, 'id = ?', [$id]);
                } else {
                    $id = Db::insert('anuncios', $d + ['portal_id' => $pid, 'criado_em' => agora()]);
                }
                if ($d['tipo'] === 'imagem' && !empty($_FILES['imagem']) && $_FILES['imagem']['error'] !== UPLOAD_ERR_NO_FILE) {
                    $novo = salvar_imagem_enviada('imagem', 'portais/' . $pid . '/anuncios', 'anuncio-' . $id, false);
                    Db::update('anuncios', ['imagem' => $novo], 'id = ?', [$id]);
                    apagar_upload($atual['imagem'] ?? null);
                }
                Site\Site::limparCache($pid);
                flash('ok', 'Anúncio salvo.');
                redirecionar(rota('site-anuncios', ['id' => $pid]));
            } catch (RuntimeException $e) {
                $erros['imagem'] = $e->getMessage();
            }
        }
        $valores = array_merge($valores, $d, ['id' => $id, 'imagem' => $atual['imagem'] ?? null]);
    }
} elseif (isset($_GET['editar'])) {
    $valores = Db::one('SELECT * FROM anuncios WHERE id = ? AND portal_id = ?', [(int) $_GET['editar'], $pid]) ?? $valores;
}

$anuncios = Db::all('SELECT * FROM anuncios WHERE portal_id = ? ORDER BY posicao, nome', [$pid]);
$mostrarForm = isset($_GET['editar']) || $erros;
$titulo_pagina = 'Anúncios: ' . $portal['nome'];
$scripts_extras = ['assets/js/anuncios.js'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Anúncios do site</h1>
        <p><?= e($portal['nome']) ?>. Quando há mais de um anúncio na mesma posição, o site sorteia um a cada visita.</p>
    </div>
    <div class="cabecalho__acoes">
        <a class="botao" href="<?= e(rota('portal', ['id' => $pid])) ?>#site">Voltar para o portal</a>
        <a class="botao botao--primario" href="<?= e(rota('site-anuncios', ['id' => $pid, 'editar' => 0])) ?>#editor">Novo anúncio</a>
    </div>
</header>

<section class="painel">
<?php if (!$anuncios): ?>
    <div class="vazio"><h2>Nenhum anúncio</h2><p>Envie a imagem de um anunciante local ou cole o código do AdSense.</p></div>
<?php else: ?>
    <div class="tabela-rolagem"><table class="tabela tabela--cartoes">
        <thead><tr><th scope="col">Anúncio</th><th scope="col">Posição</th><th scope="col">Período</th><th scope="col" class="numeros">Impressões</th><th scope="col" class="numeros">Cliques</th><th scope="col"><span class="so-leitor">Ações</span></th></tr></thead>
        <tbody>
        <?php foreach ($anuncios as $a): $vigente = $a['ativo'] && (!$a['inicio'] || $a['inicio'] <= date('Y-m-d')) && (!$a['fim'] || $a['fim'] >= date('Y-m-d')); ?>
            <tr>
                <td><strong><?= e($a['nome']) ?></strong><div class="chips"><?= etiqueta($a['tipo'] === 'codigo' ? 'Código' : 'Imagem') ?><?= etiqueta($vigente ? 'No ar' : 'Fora do ar', $vigente ? 'ok' : '') ?></div></td>
                <td data-rotulo="Posição"><?= e(Site\Site::POSICOES[$a['posicao']] ?? $a['posicao']) ?></td>
                <td data-rotulo="Período"><?= $a['inicio'] || $a['fim'] ? e(($a['inicio'] ? date('d/m/Y', strtotime($a['inicio'])) : '…') . ' a ' . ($a['fim'] ? date('d/m/Y', strtotime($a['fim'])) : '…')) : 'Sem prazo' ?></td>
                <td class="numeros" data-rotulo="Impressões"><?= number_format((int) $a['impressoes'], 0, ',', '.') ?></td>
                <td class="numeros" data-rotulo="Cliques"><?= $a['tipo'] === 'codigo' ? '–' : number_format((int) $a['cliques'], 0, ',', '.') ?></td>
                <td class="tabela__acoes"><div class="acoes">
                    <a class="botao botao--pequeno" href="<?= e(rota('site-anuncios', ['id' => $pid, 'editar' => $a['id']])) ?>#editor">Editar</a>
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="portal_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><button class="botao botao--pequeno botao--perigo" type="submit">Excluir</button></form>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
<?php endif; ?>
</section>

<?php if ($mostrarForm): ?>
<form method="post" enctype="multipart/form-data" class="painel" id="editor" style="margin-top: var(--e4)" novalidate>
    <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar"><input type="hidden" name="portal_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int) $valores['id'] ?>">
    <div class="painel__corpo formulario">
        <?= resumo_erros($erros) ?>
        <h2 class="secao-titulo"><?= $valores['id'] ? 'Editar anúncio' : 'Novo anúncio' ?></h2>
        <div class="grade-campos">
            <?= campo('nome', 'Nome (só você vê)', $valores, $erros, ['maxlength' => 120, 'placeholder' => 'Pizzaria do Zé, lateral']) ?>
            <?= campo('posicao', 'Posição', $valores, $erros, ['tipo' => 'select', 'opcoes' => Site\Site::POSICOES]) ?>
            <?= campo('tipo', 'Tipo', $valores, $erros, ['tipo' => 'select', 'opcoes' => ['imagem' => 'Imagem com link', 'codigo' => 'Código (AdSense ou parceiro)']]) ?>
            <?= campo('inicio', 'Começa em', $valores, $erros, ['tipo' => 'date', 'ajuda' => 'Opcional.']) ?>
            <?= campo('fim', 'Termina em', $valores, $erros, ['tipo' => 'date', 'ajuda' => 'Opcional.']) ?>
        </div>
        <div data-tipo-anuncio="imagem">
            <div class="grade-campos">
                <?= campo('link', 'Link do anunciante', $valores, $erros, ['tipo' => 'url', 'maxlength' => 700, 'placeholder' => 'https://']) ?>
                <div class="campo<?= isset($erros['imagem']) ? ' campo--erro' : '' ?>">
                    <label for="c-imagem">Imagem</label>
                    <input id="c-imagem" name="imagem" type="file" accept="image/jpeg,image/png,image/webp">
                    <p class="campo__ajuda">Tamanhos comuns: topo e rodapé 728×90, lateral 300×250, meio da matéria 300×250.<?= $valores['imagem'] ? ' Envie outra só se quiser trocar.' : '' ?></p>
                    <?php if (isset($erros['imagem'])): ?><p class="campo__erro"><?= e($erros['imagem']) ?></p><?php endif; ?>
                </div>
            </div>
        </div>
        <div data-tipo-anuncio="codigo">
            <?= campo('codigo', 'Código do anúncio', $valores, $erros, ['tipo' => 'textarea', 'linhas' => 6, 'largo' => true, 'ajuda' => 'Cole o código como o AdSense ou o parceiro entregou. Ele entra no site do jeito que está.']) ?>
        </div>
        <?= opcao('ativo', 'Anúncio ligado', $valores) ?>
    </div>
    <div class="formulario__rodape"><button class="botao botao--primario" type="submit">Salvar anúncio</button><a class="botao" href="<?= e(rota('site-anuncios', ['id' => $pid])) ?>">Cancelar</a></div>
</form>
<?php endif; ?>
