<?php
declare(strict_types=1);

/** Todas as fontes da rede: estado de cada coleta, teste, "Coletar agora", pausar e excluir. */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = post('acao');
    $id = post_int('id', 0, PHP_INT_MAX, 0);

    try {
        switch ($acao) {
            case 'adicionar':
                $portaisEscolhidos = array_map('intval', (array) ($_POST['portais'] ?? []));
                if (trim(post('urls')) === '') {
                    throw new RuntimeException('Cole pelo menos um endereço.');
                }
                $r = Fontes::adicionarPorTexto(post('urls'), $portaisEscolhidos);
                foreach (Fontes::mensagensDoCadastro($r) as [$tipo, $msg]) {
                    flash($tipo, $msg);
                }
                break;
            case 'alternar':
                $f = Fontes::obter($id);
                if (!$f) {
                    throw new RuntimeException('Essa fonte não existe mais.');
                }
                flash('ok', Fontes::alternarAtiva($id) ? 'Fonte reativada. A próxima coleta tenta de novo.' : 'Fonte pausada. Ela não coleta até você reativar.');
                break;
            case 'excluir':
                $f = Fontes::obter($id);
                if (!$f) {
                    throw new RuntimeException('Essa fonte não existe mais.');
                }
                Fontes::excluir($id);
                flash('ok', 'Fonte excluída. As pautas que ela já trouxe continuam na Mesa.');
                break;
        }
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
    }
    redirecionar(rota('fontes'));
}

$fontes = Fontes::listar();
$portaisAtivos = Portais::listar();
$alertasFontes = Alertas::abertos('fonte');
$funcionando = count(array_filter($fontes, fn($f) => (int) $f['ativo'] && (int) $f['erros_seguidos'] === 0));
$estilos_extras = ['assets/css/fontes.css'];
$scripts_extras = ['assets/js/fontes.js'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Fontes</h1>
        <p><?= count($fontes) ?> fonte<?= count($fontes) === 1 ? '' : 's' ?><?= $fontes ? ', ' . $funcionando . ' funcionando' : '' ?>. O sistema olha cada uma a cada 15 minutos ou mais.</p>
    </div>
    <div class="cabecalho__acoes">
        <button class="botao botao--primario" type="button" data-abrir="dlg-adicionar">Adicionar fontes</button>
    </div>
</header>

<?php foreach ($alertasFontes as $a): ?>
    <p class="aviso aviso--erro" role="alert"><?= e($a['mensagem']) ?></p>
<?php endforeach; ?>

<section class="painel" data-fontes data-api="<?= e(url('api/fonte.php')) ?>" data-csrf="<?= e(csrf_token()) ?>">
<?php if (!$fontes): ?>
    <div class="vazio">
        <h2>Nenhuma fonte ainda</h2>
        <p>Cole o endereço do site, do feed RSS ou da página de notícias. O sistema descobre sozinho como ler cada um.</p>
        <button class="botao botao--primario" type="button" data-abrir="dlg-adicionar">Adicionar fontes</button>
    </div>
<?php else: ?>
    <div class="tabela-rolagem">
    <table class="tabela tabela--cartoes">
        <thead>
            <tr>
                <th scope="col">Fonte</th>
                <th scope="col">Portais</th>
                <th scope="col">Estado</th>
                <th scope="col" class="numeros">Pautas</th>
                <th scope="col"><span class="so-leitor">Ações</span></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($fontes as $f): [$rotEstado, $tipoEstado] = Fontes::estado($f); ?>
            <tr>
                <td>
                    <a class="portal__nome" href="<?= e(rota('fonte', ['id' => $f['id']])) ?>"><?= e($f['nome']) ?></a>
                    <div class="portal__sub fonte__endereco"><?= etiqueta(Fontes::TIPOS[$f['tipo']] ?? $f['tipo']) ?> <?= e(Url::host($f['url'])) ?></div>
                </td>
                <td data-rotulo="Portais">
                    <?php if ($f['portais']): ?>
                        <div class="chips">
                        <?php foreach ($f['portais'] as $p): ?>
                            <a class="etiqueta etiqueta--lapis" href="<?= e(rota('portal', ['id' => $p['id']])) ?>#fontes"><?= e($p['nome']) ?></a>
                        <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <span class="ajuda">Nenhum. Sem portal ligado, a fonte não coleta.</span>
                    <?php endif; ?>
                </td>
                <td data-rotulo="Estado">
                    <?= etiqueta($rotEstado, $tipoEstado) ?>
                    <div class="portal__sub">
                        Última coleta: <?= e(tempo_relativo($f['ultima_coleta'])) ?>
                        <?php if ($f['ultimo_erro']): ?><br><span class="fonte__erro"><?= e($f['ultimo_erro']) ?></span><?php endif; ?>
                    </div>
                </td>
                <td class="numeros" data-rotulo="Pautas"><?= (int) $f['total_pautas'] ?></td>
                <td class="tabela__acoes">
                    <div class="acoes">
                        <button class="botao botao--pequeno" type="button" data-testar-fonte="<?= (int) $f['id'] ?>" data-nome="<?= e($f['nome']) ?>">Testar fonte</button>
                        <button class="botao botao--pequeno" type="button" data-coletar-fonte="<?= (int) $f['id'] ?>" data-nome="<?= e($f['nome']) ?>">Coletar agora</button>
                        <a class="botao botao--pequeno" href="<?= e(rota('fonte', ['id' => $f['id']])) ?>">Editar</a>
                        <form method="post"><?= csrf_campo() ?>
                            <input type="hidden" name="acao" value="alternar"><input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
                            <button class="botao botao--pequeno" type="submit"><?= (int) $f['ativo'] ? 'Pausar' : 'Reativar' ?></button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>
</section>

<dialog class="dialogo dialogo--largo" id="dlg-adicionar" aria-labelledby="dlg-adicionar-t">
    <form method="post">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="adicionar">
        <div class="dialogo__corpo">
            <h2 id="dlg-adicionar-t">Adicionar fontes</h2>
            <div class="campo">
                <label for="urls">Endereços, um por linha</label>
                <textarea id="urls" name="urls" rows="5" required placeholder="https://prefeitura.exemplo.gov.br/noticias"></textarea>
                <p class="campo__ajuda">Pode ser o site, a página de notícias ou o feed RSS. Até <?= Fontes::MAX_URLS_POR_VEZ ?> por vez.</p>
            </div>
            <?php if ($portaisAtivos): ?>
            <fieldset class="grupo">
                <legend>Ligar aos portais</legend>
                <?php foreach ($portaisAtivos as $p): ?>
                    <label class="opcao"><input type="checkbox" name="portais[]" value="<?= (int) $p['id'] ?>"><span class="opcao__texto"><?= e($p['nome']) ?></span></label>
                <?php endforeach; ?>
            </fieldset>
            <?php endif; ?>
        </div>
        <div class="dialogo__rodape">
            <button class="botao" type="button" data-fechar>Cancelar</button>
            <button class="botao botao--primario" type="submit" data-ocupar="Procurando…">Adicionar fontes</button>
        </div>
    </form>
</dialog>

<?php require __DIR__ . '/_dialogo_resultado.php'; ?>
