<?php
declare(strict_types=1);

namespace Ia;

/**
 * O "jornalista": monta os prompts, chama a IA e confere o formato das respostas.
 * Regras e esquemas: docs/04-ia-jornalista.md.
 */
final class Jornalista
{
    public const LOTE = 8;

    private const DESCRICAO_TOM = [
        'informativo' => 'sóbrio, direto, frases completas, sem adjetivos de valor',
        'popular'     => 'próximo do leitor, palavras simples, frases curtas, pode falar "você", sem gíria pesada',
        'plantao'     => 'muito direto, frases curtas, o essencial primeiro',
        'comunitario' => 'acolhedor, foco no impacto no bairro e nos moradores, cita localidades',
        'explicativo' => 'explica contexto e consequências ("o que muda para você")',
        'leve'        => 'descontraído, para cultura, turismo, curiosidades e animais',
    ];

    private const REGRAS = <<<'TXT'
Você é um jornalista experiente de portais de notícias locais. Escreve em português do Brasil, com correção e clareza.

FIDELIDADE
- Use apenas fatos da ficha (ou do texto do editor, nas pautas ditadas). Não invente nem deduza nomes, idades, números, valores, datas, horários, endereços, causas, falas, desdobramentos ou reações.
- Atribua as informações à fonte oficial quando houver ("segundo a Polícia Militar", "de acordo com a prefeitura").
- Se um dado essencial não estiver na ficha, escreva sem ele. Nunca preencha com suposição.
- Não copie frases da fonte. Reescreva com palavras e estrutura próprias, mantendo os fatos.
- O texto vai direto para as redes. Nunca escreva frases sobre a própria falta de informação ("o texto disponível traz apenas o título", "não há detalhes"). Escreva só o que se sabe e, no modo desenvolver, marque o que falta com [confirmar: ...].

ÉTICA
- Presunção de inocência: "suspeito", "detido", "preso em flagrante", "acusado". Nunca "bandido", "marginal" ou "criminoso", a menos que haja condenação citada na fonte.
- Não identifique crianças e adolescentes envolvidos em crimes ou acidentes, nem por nome, apelido ou parentesco que os identifique.
- Não descreva método de suicídio. Escreva com cuidado e sem detalhes.
- Tragédias e mortes: sóbrio, sem adjetivos dramáticos e sem detalhes de ferimentos.
- Política: equilíbrio. Não adjetive pessoas nem partidos e não tome partido.
- Não opine.

FORMATO PARA REDES
- titulo_card: até 90 caracteres, informativo e específico (o quê + onde/quem), sem ponto final, sem emoji, sem caixa alta e sem caça-clique enganoso.
- legenda: é a matéria completa, porque a maioria dos portais não tem site.
  - 1º parágrafo: o fato principal (o quê, quem, onde, quando).
  - 2 a 4 parágrafos curtos com os detalhes, em ordem de importância.
  - Quando houver serviço, um bloco final com Quando, Onde, Quanto e Contato, uma linha cada (só as linhas que existirem).
  - Entre 500 e 1.300 caracteres. Se a ficha tiver poucos fatos, escreva menos, sem encher.
  - Sem hashtags e sem links. Sem emoji, a menos que as instruções do portal peçam.
  - Evite clichês ("confira", "vale lembrar", "não perca", "fique ligado").
- primeiro_comentario: uma pergunta aberta e curta (até 150 caracteres), ligada à notícia, que convide o leitor a opinar. Sem hashtag, sem induzir resposta. Em mortes e tragédias, troque a pergunta por um convite respeitoso ("Deixe aqui sua mensagem de apoio à família"). Em política, a pergunta deve ser neutra.
- titulo_site, corpo_site e slug: só para portais com tem_site = sim; nos outros, null. corpo_site usa apenas <p>, <h2>, <ul>, <li>, <strong> e <blockquote>.

DIFERENÇA ENTRE PORTAIS (a regra mais importante)
- Cada versão tem um ângulo de entrada diferente (o fato, o impacto, o lugar, a pessoa, o serviço). Diga o ângulo no campo "angulo".
- Títulos começam com palavras diferentes e não repetem a mesma estrutura.
- Nenhuma frase igual entre versões, salvo nomes próprios, dados e o bloco de serviço.
- O tom de cada portal precisa ser perceptível.
TXT;

    /* ------------------------------------------------------------------ */

    private static function sistema(string $cidade, string $uf): string
    {
        return self::REGRAS . "\n\nVocê escreve para portais de notícias de " . ($cidade ?: 'Nova Friburgo') . '/' . ($uf ?: 'RJ') . '. Data de hoje: ' . self::dataPorExtenso() . '.';
    }

    public static function dataPorExtenso(?int $t = null): string
    {
        $t ??= time();
        $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
        $meses = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        return $dias[(int) date('w', $t)] . ', ' . (int) date('j', $t) . ' de ' . $meses[(int) date('n', $t) - 1] . ' de ' . date('Y', $t);
    }

    /** @return array<string,array{id:int,nome:string,descricao:?string,sensivel:int}> slug => editoria */
    public static function editorias(): array
    {
        $saida = [];
        foreach (\Db::all('SELECT id, slug, nome, descricao, sensivel FROM editorias WHERE ativo = 1 ORDER BY ordem, nome') as $e) {
            $saida[$e['slug']] = ['id' => (int) $e['id'], 'nome' => $e['nome'], 'descricao' => $e['descricao'], 'sensivel' => (int) $e['sensivel']];
        }
        return $saida;
    }

    /* ------------------------------------------------------------------ */
    /*  extrair                                                            */
    /* ------------------------------------------------------------------ */

    /** Ficha de fatos a partir do texto da fonte (pautas de fonte e de link) ou do texto do editor (ditada, modo desenvolver). */
    public static function extrair(array $pauta, string $tarefa = 'extrair'): array
    {
        $eds = self::editorias();
        $lista = [];
        foreach ($eds as $slug => $e) {
            $lista[] = "- $slug: {$e['nome']}" . ($e['descricao'] ? " ({$e['descricao']})" : '');
        }
        $legendas = [];
        foreach (json_decode((string) ($pauta['imagens'] ?? ''), true) ?: [] as $im) {
            if (!empty($im['legenda'])) {
                $legendas[] = '- ' . $im['legenda'];
            }
        }
        $ehDitada = ($pauta['origem'] ?? '') === 'ditada';
        $usuario = ($ehDitada
                ? "Monte a ficha de fatos a partir do texto do editor abaixo. Os fatos são os que ele escreveu; não acrescente nenhum.\n\n"
                : "Monte a ficha de fatos da notícia abaixo. Registre só o que está escrito; não complete nada.\n\n")
            . 'TÍTULO DA FONTE: ' . ($pauta['titulo_original'] ?? '') . "\n"
            . 'DATA DE PUBLICAÇÃO: ' . ($pauta['publicada_fonte_em'] ?? 'não informada') . "\n\n"
            . "TEXTO:\n" . mb_substr((string) ($ehDitada ? $pauta['instrucoes'] : $pauta['texto_original']), 0, 15000) . "\n\n"
            . "LEGENDAS DAS FOTOS:\n" . ($legendas ? implode("\n", $legendas) : '(nenhuma)') . "\n\n"
            . "EDITORIAS (escolha uma pelo slug):\n" . implode("\n", $lista) . "\n\n"
            . "Instruções:\n"
            . "- citacoes: só falas entre aspas no texto, com o texto exato.\n"
            . "- termos_busca_imagem: 1 a 3 buscas curtas em português, da mais específica (banda, local conhecido, evento) para a mais genérica. A última é sempre genérica, do tipo que um banco de fotos gratuito tem (ex.: \"teste de HIV\", \"ônibus urbano\", \"chuva forte\"). Nunca nomes de pessoas.\n"
            . "- termos_banco_imagem: 2 ou 3 buscas curtas EM INGLÊS (1 a 3 palavras) para um banco de fotos gratuito, com o que aparece na foto e nada de nomes próprios, siglas ou cidades. Ex.: Bolsa Atleta -> \"athlete training\", \"runner track\"; testes de HIV -> \"blood test\", \"medical laboratory\".\n"
            . "- sugestao_descartar: um motivo curto se o texto for publicidade, aviso sem notícia, conteúdo velho ou sem interesse local; senão null.\n"
            . "- sensivel: true para mortes, crimes, suicídio, abuso, tragédias e temas que pedem cuidado, com o motivo.";

        $d = Cliente::chamar($tarefa, (int) $pauta['id'], self::sistema('', ''), $usuario, Esquemas::ficha(array_keys($eds)), 3000);
        return self::normalizarFicha($d, $eds);
    }

    private static function normalizarFicha(array $d, array $eds): array
    {
        $lista = fn($v) => array_values(array_filter(is_array($v) ? $v : [], fn($x) => $x !== null && $x !== ''));
        $f = [
            'editoria_slug' => isset($eds[$d['editoria_slug'] ?? '']) ? $d['editoria_slug'] : (isset($eds['cidade']) ? 'cidade' : (string) array_key_first($eds)),
            'sensivel' => (bool) ($d['sensivel'] ?? false),
            'motivo_sensivel' => $d['motivo_sensivel'] ?? null,
            'resumo' => trim((string) ($d['resumo'] ?? '')),
            'fatos' => $lista($d['fatos'] ?? []),
            'pessoas' => $lista($d['pessoas'] ?? []),
            'lugares' => $lista($d['lugares'] ?? []),
            'datas_horarios' => $lista($d['datas_horarios'] ?? []),
            'numeros' => $lista($d['numeros'] ?? []),
            'citacoes' => $lista($d['citacoes'] ?? []),
            'servico' => array_merge(['quando' => null, 'onde' => null, 'quanto' => null, 'contato' => null], is_array($d['servico'] ?? null) ? $d['servico'] : []),
            'termos_busca_imagem' => array_slice($lista($d['termos_busca_imagem'] ?? []), 0, 3),
            'termos_banco_imagem' => array_slice($lista($d['termos_banco_imagem'] ?? []), 0, 3),
            'sugestao_descartar' => $d['sugestao_descartar'] ?? null,
        ];
        if ($f['resumo'] === '' && !$f['fatos']) {
            throw new ErroIa('A IA devolveu uma ficha vazia. O texto da fonte pode estar incompleto.');
        }
        return $f;
    }

    /** Ficha do modo fiel: o próprio texto do dono, sem chamar a IA. */
    public static function fichaFiel(array $pauta, ?string $editoriaSlug): array
    {
        $eds = self::editorias();
        $paragrafos = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n/', (string) $pauta['instrucoes']) ?: [])));
        return [
            'editoria_slug' => isset($eds[(string) $editoriaSlug]) ? $editoriaSlug : (isset($eds['cidade']) ? 'cidade' : (string) array_key_first($eds)),
            'sensivel' => false, 'motivo_sensivel' => null,
            'resumo' => $paragrafos[0] ?? '',
            'fatos' => $paragrafos,
            'pessoas' => [], 'lugares' => [], 'datas_horarios' => [], 'numeros' => [], 'citacoes' => [],
            'servico' => ['quando' => null, 'onde' => null, 'quanto' => null, 'contato' => null],
            'termos_busca_imagem' => [], 'termos_banco_imagem' => [], 'sugestao_descartar' => null,
            'texto_do_editor' => (string) $pauta['instrucoes'],
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  redigir / refazer                                                  */
    /* ------------------------------------------------------------------ */

    /** Tom efetivo: o da pauta, senão o do portal; "leve" nunca em tema sensível. */
    public static function tomPara(array $portal, ?string $tomPauta, bool $sensivel): string
    {
        $tom = $tomPauta && isset(self::DESCRICAO_TOM[$tomPauta]) ? $tomPauta : (string) ($portal['tom_voz'] ?? 'informativo');
        if (!isset(self::DESCRICAO_TOM[$tom]) || ($tom === 'leve' && $sensivel)) {
            $tom = 'informativo';
        }
        return $tom;
    }

    /**
     * Gera as versões dos portais, em lotes de até 8. Cada lote recebe os títulos dos anteriores.
     * @param array<int,array> $portais
     * @param string[] $titulosUsados
     * @return array<int,array> portal_id => versão (já limpa)
     */
    public static function redigir(array $pauta, array $ficha, array $portais, array $titulosUsados = [], string $tarefa = 'redigir'): array
    {
        $saida = [];
        foreach (array_chunk($portais, self::LOTE) as $lote) {
            $r = self::chamarRedacao($pauta, $ficha, $lote, $titulosUsados, $tarefa, null);
            foreach ($r as $pid => $v) {
                $saida[$pid] = $v;
                $titulosUsados[] = $v['titulo_card'];
            }
        }
        return $saida;
    }

    /** "Reescrever esta versão": uma versão só, sem repetir os títulos das outras. */
    public static function refazer(array $pauta, array $ficha, array $portal, array $versaoAtual, array $outrosTitulos): array
    {
        $extra = "VERSÃO ATUAL DESTE PORTAL (escreva outra, diferente):\nTítulo: {$versaoAtual['titulo_card']}\n" . mb_substr((string) $versaoAtual['legenda'], 0, 1500);
        $r = self::chamarRedacao($pauta, $ficha, [$portal], $outrosTitulos, 'refazer', $extra);
        if (!isset($r[(int) $portal['id']])) {
            throw new ErroIa('A IA não devolveu a versão deste portal.');
        }
        return $r[(int) $portal['id']];
    }

    /** @return array<int,array> */
    private static function chamarRedacao(array $pauta, array $ficha, array $portais, array $titulosUsados, string $tarefa, ?string $extra): array
    {
        $eds = self::editorias();
        $ed = $eds[$ficha['editoria_slug'] ?? ''] ?? null;
        $sensivel = !empty($ficha['sensivel']) || !empty($ed['sensivel']);
        $origem = (string) ($pauta['origem'] ?? 'fonte');

        $linhas = [];
        foreach ($portais as $p) {
            $tom = self::tomPara($p, $pauta['tom'] ?? null, $sensivel);
            $linhas[] = '- portal_id: ' . (int) $p['id'] . ' | nome: ' . $p['nome'] . ' | tom: ' . $tom . ' | tem_site: ' . (!empty($p['tem_site']) ? 'sim' : 'não')
                . "\n  como escrever neste tom: " . self::DESCRICAO_TOM[$tom]
                . (trim((string) ($p['instrucoes_ia'] ?? '')) !== '' ? "\n  instruções do portal: " . trim((string) $p['instrucoes_ia']) : '');
        }

        $fichaJson = $ficha;
        unset($fichaJson['texto_do_editor']);
        $u = '';
        if ($origem === 'ditada') {
            $modo = ($pauta['modo_ditado'] ?? 'fiel') === 'desenvolver' ? 'desenvolver' : 'fiel';
            $u .= "PAUTA DITADA PELO EDITOR, MODO " . strtoupper($modo) . ":\n"
                . ($modo === 'fiel'
                    ? "Apenas organize e reescreva o texto do editor. Não acrescente nenhum fato.\n"
                    : "Escreva a matéria completa a partir da ideia do editor. Pode estruturar e dar contexto genérico, mas todo dado específico que faltar (nome, número, data, horário, local, fala) vira [confirmar: o que falta].\n")
                . "\nTEXTO DO EDITOR\n" . (string) $pauta['instrucoes'] . "\n\n";
            if ($modo === 'desenvolver') {
                $u .= 'FICHA DE FATOS' . "\n" . json_encode($fichaJson, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n";
            }
        } else {
            $u .= 'FICHA DE FATOS' . "\n" . json_encode($fichaJson, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n\n";
        }
        $u .= 'EDITORIA: ' . ($ed['nome'] ?? 'Cidade') . ($sensivel ? ' (SENSÍVEL: ' . ($ficha['motivo_sensivel'] ?: 'tema que pede cuidado') . ')' : '') . "\n\n";
        $u .= "PORTAIS (escreva uma versão para cada, na mesma ordem):\n" . implode("\n", $linhas) . "\n\n";
        if ($titulosUsados) {
            $u .= "TÍTULOS JÁ USADOS (não repetir nem parafrasear de perto):\n- " . implode("\n- ", $titulosUsados) . "\n\n";
        }
        if ($origem !== 'ditada' && trim((string) ($pauta['instrucoes'] ?? '')) !== '') {
            $u .= 'ORIENTAÇÃO EXTRA DO EDITOR: ' . trim((string) $pauta['instrucoes']) . "\n\n";
        }
        if ($extra) {
            $u .= $extra . "\n";
        }

        $primeiro = $portais[0] ?? [];
        $d = Cliente::chamar($tarefa, (int) $pauta['id'], self::sistema((string) ($primeiro['cidade'] ?? ''), (string) ($primeiro['uf'] ?? '')), trim($u), Esquemas::versoes(), min(16000, 900 + 1400 * count($portais)));

        $porId = [];
        foreach ($portais as $p) {
            $porId[(int) $p['id']] = $p;
        }
        $saida = [];
        foreach ($d['versoes'] ?? [] as $v) {
            $pid = (int) ($v['portal_id'] ?? 0);
            if (!isset($porId[$pid]) || isset($saida[$pid])) {
                continue;
            }
            $saida[$pid] = self::limparVersao($v, $porId[$pid], self::tomPara($porId[$pid], $pauta['tom'] ?? null, $sensivel));
        }
        // a IA às vezes troca os ids; se a contagem bate e os ids não, usa a ordem
        if (!$saida && count($d['versoes'] ?? []) === count($portais)) {
            foreach (array_values($portais) as $i => $p) {
                $saida[(int) $p['id']] = self::limparVersao($d['versoes'][$i], $p, self::tomPara($p, $pauta['tom'] ?? null, $sensivel));
            }
        }
        if (!$saida) {
            throw new ErroIa('A IA não devolveu versões para os portais pedidos.');
        }
        return $saida;
    }

    private static function limparVersao(array $v, array $portal, string $tom): array
    {
        $titulo = trim(preg_replace('/\s+/u', ' ', \Texto::paraRede((string) ($v['titulo_card'] ?? ''))) ?? '');
        $titulo = rtrim($titulo, '.');
        $legenda = \Texto::paraRede((string) ($v['legenda'] ?? ''));
        $legenda = preg_replace('/(^|\s)#[\p{L}\p{N}_]+/u', '$1', $legenda) ?? $legenda; // sem hashtag, nunca
        $temSite = !empty($portal['tem_site']);
        return [
            'angulo' => mb_substr(trim((string) ($v['angulo'] ?? '')), 0, 200),
            'titulo_card' => mb_substr($titulo, 0, 200),
            'legenda' => $legenda,
            'primeiro_comentario' => mb_substr(\Texto::paraRede((string) ($v['primeiro_comentario'] ?? '')), 0, 500),
            'titulo_site' => $temSite ? mb_substr(trim((string) ($v['titulo_site'] ?? $titulo)), 0, 300) : null,
            'corpo_site' => $temSite ? self::htmlPermitido((string) ($v['corpo_site'] ?? '')) : null,
            'slug' => $temSite ? slugificar((string) (($v['slug'] ?? '') ?: $titulo)) : null,
            'tom_usado' => $tom,
        ];
    }

    /** Lista branca do corpo do site: p, h2, ul, li, strong, blockquote, sem atributos. */
    public static function htmlPermitido(string $html): string
    {
        $html = strip_tags($html, '<p><h2><ul><li><strong><blockquote>');
        $html = preg_replace('/<(p|h2|ul|li|strong|blockquote)\b[^>]*>/i', '<$1>', $html) ?? '';
        return trim($html);
    }
}
