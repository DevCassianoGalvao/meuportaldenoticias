<?php
declare(strict_types=1);

/** Ajustes de uma fonte: seletores (páginas sem RSS), editoria sugerida, intervalo e palavras de bloqueio. */

$id = post_int('id', 0, PHP_INT_MAX, 0) ?: (int) ($_GET['id'] ?? 0);
$fonte = $id ? Fontes::obter($id) : null;
if (!$fonte) {
    flash('erro', 'Essa fonte não existe mais.');
    redirecionar(rota('fontes'));
}

$valores = $fonte;
$erros = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('acao') === 'excluir') {
        Fontes::excluir($id);
        flash('ok', 'Fonte excluída. As pautas que ela já trouxe continuam na Mesa.');
        redirecionar(rota('fontes'));
    }
    [$dados, $erros] = Fontes::lerFormulario();
    if (!$erros) {
        Fontes::atualizar($id, $dados);
        flash('ok', 'Fonte salva.');
        redirecionar(rota('fonte', ['id' => $id]));
    }
    $valores = array_merge($valores, $dados);
}

$editorias = ['' => 'Deixar a IA escolher'];
foreach (Db::all('SELECT id, nome FROM editorias WHERE ativo = 1 ORDER BY ordem, nome') as $ed) {
    $editorias[(string) $ed['id']] = $ed['nome'];
}
$ligados = Db::all('SELECT p.id, p.nome, pf.palavras_exigidas FROM portal_fonte pf JOIN portais p ON p.id = pf.portal_id WHERE pf.fonte_id = ? AND p.arquivado_em IS NULL ORDER BY p.nome', [$id]);
[$rotEstado, $tipoEstado] = Fontes::estado($fonte);
$titulo_pagina = $fonte['nome'];
$estilos_extras = ['assets/css/fontes.css'];
$scripts_extras = ['assets/js/fontes.js'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1><?= e($fonte['nome']) ?></h1>
        <p><?= etiqueta($rotEstado, $tipoEstado) ?> Última coleta: <?= e(tempo_relativo($fonte['ultima_coleta'])) ?></p>
    </div>
    <div class="cabecalho__acoes">
        <a class="botao" href="<?= e(rota('fontes')) ?>">Voltar para fontes</a>
    </div>
</header>

<?php if ($fonte['ultimo_erro']): ?>
    <p class="aviso aviso--<?= (int) $fonte['erros_seguidos'] >= 5 ? 'erro' : 'atencao' ?>">Último erro: <?= e($fonte['ultimo_erro']) ?></p>
<?php endif; ?>

<form method="post" class="painel" novalidate data-fontes data-api="<?= e(url('api/fonte.php')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-fonte-id="<?= (int) $id ?>">
    <?= csrf_campo() ?>
    <input type="hidden" name="id" value="<?= (int) $id ?>">
    <div class="painel__corpo">
        <?= resumo_erros($erros) ?>
        <div class="formulario">
            <div class="grade-campos">
                <?= campo('nome', 'Nome da fonte', $valores, $erros, ['obrigatorio' => true, 'maxlength' => 160]) ?>
                <div class="campo">
                    <span class="campo__rotulo">Endereço</span>
                    <p class="fonte__url"><a href="<?= e($fonte['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($fonte['url']) ?></a></p>
                </div>
                <?= campo('tipo', 'Como ler', $valores, $erros, ['tipo' => 'select', 'opcoes' => [
                    'rss'  => 'Feed RSS (recomendado)',
                    'html' => 'Página de notícias (sem RSS)',
                ], 'ajuda' => 'O sistema escolhe sozinho ao cadastrar. Só mude se a fonte deixou de ter feed.']) ?>
                <?= campo('editoria_id', 'Editoria sugerida', $valores, $erros, ['tipo' => 'select', 'opcoes' => $editorias,
                    'ajuda' => 'Vale para tudo que vier desta fonte. Na Mesa você ainda pode trocar.']) ?>
                <?= campo('intervalo_min', 'Olhar a cada (minutos)', $valores, $erros, ['tipo' => 'number', 'min' => Fontes::INTERVALO_MINIMO, 'max' => 1440,
                    'ajuda' => 'No mínimo ' . Fontes::INTERVALO_MINIMO . ' minutos, para não sobrecarregar o site.']) ?>
                <?= campo('palavras_bloqueio', 'Ignorar títulos com', $valores, $erros, ['maxlength' => 500,
                    'ajuda' => 'Opcional. Palavras separadas por vírgula. Exemplo: horóscopo, sorteio.']) ?>
            </div>

            <fieldset class="grupo" data-so-html>
                <legend>Seletores da página</legend>
                <p class="campo__ajuda">Use quando o teste mostrar itens errados. Aceita tag, .classe, #id e tag.classe. Para algo dentro de outra coisa, separe por espaço: <code>div.lista a</code>. Deixe em branco para o sistema tentar o padrão.</p>
                <div class="grade-campos grade-campos--3">
                    <?= campo('seletor_item', 'Cada notícia', $valores, $erros, ['maxlength' => 255, 'placeholder' => 'article']) ?>
                    <?= campo('seletor_link', 'Link da notícia', $valores, $erros, ['maxlength' => 255, 'placeholder' => 'h2 a']) ?>
                    <?= campo('seletor_titulo', 'Título', $valores, $erros, ['maxlength' => 255, 'placeholder' => 'h2']) ?>
                </div>
            </fieldset>

            <?= opcao('ativo', 'Fonte ativa', $valores, 'Desligue para pausar a coleta sem apagar a fonte.') ?>

            <div class="campo">
                <span class="campo__rotulo">Portais que usam esta fonte</span>
                <?php if ($ligados): ?>
                    <div class="chips">
                    <?php foreach ($ligados as $p): ?>
                        <a class="etiqueta etiqueta--lapis" href="<?= e(rota('portal', ['id' => $p['id']])) ?>#fontes"><?= e($p['nome']) ?><?= $p['palavras_exigidas'] ? ' (só com: ' . e($p['palavras_exigidas']) . ')' : '' ?></a>
                    <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="campo__ajuda">Nenhum portal. Ligue a fonte na aba Fontes de um portal.</p>
                <?php endif; ?>
            </div>

            <section class="teste" aria-labelledby="teste-t">
                <div class="teste__cabeca">
                    <h2 id="teste-t">Testar a fonte</h2>
                    <button class="botao" type="button" data-testar-formulario>Testar fonte</button>
                </div>
                <div class="teste__resultado" data-resultado-teste aria-live="polite">
                    <p class="ajuda">Mostra os 10 primeiros itens que seriam coletados, com os seletores acima, mesmo antes de salvar.</p>
                </div>
            </section>
        </div>
    </div>
    <div class="formulario__rodape">
        <button class="botao botao--primario" type="submit">Salvar fonte</button>
        <a class="botao" href="<?= e(rota('fontes')) ?>">Cancelar</a>
        <button class="botao botao--perigo" type="button" data-abrir="dlg-excluir-fonte" data-id="<?= (int) $id ?>" data-nome="<?= e($fonte['nome']) ?>">Excluir fonte</button>
    </div>
</form>

<dialog class="dialogo" id="dlg-excluir-fonte" aria-labelledby="dlg-excluir-fonte-t">
    <form method="post">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="">
        <div class="dialogo__corpo">
            <h2 id="dlg-excluir-fonte-t">Excluir <span data-preencher="nome"></span>?</h2>
            <p>A fonte sai de todos os portais. As pautas que ela já trouxe continuam na Mesa.</p>
        </div>
        <div class="dialogo__rodape">
            <button class="botao" type="button" data-fechar>Cancelar</button>
            <button class="botao botao--perigo-cheio" type="submit">Excluir fonte</button>
        </div>
    </form>
</dialog>
