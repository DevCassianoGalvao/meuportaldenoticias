<?php
declare(strict_types=1);

/**
 * Aba Aparência do formulário de portal (incluída por portal.php). Usa $valores e $erros.
 * Comportamento em assets/js/aparencia.js; cards em assets/js/cards.js. Especificação: docs/05.
 */

$visual = Cards::visualDoPortal($valores);
$visual['slug'] = $valores['slug'] ?? 'novo-portal';
$editoriasPrevia = Db::all('SELECT nome FROM editorias WHERE ativo = 1 ORDER BY ordem, nome');
$fotosExemplo = [url('assets/img/exemplo-1.jpg'), url('assets/img/exemplo-2.jpg')];
$templateAtual = $visual['template'];
?>
<div class="aba-painel" role="tabpanel" id="painel-aparencia" aria-labelledby="aba-aparencia" data-painel="aparencia" hidden>
<div class="aparencia" id="aparencia"
     data-visual="<?= e(json_encode($visual, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
     data-fotos="<?= e(json_encode($fotosExemplo, JSON_UNESCAPED_SLASHES)) ?>">

    <div class="aparencia__ajustes formulario">
        <fieldset class="grupo">
            <legend>Modelo do card</legend>
            <div class="modelos">
                <?php foreach (Cards::TEMPLATES as $slug => [$nome, $descricao]): ?>
                    <label class="modelo">
                        <input class="modelo__radio" type="radio" name="template" value="<?= e($slug) ?>"<?= marcado($templateAtual === $slug) ?>>
                        <span class="modelo__palco" data-miniatura="<?= e($slug) ?>" aria-hidden="true"></span>
                        <span class="modelo__nome"><?= e($nome) ?></span>
                        <span class="so-leitor"><?= e($descricao) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div class="grade-campos">
            <div class="campo">
                <label for="c-template_story">Modelo do Story</label>
                <select id="c-template_story" name="template_story">
                    <option value="">O mesmo do feed</option>
                    <?php foreach (Cards::TEMPLATES as $slug => [$nome]): ?>
                        <option value="<?= e($slug) ?>"<?= (($visual['templateStory'] ?? null) === $slug) ? ' selected' : '' ?>><?= e($nome) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="campo__ajuda">Escolha outro modelo só para o Story e compare na prévia ao lado.</p>
            </div>
            <div class="campo">
                <label for="c-alinhamento_card">Alinhamento do texto</label>
                <select id="c-alinhamento_card" name="alinhamento_card">
                    <option value="esquerda"<?= (($visual['alinhamento'] ?? 'esquerda') === 'esquerda') ? ' selected' : '' ?>>À esquerda</option>
                    <option value="centro"<?= (($visual['alinhamento'] ?? '') === 'centro') ? ' selected' : '' ?>>Centralizado</option>
                </select>
                <p class="campo__ajuda">Vale para o título, a editoria e o rodapé do card.</p>
            </div>
        </div>

        <hr class="divisor">
        <h2 class="secao-titulo">Cores</h2>
        <div class="cores">
            <?php foreach (['cor_primaria' => 'Cor principal', 'cor_secundaria' => 'Cor de apoio', 'cor_texto' => 'Texto sobre a principal'] as $k => $r): ?>
                <div class="cor">
                    <label for="c-<?= e($k) ?>" class="campo__rotulo"><?= e($r) ?></label>
                    <div class="cor__campo">
                        <input type="color" id="c-<?= e($k) ?>" name="<?= e($k) ?>" value="<?= e(strtolower((string) $valores[$k])) ?>" data-cor-hex="hex-<?= e($k) ?>">
                        <code id="hex-<?= e($k) ?>"><?= e(strtoupper((string) $valores[$k])) ?></code>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="acoes">
            <button class="botao botao--pequeno" type="button" id="sugerir-cores">Sugerir cores do logo</button>
            <span class="campo__ajuda" id="aviso-sugestao" role="status" hidden></span>
        </div>
        <p class="aviso aviso--atencao" id="aviso-contraste" hidden>
            O texto pode ficar difícil de ler sobre a cor principal (contraste <span data-razao></span>:1; o mínimo recomendado é 4,5:1).
        </p>

        <hr class="divisor">
        <h2 class="secao-titulo">Tipografia</h2>
        <div class="grade-campos">
            <div class="campo">
                <label for="c-tipografia_titulo">Fonte do título</label>
                <select id="c-tipografia_titulo" name="tipografia_titulo">
                    <?php foreach (Cards::FONTES_TITULO as $slug => [$nome, $familia]): ?>
                        <option value="<?= e($slug) ?>" data-familia="<?= e($familia) ?>"<?= escolhido($valores['tipografia_titulo'] ?? 'anton', $slug) ?>><?= e($nome) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="campo">
                <label for="c-tipografia_apoio">Fonte da editoria e do rodapé</label>
                <select id="c-tipografia_apoio" name="tipografia_apoio">
                    <?php foreach (Cards::FONTES_APOIO as $slug => [$nome, $familia]): ?>
                        <option value="<?= e($slug) ?>" data-familia="<?= e($familia) ?>"<?= escolhido($valores['tipografia_apoio'] ?? 'source-sans', $slug) ?>><?= e($nome) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <?= opcao('titulo_caixa_alta', 'Título em letras maiúsculas', $valores) ?>

        <hr class="divisor">
        <h2 class="secao-titulo">Rodapé do card</h2>
        <div class="grade-campos">
            <?= campo('chamada_card', 'Chamada', $valores, $erros, ['maxlength' => 40,
                'ajuda' => 'Aparece no canto do rodapé. Deixe em branco para não mostrar.']) ?>
        </div>
        <?= opcao('mostrar_data', 'Mostrar a data', $valores) ?>

        <hr class="divisor">
        <h2 class="secao-titulo">Logo</h2>
        <?php foreach (['logo' => ['Logo', 'PNG com fundo transparente funciona melhor. Com logo, o card mostra só o logo, sem moldura. Sem logo, ele mostra o nome do portal.'],
                        'logo_negativo' => ['Logo para fundo escuro (opcional)', 'Versão clara do logo, para fotos escuras. Se existir, os cards usam ela no lugar do logo comum.']] as $campoLogo => [$rotLogo, $ajudaLogo]): ?>
            <div class="campo<?= isset($erros[$campoLogo]) ? ' campo--erro' : '' ?>">
                <span class="campo__rotulo"><?= e($rotLogo) ?></span>
                <div class="pre-logo">
                    <div class="pre-logo__caixa<?= $campoLogo === 'logo_negativo' ? ' pre-logo__caixa--escura' : '' ?>" id="pre-<?= e($campoLogo) ?>">
                        <?php if (!empty($valores[$campoLogo])): ?><img src="<?= e(url_upload($valores[$campoLogo])) ?>" alt="<?= e($rotLogo) ?> atual"><?php else: ?>Sem logo<?php endif; ?>
                    </div>
                    <div>
                        <label class="so-leitor" for="c-<?= e($campoLogo) ?>">Enviar <?= e(mb_strtolower($rotLogo)) ?></label>
                        <input type="file" id="c-<?= e($campoLogo) ?>" name="<?= e($campoLogo) ?>" accept="image/png,image/jpeg,image/webp" data-previa="pre-<?= e($campoLogo) ?>">
                        <p class="campo__ajuda"><?= e($ajudaLogo) ?> Até 10 MB.</p>
                        <?php if (!empty($valores[$campoLogo])): ?>
                            <input type="hidden" name="remover_<?= e($campoLogo) ?>" value="">
                            <button class="botao botao--pequeno" type="button" data-remover-logo="remover_<?= e($campoLogo) ?>">Remover <?= $campoLogo === 'logo' ? 'logo' : 'logo para fundo escuro' ?></button>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (isset($erros[$campoLogo])): ?><p class="campo__erro"><?= e($erros[$campoLogo]) ?></p><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <section class="aparencia__previa" aria-label="Prévia dos cards">
        <div class="previa-controles">
            <div class="campo">
                <label for="previa-titulo">Título de teste</label>
                <textarea id="previa-titulo" rows="2" maxlength="160"></textarea>
                <div class="acoes">
                    <button class="botao botao--pequeno" type="button" data-titulo-exemplo="curto">Curto</button>
                    <button class="botao botao--pequeno" type="button" data-titulo-exemplo="medio">Médio</button>
                    <button class="botao botao--pequeno" type="button" data-titulo-exemplo="longo">Longo</button>
                </div>
            </div>
            <div class="grade-campos grade-campos--3">
                <div class="campo">
                    <label for="previa-foto">Foto de teste</label>
                    <select id="previa-foto">
                        <option value="<?= e($fotosExemplo[0]) ?>">Serra ao entardecer</option>
                        <option value="<?= e($fotosExemplo[1]) ?>">Serra de dia</option>
                        <option value="arquivo">Foto do computador</option>
                    </select>
                    <label class="so-leitor" for="previa-foto-arquivo">Escolher foto do computador</label>
                    <input type="file" id="previa-foto-arquivo" accept="image/png,image/jpeg,image/webp">
                </div>
                <div class="campo">
                    <label for="previa-editoria">Editoria</label>
                    <select id="previa-editoria">
                        <?php foreach ($editoriasPrevia as $ed): ?><option><?= e($ed['nome']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="acoes">
                <label class="opcao"><input type="checkbox" id="previa-urgente"><span class="opcao__texto">Como urgente</span></label>
                <label class="opcao"><input type="checkbox" id="previa-seguranca" checked><span class="opcao__texto">Mostrar áreas cobertas no Story</span></label>
            </div>
            <p class="aviso aviso--erro" id="aviso-titulo" hidden>Esse título não cabe no modelo nem no tamanho mínimo. Na aprovação, a IA ou você precisarão encurtá-lo.</p>
        </div>

        <div class="previas">
            <figure class="previa">
                <div class="previa__palco" id="palco-feed"></div>
                <figcaption class="previa__legenda">
                    Feed, 1080 × 1350
                    <button class="botao botao--pequeno" type="button" data-baixar="feed">Baixar em JPEG</button>
                </figcaption>
            </figure>
            <figure class="previa previa--story">
                <div class="previa__palco" id="palco-story"></div>
                <figcaption class="previa__legenda">
                    Story, 1080 × 1920
                    <button class="botao botao--pequeno" type="button" data-baixar="story">Baixar em JPEG</button>
                </figcaption>
            </figure>
        </div>
        <p class="campo__ajuda">A prévia muda na hora, mas só fica valendo depois de salvar o portal.</p>
    </section>
</div>
</div>
