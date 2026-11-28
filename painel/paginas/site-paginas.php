<?php
declare(strict_types=1);

/** Páginas institucionais do site de um portal (Sobre, Contato, Privacidade, Anuncie e outras). docs/10 */

$portal = Portais::obter((int) ($_GET['id'] ?? post_int('portal_id', 0, PHP_INT_MAX, 0)));
if (!$portal) {
    flash('erro', 'Esse portal não existe mais.');
    redirecionar(rota('portais'));
}
$pid = (int) $portal['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = post('acao');
    $id = post_int('id', 0, PHP_INT_MAX, 0);
    try {
        if ($acao === 'salvar') {
            $titulo = post('titulo');
            $slug = slugificar(post('slug') ?: $titulo);
            $conteudo = Ia\Jornalista::htmlPermitido((string) ($_POST['conteudo'] ?? ''));
            if ($titulo === '' || mb_strlen($titulo) > 160) {
                throw new RuntimeException('Informe o título, com até 160 caracteres.');
            }
            if ($conteudo === '') {
                throw new RuntimeException('Escreva o texto da página.');
            }
            if (Db::val('SELECT 1 FROM paginas_site WHERE portal_id = ? AND slug = ? AND id <> ?', [$pid, $slug, $id])) {
                throw new RuntimeException('Já existe uma página com esse endereço.');
            }
            $dados = ['titulo' => $titulo, 'slug' => mb_substr($slug, 0, 80), 'conteudo' => $conteudo, 'atualizado_em' => agora()];
            if ($id) {
                Db::update('paginas_site', $dados, 'id = ? AND portal_id = ?', [$id, $pid]);
            } else {
                Db::insert('paginas_site', $dados + ['portal_id' => $pid]);
            }
            flash('ok', 'Página salva.');
        } elseif ($acao === 'excluir') {
            Db::exec('DELETE FROM paginas_site WHERE id = ? AND portal_id = ?', [$id, $pid]);
            flash('ok', 'Página excluída.');
        } elseif ($acao === 'padrao') {
            Site\Site::criarPaginasPadrao($portal);
            flash('ok', 'As páginas que faltavam foram criadas.');
        }
        Site\Site::limparCache($pid);
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
    }
    redirecionar(rota('site-paginas', ['id' => $pid]));
}

$paginas = Db::all('SELECT * FROM paginas_site WHERE portal_id = ? ORDER BY id', [$pid]);
$editar = isset($_GET['editar']) ? Db::one('SELECT * FROM paginas_site WHERE id = ? AND portal_id = ?', [(int) $_GET['editar'], $pid]) : null;
$titulo_pagina = 'Páginas do site: ' . $portal['nome'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Páginas do site</h1>
        <p><?= e($portal['nome']) ?>. Aparecem no rodapé do site e ajudam na aprovação do AdSense.</p>
    </div>
    <div class="cabecalho__acoes">
        <a class="botao" href="<?= e(rota('portal', ['id' => $pid])) ?>#site">Voltar para o portal</a>
        <a class="botao botao--primario" href="<?= e(rota('site-paginas', ['id' => $pid, 'editar' => 0])) ?>#editor">Nova página</a>
    </div>
</header>

<section class="painel">
    <?php if (!$paginas): ?>
        <div class="vazio"><h2>Nenhuma página</h2><p>Crie as quatro páginas básicas: Sobre, Contato, Política de privacidade e Anuncie.</p>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="padrao"><input type="hidden" name="portal_id" value="<?= $pid ?>"><button class="botao botao--primario" type="submit">Criar páginas básicas</button></form></div>
    <?php else: ?>
    <div class="tabela-rolagem"><table class="tabela tabela--cartoes">
        <thead><tr><th scope="col">Página</th><th scope="col">Endereço</th><th scope="col">Atualizada</th><th scope="col"><span class="so-leitor">Ações</span></th></tr></thead>
        <tbody>
        <?php foreach ($paginas as $pg): ?>
            <tr>
                <td><strong><?= e($pg['titulo']) ?></strong></td>
                <td data-rotulo="Endereço">/pagina/<?= e($pg['slug']) ?></td>
                <td data-rotulo="Atualizada"><?= e(tempo_relativo($pg['atualizado_em'])) ?></td>
                <td class="tabela__acoes"><div class="acoes">
                    <a class="botao botao--pequeno" href="<?= e(rota('site-paginas', ['id' => $pid, 'editar' => $pg['id']])) ?>#editor">Editar</a>
                    <form method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="portal_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int) $pg['id'] ?>"><button class="botao botao--pequeno botao--perigo" type="submit">Excluir</button></form>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php if (isset($_GET['editar'])): $v = $editar ?? ['id' => 0, 'titulo' => '', 'slug' => '', 'conteudo' => '']; ?>
<form method="post" class="painel" id="editor" style="margin-top: var(--e4)">
    <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar"><input type="hidden" name="portal_id" value="<?= $pid ?>"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
    <div class="painel__corpo formulario">
        <h2 class="secao-titulo"><?= $v['id'] ? 'Editar página' : 'Nova página' ?></h2>
        <div class="grade-campos">
            <?= campo('titulo', 'Título', $v, [], ['maxlength' => 160, 'obrigatorio' => true]) ?>
            <?= campo('slug', 'Endereço', $v, [], ['maxlength' => 80, 'ajuda' => 'Fica /pagina/endereco. Em branco, usa o título.']) ?>
        </div>
        <?= campo('conteudo', 'Texto', $v, [], ['tipo' => 'textarea', 'linhas' => 14, 'largo' => true,
            'ajuda' => 'Aceita <p>, <h2>, <ul>, <li>, <strong> e <blockquote>. O resto é removido ao salvar.']) ?>
    </div>
    <div class="formulario__rodape"><button class="botao botao--primario" type="submit">Salvar página</button><a class="botao" href="<?= e(rota('site-paginas', ['id' => $pid])) ?>">Cancelar</a></div>
</form>
<?php endif; ?>
