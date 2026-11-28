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

    /** Endereço do diálogo de login. Guarda o state na sessão. */
    public static function urlLogin(): string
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
        ]);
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
        $params = ['fields' => 'id,name,access_token,picture,instagram_business_account{id,username,profile_picture_url}', 'limit' => 100];
        $caminho = 'me/accounts';
        for ($pagina = 0; $pagina < 10; $pagina++) {
            $r = Cliente::chamar('contas', 'GET', $caminho, $params, $token);
            foreach ($r['data'] ?? [] as $c) {
                $ig = $c['instagram_business_account'] ?? null;
                $contas[] = [
                    'id' => (string) $c['id'], 'nome' => (string) ($c['name'] ?? ''), 'token' => (string) ($c['access_token'] ?? ''),
                    'ig_id' => $ig ? (string) $ig['id'] : null, 'ig_usuario' => $ig['username'] ?? null, 'ig_foto' => $ig['profile_picture_url'] ?? null,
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
            throw new \RuntimeException('A Página ' . $conta['nome'] . ' não tem Instagram comercial ligado. Ligue o Instagram à Página no app do Instagram (Configurações › Conta › Compartilhamento) e conecte de novo.');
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
        \Alertas::abrir('token:portal:' . $portalId, 'token', 'A conexão do ' . $nome . ' com a Meta parou de funcionar. Reconecte em Portais › ' . $nome . ' › Redes. As publicações dele esperam na fila. Motivo: ' . $mensagem, $portalId);
    }
}
