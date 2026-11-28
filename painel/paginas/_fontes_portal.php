<?php
declare(strict_types=1);

/**
 * Aba Fontes do cadastro do portal (incluída por portal.php).
 * Usa: $portal (ou null), $valores, $erros.
 */
$fontesDoPortal = $portal ? Fontes::doPortal((int) $portal['id']) : [];
?>
        <!-- Fontes -->
        <div class="aba-painel" role="tabpanel" id="painel-fontes" aria-labelledby="aba-fontes" data-painel="fontes" hidden
             data-fontes data-api="<?= e(url('api/fonte.php')) ?>" data-csrf="<?= e(csrf_token()) ?>">
            <div class="formulario">
                <?php if ($fontesDoPortal): ?>
                    <div class="campo">
                        <span class="campo__rotulo">Fontes deste portal</span>
                        <ul class="fontes-lista">
                        <?php foreach ($fontesDoPortal as $f): [$rotEstado, $tipoEstado] = Fontes::estado($f); $fid = (int) $f['id']; ?>
                            <li class="fonte-linha">
                                <div class="fonte-linha__titulo">
                                    <a class="portal__nome" href="<?= e(rota('fonte', ['id' => $fid])) ?>"><?= e($f['nome']) ?></a>
                                    <div class="chips">
                                        <?= etiqueta(Fontes::TIPOS[$f['tipo']] ?? $f['tipo']) ?>
                                        <?= etiqueta($rotEstado, $tipoEstado) ?>
                                        <span class="portal__sub"><?= e(Url::host($f['url'])) ?></span>
                                    </div>
                                </div>
                                <div class="campo fonte-linha__palavras">
                                    <label for="palavras-<?= $fid ?>">Só pré-marcar este portal com</label>
                                    <input id="palavras-<?= $fid ?>" name="ligacao_palavras[<?= $fid ?>]" maxlength="500"
                                           value="<?= e($f['palavras_exigidas'] ?? '') ?>" placeholder="Opcional. Ex.: Lumiar, São Pedro da Serra">
                                </div>
                                <div class="acoes fonte-linha__acoes">
                                    <button class="botao botao--pequeno" type="button" data-testar-fonte="<?= $fid ?>" data-nome="<?= e($f['nome']) ?>">Testar fonte</button>
                                    <label class="opcao opcao--pequena"><input type="checkbox" name="ligacao_remover[]" value="<?= $fid ?>"><span class="opcao__texto">Tirar deste portal</span></label>
                                </div>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                        <p class="campo__ajuda">Sem palavras, toda notícia da fonte vem marcada para este portal. Com palavras, só vem marcada quando o título ou o texto tiver alguma delas. Na Mesa você sempre pode mudar.</p>
                    </div>
                    <hr class="divisor">
                <?php endif; ?>

                <?= campo('fontes_novas', $fontesDoPortal ? 'Adicionar mais fontes' : 'Fontes de notícia', $valores, $erros, [
                    'tipo' => 'textarea', 'linhas' => 4, 'largo' => true,
                    'placeholder' => "https://prefeitura.exemplo.gov.br/noticias\nhttps://jornal.exemplo.com.br/feed",
                    'ajuda' => 'Cole um endereço por linha, até ' . Fontes::MAX_URLS_POR_VEZ . ' por vez. Pode ser o site, a página de notícias ou o feed RSS: ao salvar, o sistema abre cada um e descobre como ler. Se a fonte já existir na rede, só é ligada a este portal.',
                ]) ?>
            </div>
        </div>
