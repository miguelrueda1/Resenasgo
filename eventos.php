<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$ev = q('SELECT e.*, c.nombre FROM eventos e LEFT JOIN clientes c ON c.id = e.cliente_id ORDER BY e.id DESC LIMIT 200')->fetchAll();
$ultimoCron = ajuste_get('ultimo_cron');

layout_head('Registro de actividad');
?>
<div class="card">
  <p>Última ejecución del cron: <b><?= e(fecha_corta($ultimoCron)) ?></b>
  <?php if (!$ultimoCron || strtotime($ultimoCron) < time() - 3600): ?> <span class="pill err">Revisa que la tarea programada esté activa</span><?php endif; ?></p>
</div>
<div class="card tabla-scroll">
  <?php if (!$ev): ?><div class="vacio">Sin actividad todavía.</div><?php else: ?>
  <table><tr><th>Fecha</th><th>Cliente</th><th>Tipo</th><th>Detalle</th></tr>
  <?php foreach ($ev as $x): ?>
    <tr><td style="white-space:nowrap"><?= e(fecha_corta($x['fecha'])) ?></td><td><?= e($x['nombre'] ?? '—') ?></td>
    <td><span class="pill <?= $x['tipo'] === 'error' ? 'err' : 'gris' ?>"><?= e($x['tipo']) ?></span></td><td><?= e($x['mensaje']) ?></td></tr>
  <?php endforeach; ?></table>
  <?php endif; ?>
</div>
<?php layout_foot();
