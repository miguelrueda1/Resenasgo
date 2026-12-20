<?php
/*
 * Procesos compartidos entre el panel y el cron.
 */

/**
 * Genera la respuesta con IA. Si $auto y la reseña cumple las reglas del cliente, la publica.
 * Si no, la deja como pendiente de aprobación. Devuelve el estado final.
 */
function procesar_resena(array $c, array $r, bool $auto): string
{
    try {
        $ia = ia_respuesta($c, $r);
    } catch (Throwable $t) {
        q("UPDATE resenas SET estado = 'error', error = ? WHERE id = ?", [$t->getMessage(), $r['id']]);
        log_evento('error', 'IA: ' . $t->getMessage(), (int)$c['id']);
        return 'error';
    }
    $puedeAuto = $auto
        && (int)$c['auto_responder'] === 1
        && (int)$r['estrellas'] >= (int)$c['min_estrellas_auto']
        && !$ia['tiene_queja'];

    if ($puedeAuto) {
        try {
            g_responder($r, $ia['respuesta']);
            q('UPDATE resenas SET tiene_queja = 0 WHERE id = ?', [$r['id']]);
            log_evento('respuesta', 'Respondida automáticamente (' . $r['estrellas'] . '★) a ' . $r['autor'], (int)$c['id']);
            return 'respondida';
        } catch (Throwable $t) {
            q("UPDATE resenas SET estado = 'error', borrador = ?, error = ? WHERE id = ?", [$ia['respuesta'], $t->getMessage(), $r['id']]);
            log_evento('error', 'Publicar respuesta: ' . $t->getMessage(), (int)$c['id']);
            return 'error';
        }
    }

    q(
        "UPDATE resenas SET estado = 'pendiente', borrador = ?, tiene_queja = ?, error = NULL WHERE id = ?",
        [$ia['respuesta'], $ia['tiene_queja'] ? 1 : 0, $r['id']]
    );
    if ($auto) {
        $html = '<p>' . estrellas_html((int)$r['estrellas']) . ' <b>' . e($r['autor']) . '</b></p>'
            . '<blockquote style="border-left:3px solid #ddd;margin:0;padding:6px 12px">' . nl2br(e($r['comentario'] ?: '(sin comentario)')) . '</blockquote>'
            . '<p><b>Respuesta sugerida:</b></p><p style="background:#f4f6fb;padding:10px;border-radius:8px">' . nl2br(e($ia['respuesta'])) . '</p>'
            . '<p>Revísala y apruébala desde el panel.</p>';
        correo_alerta($c, ((int)$r['estrellas'] <= 3 ? 'Reseña negativa' : 'Reseña por aprobar') . ' de ' . $r['autor'], $html);
    }
    return 'pendiente';
}

/** Crea una invitación. Devuelve null si se creó o el motivo por el que se omitió. */
function crear_invitacion(array $c, string $email, string $nombre = '', ?int $retrasoHoras = null, string $origen = 'panel'): ?string
{
    $email = mb_strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'correo inválido';
    }
    $dias = (int)cfg('invitacion_no_repetir_dias', 90);
    $existe = q(
        "SELECT 1 FROM invitaciones WHERE cliente_id = ? AND email = ? AND estado <> 'cancelada' AND creado >= DATE_SUB(NOW(), INTERVAL ? DAY)",
        [$c['id'], $email, $dias]
    )->fetchColumn();
    if ($existe) {
        return "ya invitado en los últimos $dias días";
    }
    $horas = $retrasoHoras ?? (int)$c['invit_retraso_horas'];
    q(
        'INSERT INTO invitaciones (cliente_id, nombre, email, token, origen, programada) VALUES (?,?,?,?,?, DATE_ADD(NOW(), INTERVAL ? HOUR))',
        [$c['id'], mb_substr(trim($nombre), 0, 190), $email, bin2hex(random_bytes(12)), $origen, max(0, $horas)]
    );
    return null;
}

function enviar_invitacion(array $c, array $inv): bool
{
    if (empty($c['place_id'])) {
        q("UPDATE invitaciones SET estado = 'error', error = 'El cliente no tiene Place ID configurado' WHERE id = ?", [$inv['id']]);
        return false;
    }
    try {
        $asunto = plantilla((string)($c['invit_asunto'] ?: '¿Cómo te fue en {negocio}?'), ['nombre' => $inv['nombre'], 'negocio' => $c['nombre']]);
        enviar_correo($inv['email'], $asunto, correo_invitacion_html($c, $inv), $c['email_alertas'] ?: null);
        q("UPDATE invitaciones SET estado = 'enviada', enviada = NOW(), error = NULL WHERE id = ?", [$inv['id']]);
        return true;
    } catch (Throwable $t) {
        q("UPDATE invitaciones SET estado = 'error', error = ? WHERE id = ?", [$t->getMessage(), $inv['id']]);
        log_evento('error', 'Invitación a ' . $inv['email'] . ': ' . $t->getMessage(), (int)$c['id']);
        return false;
    }
}

function publicar_programada(array $c, array $p): bool
{
    try {
        $name = g_publicar($c, $p);
        q("UPDATE publicaciones SET estado = 'publicada', publicada = NOW(), google_name = ?, error = NULL WHERE id = ?", [$name, $p['id']]);
        if ((int)$p['repetir_dias'] > 0) {
            q(
                "INSERT INTO publicaciones (cliente_id, texto, imagen_url, cta_tipo, cta_url, programada, repetir_dias)
                 VALUES (?,?,?,?,?, DATE_ADD(?, INTERVAL ? DAY), ?)",
                [$c['id'], $p['texto'], $p['imagen_url'], $p['cta_tipo'], $p['cta_url'], $p['programada'], (int)$p['repetir_dias'], (int)$p['repetir_dias']]
            );
        }
        log_evento('publicacion', 'Publicación enviada a Google', (int)$c['id']);
        return true;
    } catch (Throwable $t) {
        q("UPDATE publicaciones SET estado = 'error', error = ? WHERE id = ?", [$t->getMessage(), $p['id']]);
        log_evento('error', 'Publicación: ' . $t->getMessage(), (int)$c['id']);
        return false;
    }
}

function revisar_ficha(array $c): int
{
    $cambios = g_monitor($c);
    if ($cambios) {
        $filas = '';
        foreach ($cambios as [$campo, $antes, $despues]) {
            $filas .= '<tr><td style="padding:6px;border:1px solid #eee"><b>' . e($campo) . '</b></td>'
                . '<td style="padding:6px;border:1px solid #eee;color:#a50e0e">' . e($antes ?: '(vacío)') . '</td>'
                . '<td style="padding:6px;border:1px solid #eee;color:#137333">' . e($despues ?: '(vacío)') . '</td></tr>';
        }
        correo_alerta(
            $c,
            '⚠ Cambió la ficha de Google',
            '<p>Detectamos cambios en la ficha. Si no los hiciste tú ni el negocio, revísalos de inmediato: puede ser una sugerencia de un tercero o un intento de suplantación.</p>'
            . '<table style="border-collapse:collapse"><tr><th>Campo</th><th>Antes</th><th>Ahora</th></tr>' . $filas . '</table>'
        );
        log_evento('monitor', count($cambios) . ' cambio(s) en la ficha', (int)$c['id']);
    }
    ajuste_set('monitor_' . $c['id'], date('Y-m-d H:i:s'));
    return count($cambios);
}
