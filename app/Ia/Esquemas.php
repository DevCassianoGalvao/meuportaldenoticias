<?php
declare(strict_types=1);

namespace Ia;

/**
 * Esquemas JSON das respostas (docs/04-ia-jornalista.md, seção "Esquemas JSON").
 * Escritos no formato mais exigente (OpenAI estrito: todos os campos obrigatórios, sem campos extras,
 * nulo como ["string","null"]) e convertidos para o Gemini quando preciso.
 */
final class Esquemas
{
    private static function texto(?int $max = null): array
    {
        return $max ? ['type' => 'string', 'maxLength' => $max] : ['type' => 'string'];
    }

    private static function textoOuNulo(): array
    {
        return ['type' => ['string', 'null']];
    }

    private static function objeto(array $props): array
    {
        return ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
    }

    private static function lista(array $itens): array
    {
        return ['type' => 'array', 'items' => $itens];
    }

    /** A — Ficha de fatos */
    public static function ficha(array $slugsEditorias): array
    {
        $e = self::objeto([
            'editoria_slug'      => ['type' => 'string', 'enum' => array_values($slugsEditorias)],
            'sensivel'           => ['type' => 'boolean'],
            'motivo_sensivel'    => self::textoOuNulo(),
            'resumo'             => self::texto(),
            'fatos'              => self::lista(self::texto()),
            'pessoas'            => self::lista(self::objeto(['nome' => self::texto(), 'papel' => self::texto()])),
            'lugares'            => self::lista(self::texto()),
            'datas_horarios'     => self::lista(self::texto()),
            'numeros'            => self::lista(self::objeto(['valor' => self::texto(), 'contexto' => self::texto()])),
            'citacoes'           => self::lista(self::objeto(['autor' => self::texto(), 'texto' => self::texto()])),
            'servico'            => self::objeto(['quando' => self::textoOuNulo(), 'onde' => self::textoOuNulo(), 'quanto' => self::textoOuNulo(), 'contato' => self::textoOuNulo()]),
            'termos_busca_imagem' => self::lista(self::texto()),
            'termos_banco_imagem' => self::lista(self::texto()),
            'sugestao_descartar' => self::textoOuNulo(),
        ]);
        $e['title'] = 'ficha';
        return $e;
    }

    /** Buscas em inglês para banco de fotos (Ia\TermosDeFoto) */
    public static function termosFoto(): array
    {
        $e = self::objeto(['consultas' => self::lista(self::texto())]);
        $e['title'] = 'termos_foto';
        return $e;
    }

    /** B — Versões */
    public static function versoes(): array
    {
        $e = self::objeto([
            'versoes' => self::lista(self::objeto([
                'portal_id'           => ['type' => 'integer'],
                'angulo'              => self::texto(),
                'titulo_card'         => self::texto(),
                'legenda'             => self::texto(),
                'primeiro_comentario' => self::texto(),
                'titulo_site'         => self::textoOuNulo(),
                'corpo_site'          => self::textoOuNulo(),
                'slug'                => self::textoOuNulo(),
            ])),
        ]);
        $e['title'] = 'versoes';
        return $e;
    }

    /** Usado pelo botão "Testar conexão". */
    public static function teste(): array
    {
        $e = self::objeto(['resposta' => self::texto()]);
        $e['title'] = 'teste';
        return $e;
    }

    public static function semTitulo(array $esquema): array
    {
        unset($esquema['title']);
        return $esquema;
    }

    /** Gemini: sem additionalProperties nem maxLength, e nulo vira "nullable". */
    public static function paraOpenApi(array $e): array
    {
        unset($e['additionalProperties'], $e['maxLength']);
        if (isset($e['type']) && is_array($e['type'])) {
            $tipos = array_values(array_diff($e['type'], ['null']));
            $e['type'] = $tipos[0] ?? 'string';
            $e['nullable'] = true;
        }
        if (isset($e['properties'])) {
            foreach ($e['properties'] as $k => $v) {
                $e['properties'][$k] = self::paraOpenApi($v);
            }
            $e['propertyOrdering'] = array_keys($e['properties']);
        }
        if (isset($e['items'])) {
            $e['items'] = self::paraOpenApi($e['items']);
        }
        return $e;
    }
}
