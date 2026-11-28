<?php
declare(strict_types=1);

/** Lista de portais e ações rápidas: duplicar, arquivar, restaurar e excluir. */

$verArquivados = ($_GET['arquivados'] ?? '') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = post('acao');
    $id = post_int('id', 0, PHP_INT_MAX, 0);
    $portal = $id ? Portais::obter($id) : null;

    try {
        if (!$portal) {
            throw new RuntimeException('Esse portal não existe mais.');
        }
        switch ($acao) {
            case 'duplicar':
                $nome = post('novo_nome');
                if ($nome === '' || mb_strlen($nome) > 120) {
                    throw new RuntimeException('Informe o nome do novo portal, com até 120 caracteres.');
                }
                if (Portais::nomeEmUso($nome, null)) {
                    throw new RuntimeException('Já existe um portal com esse nome.');
                }
                $novoId = Portais::duplicar($id, $nome);
                flash('ok', 'Portal duplicado. Falta enviar o logo e conectar as redes.');
                redirecionar(rota('portal', ['id' => $novoId]));
            case 'arquivar':
                Portais::arquivar($id);
                flash('ok', 'Portal arquivado. As coletas e a fila dele foram paradas.');
                break;
            case 'restaurar':
                Portais::restaurar($id);
                flash('ok', 'Portal restaurado.');
                redirecionar(rota('portais'));
            case 'excluir':
                if (mb_strtolower(post('confirma_nome')) !== mb_strtolower($portal['nome'])) {
                    throw new RuntimeException('O nome digitado não confere. Nada foi excluído.');
                }
                Portais::excluir($id);
                flash('ok', 'Portal excluído.');
                redirecionar(rota('portais', ['arquivados' => '1']));
        }
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
    }
    redirecionar(rota('portais', $verArquivados ? ['arquivados' => '1'] : []));
}

$portais = Portais::listar($verArquivados);
$totalAtivos = Portais::contar(false);
$totalArquivados = Portais::contar(true);

$conexao = [
    'ok'            => ['Conectado', 'ok'],
    'erro'          => ['Erro na conexão', 'erro'],
    'nao_conectado' => ['Sem conexão', 'atencao'],
];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Portais</h1>
        <p><?= $totalAtivos ?> ativo<?= $totalAtivos === 1 ? '' : 's' ?><?= $totalArquivados ? ", $totalArquivados arquivado" . ($totalArquivados === 1 ? '' : 's') : '' ?></p>
    </div>
    <div class="cabecalho__acoes">
        <nav class="filtro" aria-label="Filtro de portais">
            <a class="filtro__opcao<?= $verArquivados ? '' : ' filtro__opcao--ativo' ?>" href="<?= e(rota('portais')) ?>">Ativos</a>
            <a class="filtro__opcao<?= $verArquivados ? ' filtro__opcao--ativo' : '' ?>" href="<?= e(rota('portais', ['arquivados' => '1'])) ?>">Arquivados</a>
        </nav>
        <a class="botao botao--primario" href="<?= e(rota('portal')) ?>">Novo portal</a>
    </div>
</header>
<?php if (!$verArquivados): $semConexao = (int) Db::val("SELECT COUNT(*) FROM portais WHERE arquivado_em IS NULL AND (fb_page_id IS NULL OR conexao_status <> 'ok')"); if ($semConexao > 0): ?>
<p class="aviso aviso--atencao"><?= $semConexao === 1 ? '1 portal ainda não publica' : $semConexao . ' portais ainda não publicam' ?> no Instagram e no Facebook. <a href="<?= e(rota('conectar')) ?>">Abrir o assistente de conexão</a></p>
<?php endif; endif; ?>

<section class="painel">
<?php if (!$portais): ?>
    <div class="vazio">
        <?php if ($verArquivados): ?>
            <h2>Nenhum portal arquivado</h2>
            <p>Quando você arquivar um portal, ele fica aqui até ser restaurado ou excluído.</p>
        <?php else: ?>
            <h2>Nenhum portal ainda</h2>
            <p>Crie o primeiro portal com nome, cores e logo. Depois é só duplicá-lo para os próximos e trocar o que mudar.</p>
            <a class="botao botao--primario" href="<?= e(rota('portal')) ?>">Criar o primeiro portal</a>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="tabela-rolagem">
    <table class="tabela tabela--cartoes">
        <thead>
            <tr>
                <th scope="col">Portal</th>
                <th scope="col">Redes</th>
                <th scope="col">Site</th>
                <th scope="col" class="numeros">Posts hoje</th>
                <th scope="col"><span class="so-leitor">Ações</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($portais as $p): [$rotCon, $tipoCon] = $conexao[$p['conexao_status']] ?? $conexao['nao_conectado']; ?>
            <tr>
                <td>
                    <div class="portal">
                        <?= logo_portal($p) ?>
                        <div>
                            <a class="portal__nome" href="<?= e(rota('portal', ['id' => $p['id']])) ?>"><?= e($p['nome']) ?></a>
                            <div class="portal__sub"><?= e(trim(($p['cidade'] ?? '') . ($p['uf'] ? ', ' . $p['uf'] : ''))) ?: 'Sem cidade' ?></div>
                        </div>
                    </div>
                </td>
                <td data-rotulo="Redes">
                    <div class="chips">
                        <?= etiqueta($rotCon, $tipoCon) ?>
                        <?php if ($p['ig_usuario']): ?><?= etiqueta('@' . $p['ig_usuario']) ?><?php endif; ?>
                    </div>
                </td>
                <td data-rotulo="Site"><?= $p['tem_site'] ? e($p['dominio'] ?: 'Ligado, sem domínio') : '<span class="ajuda">Sem site</span>' ?></td>
                <td class="numeros" data-rotulo="Posts hoje"><?= (int) $p['posts_hoje'] ?></td>
                <td class="tabela__acoes">
                    <div class="acoes">
                        <a class="botao botao--pequeno" href="<?= e(rota('portal', ['id' => $p['id']])) ?>">Editar</a>
                    <?php if ($verArquivados): ?>
                        <form method="post"><?= csrf_campo() ?>
                            <input type="hidden" name="acao" value="restaurar"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                            <button class="botao botao--pequeno" type="submit">Restaurar</button>
                        </form>
                        <button class="botao botao--pequeno botao--perigo" type="button" data-abrir="dlg-excluir"
                                data-id="<?= (int) $p['id'] ?>" data-nome="<?= e($p['nome']) ?>">Excluir portal</button>
                    <?php else: ?>
                        <button class="botao botao--pequeno" type="button" data-abrir="dlg-duplicar"
                                data-id="<?= (int) $p['id'] ?>" data-nome="<?= e($p['nome']) ?>">Duplicar portal</button>
                        <button class="botao botao--pequeno" type="button" data-abrir="dlg-arquivar"
                                data-id="<?= (int) $p['id'] ?>" data-nome="<?= e($p['nome']) ?>">Arquivar portal</button>
                    <?php endif; ?>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>
</section>

<dialog class="dialogo" id="dlg-duplicar" aria-labelledby="dlg-duplicar-t">
    <form method="post">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="duplicar"><input type="hidden" name="id" value="">
        <div class="dialogo__corpo">
            <h2 id="dlg-duplicar-t">Duplicar <span data-preencher="nome"></span></h2>
            <p class="ajuda">Copia cores, tipografia, tom, agenda e fontes. O logo, a conexão com o Instagram e o Facebook e o domínio ficam para você configurar.</p>
            <div class="campo">
                <label for="novo_nome">Nome do novo portal</label>
                <input id="novo_nome" name="novo_nome" maxlength="120" required>
            </div>
        </div>
        <div class="dialogo__rodape">
            <button class="botao" type="button" data-fechar>Cancelar</button>
            <button class="botao botao--primario" type="submit">Duplicar portal</button>
        </div>
    </form>
</dialog>

<dialog class="dialogo" id="dlg-arquivar" aria-labelledby="dlg-arquivar-t">
    <form method="post">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="arquivar"><input type="hidden" name="id" value="">
        <div class="dialogo__corpo">
            <h2 id="dlg-arquivar-t">Arquivar <span data-preencher="nome"></span>?</h2>
            <p>O portal para de coletar notícias e de publicar, e os posts que estavam na fila são cancelados. Você pode restaurá-lo depois.</p>
        </div>
        <div class="dialogo__rodape">
            <button class="botao" type="button" data-fechar>Cancelar</button>
            <button class="botao botao--primario" type="submit">Arquivar portal</button>
        </div>
    </form>
</dialog>

<dialog class="dialogo" id="dlg-excluir" aria-labelledby="dlg-excluir-t">
    <form method="post">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="">
        <div class="dialogo__corpo">
            <h2 id="dlg-excluir-t">Excluir <span data-preencher="nome"></span>?</h2>
            <p>Apaga o portal, as versões, os cards e as métricas deste sistema. Os posts que já estão no Instagram e no Facebook continuam lá. Não dá para desfazer.</p>
            <div class="campo">
                <label for="confirma_nome">Digite o nome do portal para confirmar</label>
                <input id="confirma_nome" name="confirma_nome" autocomplete="off" required>
            </div>
        </div>
        <div class="dialogo__rodape">
            <button class="botao" type="button" data-fechar>Cancelar</button>
            <button class="botao botao--perigo-cheio" type="submit">Excluir portal</button>
        </div>
    </form>
</dialog>
