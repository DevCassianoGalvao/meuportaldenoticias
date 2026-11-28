<?php
declare(strict_types=1);

/** Pequenas funções que desenham pedaços repetidos da interface. Toda saída passa por e(). */

function icone(string $nome): string
{
    static $d = [
        'mesa'      => '<rect x="3" y="4" width="7" height="9" rx="1"/><rect x="14" y="4" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="4" rx="1"/><rect x="14" y="16" width="7" height="4" rx="1"/>',
        'agenda'    => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'portais'   => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>',
        'fontes'    => '<path d="M5 19a1 1 0 1 0 0-.01M5 12a7 7 0 0 1 7 7M5 5a14 14 0 0 1 14 14"/>',
        'monitorar' => '<path d="M3 20h18M6 16v-5M11 16V6M16 16v-8M21 16v-3"/>',
        'ajuda'     => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01"/>',
        'ajustes'   => '<circle cx="12" cy="12" r="3"/><path d="M19 12a7 7 0 0 0-.1-1.2l2-1.5-2-3.4-2.3.9a7 7 0 0 0-2-1.2L14.2 3h-4l-.4 2.6a7 7 0 0 0-2 1.2l-2.3-.9-2 3.4 2 1.5A7 7 0 0 0 5 12c0 .4 0 .8.1 1.2l-2 1.5 2 3.4 2.3-.9a7 7 0 0 0 2 1.2l.4 2.6h4l.4-2.6a7 7 0 0 0 2-1.2l2.3.9 2-3.4-2-1.5c.1-.4.1-.8.1-1.2z"/>',
    ];
    return '<svg class="nav__icone" viewBox="0 0 24 24" aria-hidden="true">' . ($d[$nome] ?? '') . '</svg>';
}

function etiqueta(string $texto, string $tipo = ''): string
{
    return '<span class="etiqueta' . ($tipo ? " etiqueta--$tipo" : '') . '">' . e($texto) . '</span>';
}

/** Iniciais do portal para quando não há logo. */
function iniciais(string $nome): string
{
    $palavras = preg_split('/\s+/', trim($nome)) ?: [];
    $palavras = array_values(array_filter($palavras, fn($p) => mb_strlen($p) > 2)) ?: $palavras;
    $i = '';
    foreach (array_slice($palavras, 0, 2) as $p) {
        $i .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $i ?: '?';
}

function logo_portal(array $portal): string
{
    if (!empty($portal['logo'])) {
        return '<span class="portal__logo"><img src="' . e(url_upload($portal['logo'])) . '" alt=""></span>';
    }
    return '<span class="portal__logo" style="background:' . e(cor_valida($portal['cor_primaria'] ?? null, '#5A6670')) . '">'
        . e(iniciais((string) ($portal['nome'] ?? ''))) . '</span>';
}

/**
 * Campo de formulário com rótulo, ajuda e erro.
 * Opções: tipo, ajuda, obrigatorio, maxlength, largo, linhas, opcoes (valor => rótulo), min, max, step, autocomplete, placeholder
 */
function campo(string $nome, string $rotulo, array $valores, array $erros = [], array $o = []): string
{
    $tipo = $o['tipo'] ?? 'text';
    $valor = (string) ($valores[$nome] ?? '');
    $id = 'c-' . $nome;
    $erro = $erros[$nome] ?? null;
    $descritoPor = [];
    if (!empty($o['ajuda'])) {
        $descritoPor[] = $id . '-ajuda';
    }
    if ($erro) {
        $descritoPor[] = $id . '-erro';
    }
    $attrs = ' id="' . e($id) . '" name="' . e($nome) . '"'
        . ($descritoPor ? ' aria-describedby="' . e(implode(' ', $descritoPor)) . '"' : '')
        . ($erro ? ' aria-invalid="true"' : '')
        . (!empty($o['obrigatorio']) ? ' required' : '');
    foreach (['maxlength', 'min', 'max', 'step', 'autocomplete', 'placeholder'] as $a) {
        if (isset($o[$a])) {
            $attrs .= ' ' . $a . '="' . e($o[$a]) . '"';
        }
    }

    $h = '<div class="campo' . ($erro ? ' campo--erro' : '') . (!empty($o['largo']) ? ' campo--largo' : '') . '">';
    $h .= '<label for="' . e($id) . '">' . e($rotulo) . '</label>';
    if ($tipo === 'textarea') {
        $h .= '<textarea' . $attrs . ' rows="' . (int) ($o['linhas'] ?? 4) . '">' . e($valor) . '</textarea>';
    } elseif ($tipo === 'select') {
        $h .= '<select' . $attrs . '>';
        foreach ($o['opcoes'] ?? [] as $v => $r) {
            $h .= '<option value="' . e($v) . '"' . escolhido($valor, $v) . '>' . e($r) . '</option>';
        }
        $h .= '</select>';
    } else {
        $h .= '<input type="' . e($tipo) . '"' . $attrs . ' value="' . ($tipo === 'password' ? '' : e($valor)) . '">';
    }
    if (!empty($o['ajuda'])) {
        $h .= '<p class="campo__ajuda" id="' . e($id) . '-ajuda">' . e($o['ajuda']) . '</p>';
    }
    if ($erro) {
        $h .= '<p class="campo__erro" id="' . e($id) . '-erro">' . e($erro) . '</p>';
    }
    return $h . '</div>';
}

/** Caixa de marcar com título e explicação. */
function opcao(string $nome, string $rotulo, array $valores, string $explicacao = ''): string
{
    return '<label class="opcao"><input type="checkbox" name="' . e($nome) . '" value="1"' . marcado($valores[$nome] ?? 0) . '>'
        . '<span class="opcao__texto">' . e($rotulo)
        . ($explicacao ? '<small>' . e($explicacao) . '</small>' : '') . '</span></label>';
}

function resumo_erros(array $erros): string
{
    if (!$erros) {
        return '';
    }
    $h = '<div class="aviso aviso--erro resumo-erros" role="alert" tabindex="-1" id="resumo-erros">Corrija o que está marcado:<ul>';
    foreach ($erros as $campo => $msg) {
        $h .= '<li>' . e($msg) . '</li>';
    }
    return $h . '</ul></div>';
}
