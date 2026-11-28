<?php
declare(strict_types=1);

/**
 * Alertas internos. Na fase 3 só registra e fecha alertas no banco (aparecem no painel).
 * O envio por e-mail, a anti-repetição por janela e o teto diário entram na fase 6 (docs/09).
 */
final class Alertas
{
    /** Abre o alerta se não houver outro aberto com a mesma chave. Retorna true se abriu agora. */
    public static function abrir(string $chave, string $tipo, string $mensagem, ?int $portalId = null): bool
    {
        if (Db::val('SELECT 1 FROM alertas WHERE chave = ? AND aberto = 1', [$chave])) {
            return false;
        }
        Db::insert('alertas', [
            'chave' => $chave, 'tipo' => $tipo, 'portal_id' => $portalId,
            'mensagem' => mb_substr($mensagem, 0, 1000), 'aberto' => 1, 'criado_em' => agora(),
        ]);
        registrar_log('aviso', 'alertas', $mensagem, $portalId);
        return true;
    }

    /** A condição passou: fecha o alerta, e ele pode abrir de novo no futuro. */
    public static function fechar(string $chave): void
    {
        Db::exec('UPDATE alertas SET aberto = 0, resolvido_em = ? WHERE chave = ? AND aberto = 1', [agora(), $chave]);
    }

    public static function abertos(?string $tipo = null): array
    {
        return $tipo === null
            ? Db::all('SELECT * FROM alertas WHERE aberto = 1 ORDER BY criado_em DESC')
            : Db::all('SELECT * FROM alertas WHERE aberto = 1 AND tipo = ? ORDER BY criado_em DESC', [$tipo]);
    }
}
