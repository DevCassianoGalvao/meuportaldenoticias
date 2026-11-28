<?php
declare(strict_types=1);

/** Criar e editar um portal. Abas: Dados, Agenda, Redação, Redes (aparência avançada: fase 2; fontes: fase 3; site: fase 7). */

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
    'nome' => 'dados', 'cidade' => 'dados', 'uf' => 'dados', 'descricao' => 'dados', 'logo' => 'dados',
    'posts_dia_max' => 'agenda', 'hora_inicio' => 'agenda', 'hora_fim' => 'agenda', 'intervalo_min' => 'agenda',
    'tom_voz' => 'redacao', 'instrucoes_ia' => 'redacao', 'assinatura_legenda' => 'redacao',
    'postar_ig_feed' => 'redes', 'postar_ig_story' => 'redes', 'postar_fb' => 'redes',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$dados, $erros] = Portais::lerFormulario($id ?: null);
    $temLogo = !empty($_FILES['logo']) && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($temLogo) {
        try {
            imagedestroy(carregar_imagem_enviada($_FILES['logo']));
        } catch (RuntimeException $e) {
            $erros['logo'] = $e->getMessage();
        }
    }

    if (!$erros) {
        try {
            if ($portal) {
                Portais::atualizar($id, $dados);
            } else {
                $id = Portais::criar($dados);
            }
            if ($temLogo) {
                Portais::trocarLogo($id, (string) salvar_imagem_enviada('logo', 'portais/' . $id, 'logo'));
            } elseif ($portal && post_bool('remover_logo')) {
                Portais::removerLogo($id);
            }
            if ($dados['posts_dia_max'] * 2 > 40) {
                flash('atencao', 'Atenção: com ' . $dados['posts_dia_max'] . ' posts por dia, o portal pode chegar perto do limite de 50 publicações do Instagram em 24 horas.');
            }
            flash('ok', $portal ? 'Portal salvo.' : 'Portal criado. Agora envie o logo e conecte as redes.');
            redirecionar(rota('portal', ['id' => $id]));
        } catch (Throwable $e) {
            registrar_log('erro', 'portais', $e->getMessage());
            $erros['nome'] = 'Não consegui salvar: ' . $e->getMessage();
        }
    }
    $valores = array_merge($valores, $dados);
}

$abas = ['dados' => 'Dados', 'agenda' => 'Agenda', 'redacao' => 'Redação', 'redes' => 'Redes'];
$abasComErro = array_unique(array_map(fn($c) => $abaDoCampo[$c] ?? 'dados', array_keys($erros)));
$abaInicial = $abasComErro[0] ?? 'dados';
$hora = fn(string $k) => substr((string) ($valores[$k] ?? ''), 0, 5);
$valores['hora_inicio'] = $hora('hora_inicio');
$valores['hora_fim'] = $hora('hora_fim');
$titulo_pagina = $portal ? $portal['nome'] : 'Novo portal';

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

                <hr class="divisor">
                <h2 class="secao-titulo">Cores e logo</h2>
                <div class="cores">
                    <?php foreach (['cor_primaria' => 'Cor principal', 'cor_secundaria' => 'Cor de apoio', 'cor_texto' => 'Cor do texto sobre a principal'] as $k => $r): ?>
                        <div class="cor">
                            <label for="c-<?= e($k) ?>" class="campo__rotulo"><?= e($r) ?></label>
                            <div class="cor__campo">
                                <input type="color" id="c-<?= e($k) ?>" name="<?= e($k) ?>" value="<?= e(strtolower((string) $valores[$k])) ?>" data-cor-hex="hex-<?= e($k) ?>">
                                <code id="hex-<?= e($k) ?>"><?= e(strtoupper((string) $valores[$k])) ?></code>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="campo__ajuda">Os modelos de card e a escolha da tipografia chegam na próxima fase. Estas cores já são usadas neles.</p>

                <div class="campo<?= isset($erros['logo']) ? ' campo--erro' : '' ?>">
                    <span class="campo__rotulo">Logo</span>
                    <div class="pre-logo">
                        <div class="pre-logo__caixa" id="pre-logo">
                            <?php if (!empty($valores['logo'])): ?><img src="<?= e(url_upload($valores['logo'])) ?>" alt="Logo atual de <?= e($valores['nome']) ?>"><?php else: ?>Sem logo<?php endif; ?>
                        </div>
                        <div>
                            <label class="so-leitor" for="c-logo">Enviar logo</label>
                            <input type="file" id="c-logo" name="logo" accept="image/png,image/jpeg,image/webp" data-previa="pre-logo">
                            <p class="campo__ajuda">PNG com fundo transparente funciona melhor. Até 10 MB.</p>
                            <?php if (!empty($valores['logo'])): ?>
                                <?= opcao('remover_logo', 'Remover o logo atual', []) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (isset($erros['logo'])): ?><p class="campo__erro"><?= e($erros['logo']) ?></p><?php endif; ?>
                </div>
            </div>
        </div>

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
                    <p class="campo__ajuda">O botão "Conectar com Facebook" chega na fase 5. Antes disso você só precisa deixar cada Instagram como conta comercial e ligado a uma Página.</p>
                </div>
            </div>
        </div>
    </div>

    <div class="formulario__rodape">
        <button class="botao botao--primario" type="submit"><?= $portal ? 'Salvar portal' : 'Criar portal' ?></button>
        <a class="botao" href="<?= e(rota('portais')) ?>">Cancelar</a>
    </div>
</form>
