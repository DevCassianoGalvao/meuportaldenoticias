<?php
declare(strict_types=1);

/** Assistente de conexão com a Meta: seis passos, cada um com o estado conferido sozinho (docs/06). */

use Meta\Conexao;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = post('acao');
    try {
        if ($acao === 'salvar_app') {
            $appId = post('meta_app_id');
            if (!preg_match('/^\d{5,25}$/', $appId)) {
                throw new RuntimeException('O ID do app tem só números. Copie de novo em Configurações do app › Básico.');
            }
            cfg_salvar('meta_app_id', $appId);
            $segredo = trim((string) ($_POST['meta_app_secret'] ?? ''));
            if ($segredo !== '') {
                if (!preg_match('/^[a-f0-9]{20,64}$/i', $segredo)) {
                    throw new RuntimeException('A chave secreta tem só letras de a a f e números. Clique em "Mostrar" no site da Meta e copie de novo.');
                }
                cfg_salvar('meta_app_secret', $segredo, true);
            }
            $nome = Conexao::conferirApp();
            flash('ok', 'App ' . $nome . ' conferido.');
            redirecionar(rota('conectar') . '#passo-5');
        }
        if ($acao === 'ligar') {
            $escolhas = is_array($_POST['pagina'] ?? null) ? $_POST['pagina'] : [];
            $limpas = [];
            foreach ($escolhas as $id => $pg) {
                if (ctype_digit((string) $id) && is_string($pg) && preg_match('/^\d{0,30}$/', $pg)) {
                    $limpas[(int) $id] = $pg;
                }
            }
            $res = Conexao::ligarVarios($limpas);
            $_SESSION['resultado_ligar'] = $res;
            $erros = count(array_filter($res, fn($r) => !$r['ok']));
            if (!$res) {
                flash('ok', 'Nada mudou.');
            } elseif ($erros === 0) {
                flash('ok', count($res) === 1 ? '1 portal atualizado.' : count($res) . ' portais atualizados.');
            } else {
                flash('erro', $erros === 1 ? '1 portal não foi ligado. O motivo está na linha dele.' : $erros . ' portais não foram ligados. O motivo está na linha de cada um.');
            }
            redirecionar(rota('conectar') . '#passo-6');
        }
        if ($acao === 'atualizar_contas') {
            $n = count(Conexao::atualizarContas());
            Conexao::lerPermissoes();
            flash('ok', $n === 1 ? '1 Página encontrada.' : $n . ' Páginas encontradas.');
            redirecionar(rota('conectar') . '#passo-6');
        }
    } catch (RuntimeException $e) {
        flash('erro', $e->getMessage());
        redirecionar(rota('conectar') . ($acao === 'salvar_app' ? '#passo-4' : '#passo-6'));
    }
}

/* ---------- Estado de cada passo ---------- */

$base = (string) config('url_base', '');
$partes = parse_url($base) ?: [];
$host = strtolower((string) ($partes['host'] ?? ''));
$ehIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
$enderecoOk = ($partes['scheme'] ?? '') === 'https' && str_contains($host, '.') && !$ehIp && $host !== 'localhost';

$contas = Conexao::contas();
$conectado = (string) cfg('meta_usuario_nome', '') !== '' && (string) cfg('meta_token_usuario', '') !== '';
$expira = (string) cfg('meta_token_expira', '');
$diasRestantes = $expira !== '' ? (int) floor((strtotime($expira) - time()) / 86400) : null;
$faltando = $conectado ? Conexao::permissoesFaltando() : [];
$comProblema = array_values(array_filter($contas, fn($c) => Conexao::problemaDaConta($c) !== null));

$portais = Db::all('SELECT id, nome, cor_primaria, logo, fb_page_id, fb_page_nome, ig_usuario, conexao_status, conexao_erro FROM portais WHERE arquivado_em IS NULL ORDER BY nome');
$ligados = count(array_filter($portais, fn($p) => $p['fb_page_id'] && $p['conexao_status'] === 'ok'));
$resultados = $_SESSION['resultado_ligar'] ?? [];
unset($_SESSION['resultado_ligar']);

// feito | falta | atencao
$estado = [
    1 => $enderecoOk ? 'feito' : 'falta',
    // Página com problema só pesa enquanto algum portal ainda está sem conexão (a conta pode ter outras Páginas, fora da rede)
    2 => !$contas ? 'falta' : (!$comProblema || ($portais && $ligados === count($portais)) ? 'feito' : 'atencao'),
    3 => Conexao::appConferido() || $conectado ? 'feito' : 'falta',
    4 => Conexao::appConferido() ? 'feito' : 'falta',
    5 => !$conectado ? 'falta' : (($faltando || ($diasRestantes !== null && $diasRestantes < 7)) ? 'atencao' : 'feito'),
    6 => !$portais ? 'falta' : ($ligados === count($portais) ? 'feito' : ($ligados > 0 ? 'atencao' : 'falta')),
];
$aberto = 6;
foreach ($estado as $n => $st) {
    if ($st !== 'feito') {
        $aberto = $n;
        break;
    }
}
$rotulos = ['feito' => ['Feito', 'ok'], 'falta' => ['Falta', ''], 'atencao' => ['Atenção', 'atencao']];
$prontos = count(array_filter($estado, fn($s) => $s === 'feito'));

$politica = null;
foreach (Db::all("SELECT dominio FROM portais WHERE tem_site = 1 AND dominio IS NOT NULL AND dominio <> '' AND arquivado_em IS NULL ORDER BY id") as $s) {
    $politica = 'https://' . $s['dominio'] . '/pagina/privacidade';
    break;
}

$estilos_extras = ['assets/css/conectar.css'];

/** Cabeçalho de um passo, com número, título e estado. */
$passo = function (int $n, string $titulo) use ($estado, $aberto, $rotulos): string {
    [$rot, $tipo] = $rotulos[$estado[$n]];
    return '<details class="passo passo--' . $estado[$n] . '" id="passo-' . $n . '"' . ($n === $aberto ? ' open' : '') . '>'
        . '<summary class="passo__topo"><span class="passo__numero" aria-hidden="true">' . $n . '</span>'
        . '<span class="passo__titulo">' . e($titulo) . '</span>' . etiqueta(($estado[$n] === 'feito' ? '✓ ' : ($estado[$n] === 'atencao' ? '! ' : '')) . $rot, $tipo) . '</summary>'
        . '<div class="passo__corpo">';
};
$fim = '</div></details>';

/** Campo só de leitura com botão de copiar. */
$copiavel = function (string $id, string $rotulo, string $valor, string $ajuda = ''): string {
    return '<div class="campo campo--largo"><label for="' . e($id) . '">' . e($rotulo) . '</label>'
        . '<div class="copiavel"><input id="' . e($id) . '" readonly value="' . e($valor) . '">'
        . '<button class="botao botao--pequeno" type="button" data-copiar="#' . e($id) . '">Copiar</button></div>'
        . ($ajuda !== '' ? '<p class="campo__ajuda">' . e($ajuda) . '</p>' : '') . '</div>';
};
?>
<header class="cabecalho">
    <div class="cabecalho__texto">
        <h1>Conectar Instagram e Facebook</h1>
        <p><?= $prontos === 6 ? 'Tudo pronto. Os portais ligados já publicam.' : 'Siga os passos na ordem. O painel confere cada um sozinho. ' . $prontos . ' de 6 prontos.' ?></p>
    </div>
    <div class="cabecalho__acoes">
        <a class="botao" href="<?= e(rota('ajuda', ['t' => 'conectar-redes'])) ?>">Como funciona</a>
    </div>
</header>

<div class="passos">

<?= $passo(1, 'Endereço do painel') ?>
    <?php if ($enderecoOk): ?>
        <p>O painel está em <strong><?= e($base) ?></strong>, com HTTPS. É por esse endereço que o Facebook volta do login e que o Instagram baixa os cards.</p>
    <?php else: ?>
        <p>O painel está em <strong><?= e($base ?: '(vazio)') ?></strong>. A Meta só funciona com um endereço público com HTTPS, como <strong>https://painel.seudominio.com.br</strong>.</p>
        <ol class="passo__lista">
            <li>No cPanel, crie o subdomínio do painel e rode o AutoSSL (SSL/TLS Status).</li>
            <li>No arquivo <code>config.php</code> do servidor, troque <code>url_base</code> pelo endereço com https.</li>
            <li>Volte aqui e recarregue a página.</li>
        </ol>
    <?php endif; ?>
<?= $fim ?>

<?= $passo(2, 'Suas contas na Meta') ?>
    <p>Para cada portal, você precisa de:</p>
    <ul class="passo__lista">
        <li>uma <strong>Página do Facebook</strong> em que você é administrador;</li>
        <li>um <strong>Instagram profissional do tipo Empresa</strong> (no app do Instagram: Configurações › Tipo de conta e ferramentas). Conta de criador publica no feed, mas não publica Stories;</li>
        <li>o Instagram <strong>ligado à Página</strong> (na Página do Facebook: Configurações › Contas vinculadas › Instagram).</li>
    </ul>
    <?php if (!$contas): ?>
        <p class="ajuda">Este passo é conferido no passo 5, quando o painel encontrar as suas Páginas.</p>
    <?php elseif ($comProblema): ?>
        <p class="aviso aviso--atencao"><?= count($comProblema) === 1 ? 'Uma Página precisa de ajuste:' : count($comProblema) . ' Páginas precisam de ajuste:' ?></p>
        <ul class="contas-problema">
            <?php foreach ($comProblema as $c): ?>
                <li><strong><?= e($c['nome']) ?></strong>: <?= e((string) Conexao::problemaDaConta($c)) ?>.</li>
            <?php endforeach; ?>
        </ul>
        <p class="ajuda">Depois de ajustar no Facebook ou no Instagram, clique em "Buscar as Páginas de novo" no passo 6.</p>
    <?php else: ?>
        <p>As <?= count($contas) ?> Páginas encontradas têm Instagram comercial ligado.</p>
    <?php endif; ?>
<?= $fim ?>

<?= $passo(3, 'Criar o app na Meta') ?>
    <p>O app é a "chave" que deixa o painel publicar nas suas contas. Você cria uma vez só, para toda a rede. Leva uns 10 minutos.</p>
    <ol class="passo__lista">
        <li>Entre em <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">developers.facebook.com/apps</a> com a sua conta do Facebook. Na primeira vez, a Meta pede para confirmar o cadastro de desenvolvedor.</li>
        <li>Clique em <strong>Criar app</strong>. Em caso de uso, escolha <strong>Outro</strong>. Em tipo, escolha <strong>Empresa</strong>.</li>
        <li>Dê um nome (por exemplo, "Rede de Portais") e o seu e-mail. Se pedir, ligue ao seu Gerenciador de Negócios.</li>
        <li>No painel do app, em <strong>Instagram</strong>, clique em <strong>Configurar</strong> e escolha <strong>Configuração da API com Login do Facebook</strong>.</li>
        <li>Adicione também o produto <strong>Login do Facebook para Empresas</strong>. Em <strong>Configurações</strong> dele, cole o endereço abaixo em <strong>URIs de redirecionamento do OAuth válidos</strong> e salve.</li>
        <li>Em <strong>Configurações do app › Básico</strong>, preencha o domínio do app e a política de privacidade com os valores abaixo e salve.</li>
        <li>Deixe o app em <strong>modo de desenvolvimento</strong>. Assim ele só serve às suas contas e não precisa passar pela análise da Meta.</li>
    </ol>
    <div class="grade-campos">
        <?= $copiavel('copiar-retorno', 'Endereço de retorno (URIs de redirecionamento do OAuth válidos)', Conexao::urlRetorno()) ?>
        <?= $copiavel('copiar-dominio', 'Domínio do app', $host) ?>
        <?= $copiavel('copiar-politica', 'Política de privacidade', $politica ?? '', $politica ? 'É a página de privacidade de um dos seus sites.' : 'Ligue o site de um portal (aba Site) para ter este endereço, ou use a página de privacidade de outro site seu.') ?>
    </div>
    <p class="ajuda">O site da Meta muda de vez em quando. Se um nome não bater, procure a opção parecida. A <a href="<?= e(rota('ajuda', ['t' => 'conectar-redes'])) ?>#criar-o-app">ajuda</a> tem o mesmo roteiro, com mais detalhes.</p>
<?= $fim ?>

<?= $passo(4, 'ID e chave do app') ?>
    <form method="post" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="salvar_app">
        <p>No site da Meta, abra <strong>Configurações do app › Básico</strong> e copie o <strong>ID do app</strong> e a <strong>Chave secreta do app</strong> (clique em "Mostrar").</p>
        <div class="grade-campos">
            <div class="campo">
                <label for="c-meta_app_id">ID do app</label>
                <input id="c-meta_app_id" name="meta_app_id" inputmode="numeric" autocomplete="off" required value="<?= e(cfg('meta_app_id', '')) ?>">
            </div>
            <div class="campo">
                <label for="c-meta_app_secret">Chave secreta do app</label>
                <input id="c-meta_app_secret" name="meta_app_secret" type="password" autocomplete="off" placeholder="<?= cfg('meta_app_secret') !== null ? 'Guardada. Cole outra só para trocar' : 'Cole a chave aqui' ?>">
            </div>
        </div>
        <?php if (Conexao::appConferido()): ?>
            <p class="aviso aviso--ok">✓ App <?= e((string) cfg('meta_app_nome')) ?> conferido.</p>
        <?php endif; ?>
        <div class="acoes"><button class="botao botao--primario" type="submit" data-ocupar="Conferindo…">Salvar e conferir</button></div>
    </form>
<?= $fim ?>

<?= $passo(5, 'Conectar com Facebook') ?>
    <?php if ($conectado): ?>
        <p>Conectado como <strong><?= e((string) cfg('meta_usuario_nome')) ?></strong>.
            <?php if ($diasRestantes !== null): ?>
                <?= $diasRestantes >= 0 ? 'A conexão para listar Páginas vale por mais ' . $diasRestantes . ($diasRestantes === 1 ? ' dia' : ' dias') . '.' : 'A conexão para listar Páginas venceu.' ?>
                As publicações não dependem dela.
            <?php endif; ?>
        </p>
        <?php if ($faltando): ?>
            <div class="aviso aviso--atencao">
                <p>Na tela do Facebook, <?= count($faltando) === 1 ? 'uma permissão ficou desmarcada' : count($faltando) . ' permissões ficaram desmarcadas' ?>. Sem elas, o painel não consegue:</p>
                <ul class="passo__lista">
                    <?php foreach ($faltando as $perm): ?>
                        <li><?= e(Conexao::PERMISSOES_DESCRICAO[$perm] ?? $perm) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <p><a class="botao botao--primario" href="<?= e(rota('meta-conectar', ['voltar' => 'conectar', 'de_novo' => '1'])) ?>">Pedir as permissões de novo</a></p>
        <?php elseif ($diasRestantes !== null && $diasRestantes < 7): ?>
            <p><a class="botao botao--primario" href="<?= e(rota('meta-conectar', ['voltar' => 'conectar'])) ?>">Renovar a conexão</a></p>
        <?php else: ?>
            <p><a class="botao" href="<?= e(rota('meta-conectar', ['voltar' => 'conectar'])) ?>">Conectar com Facebook de novo</a></p>
        <?php endif; ?>
    <?php elseif (!Conexao::appConferido() && !Meta\Cliente::simulado()): ?>
        <p class="ajuda">Termine o passo 4 primeiro.</p>
    <?php else: ?>
        <p>Clique no botão e entre com a sua conta do Facebook. Na tela da Meta:</p>
        <ul class="passo__lista">
            <li>escolha <strong>todas</strong> as Páginas e todos os Instagrams da rede;</li>
            <li>deixe <strong>todas as permissões ligadas</strong> e clique em Salvar.</li>
        </ul>
        <p><a class="botao botao--primario" href="<?= e(rota('meta-conectar', ['voltar' => 'conectar'])) ?>">Conectar com Facebook</a></p>
    <?php endif; ?>
<?= $fim ?>

<?= $passo(6, 'Ligar cada portal à sua Página') ?>
    <?php if (!$portais): ?>
        <p>Você ainda não tem portais. <a href="<?= e(rota('portal')) ?>">Crie o primeiro</a> e volte aqui.</p>
    <?php elseif (!$contas): ?>
        <p class="ajuda">Conecte com o Facebook no passo 5. As Páginas aparecem aqui depois.</p>
    <?php else:
        $usadas = array_values(array_filter(array_column($portais, 'fb_page_id')));
        ?>
        <form method="post">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="ligar">
            <p>Escolha a Página de cada portal. Quando o nome é parecido, o painel já sugere. Depois clique em "Ligar e testar".</p>
            <div class="tabela-rolagem">
            <table class="tabela tabela--ligar">
                <thead><tr><th scope="col">Portal</th><th scope="col">Página e Instagram</th><th scope="col">Situação</th></tr></thead>
                <tbody>
                <?php foreach ($portais as $p):
                    $id = (int) $p['id'];
                    $atual = (string) $p['fb_page_id'];
                    $sugestao = $atual === '' ? Conexao::sugerirPagina($p['nome'], $contas, $usadas) : null;
                    if ($sugestao) {
                        $usadas[] = $sugestao;
                    }
                    $valor = $atual !== '' ? $atual : (string) $sugestao;
                    $res = $resultados[$id] ?? null;
                    ?>
                    <tr<?= $res && !$res['ok'] ? ' class="linha--erro"' : '' ?>>
                        <th scope="row"><span class="portal-nome"><?= logo_portal($p) ?> <?= e($p['nome']) ?></span></th>
                        <td>
                            <label class="so-leitor" for="pg-<?= $id ?>">Página do <?= e($p['nome']) ?></label>
                            <select id="pg-<?= $id ?>" name="pagina[<?= $id ?>]">
                                <option value="">Sem Página</option>
                                <?php foreach ($contas as $c): $prob = Conexao::problemaDaConta($c); ?>
                                    <option value="<?= e($c['id']) ?>"<?= escolhido($valor, $c['id']) ?><?= $prob && $c['id'] !== $atual ? ' disabled' : '' ?>>
                                        <?= e($c['nome'] . ($c['ig_id'] ? ' + @' . $c['ig_usuario'] : '') . ($prob ? ' (' . mb_strtolower($prob) . ')' : '')) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($sugestao): ?><p class="campo__ajuda">Sugestão pelo nome. Confira antes de ligar.</p><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($res): ?>
                                <?= etiqueta(($res['ok'] ? '✓ ' : '✕ ') . ($res['ok'] ? 'Pronto' : 'Não ligou'), $res['ok'] ? 'ok' : 'erro') ?>
                                <p class="campo__ajuda"><?= e($res['msg']) ?></p>
                            <?php elseif ($atual !== '' && $p['conexao_status'] === 'ok'): ?>
                                <?= etiqueta('✓ Conectado', 'ok') ?>
                            <?php elseif ($atual !== '' && $p['conexao_status'] === 'erro'): ?>
                                <?= etiqueta('✕ Com erro', 'erro') ?>
                                <p class="campo__ajuda"><?= e((string) $p['conexao_erro']) ?></p>
                            <?php else: ?>
                                <?= etiqueta('Sem conexão') ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            </div>
            <div class="acoes acoes--passo">
                <button class="botao botao--primario" type="submit" data-ocupar="Ligando e testando…">Ligar e testar</button>
            </div>
        </form>
        <form method="post" class="acoes">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="atualizar_contas">
            <button class="botao botao--pequeno" type="submit" data-ocupar="Buscando…">Buscar as Páginas de novo</button>
            <span class="ajuda">Use depois de criar uma Página ou ligar um Instagram.</span>
        </form>
    <?php endif; ?>
<?= $fim ?>

</div>
