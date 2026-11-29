<?php
declare(strict_types=1);

/** Criar e editar um portal. Abas: Dados, Aparência, Fontes, Agenda, Redação, Redes (site: fase 7). */

$id = post_int('id', 0, PHP_INT_MAX, 0) ?: (int) ($_GET['id'] ?? 0);
$portal = $id ? Portais::obter($id) : null;
if ($id && !$portal) {
    flash('erro', 'Esse portal não existe mais.');
    redirecionar(rota('portais'));
}

$valores = $portal ?? Portais::padrao();
$erros = [];

// qual aba mostra cada campo (para abrir a aba com erro)
$abaDoCampo = [
    'nome' => 'dados', 'cidade' => 'dados', 'uf' => 'dados', 'descricao' => 'dados',
    'logo' => 'aparencia', 'logo_negativo' => 'aparencia', 'chamada_card' => 'aparencia',
    'posts_dia_max' => 'agenda', 'hora_inicio' => 'agenda', 'hora_fim' => 'agenda', 'intervalo_min' => 'agenda',
    'tom_voz' => 'redacao', 'instrucoes_ia' => 'redacao', 'assinatura_legenda' => 'redacao',
    'postar_ig_feed' => 'redes', 'postar_ig_story' => 'redes', 'postar_fb' => 'redes', 'meta_pagina' => 'redes',
    'fontes_novas' => 'fontes',
    'dominio' => 'site', 'site_slogan' => 'site', 'adsense_cliente' => 'site', 'analytics_id' => 'site',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$dados, $erros] = Portais::lerFormulario($id ?: null);
    $logosEnviados = [];
    $logosRemovidos = [];
    foreach (['logo', 'logo_negativo'] as $campoLogo) {
        if (!empty($_FILES[$campoLogo]) && ($_FILES[$campoLogo]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                imagedestroy(carregar_imagem_enviada($_FILES[$campoLogo]));
                $logosEnviados[] = $campoLogo;
            } catch (RuntimeException $e) {
                $erros[$campoLogo] = $e->getMessage();
            }
        }
    }

    if (!$erros) {
        try {
            if ($portal) {
                Portais::atualizar($id, $dados);
            } else {
                $id = Portais::criar($dados);
            }
            foreach (['logo', 'logo_negativo'] as $campoLogo) {
                if (in_array($campoLogo, $logosEnviados, true)) {
                    Portais::trocarLogo($id, (string) salvar_imagem_enviada($campoLogo, 'portais/' . $id, str_replace('_', '-', $campoLogo)), $campoLogo);
                } elseif ($portal && post_bool('remover_' . $campoLogo)) {
                    Portais::removerLogo($id, $campoLogo);
                    $logosRemovidos[] = $campoLogo;
                }
            }
            if ($dados['tem_site']) {
                Site\Site::criarPaginasPadrao(Portais::obter($id));
                Site\Site::limparCache($id);
            }
            // Meta: testar, desligar ou ligar a Página escolhida
            $metaAcao = post('meta_acao');
            try {
                if ($portal && $metaAcao === 'testar') {
                    $funcionou = Meta\Conexao::testar($id);
                    flash($funcionou ? 'ok' : 'erro', $funcionou ? 'Conexão funcionando.' : 'A conexão falhou. Veja o motivo em Redes.');
                } elseif ($portal && $metaAcao === 'desligar') {
                    Meta\Conexao::desligar($id);
                    flash('ok', 'Página desligada deste portal. As publicações dele esperam na fila até ligar de novo.');
                } elseif ($portal && post('meta_pagina') !== '' && post('meta_pagina') !== (string) $portal['fb_page_id']) {
                    Meta\Conexao::ligar($id, post('meta_pagina'));
                    $st = Db::val('SELECT conexao_status FROM portais WHERE id = ?', [$id]);
                    flash($st === 'ok' ? 'ok' : 'erro', $st === 'ok' ? 'Página e Instagram ligados. Conexão testada.' : 'Liguei a Página, mas o teste falhou. Veja o motivo em Redes.');
                }
            } catch (RuntimeException $e) {
                flash('erro', $e->getMessage());
            }
            // fontes: palavras exigidas, remoções e endereços novos (o sistema abre cada um para descobrir o tipo)
            Fontes::salvarLigacoes($id, (array) ($_POST['ligacao_palavras'] ?? []), (array) ($_POST['ligacao_remover'] ?? []));
            if (trim(post('fontes_novas')) !== '') {
                foreach (Fontes::mensagensDoCadastro(Fontes::adicionarPorTexto(post('fontes_novas'), [$id])) as [$tipoMsg, $msg]) {
                    flash($tipoMsg, $msg);
                }
            }
            if ($dados['posts_dia_max'] * 2 > 40) {
                flash('atencao', 'Atenção: com ' . $dados['posts_dia_max'] . ' posts por dia, o portal pode chegar perto do limite de 50 publicações do Instagram em 24 horas.');
            }
            flash('ok', $portal
                ? ($logosRemovidos ? 'Logo removido. Os cards voltam a mostrar o nome do portal.' : 'Portal salvo.')
                : 'Portal criado. Agora envie o logo, ligue as fontes e conecte as redes.');
            redirecionar(rota('portal', ['id' => $id]) . (post('meta_acao') !== '' || post('meta_pagina') !== '' ? '#redes' : ($logosRemovidos ? '#aparencia' : '')));
        } catch (Throwable $e) {
            registrar_log('erro', 'portais', $e->getMessage());
            $erros['nome'] = 'Não consegui salvar: ' . $e->getMessage();
        }
    }
    $valores = array_merge($valores, $dados);
    $valores['fontes_novas'] = post('fontes_novas');
}

$abas = ['dados' => 'Dados', 'aparencia' => 'Aparência', 'fontes' => 'Fontes', 'agenda' => 'Agenda', 'redacao' => 'Redação', 'redes' => 'Redes', 'site' => 'Site'];
$abasComErro = array_unique(array_map(fn($c) => $abaDoCampo[$c] ?? 'dados', array_keys($erros)));
$abaInicial = $abasComErro[0] ?? 'dados';
$hora = fn(string $k) => substr((string) ($valores[$k] ?? ''), 0, 5);
$valores['hora_inicio'] = $hora('hora_inicio');
$valores['hora_fim'] = $hora('hora_fim');
$titulo_pagina = $portal ? $portal['nome'] : 'Novo portal';
$estilos_extras = array_merge(
    ['assets/css/cards-fontes.css', 'assets/css/aparencia.css', 'assets/css/fontes.css', 'assets/templates/base.css'],
    array_map(fn($t) => "assets/templates/$t.css", array_keys(Cards::TEMPLATES))
);
$scripts_extras = ['assets/vendor/html-to-image/html-to-image.js', 'assets/js/cards.js', 'assets/js/aparencia.js', 'assets/js/fontes.js'];

$descricaoTom = [
    'informativo' => 'Sóbrio e direto, sem adjetivos de valor. É o padrão.',
    'popular'     => 'Próximo do leitor, palavras simples e frases curtas.',
    'plantao'     => 'Muito direto, o essencial primeiro. Para fatos em andamento.',
    'comunitario' => 'Acolhedor, foca no impacto nos bairros e nos moradores.',
    'explicativo' => 'Explica o contexto e o que muda para o leitor.',
    'leve'        => 'Descontraído, para cultura, turismo e curiosidades. Em temas sensíveis, a IA volta ao informativo.',
];
$ufs = ['' => 'Escolha'] + array_combine(Portais::UFS, Portais::UFS);
$statusCon = ['ok' => ['Conectado', 'ok'], 'erro' => ['Erro na conexão', 'erro'], 'nao_conectado' => ['Sem conexão', 'atencao']];
[$rotCon, $tipoCon] = $statusCon[$valores['conexao_status'] ?? 'nao_conectado'] ?? $statusCon['nao_conectado'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1><?= $portal ? e($portal['nome']) : 'Novo portal' ?></h1>
        <p><?= $portal ? 'Edite os dados, a agenda e o jeito de escrever deste portal.' : 'Comece pelo básico. Dá para ajustar o resto depois.' ?></p>
    </div>
    <div class="cabecalho__acoes">
        <a class="botao" href="<?= e(rota('portais')) ?>">Voltar para portais</a>
    </div>
</header>

<form method="post" enctype="multipart/form-data" class="painel" novalidate>
    <?= csrf_campo() ?>
    <?php if ($portal): ?><input type="hidden" name="id" value="<?= (int) $id ?>"><?php endif; ?>

    <div class="abas" role="tablist" aria-label="Seções do portal" data-aba-inicial="<?= e($abaInicial) ?>">
        <?php foreach ($abas as $k => $rotulo): ?>
            <button class="abas__aba" type="button" role="tab" id="aba-<?= e($k) ?>" aria-controls="painel-<?= e($k) ?>"
                    aria-selected="<?= $k === $abaInicial ? 'true' : 'false' ?>" data-aba="<?= e($k) ?>">
                <?= e($rotulo) ?><?php if (in_array($k, $abasComErro, true)): ?><span class="abas__marca" title="Tem campo para corrigir"></span><span class="so-leitor"> (corrigir)</span><?php endif; ?>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="painel__corpo">
        <?= resumo_erros($erros) ?>

        <!-- Dados -->
        <div class="aba-painel" role="tabpanel" id="painel-dados" aria-labelledby="aba-dados" data-painel="dados">
            <div class="formulario">
                <div class="grade-campos">
                    <?= campo('nome', 'Nome do portal', $valores, $erros, ['obrigatorio' => true, 'maxlength' => 120, 'largo' => true]) ?>
                    <?= campo('cidade', 'Cidade', $valores, $erros, ['maxlength' => 120]) ?>
                    <?= campo('uf', 'Estado', $valores, $erros, ['tipo' => 'select', 'opcoes' => $ufs]) ?>
                    <?= campo('descricao', 'Descrição', $valores, $erros, ['tipo' => 'textarea', 'linhas' => 3, 'maxlength' => 500, 'largo' => true,
                        'ajuda' => 'Uma ou duas frases sobre o portal. Ajuda a IA a entender o público e o assunto.']) ?>
                </div>

            </div>
        </div>

        <?php require __DIR__ . '/_aparencia.php'; ?>

        <?php require __DIR__ . '/_fontes_portal.php'; ?>

        <!-- Agenda -->
        <div class="aba-painel" role="tabpanel" id="painel-agenda" aria-labelledby="aba-agenda" data-painel="agenda" hidden>
            <div class="formulario">
                <div class="grade-campos grade-campos--3">
                    <?= campo('posts_dia_max', 'Posts por dia', $valores, $erros, ['tipo' => 'number', 'min' => 1, 'max' => 50,
                        'ajuda' => 'Média sugerida: 10.']) ?>
                    <?= campo('hora_inicio', 'Começa às', $valores, $erros, ['tipo' => 'time']) ?>
                    <?= campo('hora_fim', 'Termina às', $valores, $erros, ['tipo' => 'time']) ?>
                    <?= campo('intervalo_min', 'Minutos entre posts', $valores, $erros, ['tipo' => 'number', 'min' => 5, 'max' => 600,
                        'ajuda' => 'Espaço mínimo entre dois posts deste portal.']) ?>
                </div>
                <p class="aviso aviso--atencao" id="aviso-limite" hidden>Cada notícia usa 2 publicações no Instagram (feed e Stories). Com esse volume, o portal pode chegar perto do limite de 50 por dia da Meta.</p>
                <p class="campo__ajuda">Fora dessa janela de horário, os posts esperam até a manhã seguinte. O botão "Postar agora" ignora a janela.</p>
            </div>
        </div>

        <!-- Redação -->
        <div class="aba-painel" role="tabpanel" id="painel-redacao" aria-labelledby="aba-redacao" data-painel="redacao" hidden>
            <div class="formulario">
                <div class="campo">
                    <label for="c-tom_voz">Tom de voz</label>
                    <select id="c-tom_voz" name="tom_voz" aria-describedby="tom-ajuda">
                        <?php foreach (Portais::TONS as $k => $r): ?>
                            <option value="<?= e($k) ?>"<?= escolhido($valores['tom_voz'], $k) ?> data-descricao="<?= e($descricaoTom[$k]) ?>"><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="campo__ajuda" id="tom-ajuda"><?= e($descricaoTom[$valores['tom_voz']] ?? '') ?></p>
                </div>
                <?= campo('instrucoes_ia', 'Instruções para a IA', $valores, $erros, ['tipo' => 'textarea', 'linhas' => 5,
                    'ajuda' => 'Opcional. Por exemplo: "Público de Lumiar e São Pedro da Serra. Cite sempre o bairro quando a fonte informar."']) ?>
                <?= campo('assinatura_legenda', 'Linha fixa no fim da legenda', $valores, $erros, ['maxlength' => 300,
                    'ajuda' => 'Opcional. Aparece no fim de toda legenda deste portal.']) ?>
                <?= opcao('primeiro_comentario_ativo', 'Deixar um primeiro comentário convidando a opinar', $valores,
                    'A IA escreve uma pergunta curta ligada à notícia, sem hashtag.') ?>
            </div>
        </div>

        <!-- Redes -->
        <div class="aba-painel" role="tabpanel" id="painel-redes" aria-labelledby="aba-redes" data-painel="redes" hidden>
            <div class="formulario">
                <fieldset class="grupo<?= isset($erros['postar_ig_feed']) ? ' campo--erro' : '' ?>">
                    <legend>Onde este portal publica</legend>
                    <?= opcao('postar_ig_feed', 'Feed do Instagram', $valores, 'Card retrato, 1080 por 1350.') ?>
                    <?= opcao('postar_ig_story', 'Stories do Instagram', $valores, 'Card 1080 por 1920, com toda notícia.') ?>
                    <?= opcao('postar_fb', 'Página do Facebook', $valores, 'Foto com a legenda completa.') ?>
                    <?php if (isset($erros['postar_ig_feed'])): ?><p class="campo__erro"><?= e($erros['postar_ig_feed']) ?></p><?php endif; ?>
                </fieldset>
                <hr class="divisor">
                <div class="campo">
                    <span class="campo__rotulo">Conexão com Instagram e Facebook</span>
                    <div class="chips">
                        <?= etiqueta($rotCon, $tipoCon) ?>
                        <?php if (!empty($valores['ig_usuario'])): ?><?= etiqueta('@' . $valores['ig_usuario']) ?><?php endif; ?>
                        <?php if (!empty($valores['fb_page_nome'])): ?><?= etiqueta($valores['fb_page_nome']) ?><?php endif; ?>
                    </div>
                    <?php if (!empty($valores['conexao_erro']) && ($valores['conexao_status'] ?? '') === 'erro'): ?>
                        <p class="campo__erro"><?= e($valores['conexao_erro']) ?></p>
                    <?php endif; ?>
                </div>
                <?php if ($portal): $contasMeta = Meta\Conexao::contas(); ?>
                    <div class="campo">
                        <label for="c-meta_pagina">Página e Instagram deste portal</label>
                        <?php if ($contasMeta): ?>
                            <select id="c-meta_pagina" name="meta_pagina">
                                <option value="">Escolha</option>
                                <?php foreach ($contasMeta as $c): ?>
                                    <option value="<?= e($c['id']) ?>"<?= escolhido($portal['fb_page_id'], $c['id']) ?><?= $c['ig_id'] ? '' : ' disabled' ?>>
                                        <?= e($c['nome'] . ($c['ig_id'] ? ' + @' . $c['ig_usuario'] : ' (sem Instagram comercial)')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="campo__ajuda">Ao salvar o portal, o sistema liga a Página e testa a conexão. Para ligar vários portais de uma vez, use o <a href="<?= e(rota('conectar')) ?>#passo-6">assistente de conexão</a>.</p>
                        <?php else: ?>
                            <p class="campo__ajuda">Ainda não há Páginas. O <a href="<?= e(rota('conectar')) ?>">assistente de conexão</a> mostra o caminho, do app na Meta até ligar este portal.</p>
                        <?php endif; ?>
                    </div>
                    <?php if ($portal['fb_page_id']): ?>
                        <div class="acoes">
                            <button class="botao botao--pequeno" type="submit" name="meta_acao" value="testar">Testar conexão</button>
                            <button class="botao botao--pequeno botao--perigo" type="submit" name="meta_acao" value="desligar">Desligar a Página deste portal</button>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <!-- Site -->
        <div class="aba-painel" role="tabpanel" id="painel-site" aria-labelledby="aba-site" data-painel="site" hidden>
            <div class="formulario">
                <?= opcao('tem_site', 'Este portal tem site', $valores, 'As notícias aprovadas também saem no site, no mesmo horário do feed do Instagram, e a legenda ganha o "Leia mais" com o link.') ?>
                <div class="grade-campos">
                    <?= campo('dominio', 'Domínio', $valores, $erros, ['maxlength' => 190, 'placeholder' => 'friburgoagora.com.br',
                        'ajuda' => 'Sem https e sem www. No cPanel, crie o domínio com a raiz na pasta site/ da rede. Passo a passo na ajuda, em "Site dos portais".']) ?>
                    <?= campo('site_slogan', 'Frase do site', $valores, $erros, ['maxlength' => 160, 'placeholder' => 'As notícias de Nova Friburgo']) ?>
                    <?= campo('adsense_cliente', 'Google AdSense', $valores, $erros, ['maxlength' => 40, 'placeholder' => 'ca-pub-…', 'ajuda' => 'Opcional. Só o código do cliente.']) ?>
                    <?= campo('analytics_id', 'Google Analytics', $valores, $erros, ['maxlength' => 40, 'placeholder' => 'G-…', 'ajuda' => 'Opcional.']) ?>
                </div>
                <?php if ($portal && $portal['tem_site']): ?>
                    <div class="acoes">
                        <a class="botao" href="<?= e(rota('site-paginas', ['id' => $portal['id']])) ?>">Páginas do site</a>
                        <a class="botao" href="<?= e(rota('site-anuncios', ['id' => $portal['id']])) ?>">Anúncios</a>
                        <?php if ($portal['dominio']): ?><a class="botao" href="https://<?= e($portal['dominio']) ?>/" target="_blank" rel="noopener">Abrir o site</a><?php endif; ?>
                    </div>
                    <?php $vis = (int) Db::val('SELECT COALESCE(SUM(visualizacoes), 0) FROM visitas_diarias WHERE portal_id = ? AND dia >= ?', [$portal['id'], date('Y-m-d', strtotime('-6 days'))]); ?>
                    <p class="campo__ajuda"><?= number_format($vis, 0, ',', '.') ?> visualizações nos últimos 7 dias (sem contar robôs).</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="formulario__rodape">
        <button class="botao botao--primario" type="submit" data-ocupar="Salvando…"><?= $portal ? 'Salvar portal' : 'Criar portal' ?></button>
        <a class="botao" href="<?= e(rota('portais')) ?>">Cancelar</a>
    </div>
</form>

<?php require __DIR__ . '/_dialogo_resultado.php'; ?>
