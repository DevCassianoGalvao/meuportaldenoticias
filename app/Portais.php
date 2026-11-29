<?php
declare(strict_types=1);

/**
 * Cadastro de portais: criar, editar, duplicar, arquivar, restaurar e excluir.
 * Campos e regras: docs/02-banco-de-dados.md (tabela portais) e docs/08-painel-e-design.md.
 */
final class Portais
{
    public const TONS = [
        'informativo' => 'Informativo',
        'popular'     => 'Popular',
        'plantao'     => 'Plantão',
        'comunitario' => 'Comunitário',
        'explicativo' => 'Explicativo',
        'leve'        => 'Leve',
    ];

    public const UFS = ['AC','AL','AP','AM','BA','CE','DF','ES','GO','MA','MT','MS','MG','PA','PB','PR','PE','PI','RJ','RN','RS','RO','RR','SC','SP','SE','TO'];

    public static function listar(bool $arquivados = false): array
    {
        $cond = $arquivados ? 'p.arquivado_em IS NOT NULL' : 'p.arquivado_em IS NULL';
        $hoje = date('Y-m-d') . ' 00:00:00';
        return Db::all(
            "SELECT p.*,
                (SELECT COUNT(*) FROM publicacoes u WHERE u.portal_id = p.id AND u.status = 'publicado' AND u.publicado_em >= ?) AS posts_hoje,
                (SELECT COUNT(*) FROM portal_fonte f WHERE f.portal_id = p.id) AS total_fontes
             FROM portais p WHERE $cond ORDER BY p.nome",
            [$hoje]
        );
    }

    public static function contar(bool $arquivados): int
    {
        return (int) Db::val('SELECT COUNT(*) FROM portais WHERE arquivado_em IS ' . ($arquivados ? 'NOT NULL' : 'NULL'));
    }

    public static function obter(int $id): ?array
    {
        return Db::one('SELECT * FROM portais WHERE id = ?', [$id]);
    }

    /** Valores iniciais de um portal novo. */
    public static function padrao(): array
    {
        return [
            'nome' => '', 'cidade' => 'Nova Friburgo', 'uf' => 'RJ', 'descricao' => '',
            'cor_primaria' => '#C8102E', 'cor_secundaria' => '#14213D', 'cor_texto' => '#FFFFFF',
            'tom_voz' => 'informativo', 'instrucoes_ia' => '', 'assinatura_legenda' => '',
            'primeiro_comentario_ativo' => 1,
            'posts_dia_max' => 10, 'hora_inicio' => '07:00', 'hora_fim' => '22:00', 'intervalo_min' => 45,
            'postar_ig_feed' => 1, 'postar_ig_story' => 1, 'postar_fb' => 1,
            'logo' => null, 'logo_negativo' => null,
            'template' => 'faixa', 'template_story' => null, 'alinhamento_card' => 'esquerda', 'tipografia_titulo' => 'anton', 'tipografia_apoio' => 'source-sans',
            'titulo_caixa_alta' => 1, 'chamada_card' => 'Leia na legenda', 'mostrar_data' => 1,
        ];
    }

    /**
     * Lê e valida o formulário. Retorna [dados, erros].
     * Só os campos desta lista chegam ao banco.
     */
    public static function lerFormulario(?int $idAtual): array
    {
        $erros = [];
        $d = [
            'nome'                      => post('nome'),
            'cidade'                    => post('cidade'),
            'uf'                        => strtoupper(post('uf')),
            'descricao'                 => post('descricao'),
            'cor_primaria'              => cor_valida($_POST['cor_primaria'] ?? null, '#C8102E'),
            'cor_secundaria'            => cor_valida($_POST['cor_secundaria'] ?? null, '#14213D'),
            'cor_texto'                 => cor_valida($_POST['cor_texto'] ?? null, '#FFFFFF'),
            'tom_voz'                   => post('tom_voz', 'informativo'),
            'instrucoes_ia'             => post('instrucoes_ia'),
            'assinatura_legenda'        => post('assinatura_legenda'),
            'primeiro_comentario_ativo' => post_bool('primeiro_comentario_ativo'),
            'posts_dia_max'             => post_int('posts_dia_max', 1, 50, 10),
            'hora_inicio'               => post('hora_inicio', '07:00'),
            'hora_fim'                  => post('hora_fim', '22:00'),
            'intervalo_min'             => post_int('intervalo_min', 5, 600, 45),
            'postar_ig_feed'            => post_bool('postar_ig_feed'),
            'postar_ig_story'           => post_bool('postar_ig_story'),
            'postar_fb'                 => post_bool('postar_fb'),
            'template'                  => post('template', 'faixa'),
            'template_story'            => post('template_story') ?: null,
            'alinhamento_card'          => post('alinhamento_card', 'esquerda'),
            'tipografia_titulo'         => post('tipografia_titulo', 'anton'),
            'tipografia_apoio'          => post('tipografia_apoio', 'source-sans'),
            'titulo_caixa_alta'         => post_bool('titulo_caixa_alta'),
            'chamada_card'              => post('chamada_card'),
            'mostrar_data'              => post_bool('mostrar_data'),
        ];

        if ($d['nome'] === '') {
            $erros['nome'] = 'Informe o nome do portal.';
        } elseif (mb_strlen($d['nome']) > 120) {
            $erros['nome'] = 'O nome pode ter até 120 caracteres.';
        } elseif (self::nomeEmUso($d['nome'], $idAtual)) {
            $erros['nome'] = 'Já existe um portal com esse nome.';
        }
        if ($d['uf'] !== '' && !in_array($d['uf'], self::UFS, true)) {
            $erros['uf'] = 'Escolha um estado da lista.';
        }
        if (mb_strlen($d['descricao']) > 500) {
            $erros['descricao'] = 'A descrição pode ter até 500 caracteres.';
        }
        if (!isset(self::TONS[$d['tom_voz']])) {
            $d['tom_voz'] = 'informativo';
        }
        if (!isset(Cards::TEMPLATES[$d['template']])) {
            $d['template'] = 'faixa';
        }
        if ($d['template_story'] !== null && (!isset(Cards::TEMPLATES[$d['template_story']]) || $d['template_story'] === $d['template'])) {
            $d['template_story'] = null; // vazio = o mesmo do feed
        }
        if (!in_array($d['alinhamento_card'], ['esquerda', 'centro'], true)) {
            $d['alinhamento_card'] = 'esquerda';
        }
        if (!isset(Cards::FONTES_TITULO[$d['tipografia_titulo']])) {
            $d['tipografia_titulo'] = 'anton';
        }
        if (!isset(Cards::FONTES_APOIO[$d['tipografia_apoio']])) {
            $d['tipografia_apoio'] = 'source-sans';
        }
        if (mb_strlen($d['chamada_card']) > 40) {
            $erros['chamada_card'] = 'A chamada pode ter até 40 caracteres.';
        }
        foreach (['hora_inicio', 'hora_fim'] as $h) {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $d[$h])) {
                $erros[$h] = 'Use uma hora válida, como 07:00.';
            }
        }
        if (!isset($erros['hora_inicio']) && !isset($erros['hora_fim']) && $d['hora_inicio'] >= $d['hora_fim']) {
            $erros['hora_fim'] = 'O horário final precisa ser depois do inicial.';
        }
        if (!$d['postar_ig_feed'] && !$d['postar_ig_story'] && !$d['postar_fb']) {
            $erros['postar_ig_feed'] = 'Deixe pelo menos uma rede ligada.';
        }
        // site (opcional)
        $d['tem_site'] = post_bool('tem_site');
        $dom = strtolower(trim(post('dominio')));
        $dom = preg_replace('#^https?://#', '', $dom) ?? $dom;
        $dom = rtrim(preg_replace('#^www\.#', '', $dom) ?? $dom, '/');
        $d['dominio'] = $dom !== '' ? $dom : null;
        $d['site_slogan'] = mb_substr(post('site_slogan'), 0, 160) ?: null;
        $d['adsense_cliente'] = post('adsense_cliente') ?: null;
        $d['analytics_id'] = strtoupper(post('analytics_id')) ?: null;
        if ($d['dominio'] !== null && !preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $d['dominio'])) {
            $erros['dominio'] = 'Escreva só o domínio, como friburgoagora.com.br.';
        } elseif ($d['dominio'] !== null && Db::val('SELECT 1 FROM portais WHERE dominio = ? AND id <> ?', [$d['dominio'], (int) $idAtual])) {
            $erros['dominio'] = 'Esse domínio já está em outro portal.';
        }
        if ($d['tem_site'] && $d['dominio'] === null) {
            $erros['dominio'] = 'Para ligar o site, informe o domínio.';
        }
        if ($d['adsense_cliente'] !== null && !preg_match('/^ca-pub-\d{6,20}$/', $d['adsense_cliente'])) {
            $erros['adsense_cliente'] = 'O código do AdSense tem o formato ca-pub-1234567890123456.';
        }
        if ($d['analytics_id'] !== null && !preg_match('/^G-[A-Z0-9]{4,15}$/', $d['analytics_id'])) {
            $erros['analytics_id'] = 'O ID do Google Analytics tem o formato G-XXXXXXX.';
        }
        $d['hora_inicio'] .= ':00';
        $d['hora_fim'] .= ':00';
        return [$d, $erros];
    }

    public static function nomeEmUso(string $nome, ?int $ignorarId): bool
    {
        $linhas = Db::all('SELECT id, nome FROM portais');
        foreach ($linhas as $l) {
            if ((int) $l['id'] !== (int) $ignorarId && mb_strtolower($l['nome']) === mb_strtolower($nome)) {
                return true;
            }
        }
        return false;
    }

    public static function slugUnico(string $nome, ?int $ignorarId = null): string
    {
        $base = slugificar($nome);
        $slug = $base;
        $n = 2;
        while (Db::val('SELECT COUNT(*) FROM portais WHERE slug = ? AND id <> ?', [$slug, (int) $ignorarId])) {
            $slug = $base . '-' . $n++;
        }
        return $slug;
    }

    public static function criar(array $d): int
    {
        $agora = agora();
        $d['slug'] = self::slugUnico($d['nome']);
        $d['criado_em'] = $agora;
        $d['atualizado_em'] = $agora;
        $id = Db::insert('portais', $d);
        registrar_log('info', 'portais', 'Portal criado: ' . $d['nome'], $id);
        return $id;
    }

    public static function atualizar(int $id, array $d): void
    {
        $d['atualizado_em'] = agora();
        Db::update('portais', $d, 'id = ?', [$id]);
        registrar_log('info', 'portais', 'Portal editado: ' . $d['nome'], $id);
    }

    /** $campo: 'logo' ou 'logo_negativo' */
    public static function trocarLogo(int $id, string $novoCaminho, string $campo = 'logo'): void
    {
        $campo = $campo === 'logo_negativo' ? 'logo_negativo' : 'logo';
        $antigo = Db::val("SELECT $campo FROM portais WHERE id = ?", [$id]);
        Db::update('portais', [$campo => $novoCaminho, 'atualizado_em' => agora()], 'id = ?', [$id]);
        if ($antigo && $antigo !== $novoCaminho) {
            apagar_upload((string) $antigo);
        }
    }

    public static function removerLogo(int $id, string $campo = 'logo'): void
    {
        $campo = $campo === 'logo_negativo' ? 'logo_negativo' : 'logo';
        $antigo = Db::val("SELECT $campo FROM portais WHERE id = ?", [$id]);
        Db::update('portais', [$campo => null, 'atualizado_em' => agora()], 'id = ?', [$id]);
        apagar_upload($antigo ? (string) $antigo : null);
    }

    /**
     * Copia tudo, menos logo, conexão com a Meta e domínio. Também copia as ligações com fontes.
     */
    public static function duplicar(int $id, string $novoNome): int
    {
        $o = self::obter($id);
        if (!$o) {
            throw new RuntimeException('Portal não encontrado.');
        }
        $copia = $o;
        unset($copia['id']);
        foreach (['logo', 'logo_negativo', 'fb_page_id', 'fb_page_nome', 'fb_page_token', 'ig_user_id', 'ig_usuario',
                  'ig_foto_url', 'conexao_erro', 'conexao_verificada_em', 'dominio', 'arquivado_em'] as $campo) {
            $copia[$campo] = null;
        }
        $copia['conexao_status'] = 'nao_conectado';
        $copia['tem_site'] = 0;
        $copia['ativo'] = 1;
        $copia['nome'] = $novoNome;
        $copia['slug'] = self::slugUnico($novoNome);
        $copia['criado_em'] = $copia['atualizado_em'] = agora();

        return Db::transacao(function () use ($copia, $id) {
            $novoId = Db::insert('portais', $copia);
            foreach (Db::all('SELECT fonte_id, palavras_exigidas FROM portal_fonte WHERE portal_id = ?', [$id]) as $l) {
                Db::insert('portal_fonte', ['portal_id' => $novoId, 'fonte_id' => $l['fonte_id'], 'palavras_exigidas' => $l['palavras_exigidas']]);
            }
            registrar_log('info', 'portais', 'Portal duplicado a partir do id ' . $id . ': ' . $copia['nome'], $novoId);
            return $novoId;
        });
    }

    /** Para coletas e publicações e cancela o que estava na fila. */
    public static function arquivar(int $id): void
    {
        Db::transacao(function () use ($id) {
            Db::update('portais', ['ativo' => 0, 'arquivado_em' => agora(), 'atualizado_em' => agora()], 'id = ?', [$id]);
            Db::exec("UPDATE publicacoes SET status = 'cancelado' WHERE portal_id = ? AND status = 'fila'", [$id]);
        });
        registrar_log('info', 'portais', 'Portal arquivado', $id);
    }

    public static function restaurar(int $id): void
    {
        Db::update('portais', ['ativo' => 1, 'arquivado_em' => null, 'atualizado_em' => agora()], 'id = ?', [$id]);
        registrar_log('info', 'portais', 'Portal restaurado', $id);
    }

    /** Definitivo. Só vale para portal arquivado. As tabelas filhas caem em cascata. */
    public static function excluir(int $id): void
    {
        $p = self::obter($id);
        if (!$p || $p['arquivado_em'] === null) {
            throw new RuntimeException('Só é possível excluir um portal arquivado.');
        }
        Db::exec('DELETE FROM portais WHERE id = ?', [$id]);
        apagar_pasta_upload('portais/' . $id);
        registrar_log('aviso', 'portais', 'Portal excluído: ' . $p['nome']);
    }
}
