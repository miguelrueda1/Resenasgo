<?php
/** @var array $c @var string $aqui */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acc = $_POST['accion'] ?? '';
    try {
        if ($acc === 'revisar') {
            if (!g_vinculado($c)) throw new RuntimeException('Primero vincula la ficha en Ajustes.');
            $n = revisar_ficha($c);
            flash($n ? "Se detectaron $n cambio(s)." : 'Revisada: sin cambios.', $n ? 'err' : 'ok');
        } elseif ($acc === 'visto') {
            q('UPDATE fichas_cambios SET visto = 1 WHERE cliente_id = ?', [$c['id']]);
            flash('Cambios marcados como revisados.');
        }
    } catch (Throwable $t) {
        flash($t->getMessage(), 'err');
    }
    redirect($aqui);
}

$snap = q('SELECT * FROM fichas_snapshot WHERE cliente_id = ? ORDER BY id DESC LIMIT 1', [$c['id']])->fetch();
$datos = $snap ? (json_decode($snap['datos'], true) ?: []) : [];
$cambios = q('SELECT * FROM fichas_cambios WHERE cliente_id = ? ORDER BY id DESC LIMIT 100', [$c['id']])->fetchAll();
$sinVer = count(array_filter($cambios, fn($x) => !$x['visto']));

layout_head('Monitor de ficha', $c, 'monitor');
?>
<div class="card">
  <div class="fila" style="justify-content:space-between">
    <div>
      <h2 style="margin:0">Vigilancia de la ficha</h2>
      <p class="ayuda">Se revisa sola cada <?= (int)cfg('monitor_cada_horas', 6) ?> horas. Si alguien cambia el nombre, teléfono, web, dirección, horario o categoría, te llega un correo a <b><?= e($c['email_alertas'] ?: '(configura el correo de alertas en Ajustes)') ?></b>.</p>
    </div>
    <form method="post" class="fila"><?= csrf_field() ?>
      <button class="btn sec" name="accion" value="revisar" <?= g_vinculado($c) ? '' : 'disabled' ?>>Revisar ahora</button>
      <?php if ($sinVer): ?><button class="btn" name="accion" value="visto">Marcar <?= $sinVer ?> como revisados</button><?php endif; ?>
    </form>
  </div>
  <p class="ayuda">Última revisión: <?= e(fecha_corta(ajuste_get('monitor_' . $c['id']))) ?></p>
</div>

<div class="dos">
  <div class="card">
    <h2>Datos actuales</h2>
    <?php if (!$datos): ?><div class="vacio"><?= g_vinculado($c) ? 'Aún no se ha revisado. Toca «Revisar ahora».' : 'Vincula la ficha para empezar a vigilarla.' ?></div>
    <?php else: ?>
      <table><?php foreach ($datos as $k => $v): ?><tr><th style="width:120px"><?= e($k) ?></th><td><?= $v !== '' ? nl2br(e(str_replace('; ', "\n", $v))) : '<span class="ayuda">(vacío)</span>' ?></td></tr><?php endforeach; ?></table>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2>Qué hacer si cambia algo que no hiciste</h2>
    <ol>
      <li>Entra a la ficha en business.google.com y revisa si hay una «actualización de Google» o un cambio pendiente. Recházalo y restaura el dato correcto.</li>
      <li>Revisa en <i>Configuración &gt; Personas y acceso</i> que no haya administradores que no conozcas.</li>
      <li>Si el cambio viene de una ficha falsa o de alguien suplantando al negocio, repórtala desde Maps («Sugerir un cambio») y con el formulario de reclamación de Google.</li>
    </ol>
  </div>
</div>

<div class="card tabla-scroll">
  <h2>Historial de cambios</h2>
  <?php if (!$cambios): ?><div class="vacio">Sin cambios detectados.</div><?php else: ?>
  <table><tr><th>Fecha</th><th>Campo</th><th>Antes</th><th>Ahora</th><th></th></tr>
  <?php foreach ($cambios as $x): ?>
    <tr><td style="white-space:nowrap"><?= e(fecha_corta($x['fecha'])) ?></td><td><b><?= e($x['campo']) ?></b></td>
    <td style="color:#a50e0e"><?= e($x['antes'] ?: '(vacío)') ?></td><td style="color:#137333"><?= e($x['despues'] ?: '(vacío)') ?></td>
    <td><?= $x['visto'] ? '' : '<span class="pill err">nuevo</span>' ?></td></tr>
  <?php endforeach; ?></table>
  <?php endif; ?>
</div>
