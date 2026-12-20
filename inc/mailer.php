<?php
/*
 * Envío de correo por SMTP (sin librerías externas). Si no hay SMTP configurado usa mail().
 */
function enviar_correo(string $para, string $asunto, string $html, ?string $responderA = null): void
{
    $para = trim($para);
    if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Correo inválido: ' . $para);
    }
    if ($responderA !== null && !filter_var($responderA, FILTER_VALIDATE_EMAIL)) {
        $responderA = null;
    }
    $from = (string)cfg('mail_from');
    $fromName = '=?UTF-8?B?' . base64_encode((string)cfg('mail_from_name', APP_NOMBRE)) . '?=';
    $subj = '=?UTF-8?B?' . base64_encode($asunto) . '?=';
    $dominio = substr(strrchr($from, '@') ?: '@localhost', 1);

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $fromName . ' <' . $from . '>',
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $dominio . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    if ($responderA) {
        $headers[] = 'Reply-To: ' . $responderA;
    }
    $cuerpo = chunk_split(base64_encode($html), 76, "\r\n");

    $host = (string)cfg('smtp_host', '');
    if ($host === '') {
        if (!mail($para, $subj, $cuerpo, implode("\r\n", array_slice($headers, 1)))) {
            throw new RuntimeException('mail() no pudo enviar el correo.');
        }
        return;
    }

    $port = (int)cfg('smtp_port', 465);
    $secure = (string)cfg('smtp_secure', 'ssl');
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 20);
    if (!$fp) {
        throw new RuntimeException("SMTP: no se pudo conectar ($errstr)");
    }
    stream_set_timeout($fp, 25);

    $leer = function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $cmd = function (?string $c, $ok) use ($fp, $leer): string {
        if ($c !== null) {
            fwrite($fp, $c . "\r\n");
        }
        $r = $leer();
        if (!in_array((int)substr($r, 0, 3), (array)$ok, true)) {
            throw new RuntimeException('SMTP: ' . trim($r));
        }
        return $r;
    };

    try {
        $ehlo = 'EHLO ' . (parse_url((string)cfg('app_url'), PHP_URL_HOST) ?: 'localhost');
        $cmd(null, 220);
        $cmd($ehlo, 250);
        if ($secure === 'tls') {
            $cmd('STARTTLS', 220);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP: no se pudo activar TLS');
            }
            $cmd($ehlo, 250);
        }
        $cmd('AUTH LOGIN', 334);
        $cmd(base64_encode((string)cfg('smtp_user')), 334);
        $cmd(base64_encode((string)cfg('smtp_pass')), 235);
        $cmd('MAIL FROM:<' . $from . '>', 250);
        $cmd('RCPT TO:<' . $para . '>', [250, 251]);
        $cmd('DATA', 354);
        $msg = implode("\r\n", $headers) . "\r\nTo: <" . $para . ">\r\nSubject: " . $subj . "\r\n\r\n" . $cuerpo;
        $msg = preg_replace('/^\./m', '..', $msg);
        fwrite($fp, $msg . "\r\n.\r\n");
        $cmd(null, 250);
        fwrite($fp, "QUIT\r\n");
    } finally {
        fclose($fp);
    }
}

/** HTML del correo de invitación a dejar reseña. */
function correo_invitacion_html(array $c, array $inv): string
{
    $vars = ['nombre' => trim((string)$inv['nombre']), 'negocio' => $c['nombre']];
    $texto = plantilla((string)($c['invit_mensaje'] ?: mensaje_invitacion_defecto()), $vars);
    $texto = preg_replace('/[ \t]+([,.!?])/u', '$1', $texto);
    $parrafos = '';
    foreach (preg_split("/\n\s*\n/", trim($texto)) as $p) {
        $parrafos .= '<p style="margin:0 0 14px;line-height:1.55">' . nl2br(e($p)) . '</p>';
    }
    $link = url('r.php?c=' . rawurlencode($c['slug']) . '&o=email&ir=1&t=' . rawurlencode($inv['token']));
    $color = preg_match('/^#[0-9a-f]{3,8}$/i', (string)$c['color']) ? $c['color'] : '#1a73e8';
    $logo = $c['logo_url'] ? '<img src="' . e($c['logo_url']) . '" alt="' . e($c['nombre']) . '" style="max-height:64px;max-width:200px;margin-bottom:16px">' : '<div style="font-size:20px;font-weight:700;margin-bottom:16px">' . e($c['nombre']) . '</div>';

    return '<!DOCTYPE html><html><body style="margin:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px"><tr><td align="center">'
        . '<table width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#fff;border-radius:14px;padding:28px">'
        . '<tr><td align="center">' . $logo . '</td></tr>'
        . '<tr><td style="font-size:16px">' . $parrafos . '</td></tr>'
        . '<tr><td align="center" style="padding:10px 0 6px"><div style="font-size:30px;color:#fbbc04;letter-spacing:4px">★★★★★</div></td></tr>'
        . '<tr><td align="center" style="padding:8px 0 18px"><a href="' . e($link) . '" style="background:' . e($color) . ';color:#fff;text-decoration:none;padding:14px 26px;border-radius:10px;font-weight:700;display:inline-block">Escribir mi reseña en Google</a></td></tr>'
        . '<tr><td style="font-size:12px;color:#6b7280;text-align:center;line-height:1.5">Recibiste este correo porque visitaste ' . e($c['nombre']) . '. Si no quieres dejar reseña, simplemente ignóralo.</td></tr>'
        . '</table>'
        . '<div style="font-size:11px;color:#9ca3af;margin-top:12px">Desarrollado por: <a href="https://explosion-creativa.com" style="color:#9ca3af">Explosión Creativa</a></div>'
        . '</td></tr></table></body></html>';
}

/** Correo de alerta interna (reseña negativa, cambio en ficha, etc.). */
function correo_alerta(array $c, string $asunto, string $htmlInterno): void
{
    $dest = $c['email_alertas'] ?: null;
    if (!$dest) {
        return;
    }
    $html = '<div style="font-family:Arial,sans-serif;max-width:560px;color:#1f2937">'
        . '<h2 style="margin:0 0 12px">' . e($asunto) . '</h2>' . $htmlInterno
        . '<p style="margin-top:20px"><a href="' . e(url('cliente.php?id=' . $c['id'])) . '">Abrir en ' . APP_NOMBRE . '</a></p>'
        . '<p style="font-size:11px;color:#9ca3af">Desarrollado por: <a href="https://explosion-creativa.com">Explosión Creativa</a></p></div>';
    try {
        enviar_correo($dest, '[' . $c['nombre'] . '] ' . $asunto, $html);
    } catch (Throwable $t) {
        log_evento('error', 'No se pudo enviar alerta: ' . $t->getMessage(), (int)$c['id']);
    }
}
