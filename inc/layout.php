<?php
function layout_head(string $titulo, ?array $cliente = null, string $tab = ''): void
{
    $flashes = flash();
    echo '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($titulo) . ' · ' . APP_NOMBRE . '</title>'
        . '<link rel="stylesheet" href="' . e(url('assets/app.css')) . '?v=' . APP_VERSION . '">'
        . '</head><body>';
    echo '<header class="top"><a class="brand" href="' . e(url('index.php')) . '">⭐ ' . APP_NOMBRE . '</a>'
        . '<nav><a href="' . e(url('index.php')) . '">Clientes</a>'
        . '<a href="' . e(url('conexion.php')) . '">Conexión Google</a>'
        . '<a href="' . e(url('eventos.php')) . '">Registro</a>'
        . '<a href="' . e(url('logout.php')) . '">Salir</a></nav></header>';
    echo '<main class="wrap">';
    if ($cliente) {
        $tabs = [
            'resenas'       => 'Reseñas',
            'invitaciones'  => 'Invitaciones',
            'publicaciones' => 'Publicaciones',
            'monitor'       => 'Monitor de ficha',
            'qr'            => 'QR y enlace',
            'widget'        => 'Widget web',
            'ajustes'       => 'Ajustes',
        ];
        echo '<div class="cli-head"><h1>' . e($cliente['nombre']) . '</h1>'
            . (g_vinculado($cliente) ? '<span class="pill ok">Ficha vinculada</span>' : '<span class="pill warn">Ficha sin vincular</span>')
            . '</div><nav class="tabs">';
        foreach ($tabs as $k => $v) {
            echo '<a class="' . ($k === $tab ? 'on' : '') . '" href="' . e(url('cliente.php?id=' . $cliente['id'] . '&tab=' . $k)) . '">' . $v . '</a>';
        }
        echo '</nav>';
    } else {
        echo '<h1>' . e($titulo) . '</h1>';
    }
    foreach ($flashes as [$tipo, $msg]) {
        echo '<div class="flash ' . e($tipo) . '">' . e($msg) . '</div>';
    }
}

function layout_foot(): void
{
    echo '</main><footer class="foot">' . APP_NOMBRE . ' v' . APP_VERSION
        . ' · Desarrollado por: <a href="https://explosion-creativa.com" target="_blank" rel="noopener">Explosión Creativa</a></footer>'
        . '</body></html>';
}
