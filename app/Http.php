<?php
declare(strict_types=1);

/**
 * Baixa páginas e imagens da internet com cuidado:
 * - só http e https, portas 80 e 443;
 * - recusa endereços internos (SSRF), conferindo cada redirecionamento;
 * - fixa o IP já conferido na conexão (evita troca de DNS no meio do caminho);
 * - tamanho máximo, timeout, user-agent identificado e no máximo 1 pedido por segundo ao mesmo domínio.
 *
 * Modo simulado (config 'simular' => ['http' => true]): lê testes/respostas/http/indice.json,
 * que liga cada URL a um arquivo gravado. Docs: 01-arquitetura.md e 07-fontes-e-coleta.md.
 */
final class Http
{
    public const TIMEOUT = 20;
    public const MAX_PAGINA = 5 * 1024 * 1024;
    public const MAX_IMAGEM = 12 * 1024 * 1024;
    private const MAX_REDIRECIONAMENTOS = 5;

    /** @var array<string,float> instante do último pedido por domínio */
    private static array $ultimoPorHost = [];

    /**
     * @param array $opc timeout (s), max_bytes, referer, aceitar
     * @return array{status:int, corpo:string, tipo:string, url:string}
     * @throws RuntimeException com mensagem em português, própria para mostrar ao dono
     */
    public static function buscar(string $url, array $opc = []): array
    {
        if (!empty(config('simular')['http'])) {
            return self::simulado($url);
        }

        $timeout = max(3, (int) ($opc['timeout'] ?? self::TIMEOUT));
        $maxBytes = (int) ($opc['max_bytes'] ?? self::MAX_PAGINA);
        $atual = trim($url);

        for ($salto = 0; $salto <= self::MAX_REDIRECIONAMENTOS; $salto++) {
            [$host, $porta, $ip] = self::conferirDestino($atual);
            self::esperarVez($host);

            $corpo = '';
            $cabecalhos = [];
            $estourou = false;
            $ch = curl_init($atual);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_USERAGENT      => self::userAgent(),
                CURLOPT_ENCODING       => '',
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_RESOLVE        => [$host . ':' . $porta . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
                CURLOPT_HTTPHEADER     => array_filter([
                    'Accept: ' . ($opc['aceitar'] ?? 'text/html,application/xhtml+xml,application/xml,application/rss+xml,application/atom+xml;q=0.9,*/*;q=0.5'),
                    'Accept-Language: pt-BR,pt;q=0.9',
                    !empty($opc['referer']) ? 'Referer: ' . $opc['referer'] : null,
                ]),
                CURLOPT_HEADERFUNCTION => static function ($c, string $linha) use (&$cabecalhos): int {
                    $partes = explode(':', $linha, 2);
                    if (count($partes) === 2) {
                        $cabecalhos[strtolower(trim($partes[0]))] = trim($partes[1]);
                    }
                    return strlen($linha);
                },
                CURLOPT_WRITEFUNCTION  => static function ($c, string $dados) use (&$corpo, &$estourou, $maxBytes): int {
                    if (strlen($corpo) + strlen($dados) > $maxBytes) {
                        $estourou = true;
                        return 0; // aborta o download
                    }
                    $corpo .= $dados;
                    return strlen($dados);
                },
            ]);
            curl_exec($ch);
            $erroNum = curl_errno($ch);
            $erroMsg = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($estourou) {
                throw new RuntimeException('O arquivo é grande demais (limite de ' . ($maxBytes >= 1048576 ? round($maxBytes / 1048576) . ' MB' : round($maxBytes / 1024) . ' KB') . ').');
            }
            if ($erroNum !== 0 && $status === 0) {
                throw new RuntimeException(self::traduzirErroCurl($erroNum, $erroMsg));
            }

            if (in_array($status, [301, 302, 303, 307, 308], true) && !empty($cabecalhos['location'])) {
                $proximo = Url::resolver($atual, $cabecalhos['location']);
                if ($proximo === null) {
                    throw new RuntimeException('O site mandou para um endereço inválido.');
                }
                $atual = $proximo;
                continue;
            }
            if ($status >= 400) {
                throw new RuntimeException(self::traduzirStatus($status));
            }
            if ($status < 200) {
                throw new RuntimeException('Resposta inesperada do site.');
            }
            return ['status' => $status, 'corpo' => $corpo, 'tipo' => $cabecalhos['content-type'] ?? '', 'url' => $atual];
        }
        throw new RuntimeException('O site redirecionou vezes demais.');
    }

    /**
     * Chamada a uma API externa de endereço fixo (IA, busca de imagens, Brevo, Meta).
     * Não passa pela proteção de SSRF porque o endereço vem do código, nunca do usuário.
     * @param array<string,string> $cabecalhos
     * @return array{status:int, corpo:string, json:?array}
     * @throws RuntimeException só em falha de rede (status HTTP de erro volta no retorno)
     */
    public static function api(string $metodo, string $url, array $cabecalhos = [], ?array $corpoJson = null, int $timeout = 30): array
    {
        $linhas = ['Accept: application/json'];
        foreach ($cabecalhos as $k => $v) {
            $linhas[] = $k . ': ' . $v;
        }
        $ch = curl_init($url);
        $opcoes = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => strtoupper($metodo),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => self::userAgent(),
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
        ];
        if ($corpoJson !== null) {
            $linhas[] = 'Content-Type: application/json';
            $opcoes[CURLOPT_POSTFIELDS] = json_encode($corpoJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        $opcoes[CURLOPT_HTTPHEADER] = $linhas;
        curl_setopt_array($ch, $opcoes);
        $corpo = curl_exec($ch);
        $erroNum = curl_errno($ch);
        $erroMsg = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($corpo === false || ($erroNum !== 0 && $status === 0)) {
            throw new RuntimeException(self::traduzirErroCurl($erroNum, $erroMsg));
        }
        $json = json_decode((string) $corpo, true);
        return ['status' => $status, 'corpo' => (string) $corpo, 'json' => is_array($json) ? $json : null];
    }

    public static function userAgent(): string
    {
        $base = (string) (config('url_base') ?? '');
        return 'RedeDePortaisBot/1.0 (leitor de noticias' . ($base !== '' ? '; +' . $base : '') . ')';
    }

    /**
     * Confere esquema, porta e IPs. Devolve [host, porta, ip a usar].
     * @throws RuntimeException
     */
    public static function conferirDestino(string $url): array
    {
        $p = parse_url($url);
        $esquema = strtolower($p['scheme'] ?? '');
        if (!$p || !in_array($esquema, ['http', 'https'], true) || empty($p['host'])) {
            throw new RuntimeException('Use um endereço que comece com http:// ou https://.');
        }
        if (isset($p['user']) || isset($p['pass'])) {
            throw new RuntimeException('Endereços com usuário e senha não são aceitos.');
        }
        $host = strtolower(trim($p['host'], '[]'));
        $porta = (int) ($p['port'] ?? ($esquema === 'https' ? 443 : 80));
        $permitirLocal = !empty(config('http_permitir_local')); // só para testes na sua máquina
        if (!$permitirLocal && !in_array($porta, [80, 443], true)) {
            throw new RuntimeException('Só são aceitas as portas padrão (80 e 443).');
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolver($host);
        if (!$ips) {
            throw new RuntimeException('Não encontrei esse endereço na internet. Confira se está escrito certo.');
        }
        foreach ($ips as $ip) {
            if (!$permitirLocal && !self::ipPublico($ip)) {
                throw new RuntimeException('Esse endereço aponta para uma rede interna e foi bloqueado por segurança.');
            }
        }
        // prefere IPv4, que a hospedagem costuma alcançar melhor
        usort($ips, fn($a, $b) => (int) str_contains($a, ':') <=> (int) str_contains($b, ':'));
        return [$host, $porta, $ips[0]];
    }

    /** @return string[] */
    private static function resolver(string $host): array
    {
        $ips = [];
        // hospedagens compartilhadas às vezes desligam funções; chamar uma desligada derrubaria a página
        $v4 = function_exists('gethostbynamel') ? @gethostbynamel($host) : false;
        if (is_array($v4)) {
            $ips = $v4;
        }
        $v6 = function_exists('dns_get_record') ? @dns_get_record($host, DNS_AAAA) : false;
        if (is_array($v6)) {
            foreach ($v6 as $r) {
                if (!empty($r['ipv6'])) {
                    $ips[] = $r['ipv6'];
                }
            }
        }
        return array_values(array_unique($ips));
    }

    public static function ipPublico(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // IPv6 mapeado de IPv4 (::ffff:10.0.0.1) e faixas locais que o filtro do PHP deixa passar
        $bin = @inet_pton($ip);
        if ($bin !== false && strlen($bin) === 16) {
            if (str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
                return self::ipPublico(inet_ntop(substr($bin, 12)) ?: '');
            }
            $primeiro = ord($bin[0]);
            if (($primeiro & 0xFE) === 0xFC || ($primeiro === 0xFE && (ord($bin[1]) & 0xC0) === 0x80)) {
                return false; // fc00::/7 e fe80::/10
            }
        } elseif ($bin !== false) {
            if (str_starts_with($ip, '100.') && (int) explode('.', $ip)[1] >= 64 && (int) explode('.', $ip)[1] <= 127) {
                return false; // 100.64.0.0/10 (CGNAT)
            }
            if (str_starts_with($ip, '169.254.')) {
                return false; // link local, inclui o endereço de metadados de nuvem
            }
        }
        return true;
    }

    /** Pausa para respeitar 1 pedido por segundo ao mesmo domínio. */
    private static function esperarVez(string $host): void
    {
        $agora = microtime(true);
        $ultimo = self::$ultimoPorHost[$host] ?? 0.0;
        if ($agora - $ultimo < 1.0) {
            usleep((int) ((1.0 - ($agora - $ultimo)) * 1_000_000));
        }
        self::$ultimoPorHost[$host] = microtime(true);
    }

    private static function traduzirErroCurl(int $n, string $msg): string
    {
        return match (true) {
            $n === CURLE_OPERATION_TIMEDOUT => 'O site demorou demais para responder.',
            $n === CURLE_COULDNT_RESOLVE_HOST => 'Não encontrei esse endereço na internet.',
            $n === CURLE_COULDNT_CONNECT => 'Não consegui conectar ao site.',
            in_array($n, [CURLE_SSL_CONNECT_ERROR, 51, 58, 60, 35], true) => 'O certificado de segurança do site tem problema.',
            default => 'Não consegui abrir o site (' . $msg . ').',
        };
    }

    private static function traduzirStatus(int $s): string
    {
        return match (true) {
            $s === 404 || $s === 410 => 'A página não existe mais (erro ' . $s . ').',
            $s === 401 || $s === 403 => 'O site recusou o acesso (erro ' . $s . '). Ele pode estar bloqueando leitores automáticos.',
            $s === 429 => 'O site pediu para esperar um pouco (erro 429).',
            $s >= 500 => 'O site está com problema (erro ' . $s . ').',
            default => 'O site respondeu com erro ' . $s . '.',
        };
    }

    /** Modo simulado: testes/respostas/http/indice.json => { "URL": {"arquivo": "x.html", "tipo": "text/html"} } */
    private static function simulado(string $url): array
    {
        $pasta = RAIZ . '/testes/respostas/http';
        $indice = json_decode((string) @file_get_contents($pasta . '/indice.json'), true) ?: [];
        $chave = Url::normalizar($url);
        foreach ($indice as $u => $item) {
            if (Url::normalizar((string) $u) === $chave) {
                if (!empty($item['erro'])) {
                    throw new RuntimeException((string) $item['erro']);
                }
                $arq = $pasta . '/' . basename((string) $item['arquivo']);
                if (!is_file($arq)) {
                    throw new RuntimeException('Resposta gravada não encontrada: ' . basename($arq));
                }
                return [
                    'status' => 200,
                    'corpo'  => (string) file_get_contents($arq),
                    'tipo'   => (string) ($item['tipo'] ?? 'text/html; charset=utf-8'),
                    'url'    => $url,
                ];
            }
        }
        throw new RuntimeException('Modo simulado: não há resposta gravada para ' . $url);
    }
}
