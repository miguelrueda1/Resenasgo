<?php
/*
 * Tarea programada de ReseñasGO. Ejecutar cada 15 minutos.
 * Hostinger > Avanzado > Cron Jobs > PHP:  /home/uXXXX/domains/TU-DOMINIO/public_html/resenasgo/cron.php
 * o por URL: https://TU-DOMINIO/resenasgo/cron.php?key=TU_CRON_KEY
 */
$SIN_SESION = true;
require __DIR__ . '/inc/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    if (!hash_equals((string)cfg('cron_key'), (string)($_GET['key'] ?? '')) || str_starts_with((string)cfg('cron_key'), 'CAMBIA')) {
        http_response_code(403);
        exit('Acceso denegado');
    }
    header('Content-Type: text/plain; charset=utf-8');
}
set_time_limit(280);
ignore_user_abort(true);

$lock = fopen(APP_DIR . '/uploads/cron.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit("Ya hay una ejecución en curso.\n");
}

$inicio = microtime(true);
function salida(string $m): void
{
    echo date('H:i:s') . ' ' . $m . "\n";
}

$clientes = q('SELECT * FROM clientes WHERE activo = 1')->fetchAll();

// 1) Google: reseñas, respuestas, monitor y publicaciones
if (g_conectado()) {
    foreach ($clientes as $c) {
        if (!g_vinculado($c)) {
            continue;
        }
        try {
            $n = g_sync_resenas($c, 1);
            salida("{$c['nombre']}: $n reseñas revisadas");

            $pend = q(
                "SELECT * FROM resenas WHERE cliente_id = ? AND estado = 'sin_respuesta'
                 AND fecha >= DATE_SUB(?, INTERVAL 2 DAY) ORDER BY fecha LIMIT " . (int)cfg('cron_max_respuestas_cliente', 10),
                [$c['id'], $c['vinculado_en'] ?: date('Y-m-d H:i:s')]
            )->fetchAll();
            foreach ($pend as $r) {
                $estado = procesar_resena($c, $r, true);
                salida("  reseña de {$r['autor']} ({$r['estrellas']}★): $estado");
            }

            $ultMon = ajuste_get('monitor_' . $c['id']);
            if (!$ultMon || strtotime($ultMon) < time() - 3600 * (int)cfg('monitor_cada_horas', 6)) {
                $nc = revisar_ficha($c);
                salida("  monitor: $nc cambio(s)");
            }

            $posts = q("SELECT * FROM publicaciones WHERE cliente_id = ? AND estado = 'programada' AND programada <= NOW() ORDER BY programada LIMIT 3", [$c['id']])->fetchAll();
            foreach ($posts as $p) {
                salida('  publicación #' . $p['id'] . ': ' . (publicar_programada($c, $p) ? 'ok' : 'error'));
            }
        } catch (Throwable $t) {
            log_evento('error', $t->getMessage(), (int)$c['id']);
            salida("{$c['nombre']}: ERROR " . $t->getMessage());
        }
        if (microtime(true) - $inicio > 200) {
            salida('Tiempo límite: sigo en la próxima ejecución.');
            break;
        }
    }
} else {
    salida('Google no conectado: se omiten reseñas, monitor y publicaciones.');
}

// 2) Invitaciones por correo
$porCliente = [];
foreach ($clientes as $c) {
    $porCliente[$c['id']] = $c;
}
$inv = q(
    "SELECT i.* FROM invitaciones i JOIN clientes c ON c.id = i.cliente_id
     WHERE i.estado = 'pendiente' AND i.programada <= NOW() AND c.activo = 1 ORDER BY i.programada LIMIT " . (int)cfg('cron_max_correos', 80)
)->fetchAll();
$ok = 0;
foreach ($inv as $i) {
    if (enviar_invitacion($porCliente[$i['cliente_id']], $i)) {
        $ok++;
    }
    usleep(300000);
}
if ($inv) {
    salida("Invitaciones: $ok de " . count($inv) . ' enviadas');
}

ajuste_set('ultimo_cron', date('Y-m-d H:i:s'));
q('DELETE FROM eventos WHERE fecha < DATE_SUB(NOW(), INTERVAL 90 DAY)');
salida('Listo en ' . round(microtime(true) - $inicio, 1) . ' s');
flock($lock, LOCK_UN);
