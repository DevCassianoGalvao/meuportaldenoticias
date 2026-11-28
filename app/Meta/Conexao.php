<?php
declare(strict_types=1);

namespace Meta;

/**
 * "Conectar com Facebook" (OAuth), lista de Páginas e Instagrams, ligação a um portal e teste (docs/06).
 * O token de usuário (60 dias) só serve para listar contas; cada portal publica com o token da sua Página.
 */
final class Conexao
{
    public const PERMISSOES = [
        'pages_show_list', 'pages_read_engagement', 'pages_manage_posts', 'pages_manage_engagement', 'read_insights',
        'business_management', 'instagram_basic', 'instagram_content_publish', 'instagram_manage_comments', 'instagram_manage_insights',
    ];

    public static function urlRetorno(): string
    {
        return url_publica('index.php?p=meta-retorno');
    }

    /** O que cada permissão permite, em palavras do dono (assistente de conexão). */
    public const PERMISSOES_DESCRICAO = [
        'pages_show_list' => 'ver a lista das suas Páginas',
        'pages_read_engagement' => 'ler as Páginas e os posts',
        'pages_manage_posts' => 'publicar nas Páginas',
        'pages_manage_engagement' => 'publicar o primeiro comentário no Facebook',
        'read_insights' => 'ler o alcance dos posts do Facebook',
        'business_management' => 'ver as Páginas do Gerenciador de Negócios',
        'instagram_basic' => 'ver os perfis do Instagram',
        'instagram_content_publish' => 'publicar no Instagram',
        'instagram_manage_comments' => 'publicar o primeiro comentário no Instagram',
        'instagram_manage_insights' => 'ler o alcance dos posts do Instagram',
    ];

    /** Endereço do diálogo de login. Guarda o state na sessão. Com $deNovo, a Meta volta a pedir as permissões recusadas. */
    public static function urlLogin(bool $deNovo = false): string
    {
        $app = (string) cfg('meta_app_id', '');
        if (!Cliente::simulado() && ($app === '' || cfg('meta_app_secret') === null)) {
            throw new \RuntimeException('Cole o ID e a chave secreta do app em Ajustes › Meta e salve antes de conectar.');
        }
        $_SESSION['meta_state'] = bin2hex(random_bytes(16));
        if (Cliente::simulado()) {
            return rota('meta-retorno', ['code' => 'SIMULADO', 'state' => $_SESSION['meta_state']]);
        }
        return 'https://www.facebook.com/' . Cliente::versao() . '/dialog/oauth?' . http_build_query([
            'client_id' => $app, 'redirect_uri' => self::urlRetorno(), 'state' => $_SESSION['meta_state'],
            'scope' => implode(',', self::PERMISSOES), 'response_type' => 'code',
        ] + ($deNovo ? ['auth_type' => 'rerequest'] : []));
    }

    /**
     * Volta do login: confere o state, troca o code pelo token longo e lista as contas.
     * @return int quantas Páginas foram encontradas
     */
    public static function concluir(string $code, string $state): int
    {
        $esperado = (string) ($_SESSION['meta_state'] ?? '');
        unset($_SESSION['meta_state']);
        if ($esperado === '' || !hash_equals($esperado, $state)) {
            throw new \RuntimeException('O login com o Facebook expirou ou veio de outro lugar. Clique em "Conectar com Facebook" de novo.');
        }
        if ($code === '') {
            throw new \RuntimeException('O Facebook não autorizou a conexão.');
        }
        $app = (string) cfg('meta_app_id', '');
        $segredo = (string) cfg('meta_app_secret', '');
        $curto = Cliente::chamar('token_curto', 'GET', 'oauth/access_token', [
            'client_id' => $app, 'client_secret' => $segredo, 'redirect_uri' => self::urlRetorno(), 'code' => $code,
        ]);
        $longo = Cliente::chamar('token_longo', 'GET', 'oauth/access_token', [
            'grant_type' => 'fb_exchange_token', 'client_id' => $app, 'client_secret' => $segredo, 'fb_exchange_token' => (string) ($curto['access_token'] ?? ''),
        ]);
        $token = (string) ($longo['access_token'] ?? '');
        if ($token === '') {
            throw new \RuntimeException('A Meta não devolveu o token de acesso.');
        }
        cfg_salvar('meta_token_usuario', $token, true);
        cfg_salvar('meta_token_expira', date('Y-m-d H:i:s', time() + (int) ($longo['expires_in'] ?? 5_184_000)));
        $eu = Cliente::chamar('eu', 'GET', 'me', ['fields' => 'id,name'], $token);
        cfg_salvar('meta_usuario_nome', (string) ($eu['name'] ?? ''));
        \Alertas::fechar('meta:usuario');
        self::lerPermissoes($token);
        return count(self::atualizarContas());
    }

    /**
     * Busca as Páginas (com paginação) e guarda a lista criptografada, com os tokens de Página.
     * @return array<int,array{id:string,nome:string,token:string,ig_id:?string,ig_usuario:?string,ig_foto:?string}>
     */
    public static function atualizarContas(): array
    {
        $token = (string) cfg('meta_token_usuario', '');
        if ($token === '') {
            throw new \RuntimeException('Conecte com o Facebook primeiro, em Ajustes › Meta.');
        }
        $contas = [];
        $params = ['fields' => 'id,name,access_token,tasks,instagram_business_account{id,username,profile_picture_url}', 'limit' => 100];
        $caminho = 'me/accounts';
        for ($pagina = 0; $pagina < 10; $pagina++) {
            $r = Cliente::chamar('contas', 'GET', $caminho, $params, $token);
            foreach ($r['data'] ?? [] as $c) {
                $ig = $c['instagram_business_account'] ?? null;
                $contas[] = [
                    'id' => (string) $c['id'], 'nome' => (string) ($c['name'] ?? ''), 'token' => (string) ($c['access_token'] ?? ''),
                    'ig_id' => $ig ? (string) $ig['id'] : null, 'ig_usuario' => $ig['username'] ?? null, 'ig_foto' => $ig['profile_picture_url'] ?? null,
                    'tarefas' => isset($c['tasks']) && is_array($c['tasks']) ? array_values(array_map('strval', $c['tasks'])) : null,
                ];
            }
            $depois = $r['paging']['cursors']['after'] ?? null;
            if (!$depois || empty($r['paging']['next'])) {
                break;
            }
            $params['after'] = $depois;
        }
        cfg_salvar('meta_contas', json_encode($contas, JSON_UNESCAPED_UNICODE), true);
        return $contas;
    }

    /** Lista guardada (sem chamar a Meta). */
    public static function contas(): array
    {
        return json_decode((string) cfg('meta_contas', '[]'), true) ?: [];
    }

    /** Liga a Página (e o Instagram dela) ao portal e testa. */
    public static function ligar(int $portalId, string $paginaId): void
    {
        $conta = null;
        foreach (self::contas() as $c) {
            if ($c['id'] === $paginaId) {
                $conta = $c;
            }
        }
        if (!$conta) {
            throw new \RuntimeException('Essa Página não está na lista. Clique em "Conectar com Facebook" de novo para atualizar.');
        }
        if (!$conta['ig_id']) {
            throw new \RuntimeException('A Página ' . $conta['nome'] . ' não tem Instagram comercial ligado. Na Página do Facebook, abra Configurações › Contas vinculadas › Instagram, ligue a conta e clique em "Buscar as Páginas de novo" no assistente de conexão.');
        }
        if (!self::podePublicar($conta)) {
            throw new \RuntimeException('Sua conta do Facebook não tem permissão para publicar na Página ' . $conta['nome'] . '. Peça acesso total à Página (Configurações da Página › Acesso à Página) e conecte de novo.');
        }
        $usadoPor = \Db::val('SELECT nome FROM portais WHERE fb_page_id = ? AND id <> ?', [$paginaId, $portalId]);
        if ($usadoPor) {
            throw new \RuntimeException('Essa Página já está ligada ao portal ' . $usadoPor . '.');
        }
        \Db::update('portais', [
            'fb_page_id' => $conta['id'], 'fb_page_nome' => mb_substr($conta['nome'], 0, 160), 'fb_page_token' => criptografar($conta['token']),
            'ig_user_id' => $conta['ig_id'], 'ig_usuario' => mb_substr((string) $conta['ig_usuario'], 0, 80), 'ig_foto_url' => $conta['ig_foto'] ? mb_substr($conta['ig_foto'], 0, 700) : null,
            'atualizado_em' => agora(),
        ], 'id = ?', [$portalId]);
        registrar_log('info', 'meta', 'Portal ligado à Página ' . $conta['nome'] . ' e ao @' . $conta['ig_usuario'], $portalId);
        self::testar($portalId);
    }

    /** Página em que o dono pode publicar. Lista antiga, sem tarefas guardadas, não é bloqueada. */
    public static function podePublicar(array $conta): bool
    {
        return !is_array($conta['tarefas'] ?? null) || in_array('CREATE_CONTENT', $conta['tarefas'], true);
    }

    /** Problema da Página para o dono ler, ou null se está pronta. */
    public static function problemaDaConta(array $conta): ?string
    {
        if (!$conta['ig_id']) {
            return 'Sem Instagram comercial ligado';
        }
        if (!self::podePublicar($conta)) {
            return 'Sua conta não pode publicar nesta Página';
        }
        return null;
    }

    /**
     * Confere o ID e a chave do app com o token do app ({id}|{chave}). Guarda o nome do app.
     * @return string nome do app
     */
    public static function conferirApp(): string
    {
        $app = (string) cfg('meta_app_id', '');
        $segredo = (string) cfg('meta_app_secret', '');
        if ($app === '' || $segredo === '') {
            throw new \RuntimeException('Cole o ID e a chave secreta do app.');
        }
        try {
            $r = Cliente::chamar('app', 'GET', $app, ['fields' => 'id,name'], $app . '|' . $segredo);
        } catch (ErroMeta $e) {
            cfg_salvar('meta_app_nome', '');
            if ($e->tipo === 'rede' || $e->tipo === 'limite') {
                throw new \RuntimeException('Não consegui falar com a Meta agora. Tente de novo em alguns minutos.');
            }
            throw new \RuntimeException('O ID ou a chave do app não conferem. Copie de novo em Configurações do app › Básico, no site da Meta.');
        }
        $nome = trim((string) ($r['name'] ?? ''));
        cfg_salvar('meta_app_nome', $nome !== '' ? $nome : 'App ' . $app);
        cfg_salvar('meta_app_conferido_id', $app);
        return (string) cfg('meta_app_nome');
    }

    /** O app guardado foi conferido com o ID atual? */
    public static function appConferido(): bool
    {
        $app = (string) cfg('meta_app_id', '');
        return $app !== '' && (string) cfg('meta_app_nome', '') !== '' && (string) cfg('meta_app_conferido_id', '') === $app;
    }

    /**
     * Lê as permissões dadas no login e guarda as que faltam.
     * @return string[] permissões que faltam
     */
    public static function lerPermissoes(?string $token = null): array
    {
        $token ??= (string) cfg('meta_token_usuario', '');
        if ($token === '') {
            return [];
        }
        try {
            $r = Cliente::chamar('permissoes', 'GET', 'me/permissions', ['limit' => 100], $token);
        } catch (ErroMeta $e) {
            registrar_log('aviso', 'meta', 'Não consegui ler as permissões dadas no login: ' . $e->getMessage());
            return self::permissoesFaltando();
        }
        $dadas = [];
        foreach ($r['data'] ?? [] as $item) {
            if (($item['status'] ?? '') === 'granted') {
                $dadas[] = (string) ($item['permission'] ?? '');
            }
        }
        $faltando = array_values(array_diff(self::PERMISSOES, $dadas));
        cfg_salvar('meta_permissoes_faltando', json_encode($faltando));
        return $faltando;
    }

    /** @return string[] */
    public static function permissoesFaltando(): array
    {
        $l = json_decode((string) cfg('meta_permissoes_faltando', '[]'), true);
        return is_array($l) ? array_values(array_intersect(self::PERMISSOES, $l)) : [];
    }

    /** Página de nome mais parecido com o portal (Jaccard das palavras, a partir de 0,5), entre as livres e prontas. */
    public static function sugerirPagina(string $nomePortal, array $contas, array $usadas = []): ?string
    {
        $alvo = \Texto::tituloNormalizado($nomePortal);
        $melhor = null;
        $nota = 0.5;
        foreach ($contas as $c) {
            if (in_array($c['id'], $usadas, true) || self::problemaDaConta($c) !== null) {
                continue;
            }
            $n = \Texto::jaccard($alvo, \Texto::tituloNormalizado($c['nome']));
            if ($n >= $nota) {
                [$melhor, $nota] = [$c['id'], $n + 0.000001];
            }
        }
        return $melhor;
    }

    /**
     * Liga vários portais de uma vez (assistente). $escolhas: portal_id => página ('' = sem Página).
     * Confere tudo antes de mexer: um portal recusado fica exatamente como estava.
     * @return array<int,array{ok:bool,msg:string}>
     */
    public static function ligarVarios(array $escolhas): array
    {
        $atual = [];
        $nomes = [];
        foreach (\Db::all('SELECT id, nome, fb_page_id, arquivado_em FROM portais') as $p) {
            $atual[(int) $p['id']] = (string) $p['fb_page_id'];
            if ($p['arquivado_em'] === null) {
                $nomes[(int) $p['id']] = $p['nome'];
            }
        }
        $contas = [];
        foreach (self::contas() as $c) {
            $contas[$c['id']] = $c;
        }
        $resultado = [];
        $mudou = [];
        foreach ($escolhas as $id => $pagina) {
            $id = (int) $id;
            $pagina = (string) $pagina;
            if (!isset($nomes[$id]) || $pagina === $atual[$id]) {
                continue;
            }
            if ($pagina !== '' && !isset($contas[$pagina])) {
                $resultado[$id] = ['ok' => false, 'msg' => 'Essa Página não está na lista. Clique em "Buscar as Páginas de novo".'];
                continue;
            }
            if ($pagina !== '' && ($prob = self::problemaDaConta($contas[$pagina])) !== null) {
                $resultado[$id] = ['ok' => false, 'msg' => $prob . '. Ajuste no Facebook ou no Instagram e clique em "Buscar as Páginas de novo".'];
                continue;
            }
            $mudou[$id] = $pagina;
        }
        // Página repetida: recusa quem mudou para ela e repete, porque cada recusa devolve a Página antiga ao portal
        for ($volta = 0; $volta < 20; $volta++) {
            $final = array_replace($atual, $mudou);
            $uso = array_count_values(array_filter(array_map('strval', $final)));
            $recusar = [];
            foreach ($mudou as $id => $pagina) {
                if ($pagina === '' || $uso[$pagina] < 2) {
                    continue;
                }
                $dono = null;
                foreach ($final as $outro => $pg) {
                    if ($outro !== $id && $pg === $pagina && !isset($mudou[$outro])) {
                        $dono = $outro;
                    }
                }
                $recusar[$id] = $dono !== null
                    ? 'Essa Página já está ligada ao portal ' . ($nomes[$dono] ?? 'arquivado') . '.'
                    : 'Essa Página foi escolhida para mais de um portal.';
            }
            foreach ($recusar as $id => $msg) {
                $resultado[$id] = ['ok' => false, 'msg' => $msg];
                unset($mudou[$id]);
            }
            $recusou = $recusar !== [];
            if (!$recusou) {
                break;
            }
        }
        foreach ($mudou as $id => $pagina) {
            if ($atual[$id] !== '') {
                self::desligar($id);
            }
        }
        foreach ($mudou as $id => $pagina) {
            if ($pagina === '') {
                $resultado[$id] = ['ok' => true, 'msg' => 'Página desligada.'];
                continue;
            }
            try {
                self::ligar($id, $pagina);
                $ok = (string) \Db::val('SELECT conexao_status FROM portais WHERE id = ?', [$id]) === 'ok';
                $resultado[$id] = ['ok' => $ok, 'msg' => $ok ? 'Ligado e testado.' : 'Ligado, mas o teste falhou: ' . \Db::val('SELECT conexao_erro FROM portais WHERE id = ?', [$id])];
            } catch (\RuntimeException $e) {
                $resultado[$id] = ['ok' => false, 'msg' => $e->getMessage()];
            }
        }
        return $resultado;
    }

    public static function desligar(int $portalId): void
    {
        \Db::update('portais', [
            'fb_page_id' => null, 'fb_page_nome' => null, 'fb_page_token' => null, 'ig_user_id' => null, 'ig_usuario' => null, 'ig_foto_url' => null,
            'conexao_status' => 'nao_conectado', 'conexao_erro' => null, 'conexao_verificada_em' => null, 'atualizado_em' => agora(),
        ], 'id = ?', [$portalId]);
        \Alertas::fechar('token:portal:' . $portalId);
    }

    /** Lê a Página e o Instagram com o token do portal. Grava o resultado e abre ou fecha o alerta. */
    public static function testar(int $portalId): bool
    {
        $p = \Portais::obter($portalId);
        if (!$p || !$p['fb_page_id']) {
            return false;
        }
        $token = (string) descriptografar($p['fb_page_token']);
        try {
            Cliente::chamar('ler_pagina', 'GET', $p['fb_page_id'], ['fields' => 'name'], $token, $portalId);
            if ($p['ig_user_id']) {
                Cliente::chamar('ler_ig', 'GET', $p['ig_user_id'], ['fields' => 'username'], $token, $portalId);
            }
            \Db::update('portais', ['conexao_status' => 'ok', 'conexao_erro' => null, 'conexao_verificada_em' => agora()], 'id = ?', [$portalId]);
            \Alertas::fechar('token:portal:' . $portalId);
            return true;
        } catch (ErroMeta $e) {
            if ($e->tipo === 'rede' || $e->tipo === 'limite') {
                return false; // instabilidade: não muda o estado
            }
            self::marcarErro($portalId, $e->getMessage());
            return false;
        }
    }

    /** Token inválido: para a fila do portal e avisa. */
    public static function marcarErro(int $portalId, string $mensagem): void
    {
        \Db::update('portais', ['conexao_status' => 'erro', 'conexao_erro' => mb_substr($mensagem, 0, 500), 'conexao_verificada_em' => agora()], 'id = ?', [$portalId]);
        $nome = (string) \Db::val('SELECT nome FROM portais WHERE id = ?', [$portalId]);
        \Alertas::abrir('token:portal:' . $portalId, 'token', 'A conexão do ' . $nome . ' com a Meta parou de funcionar. Abra Ajustes › Meta › assistente de conexão, conecte com o Facebook de novo e clique em "Ligar e testar". As publicações dele esperam na fila. Motivo: ' . $mensagem, $portalId);
    }
}
