<?php
declare(strict_types=1);

/**
 * Baixa e trata fotos de pautas (docs/07-fontes-e-coleta.md, seção Fotos).
 * Regras: até 6 por pauta, largura mínima de 500 px, descarta proporções extremas (logos e banners),
 * descarta repetidas pelo hash do arquivo, redimensiona para no máximo 2160 px e salva JPEG qualidade 88.
 */
final class Fotos
{
    public const MAX_POR_PAUTA = 6;
    public const LARGURA_MINIMA = 500;
    public const LADO_MAXIMO = 2160;
    public const QUALIDADE = 88;
    private const MAX_PIXELS = 40_000_000;

    /**
     * Baixa as candidatas e devolve a lista final para pautas.imagens.
     * As que não foram baixadas (tempo esgotado) voltam com "local" nulo.
     *
     * @param array<int,array{url:string,legenda?:string}> $candidatas
     * @return array<int,array{url:string,local:?string,largura:?int,altura:?int,legenda:string,origem:string}>
     */
    public static function baixarDaPauta(int $pautaId, array $candidatas, string $referer, ?float $prazo = null, string $origem = 'fonte'): array
    {
        $saida = [];
        $hashes = [];
        $tentativas = 0;
        foreach ($candidatas as $c) {
            if (count($saida) >= self::MAX_POR_PAUTA || $tentativas >= self::MAX_POR_PAUTA + 4) {
                break;
            }
            if ($prazo !== null && microtime(true) > $prazo) {
                break;
            }
            $tentativas++;
            try {
                $r = self::baixarUma($pautaId, (string) $c['url'], $referer, count($saida) + 1, $hashes, $prazo);
            } catch (RuntimeException $e) {
                registrar_log('aviso', 'fotos', 'Foto ignorada (' . $c['url'] . '): ' . $e->getMessage());
                continue;
            }
            if ($r === null) {
                continue;
            }
            $saida[] = $r + ['legenda' => (string) ($c['legenda'] ?? ''), 'origem' => $origem, 'credito' => (string) ($c['credito'] ?? '')];
        }
        return $saida;
    }

    /**
     * @param string[] $hashes hashes já usados nesta pauta (passado por referência)
     * @return array{url:string,local:string,largura:int,altura:int}|null null = não serve (pequena, logo, repetida)
     */
    public static function baixarUma(int $pautaId, string $url, string $referer, int $numero, array &$hashes, ?float $prazo = null): ?array
    {
        $timeout = 15;
        if ($prazo !== null) {
            $timeout = (int) max(3, min(15, $prazo - microtime(true)));
        }
        $resp = Http::buscar($url, [
            'timeout'   => $timeout,
            'max_bytes' => Http::MAX_IMAGEM,
            'referer'   => $referer,
            'aceitar'   => 'image/jpeg,image/png,image/webp,image/*;q=0.8',
        ]);
        $bytes = $resp['corpo'];
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return null;
        }
        [$larg, $alt] = [(int) $info[0], (int) $info[1]];
        if ($larg < self::LARGURA_MINIMA || $larg * $alt > self::MAX_PIXELS) {
            return null;
        }
        $proporcao = $larg / max(1, $alt);
        if ($proporcao > 3.0 || $proporcao < 1 / 3) {
            return null;
        }
        $hash = sha1($bytes);
        if (in_array($hash, $hashes, true)) {
            return null;
        }
        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            return null;
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $img = self::corrigirOrientacao($img, $bytes);
        }
        $img = self::redimensionar($img);

        $dir = caminho_upload('pautas/' . $pautaId);
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            imagedestroy($img);
            throw new RuntimeException('Não consegui criar a pasta de fotos. Confira as permissões.');
        }
        $nome = 'foto-' . $numero . '-' . substr($hash, 0, 8) . '.jpg';
        imageinterlace($img, true);
        $ok = imagejpeg($img, $dir . '/' . $nome, self::QUALIDADE);
        $l = imagesx($img);
        $a = imagesy($img);
        imagedestroy($img);
        if (!$ok) {
            throw new RuntimeException('Não consegui salvar a foto.');
        }
        $hashes[] = $hash;
        return ['url' => $url, 'local' => 'pautas/' . $pautaId . '/' . $nome, 'largura' => $l, 'altura' => $a];
    }

    /**
     * Foto escolhida na busca: baixa agora, com as mesmas regras das fotos da fonte.
     * @return array item para pautas.imagens
     */
    public static function daBusca(int $pautaId, string $imagem, string $pagina, string $origem): array
    {
        $hashes = array_map(fn($f) => sha1_file($f) ?: '', glob(caminho_upload('pautas/' . $pautaId) . '/*.jpg') ?: []);
        $numero = count($hashes) + 1;
        if (str_starts_with($imagem, 'simulado:')) {
            $arq = PASTA_PAINEL . '/assets/img/' . basename(substr($imagem, 9));
            $r = self::salvarBytes($pautaId, (string) @file_get_contents($arq), $numero, $hashes);
        } else {
            $r = self::baixarUma($pautaId, $imagem, $pagina ?: $imagem, $numero, $hashes);
        }
        if ($r === null) {
            throw new RuntimeException('Essa foto não serve: é pequena demais (menos de ' . self::LARGURA_MINIMA . ' px de largura), tem formato estranho ou já está na pauta.');
        }
        $pixabay = str_ends_with($origem, 'Pixabay');
        return ['url' => str_starts_with($imagem, 'simulado:') ? null : ($pagina ?: $imagem), 'local' => $r['local'], 'largura' => $r['largura'], 'altura' => $r['altura'],
            'legenda' => $pixabay ? 'Imagem ilustrativa' : '', 'origem' => 'busca', 'credito' => $pixabay ? $origem . ' (imagem ilustrativa)' : $origem];
    }

    /**
     * Pauta sem foto que sirva: busca no Pixabay e baixa até $quantas fotos ilustrativas, uma busca em inglês por vez,
     * na ordem (da mais ligada ao assunto para a mais genérica).
     * Não lança erro: se a busca falhar, a pauta segue sem foto e o motivo vai para o Registro.
     * @param string[] $consultas buscas em inglês
     * @return array<int,array> itens para pautas.imagens
     */
    public static function ilustrativas(int $pautaId, array $consultas, int $quantas, float $prazo): array
    {
        if (!\Fotos\Busca::automatica() || $quantas < 1) {
            return [];
        }
        $saida = [];
        $vistas = [];
        foreach (array_unique(array_filter(array_map('trim', $consultas))) as $consulta) {
            if (count($saida) >= $quantas || microtime(true) > $prazo) {
                break;
            }
            try {
                $prov = \Fotos\Busca::provedor();
                $resultados = $prov instanceof \Fotos\Pixabay ? $prov->buscarConsultas([$consulta], 'en') : $prov->buscar($consulta, $pautaId);
            } catch (RuntimeException $e) {
                registrar_log('aviso', 'fotos', 'Foto ilustrativa: ' . $e->getMessage());
                break;
            }
            // só a primeira foto de cada busca, para variar o assunto entre os portais
            foreach (array_slice($resultados, 0, 4) as $res) {
                if (microtime(true) > $prazo || isset($vistas[$res['imagem']])) {
                    continue;
                }
                $vistas[$res['imagem']] = true;
                try {
                    $saida[] = self::daBusca($pautaId, $res['imagem'], $res['pagina'], $res['origem']);
                    break;
                } catch (RuntimeException $e) {
                    registrar_log('aviso', 'fotos', 'Foto ilustrativa ignorada (' . $res['imagem'] . '): ' . $e->getMessage());
                }
            }
        }
        if ($saida) {
            registrar_log('info', 'fotos', 'Pauta ' . $pautaId . ': ' . count($saida) . ' foto(s) ilustrativa(s) do Pixabay (' . implode('; ', $consultas) . ').');
        }
        return $saida;
    }

    /** Foto enviada do computador (campo de arquivo). @return array item para pautas.imagens */
    public static function doEnvio(int $pautaId, array $arquivo): array
    {
        $img = carregar_imagem_enviada($arquivo); // valida tipo, tamanho e redesenha
        ob_start();
        imagejpeg($img, null, 95);
        $bytes = (string) ob_get_clean();
        imagedestroy($img);
        $hashes = [];
        $numero = count(glob(caminho_upload('pautas/' . $pautaId) . '/*.jpg') ?: []) + 1;
        $r = self::salvarBytes($pautaId, $bytes, $numero, $hashes, true);
        if ($r === null) {
            throw new RuntimeException('Envie uma foto com pelo menos ' . self::LARGURA_MINIMA . ' px de largura.');
        }
        return ['url' => null, 'local' => $r['local'], 'largura' => $r['largura'], 'altura' => $r['altura'], 'legenda' => '', 'origem' => 'upload'];
    }

    /** Mesmas regras de baixarUma, a partir dos bytes. */
    private static function salvarBytes(int $pautaId, string $bytes, int $numero, array &$hashes, bool $aceitarProporcao = false): ?array
    {
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] < self::LARGURA_MINIMA || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        $prop = $info[0] / max(1, $info[1]);
        if (!$aceitarProporcao && ($prop > 3.0 || $prop < 1 / 3)) {
            return null;
        }
        $hash = sha1($bytes);
        if (in_array($hash, $hashes, true)) {
            return null;
        }
        $img = @imagecreatefromstring($bytes);
        if (!$img) {
            return null;
        }
        $img = self::redimensionar($img);
        $dir = caminho_upload('pautas/' . $pautaId);
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            throw new RuntimeException('Não consegui criar a pasta de fotos. Confira as permissões.');
        }
        $nome = 'foto-' . $numero . '-' . substr($hash, 0, 8) . '.jpg';
        imageinterlace($img, true);
        imagejpeg($img, $dir . '/' . $nome, self::QUALIDADE);
        $l = imagesx($img);
        $a = imagesy($img);
        imagedestroy($img);
        $hashes[] = $hash;
        return ['local' => 'pautas/' . $pautaId . '/' . $nome, 'largura' => $l, 'altura' => $a];
    }

    /** Redimensiona para no máximo LADO_MAXIMO e achata transparência sobre fundo branco. */
    private static function redimensionar(GdImage $img): GdImage
    {
        $l = imagesx($img);
        $a = imagesy($img);
        $escala = min(1.0, self::LADO_MAXIMO / max($l, $a));
        $nl = max(1, (int) round($l * $escala));
        $na = max(1, (int) round($a * $escala));
        $novo = imagecreatetruecolor($nl, $na);
        imagefill($novo, 0, 0, imagecolorallocate($novo, 255, 255, 255));
        imagealphablending($novo, true);
        imagecopyresampled($novo, $img, 0, 0, 0, 0, $nl, $na, $l, $a);
        imagedestroy($img);
        return $novo;
    }

    /** O GD ignora a orientação gravada pela câmera; aqui ela é aplicada. */
    private static function corrigirOrientacao(GdImage $img, string $bytes): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode(substr($bytes, 0, 65536)));
        $o = (int) ($exif['Orientation'] ?? 1);
        $graus = match ($o) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($graus !== 0) {
            $girada = imagerotate($img, $graus, 0);
            if ($girada) {
                imagedestroy($img);
                return $girada;
            }
        }
        return $img;
    }
}
