<?php
declare(strict_types=1);

/**
 * Central de ajuda (docs/08, tela 9): tópicos em ajuda/NN-slug.md, num Markdown pequeno.
 * Aceita: "# título" (1ª linha), "##" e "###", parágrafos, listas "- " e "1. ", "> dica", **negrito**, `código`
 * e links [texto](tela:mesa), [texto](ajuda:slug#trecho) e [texto](https://…). Tudo passa por e() antes de virar HTML.
 */
final class Ajuda
{
    private const PASTA = RAIZ . '/ajuda';

    /** @return array<string,array{slug:string,titulo:string,arquivo:string}> na ordem dos números dos arquivos */
    public static function topicos(): array
    {
        $saida = [];
        foreach (glob(self::PASTA . '/[0-9][0-9]-*.md') ?: [] as $arq) {
            if (!preg_match('/^\d\d-([a-z0-9-]+)\.md$/', basename($arq), $m)) {
                continue;
            }
            $primeira = strtok((string) file_get_contents($arq), "\n");
            $titulo = trim(ltrim((string) $primeira, '# '));
            $saida[$m[1]] = ['slug' => $m[1], 'titulo' => $titulo !== '' ? $titulo : $m[1], 'arquivo' => $arq];
        }
        return $saida;
    }

    /** Texto do tópico sem a linha do título. */
    public static function fonte(string $slug): ?string
    {
        $t = self::topicos()[$slug] ?? null;
        if (!$t) {
            return null;
        }
        $texto = str_replace("\r", '', (string) file_get_contents($t['arquivo']));
        return preg_replace('/^#[^#][^\n]*\n/', '', $texto, 1) ?? $texto;
    }

    /** Texto simples, sem acentos e em minúsculas, para a busca. */
    public static function textoBusca(string $slug): string
    {
        $t = self::topicos()[$slug]['titulo'] ?? '';
        $s = $t . ' ' . (self::fonte($slug) ?? '');
        $s = preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', $s) ?? $s;
        $s = str_replace(['**', '`', '#', '>'], ' ', $s);
        return trim(preg_replace('/\s+/u', ' ', Texto::semAcento($s)) ?? '');
    }

    /** Âncora de um título: "Criar o app" vira "criar-o-app". */
    public static function ancora(string $titulo): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', Texto::semAcento($titulo)) ?? '', '-');
    }

    /**
     * Converte o tópico em HTML.
     * @return array{html:string,secoes:array<int,array{id:string,titulo:string}>}
     */
    public static function html(string $slug): array
    {
        $fonte = self::fonte($slug);
        if ($fonte === null) {
            return ['html' => '', 'secoes' => []];
        }
        $html = '';
        $secoes = [];
        foreach (preg_split("/\n\s*\n/", trim($fonte)) ?: [] as $bloco) {
            $linhas = explode("\n", rtrim($bloco));
            $primeira = $linhas[0];
            if (preg_match('/^(#{2,3})\s+(.+)$/', $primeira, $m)) {
                $nivel = strlen($m[1]);
                $id = self::ancora($m[2]);
                if ($nivel === 2) {
                    $secoes[] = ['id' => $id, 'titulo' => $m[2]];
                }
                $html .= "<h$nivel id=\"" . e($id) . '">' . self::linha($m[2]) . "</h$nivel>\n";
                if (count($linhas) > 1) {
                    $html .= self::bloco(array_slice($linhas, 1));
                }
                continue;
            }
            $html .= self::bloco($linhas);
        }
        return ['html' => $html, 'secoes' => $secoes];
    }

    private static function bloco(array $linhas): string
    {
        $primeira = $linhas[0];
        if (str_starts_with($primeira, '> ')) {
            $txt = implode(' ', array_map(fn($l) => preg_replace('/^>\s?/', '', $l) ?? $l, $linhas));
            return '<p class="ajuda-texto__dica">' . self::linha($txt) . "</p>\n";
        }
        if (preg_match('/^(-|\d+\.)\s/', $primeira, $m)) {
            $tag = $m[1] === '-' ? 'ul' : 'ol';
            $itens = [];
            foreach ($linhas as $l) {
                if (preg_match('/^(-|\d+\.)\s+(.*)$/', $l, $mi)) {
                    $itens[] = $mi[2];
                } elseif ($itens) {
                    $itens[count($itens) - 1] .= ' ' . trim($l); // continuação do item
                }
            }
            return "<$tag>" . implode('', array_map(fn($i) => '<li>' . self::linha($i) . '</li>', $itens)) . "</$tag>\n";
        }
        return '<p>' . self::linha(implode(' ', array_map('trim', $linhas))) . "</p>\n";
    }

    /** Formatação dentro da linha. Escapa primeiro; depois só reconhece padrões fixos. */
    private static function linha(string $texto): string
    {
        $s = e($texto);
        $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s) ?? $s;
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s) ?? $s;
        return preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function (array $m): string {
            $alvo = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            if (preg_match('/^tela:([a-z-]+)(#[a-z0-9-]+)?$/', $alvo, $t)) {
                return '<a href="' . e(rota($t[1]) . ($t[2] ?? '')) . '">' . $m[1] . '</a>';
            }
            if (preg_match('/^ajuda:([a-z0-9-]+)(#[a-z0-9-]+)?$/', $alvo, $t)) {
                return '<a href="' . e(rota('ajuda', ['t' => $t[1]]) . ($t[2] ?? '')) . '">' . $m[1] . '</a>';
            }
            if (preg_match('#^https://[^\s"<>]+$#', $alvo)) {
                return '<a href="' . e($alvo) . '" target="_blank" rel="noopener">' . $m[1] . '</a>';
            }
            return $m[1];
        }, $s) ?? $s;
    }
}
