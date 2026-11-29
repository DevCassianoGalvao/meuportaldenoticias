<?php
declare(strict_types=1);

namespace Ia;

/**
 * Provedor de teste (config simular.ia = true). Não chama nenhuma API: monta respostas no formato
 * certo a partir do próprio pedido, para testar a Mesa sem gastar créditos.
 * Se existir testes/respostas/ia/{ficha|versoes}.json, usa o arquivo gravado.
 * Os textos gerados aqui são de teste e não devem ser publicados.
 */
final class Simulado implements Provedor
{
    private const ANGULOS = ['o fato', 'o impacto para os moradores', 'o lugar', 'o serviço', 'as pessoas envolvidas', 'o que muda', 'o contexto', 'o próximo passo'];
    private const ABERTURAS = ['', 'Atenção, moradores: ', 'Em %s, ', 'Para quem vive em %s: ', 'Na cidade, ', 'Serviço: ', 'Novidade em %s: ', 'Hoje em %s: '];

    public function __construct(private string $nomeProvedor, private string $modelo)
    {
    }

    public function nome(): string { return $this->nomeProvedor; }

    public function modelo(): string { return $this->modelo . ' (simulado)'; }

    public function gerarJson(string $sistema, string $usuario, array $esquema, int $maxTokens): array
    {
        $tipo = (string) ($esquema['title'] ?? '');
        $gravado = RAIZ . '/testes/respostas/ia/' . $tipo . '.json';
        if (is_file($gravado)) {
            $dados = json_decode((string) file_get_contents($gravado), true) ?: [];
        } else {
            $dados = match ($tipo) {
                'ficha' => $this->ficha($usuario, $esquema),
                'versoes' => $this->versoes($usuario),
                'termos_foto' => ['consultas' => ['athlete training', 'runner track']],
                default => ['resposta' => 'ok'],
            };
        }
        usleep(300_000);
        return ['dados' => $dados, 'tokens_entrada' => (int) (mb_strlen($sistema . $usuario) / 4), 'tokens_saida' => (int) (mb_strlen((string) json_encode($dados)) / 4)];
    }

    private function bloco(string $texto, string $rotulo, string $ate): string
    {
        $i = mb_strpos($texto, $rotulo);
        if ($i === false) {
            return '';
        }
        $resto = mb_substr($texto, $i + mb_strlen($rotulo));
        $f = $ate !== '' ? mb_strpos($resto, $ate) : false;
        return trim($f === false ? $resto : mb_substr($resto, 0, $f));
    }

    /** @return string[] */
    private function frases(string $t): array
    {
        $t = preg_replace('/\s+/u', ' ', $t) ?? $t;
        return array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+/u', $t) ?: []), fn($f) => mb_strlen($f) > 15));
    }

    private function ficha(string $usuario, array $esquema): array
    {
        $titulo = $this->bloco($usuario, 'TÍTULO DA FONTE:', "\n");
        $texto = $this->bloco($usuario, 'TEXTO:', 'LEGENDAS DAS FOTOS:');
        $frases = $this->frases($texto);
        $slugs = $esquema['properties']['editoria_slug']['enum'] ?? ['cidade'];
        $slug = in_array('cidade', $slugs, true) ? 'cidade' : $slugs[0];
        preg_match_all('/(R\$\s?[\d.,]+(?:\s(?:mil|milh(?:ão|ões)|bilh(?:ão|ões)))?|\d+[.,]?\d*\s?%|\b\d{1,2}h\d{0,2}\b|\b\d+[.,]?\d*\b)/u', $texto, $nums);
        preg_match_all('/\b(?:[A-ZÁÉÍÓÚÂÊÔÃÕÇ][\wáéíóúâêôãõç]+(?:\s(?:de|da|do|dos|das)\s|\s)){1,3}[A-ZÁÉÍÓÚÂÊÔÃÕÇ][\wáéíóúâêôãõç]+/u', $texto, $nomes);
        return [
            'editoria_slug' => $slug,
            'sensivel' => false,
            'motivo_sensivel' => null,
            'resumo' => $frases[0] ?? $titulo,
            'fatos' => array_slice($frases, 0, 8) ?: [$titulo],
            'pessoas' => [],
            'lugares' => array_slice(array_values(array_unique($nomes[0] ?? [])), 0, 4),
            'datas_horarios' => [],
            'numeros' => array_map(fn($n) => ['valor' => $n, 'contexto' => 'citado na fonte'], array_slice(array_values(array_unique($nums[0] ?? [])), 0, 6)),
            'citacoes' => [],
            'servico' => ['quando' => null, 'onde' => null, 'quanto' => null, 'contato' => null],
            'termos_busca_imagem' => [mb_substr($titulo, 0, 60)],
            'termos_banco_imagem' => ['city street', 'people'],
            'sugestao_descartar' => null,
        ];
    }

    private function versoes(string $usuario): array
    {
        $ficha = json_decode($this->bloco($usuario, 'FICHA DE FATOS', "\n\nEDITORIA"), true) ?: [];
        if (!$ficha) {
            $ficha = ['resumo' => $this->bloco($usuario, 'TEXTO DO EDITOR', "\n\nEDITORIA"), 'fatos' => [], 'lugares' => []];
        }
        $fatos = $ficha['fatos'] ?: $this->frases((string) ($ficha['resumo'] ?? ''));
        $lugar = $ficha['lugares'][0] ?? 'Nova Friburgo';
        preg_match_all('/portal_id: (\d+) \| nome: ([^|]*) \| tom: (\w+) \| tem_site: (sim|não)/u', $usuario, $m, PREG_SET_ORDER);
        $saida = [];
        $base = rtrim((string) ($ficha['resumo'] ?? ''), '.');
        $base = mb_strlen($base) > 80 ? rtrim(mb_substr($base, 0, mb_strrpos(mb_substr($base, 0, 80), ' ') ?: 80), ',;: ') : $base;
        foreach ($m as $i => [, $id, $nome, $tom, $site]) {
            $abertura = sprintf(self::ABERTURAS[$i % count(self::ABERTURAS)], $lugar);
            $titulo = $abertura === '' ? $base : $abertura . mb_strtolower(mb_substr($base, 0, 1)) . mb_substr($base, 1);
            $titulo = mb_substr($titulo, 0, 90);
            $paragrafos = array_slice($fatos, $i % max(1, count($fatos))) ?: $fatos;
            $paragrafos = array_merge($paragrafos, array_slice($fatos, 0, $i % max(1, count($fatos))));
            $legenda = implode("\n\n", array_slice($paragrafos, 0, 4));
            if (mb_strlen($legenda) < 320) {
                $legenda .= "\n\nTexto gerado em modo simulado, só para testar o painel (tom " . $tom . ', ' . trim($nome) . ').';
            }
            $saida[] = [
                'portal_id' => (int) $id,
                'angulo' => self::ANGULOS[$i % count(self::ANGULOS)],
                'titulo_card' => $titulo,
                'legenda' => $legenda,
                'primeiro_comentario' => 'O que você acha dessa notícia? Conte aqui nos comentários.',
                'titulo_site' => $site === 'sim' ? $titulo : null,
                'corpo_site' => $site === 'sim' ? '<p>' . implode('</p><p>', array_map('htmlspecialchars', array_slice($paragrafos, 0, 4))) . '</p>' : null,
                'slug' => $site === 'sim' ? slugificar($titulo) : null,
            ];
        }
        return ['versoes' => $saida];
    }
}
