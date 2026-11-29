<?php
declare(strict_types=1);

/** Ajustes: IA, E-mail, Meta, Editorias, Senha e Registro. Aqui só campos e gravação; as chamadas reais entram nas fases 4 a 6. */

const PROVEDORES = ['anthropic' => 'Anthropic (Claude)', 'openai' => 'OpenAI (GPT)', 'gemini' => 'Google (Gemini)'];
const MODELOS_PADRAO = ['anthropic' => 'claude-haiku-5-5', 'openai' => 'gpt-6-luna', 'gemini' => 'gemini-3.1-flash-lite'];

/** Grava um segredo só se algo foi digitado; vazio mantém o atual. */
function salvar_segredo(string $campo, string $chave): void
{
    $v = trim((string) ($_POST[$campo] ?? ''));
    if ($v !== '') {
        cfg_salvar($chave, $v, true);
    }
}

function numero_decimal(string $v): ?float
{
    $v = str_replace(',', '.', trim($v));
    return $v !== '' && is_numeric($v) && (float) $v >= 0 ? (float) $v : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = post('acao');
    $aba = 'ia';
    try {
        switch ($acao) {
            case 'salvar_ia':
                $aba = 'ia';
                $prov = post('ia_provedor');
                if (!isset(PROVEDORES[$prov])) {
                    throw new RuntimeException('Escolha um provedor de IA da lista.');
                }
                cfg_salvar('ia_provedor', $prov);
                $precos = [];
                foreach (PROVEDORES as $k => $_) {
                    $modelo = post("ia_modelo_$k", MODELOS_PADRAO[$k]);
                    if (!preg_match('/^[A-Za-z0-9._:\/-]{2,80}$/', $modelo)) {
                        throw new RuntimeException('O nome do modelo de ' . PROVEDORES[$k] . ' tem caracteres que não são aceitos.');
                    }
                    cfg_salvar("ia_modelo_$k", $modelo);
                    salvar_segredo("ia_chave_$k", "ia_chave_$k");
                    $entrada = numero_decimal(post("ia_preco_entrada_$k"));
                    $saida = numero_decimal(post("ia_preco_saida_$k"));
                    if ($entrada !== null && $saida !== null) {
                        $precos[$modelo] = ['entrada' => $entrada, 'saida' => $saida];
                    }
                }
                cfg_salvar('ia_precos', json_encode($precos, JSON_UNESCAPED_UNICODE));
                $limite = numero_decimal(post('ia_limite_mensal_usd'));
                cfg_salvar('ia_limite_mensal_usd', $limite !== null ? (string) $limite : '');
                $busca = post('busca_provedor');
                cfg_salvar('busca_provedor', isset(Fotos\Busca::PROVEDORES[$busca]) ? $busca : '');
                salvar_segredo('busca_chave', 'busca_chave');
                flash('ok', 'Ajustes de IA salvos.');
                break;

            case 'salvar_email':
                $aba = 'email';
                $rem = post('brevo_remetente_email');
                $dest = post('alerta_email_destino');
                if (!filter_var($rem, FILTER_VALIDATE_EMAIL) || !filter_var($dest, FILTER_VALIDATE_EMAIL)) {
                    throw new RuntimeException('Informe e-mails válidos no remetente e no destino dos alertas.');
                }
                salvar_segredo('brevo_chave', 'brevo_chave');
                cfg_salvar('brevo_remetente_email', $rem);
                cfg_salvar('brevo_remetente_nome', post('brevo_remetente_nome', 'Rede de Portais'));
                cfg_salvar('alerta_email_destino', $dest);
                cfg_salvar('alerta_resumo_diario', (string) post_bool('alerta_resumo_diario'));
                cfg_salvar('alerta_pautas_esperando', (string) post_bool('alerta_pautas_esperando'));
                flash('ok', 'Ajustes de e-mail salvos.');
                break;

            case 'email_teste':
                $aba = 'email';
                Email::enviar('E-mail de teste', "Se você está lendo isto, os alertas da Rede de Portais estão chegando.\nNada mais a fazer.");
                flash('ok', 'E-mail de teste enviado para ' . cfg('alerta_email_destino', 'cassianogalvao2020@gmail.com') . '. Confira a caixa de entrada e o spam.');
                break;

            case 'salvar_meta':
                $aba = 'meta';
                $appId = post('meta_app_id');
                $versao = post('meta_versao_api', 'v25.0');
                if ($appId !== '' && !preg_match('/^\d{6,25}$/', $appId)) {
                    throw new RuntimeException('O ID do app da Meta tem só números.');
                }
                if (!preg_match('/^v\d{1,2}\.\d$/', $versao)) {
                    throw new RuntimeException('A versão da API tem o formato v25.0.');
                }
                cfg_salvar('meta_app_id', $appId);
                salvar_segredo('meta_app_secret', 'meta_app_secret');
                cfg_salvar('meta_versao_api', $versao);
                if ((string) cfg('meta_app_id', '') !== '' && cfg('meta_app_secret') !== null) {
                    try {
                        Meta\Conexao::conferirApp();
                    } catch (RuntimeException $e) {
                        flash('atencao', $e->getMessage());
                    }
                }
                flash('ok', 'Ajustes da Meta salvos.');
                break;

            case 'editoria_salvar':
                $aba = 'editorias';
                $id = post_int('id', 0, PHP_INT_MAX, 0);
                $nome = post('nome');
                if ($nome === '' || mb_strlen($nome) > 80) {
                    throw new RuntimeException('Informe o nome da editoria, com até 80 caracteres.');
                }
                $dados = [
                    'nome' => $nome,
                    'descricao' => mb_substr(post('descricao'), 0, 255),
                    'sensivel' => post_bool('sensivel'),
                    'ordem' => post_int('ordem', 0, 9999, 100),
                    'ativo' => post_bool('ativo'),
                ];
                if ($id) {
                    Db::update('editorias', $dados, 'id = ?', [$id]);
                    flash('ok', 'Editoria salva.');
                } else {
                    $base = slugificar($nome);
                    $slug = $base;
                    for ($n = 2; Db::val('SELECT COUNT(*) FROM editorias WHERE slug = ?', [$slug]); $n++) {
                        $slug = $base . '-' . $n;
                    }
                    Db::insert('editorias', array_merge($dados, ['slug' => $slug, 'ativo' => 1]));
                    flash('ok', 'Editoria criada.');
                }
                break;

            case 'trocar_senha':
                $aba = 'senha';
                $erro = Auth::trocarSenha((string) ($_POST['atual'] ?? ''), (string) ($_POST['nova'] ?? ''), (string) ($_POST['confirma'] ?? ''));
                if ($erro) {
                    throw new RuntimeException($erro);
                }
                flash('ok', 'Senha trocada.');
                break;
        }
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
    }
    redirecionar(rota('ajustes') . '#' . $aba);
}

$precos = json_decode((string) cfg('ia_precos', '{}'), true) ?: [];
$provAtual = cfg('ia_provedor', 'anthropic');
$editorias = Db::all('SELECT * FROM editorias ORDER BY ordem, nome');
$nivelLog = in_array($_GET['nivel'] ?? '', ['info', 'aviso', 'erro'], true) ? $_GET['nivel'] : '';
$logs = $nivelLog
    ? Db::all('SELECT l.*, p.nome AS portal FROM logs l LEFT JOIN portais p ON p.id = l.portal_id WHERE l.nivel = ? ORDER BY l.id DESC LIMIT 100', [$nivelLog])
    : Db::all('SELECT l.*, p.nome AS portal FROM logs l LEFT JOIN portais p ON p.id = l.portal_id ORDER BY l.id DESC LIMIT 100');
$secreto = fn(string $k) => mascarar(cfg($k));
$abaInicial = 'ia';
$scripts_extras = ['assets/js/ajustes.js'];
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Ajustes</h1>
        <p>Chaves, e-mail de alertas, editorias e senha.</p>
    </div>
</header>

<section class="painel" data-api-ia="<?= e(url('api/ia-testar.php')) ?>" data-csrf="<?= e(csrf_token()) ?>">
    <div class="abas" role="tablist" aria-label="Seções dos ajustes" data-aba-inicial="ia">
        <?php foreach (['ia' => 'IA', 'email' => 'E-mail', 'meta' => 'Meta', 'editorias' => 'Editorias', 'senha' => 'Senha', 'registro' => 'Registro'] as $k => $r): ?>
            <button class="abas__aba" type="button" role="tab" id="aba-<?= e($k) ?>" aria-controls="painel-<?= e($k) ?>" aria-selected="<?= $k === 'ia' ? 'true' : 'false' ?>" data-aba="<?= e($k) ?>"><?= e($r) ?></button>
        <?php endforeach; ?>
    </div>

    <!-- IA -->
    <div class="aba-painel" role="tabpanel" id="painel-ia" aria-labelledby="aba-ia" data-painel="ia">
        <form method="post" class="formulario">
            <div class="painel__corpo formulario">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar_ia">
                <div class="campo">
                    <label for="c-ia_provedor">Provedor em uso</label>
                    <select id="c-ia_provedor" name="ia_provedor">
                        <?php foreach (PROVEDORES as $k => $r): ?><option value="<?= e($k) ?>"<?= escolhido($provAtual, $k) ?>><?= e($r) ?></option><?php endforeach; ?>
                    </select>
                    <p class="campo__ajuda">Pode trocar quando quiser. Cada provedor guarda a própria chave e o próprio modelo.</p>
                </div>
                <?php foreach (PROVEDORES as $k => $r): $modelo = cfg("ia_modelo_$k", MODELOS_PADRAO[$k]); ?>
                    <hr class="divisor">
                    <h2 class="secao-titulo"><?= e($r) ?></h2>
                    <div class="grade-campos">
                        <div class="campo">
                            <label for="c-ia_modelo_<?= e($k) ?>">Modelo</label>
                            <input id="c-ia_modelo_<?= e($k) ?>" name="ia_modelo_<?= e($k) ?>" value="<?= e($modelo) ?>" maxlength="80">
                        </div>
                        <div class="campo">
                            <label for="c-ia_chave_<?= e($k) ?>">Chave de API</label>
                            <input id="c-ia_chave_<?= e($k) ?>" name="ia_chave_<?= e($k) ?>" type="password" autocomplete="off"
                                   placeholder="<?= e($secreto("ia_chave_$k") ?: 'Cole a chave aqui') ?>">
                            <p class="campo__ajuda"><?= cfg("ia_chave_$k") ? 'Chave salva e criptografada. Deixe em branco para manter.' : 'Ainda sem chave.' ?></p>
                        </div>
                        <div class="campo">
                            <label for="c-ia_preco_entrada_<?= e($k) ?>">Preço de entrada, US$ por milhão de tokens</label>
                            <input id="c-ia_preco_entrada_<?= e($k) ?>" name="ia_preco_entrada_<?= e($k) ?>" inputmode="decimal" value="<?= e($precos[$modelo]['entrada'] ?? '') ?>">
                        </div>
                        <div class="campo">
                            <label for="c-ia_preco_saida_<?= e($k) ?>">Preço de saída, US$ por milhão de tokens</label>
                            <input id="c-ia_preco_saida_<?= e($k) ?>" name="ia_preco_saida_<?= e($k) ?>" inputmode="decimal" value="<?= e($precos[$modelo]['saida'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="acoes">
                        <button class="botao botao--pequeno" type="button" data-testar-ia="<?= e($k) ?>">Testar conexão</button>
                        <span class="ajuda" data-resultado-ia="<?= e($k) ?>" role="status"></span>
                    </div>
                <?php endforeach; ?>
                <p class="campo__ajuda">O teste usa a chave já salva. Se acabou de colar a chave, salve antes de testar.</p>
                <p class="campo__ajuda">Os preços servem só para estimar o gasto no painel de monitoramento. Confira os valores atuais no site de cada provedor.</p>
                <hr class="divisor">
                <div class="campo">
                    <label for="c-ia_limite_mensal_usd">Limite de gasto por mês, em US$</label>
                    <input id="c-ia_limite_mensal_usd" name="ia_limite_mensal_usd" inputmode="decimal" value="<?= e(cfg('ia_limite_mensal_usd', '')) ?>" placeholder="Por exemplo, 20">
                    <p class="campo__ajuda">Aos 80% o sistema avisa por e-mail. Aos 100% ele pausa a geração de versões.</p>
                </div>
                <hr class="divisor">
                <h2 class="secao-titulo">Busca de fotos na internet</h2>
                <div class="grade-campos">
                    <div class="campo">
                        <label for="c-busca_provedor">Provedor</label>
                        <select id="c-busca_provedor" name="busca_provedor">
                            <?php foreach (Fotos\Busca::PROVEDORES as $k => $r): ?><option value="<?= e($k) ?>"<?= escolhido(cfg('busca_provedor', ''), $k) ?>><?= e($r) ?></option><?php endforeach; ?>
                        </select>
                        <p class="campo__ajuda">A foto da própria matéria sempre vem primeiro. Com o <strong>Pixabay</strong> (grátis, chave em pixabay.com/api/docs), a pauta que chegar sem foto ganha uma foto ilustrativa ao gerar as versões, com crédito do autor. O botão "Buscar fotos" da Mesa usa o mesmo provedor.</p>
                    </div>
                    <div class="campo">
                        <label for="c-busca_chave">Chave da busca</label>
                        <input id="c-busca_chave" name="busca_chave" type="password" autocomplete="off" placeholder="<?= e($secreto('busca_chave') ?: 'Cole a chave aqui') ?>">
                        <p class="campo__ajuda"><?= cfg('busca_chave') ? 'Chave salva e criptografada. Deixe em branco para manter.' : 'Ainda sem chave.' ?></p>
                    </div>
                </div>
                <p class="campo__ajuda">As fotos do Pixabay têm licença livre. As do Brave Search vêm da internet e quase sempre têm dono: o painel nunca escolhe uma sozinho, e a Mesa mostra de onde cada uma veio.</p>
            </div>
            <div class="formulario__rodape"><button class="botao botao--primario" type="submit">Salvar ajustes de IA</button></div>
        </form>
    </div>

    <!-- E-mail -->
    <div class="aba-painel" role="tabpanel" id="painel-email" aria-labelledby="aba-email" data-painel="email" hidden>
        <form method="post" class="formulario">
            <div class="painel__corpo formulario">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar_email">
                <p class="ajuda">Os alertas saem pelo Brevo. O remetente precisa estar verificado lá.</p>
                <div class="grade-campos">
                    <div class="campo campo--largo">
                        <label for="c-brevo_chave">Chave de API do Brevo</label>
                        <input id="c-brevo_chave" name="brevo_chave" type="password" autocomplete="off" placeholder="<?= e($secreto('brevo_chave') ?: 'Cole a chave aqui') ?>">
                        <p class="campo__ajuda"><?= cfg('brevo_chave') ? 'Chave salva e criptografada. Deixe em branco para manter.' : 'No Brevo, abra SMTP e API e gere uma chave.' ?></p>
                    </div>
                    <div class="campo">
                        <label for="c-brevo_remetente_email">E-mail do remetente</label>
                        <input id="c-brevo_remetente_email" name="brevo_remetente_email" type="email" value="<?= e(cfg('brevo_remetente_email', 'contato@cassianogalvao.com.br')) ?>">
                    </div>
                    <div class="campo">
                        <label for="c-brevo_remetente_nome">Nome do remetente</label>
                        <input id="c-brevo_remetente_nome" name="brevo_remetente_nome" value="<?= e(cfg('brevo_remetente_nome', 'Rede de Portais')) ?>" maxlength="80">
                    </div>
                    <div class="campo campo--largo">
                        <label for="c-alerta_email_destino">Enviar alertas para</label>
                        <input id="c-alerta_email_destino" name="alerta_email_destino" type="email" value="<?= e(cfg('alerta_email_destino', 'cassianogalvao2020@gmail.com')) ?>">
                    </div>
                </div>
                <?= opcao('alerta_resumo_diario', 'Receber um resumo do dia às 21h', ['alerta_resumo_diario' => cfg('alerta_resumo_diario', '1')], 'Posts por portal, alcance e erros.') ?>
                <?= opcao('alerta_pautas_esperando', 'Avisar quando houver pautas esperando', ['alerta_pautas_esperando' => cfg('alerta_pautas_esperando', '1')], 'No máximo a cada 3 horas, das 7h às 22h.') ?>
                <p class="campo__ajuda">Os alertas saem no máximo 20 por dia. Depois disso, ficam só no painel, em Monitorar.</p>
            </div>
            <div class="formulario__rodape"><button class="botao botao--primario" type="submit">Salvar ajustes de e-mail</button></div>
        </form>
        <form method="post" class="painel__corpo">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="email_teste">
            <button class="botao" type="submit" data-ocupar="Enviando…">Enviar e-mail de teste</button>
            <span class="ajuda">Usa os dados salvos acima.</span>
        </form>
    </div>

    <!-- Meta -->
    <div class="aba-painel" role="tabpanel" id="painel-meta" aria-labelledby="aba-meta" data-painel="meta" hidden>
        <form method="post" class="formulario">
            <div class="painel__corpo formulario">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar_meta">
                <div class="aviso aviso--lapis">
                    <p><strong>Primeira vez?</strong> O assistente leva você passo a passo, do app na Meta até cada portal publicando, e confere tudo sozinho.</p>
                    <p><a class="botao botao--primario" href="<?= e(rota('conectar')) ?>">Abrir o assistente de conexão</a></p>
                </div>
                <p class="ajuda">Dados do app criado em developers.facebook.com.</p>
                <div class="grade-campos">
                    <div class="campo">
                        <label for="c-meta_app_id">ID do app</label>
                        <input id="c-meta_app_id" name="meta_app_id" inputmode="numeric" value="<?= e(cfg('meta_app_id', '')) ?>">
                    </div>
                    <div class="campo">
                        <label for="c-meta_app_secret">Chave secreta do app</label>
                        <input id="c-meta_app_secret" name="meta_app_secret" type="password" autocomplete="off" placeholder="<?= e($secreto('meta_app_secret') ?: 'Cole a chave aqui') ?>">
                    </div>
                    <div class="campo">
                        <label for="c-meta_versao_api">Versão da API</label>
                        <input id="c-meta_versao_api" name="meta_versao_api" value="<?= e(cfg('meta_versao_api', 'v25.0')) ?>" maxlength="8">
                    </div>
                    <div class="campo campo--largo">
                        <label for="uri-retorno">Endereço de retorno do login (cole no app da Meta)</label>
                        <input id="uri-retorno" readonly value="<?= e(url_publica('index.php?p=meta-retorno')) ?>">
                        <p class="campo__ajuda">Precisa começar com https. Se estiver errado, ajuste url_base em config.php.</p>
                    </div>
                </div>
            </div>
            <div class="formulario__rodape"><button class="botao botao--primario" type="submit">Salvar ajustes da Meta</button></div>
        </form>
        <?php $contasMeta = Meta\Conexao::contas(); $nomeMeta = cfg('meta_usuario_nome'); $expiraMeta = cfg('meta_token_expira'); ?>
        <div class="painel__corpo formulario conexao-meta">
            <h2 class="secao-titulo">Contas do Facebook e do Instagram</h2>
            <?php if ($nomeMeta): ?>
                <p>Conectado como <strong><?= e($nomeMeta) ?></strong>. A conexão para listar contas vale até <?= e(date('d/m/Y', strtotime((string) $expiraMeta))) ?>; as publicações não dependem dela.</p>
            <?php else: ?>
                <p class="ajuda">Salve o ID e a chave do app e clique no botão. Na tela do Facebook, marque todas as Páginas da rede e autorize.</p>
            <?php endif; ?>
            <p><a class="botao" href="<?= e(rota('meta-conectar')) ?>"><?= $nomeMeta ? 'Conectar com Facebook de novo' : 'Conectar com Facebook' ?></a></p>
            <?php if ($contasMeta): ?>
                <ul class="contas-meta">
                <?php foreach ($contasMeta as $c): $ligado = Db::val('SELECT nome FROM portais WHERE fb_page_id = ?', [$c['id']]); ?>
                    <li>
                        <strong><?= e($c['nome']) ?></strong>
                        <?php if ($c['ig_id']): ?>
                            <?= etiqueta('@' . $c['ig_usuario'], 'lapis') ?>
                        <?php else: ?>
                            <?= etiqueta('Sem Instagram comercial ligado', 'atencao') ?>
                        <?php endif; ?>
                        <span class="ajuda"><?= $ligado ? 'Ligada ao portal ' . e($ligado) : 'Ainda sem portal' ?></span>
                    </li>
                <?php endforeach; ?>
                </ul>
                <p class="campo__ajuda">Página sem Instagram: no app do Instagram, transforme a conta em comercial e ligue-a à Página. Depois conecte de novo.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Editorias -->
    <div class="aba-painel" role="tabpanel" id="painel-editorias" aria-labelledby="aba-editorias" data-painel="editorias" hidden>
        <div class="painel__corpo">
            <p class="ajuda">A lista é única para toda a rede. A descrição ajuda a IA a escolher a editoria. Editoria sensível recebe mais cuidado na redação e um aviso na aprovação.</p>
        </div>
        <div class="tabela-rolagem">
        <table class="tabela">
            <thead><tr><th scope="col">Nome</th><th scope="col">Descrição</th><th scope="col">Ordem</th><th scope="col">Sensível</th><th scope="col">Ativa</th><th scope="col"><span class="so-leitor">Salvar</span></th></tr></thead>
            <tbody>
            <?php foreach ($editorias as $ed): $f = 'ed' . (int) $ed['id']; ?>
                <tr>
                    <td><input form="<?= $f ?>" name="nome" value="<?= e($ed['nome']) ?>" maxlength="80" aria-label="Nome da editoria"></td>
                    <td><input form="<?= $f ?>" name="descricao" value="<?= e($ed['descricao']) ?>" maxlength="255" aria-label="Descrição de <?= e($ed['nome']) ?>"></td>
                    <td><input form="<?= $f ?>" name="ordem" type="number" min="0" max="9999" value="<?= (int) $ed['ordem'] ?>" aria-label="Ordem de <?= e($ed['nome']) ?>"></td>
                    <td><input form="<?= $f ?>" name="sensivel" type="checkbox" value="1"<?= marcado($ed['sensivel']) ?> aria-label="<?= e($ed['nome']) ?> é sensível"></td>
                    <td><input form="<?= $f ?>" name="ativo" type="checkbox" value="1"<?= marcado($ed['ativo']) ?> aria-label="<?= e($ed['nome']) ?> está ativa"></td>
                    <td class="tabela__acoes">
                        <form id="<?= $f ?>" method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="editoria_salvar"><input type="hidden" name="id" value="<?= (int) $ed['id'] ?>">
                            <button class="botao botao--pequeno" type="submit">Salvar</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
                <tr>
                    <td><input form="ed-nova" name="nome" maxlength="80" placeholder="Nova editoria" aria-label="Nome da nova editoria"></td>
                    <td><input form="ed-nova" name="descricao" maxlength="255" placeholder="Descrição" aria-label="Descrição da nova editoria"></td>
                    <td><input form="ed-nova" name="ordem" type="number" min="0" max="9999" value="300" aria-label="Ordem da nova editoria"></td>
                    <td><input form="ed-nova" name="sensivel" type="checkbox" value="1" aria-label="Nova editoria é sensível"></td>
                    <td></td>
                    <td class="tabela__acoes">
                        <form id="ed-nova" method="post"><?= csrf_campo() ?><input type="hidden" name="acao" value="editoria_salvar"><input type="hidden" name="id" value="0">
                            <button class="botao botao--pequeno botao--primario" type="submit">Criar editoria</button></form>
                    </td>
                </tr>
            </tbody>
        </table>
        </div>
    </div>

    <!-- Senha -->
    <div class="aba-painel" role="tabpanel" id="painel-senha" aria-labelledby="aba-senha" data-painel="senha" hidden>
        <form method="post" class="formulario">
            <div class="painel__corpo formulario" style="max-width: 420px">
                <?= csrf_campo() ?><input type="hidden" name="acao" value="trocar_senha">
                <div class="campo"><label for="c-atual">Senha atual</label><input id="c-atual" name="atual" type="password" autocomplete="current-password" required></div>
                <div class="campo"><label for="c-nova">Nova senha</label><input id="c-nova" name="nova" type="password" autocomplete="new-password" required>
                    <p class="campo__ajuda">Pelo menos 10 caracteres.</p></div>
                <div class="campo"><label for="c-confirma">Repita a nova senha</label><input id="c-confirma" name="confirma" type="password" autocomplete="new-password" required></div>
            </div>
            <div class="formulario__rodape"><button class="botao botao--primario" type="submit">Trocar senha</button></div>
        </form>
    </div>

    <!-- Registro -->
    <div class="aba-painel" role="tabpanel" id="painel-registro" aria-labelledby="aba-registro" data-painel="registro" hidden>
        <div class="painel__corpo">
            <nav class="filtro" aria-label="Filtrar registro">
                <?php foreach (['' => 'Tudo', 'erro' => 'Erros', 'aviso' => 'Avisos', 'info' => 'Informações'] as $k => $r): ?>
                    <a class="filtro__opcao<?= $nivelLog === $k ? ' filtro__opcao--ativo' : '' ?>" href="<?= e(rota('ajustes', $k ? ['nivel' => $k] : []) . '#registro') ?>"><?= e($r) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <?php if (!$logs): ?>
            <div class="vazio"><h2>Nada registrado</h2><p>Erros, avisos e ações importantes aparecem aqui, com os 100 mais recentes.</p></div>
        <?php else: foreach ($logs as $l): ?>
            <div class="log">
                <span class="numeros"><?= e(date('d/m H:i:s', strtotime($l['criado_em']))) ?></span>
                <span><?= etiqueta($l['nivel'], ['erro' => 'erro', 'aviso' => 'atencao'][$l['nivel']] ?? '') ?></span>
                <span><?= e($l['portal'] ?: $l['contexto']) ?></span>
                <span class="log__mensagem"><?= e($l['mensagem']) ?></span>
            </div>
        <?php endforeach; endif; ?>
    </div>
</section>
