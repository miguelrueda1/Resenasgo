<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

if (isset($_GET['iniciar'])) {
    if (!g_configurado()) {
        flash('Configura primero google_client_id y google_client_secret.', 'err');
        redirect(url('conexion.php'));
    }
    redirect(g_auth_url());
}

if (!empty($_GET['error'])) {
    flash('Google canceló la conexión: ' . $_GET['error'], 'err');
    redirect(url('conexion.php'));
}

if (empty($_GET['state']) || !hash_equals($_SESSION['g_state'] ?? 'x', (string)$_GET['state'])) {
    flash('La conexión expiró, inténtalo de nuevo.', 'err');
    redirect(url('conexion.php'));
}
unset($_SESSION['g_state']);

try {
    g_intercambiar_codigo((string)($_GET['code'] ?? ''));
    if (!ajuste_get('g_refresh')) {
        throw new RuntimeException('Google no entregó un token permanente. Quita el acceso de la app en tu cuenta de Google y vuelve a conectar.');
    }
    log_evento('google', 'Cuenta de Google conectada');
    flash('Google conectado correctamente.');
} catch (Throwable $t) {
    flash($t->getMessage(), 'err');
}
redirect(url('conexion.php'));
