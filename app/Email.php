<?php
declare(strict_types=1);

/**
 * E-mails de alerta pelo Brevo (docs/09, "E-mails de alerta").
 * Modo simulado (config simular.brevo): não envia; grava o e-mail em storage/logs/emails-simulados.log.
 */
final class Email
{
    /** @throws RuntimeException com mensagem para o dono */
    public static function enviar(string $assunto, string $mensagem, ?string $linkPainel = null, ?string $para = null): void
    {
        $para ??= (string) cfg('alerta_email_destino', 'cassianogalvao2020@gmail.com');
        $remetente = (string) cfg('brevo_remetente_email', 'contato@cassianogalvao.com.br');
        $nome = (string) cfg('brevo_remetente_nome', 'Rede de Portais');
        $linkPainel ??= url_publica('index.php?p=monitorar');
        $html = self::html($assunto, $mensagem, $linkPainel);
        $texto = $assunto . "\n\n" . $mensagem . "\n\nAbrir no painel: " . $linkPainel . "\n\n" . date('d/m/Y H:i');

        if (!empty(config('simular')['brevo'])) {
            $arq = PASTA_STORAGE . '/logs/emails-simulados.log';
            @mkdir(dirname($arq), 0755, true);
            file_put_contents($arq, "==== " . date('Y-m-d H:i:s') . " para $para\nAssunto: $assunto\n$texto\n\n", FILE_APPEND | LOCK_EX);
            registrar_log('info', 'email', 'E-mail simulado: ' . $assunto);
            return;
        }
        $chave = (string) cfg('brevo_chave', '');
        if ($chave === '') {
            throw new RuntimeException('Falta a chave do Brevo em Ajustes › E-mail.');
        }
        $r = Http::api('POST', 'https://api.brevo.com/v3/smtp/email', ['api-key' => $chave], [
            'sender' => ['name' => $nome, 'email' => $remetente],
            'to' => [['email' => $para]],
            'subject' => $assunto,
            'htmlContent' => $html,
            'textContent' => $texto,
        ], 20);
        if ($r['status'] < 200 || $r['status'] >= 300) {
            $msg = (string) ($r['json']['message'] ?? ('erro ' . $r['status']));
            throw new RuntimeException(match ($r['status']) {
                401 => 'O Brevo recusou a chave. Confira em Ajustes › E-mail.',
                400 => 'O Brevo recusou o e-mail: ' . $msg . '. Confira se o remetente está verificado.',
                default => 'O Brevo respondeu com erro: ' . $msg,
            });
        }
        registrar_log('info', 'email', 'E-mail enviado: ' . $assunto);
    }

    private static function html(string $assunto, string $mensagem, string $link): string
    {
        $paragrafos = '';
        foreach (preg_split('/\n+/', trim($mensagem)) ?: [] as $p) {
            $paragrafos .= '<p style="margin:0 0 12px;font-size:15px;line-height:1.5;color:#1E252B">' . e($p) . '</p>';
        }
        return '<!doctype html><html lang="pt-BR"><body style="margin:0;background:#E4E8EB;font-family:Arial,Helvetica,sans-serif">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#E4E8EB;padding:24px 0"><tr><td align="center">'
            . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#F9FAFB;border:1px solid #C7CED4;border-radius:8px">'
            . '<tr><td style="padding:20px 24px;border-bottom:1px solid #C7CED4;font-weight:bold;font-size:16px;color:#1E252B">Rede de Portais</td></tr>'
            . '<tr><td style="padding:24px"><h1 style="margin:0 0 16px;font-size:20px;color:#1E252B">' . e($assunto) . '</h1>' . $paragrafos
            . '<p style="margin:20px 0 0"><a href="' . e($link) . '" style="display:inline-block;padding:10px 18px;background:#0A7EA8;color:#FFFFFF;text-decoration:none;border-radius:4px;font-weight:bold">Abrir no painel</a></p></td></tr>'
            . '<tr><td style="padding:12px 24px;border-top:1px solid #C7CED4;font-size:12px;color:#5A6670">Enviado em ' . date('d/m/Y \à\s H:i') . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }
}
