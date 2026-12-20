<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'nuevo') {
    csrf_check();
    $nombre = trim($_POST['nombre'] ?? '');
    if ($nombre === '') {
        flash('Escribe el nombre del negocio.', 'err');
        redirect(url('index.php'));
    }
    $base = slugify($nombre);
    $slug = $base;
    $i = 2;
    while (q('SELECT 1 FROM clientes WHERE slug = ?', [$slug])->fetchColumn()) {
        $slug = $base . '-' . $i++;
    }
    q(
        'INSERT INTO clientes (nombre, slug, api_key, tono, invit_mensaje, firma) VALUES (?,?,?,?,?,?)',
        [$nombre, $slug, bin2hex(random_bytes(16)), tono_defecto(), mensaje_invitacion_defecto(), 'Equipo ' . $nombre]
    );
    $id = (int)db()->lastInsertId();
    flash('Cliente creado. Completa sus datos.');
    redirect(url('cliente.php?id=' . $id . '&tab=ajustes'));
}

$clientes = q(
    "SELECT c.*,
        (SELECT COUNT(*) FROM resenas r WHERE r.cliente_id = c.id) AS total,
        (SELECT ROUND(AVG(estrellas), 1) FROM resenas r WHERE r.cliente_id = c.id) AS promedio,
        (SELECT COUNT(*) FROM resenas r WHERE r.cliente_id = c.id AND r.estado IN ('sin_respuesta','pendiente','error')) AS por_responder,
        (SELECT COUNT(*) FROM resenas r WHERE r.cliente_id = c.id AND r.fecha >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS nuevas30,
        (SELECT COUNT(*) FROM invitaciones i WHERE i.cliente_id = c.id AND i.estado = 'enviada' AND i.enviada >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS inv30,
        (SELECT COUNT(*) FROM clics k WHERE k.cliente_id = c.id AND k.fecha >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS clics30,
        (SELECT COUNT(*) FROM fichas_cambios f WHERE f.cliente_id = c.id AND f.visto = 0) AS cambios
     FROM clientes c ORDER BY c.activo DESC, c.nombre"
)->fetchAll();

layout_head('Clientes');

if (!g_conectado()) {
    echo '<div class="flash info">Google aún no está conectado. El QR, el enlace de reseñas, las invitaciones por correo y el widget ya funcionan. '
        . 'Para el bot de respuestas, el monitor y las publicaciones, ve a <a href="' . e(url('conexion.php')) . '">Conexión Google</a>.</div>';
}
?>
<div class="card">
  <form method="post" class="fila"><?= csrf_field() ?><input type="hidden" name="accion" value="nuevo">
    <input type="text" name="nombre" placeholder="Nombre del negocio, ej: Peluquería Floralba Duarte" style="flex:1;min-width:220px" required>
    <button class="btn">+ Nuevo cliente</button>
  </form>
</div>

<div class="card tabla-scroll">
<?php if (!$clientes): ?>
  <div class="vacio">Aún no tienes clientes. Crea el primero arriba.</div>
<?php else: ?>
  <table>
    <tr><th>Negocio</th><th>Calificación</th><th>Reseñas</th><th>Nuevas 30 d</th><th>Por responder</th><th>Invitaciones 30 d</th><th>Clics 30 d</th><th>Ficha</th></tr>
    <?php foreach ($clientes as $c): ?>
    <tr>
      <td><a href="<?= e(url('cliente.php?id=' . $c['id'])) ?>"><b><?= e($c['nombre']) ?></b></a><?= $c['activo'] ? '' : ' <span class="pill gris">inactivo</span>' ?></td>
      <td><?= $c['promedio'] ? estrellas_html((int)round((float)$c['promedio'])) . ' ' . e($c['promedio']) : '—' ?></td>
      <td><?= (int)$c['total'] ?></td>
      <td><?= (int)$c['nuevas30'] ?></td>
      <td><?= (int)$c['por_responder'] ? '<span class="pill warn">' . (int)$c['por_responder'] . '</span>' : '0' ?></td>
      <td><?= (int)$c['inv30'] ?></td>
      <td><?= (int)$c['clics30'] ?></td>
      <td>
        <?php if (!g_vinculado($c)): ?><span class="pill gris">Sin vincular</span>
        <?php elseif ((int)$c['cambios']): ?><a class="pill err" href="<?= e(url('cliente.php?id=' . $c['id'] . '&tab=monitor')) ?>">⚠ <?= (int)$c['cambios'] ?> cambio(s)</a>
        <?php else: ?><span class="pill ok">Sin cambios</span><?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>
<?php endif; ?>
</div>
<?php layout_foot();
