<?php
/** @var array $c @var string $aqui */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acc = $_POST['accion'] ?? '';
    if ($acc === 'agregar') {
        $cuando = $_POST['cuando'] ?? 'retraso';
        $horas = $cuando === 'ya' ? 0 : null;
        $motivo = crear_invitacion($c, (string)($_POST['email'] ?? ''), (string)($_POST['nombre'] ?? ''), $horas);
        if ($motivo) flash('No se agregó: ' . $motivo . '.', 'err');
        else flash($horas === 0 ? 'Invitación agregada. Sale en la próxima ejecución del cron.' : 'Invitación programada.');
    } elseif ($acc === 'lote') {
        $ok = 0;
        $omit = 0;
        foreach (preg_split('/\r?\n/', (string)($_POST['lista'] ?? '')) as $linea) {
            $linea = trim($linea);
            if ($linea === '') continue;
            $partes = array_map('trim', preg_split('/[,;\t]/', $linea));
            $email = '';
            $nombre = '';
            foreach ($partes as $p) {
                if (filter_var($p, FILTER_VALIDATE_EMAIL)) $email = $p;
                elseif ($p !== '' && $nombre === '') $nombre = $p;
            }
            if (crear_invitacion($c, $email, $nombre, (int)($_POST['horas'] ?? 0), 'lote') === null) $ok++;
            else $omit++;
        }
        flash("Agregadas: $ok. Omitidas (inválidas o ya invitadas): $omit.");
    } elseif ($acc === 'cancelar') {
        q("UPDATE invitaciones SET estado = 'cancelada' WHERE id = ? AND cliente_id = ? AND estado IN ('pendiente','error')", [(int)$_POST['iid'], $c['id']]);
        flash('Invitación cancelada.');
    } elseif ($acc === 'reintentar') {
        q("UPDATE invitaciones SET estado = 'pendiente', programada = NOW(), error = NULL WHERE id = ? AND cliente_id = ? AND estado = 'error'", [(int)$_POST['iid'], $c['id']]);
        flash('Se reintentará en la próxima ejecución.');
    } elseif ($acc === 'prueba') {
        $dest = trim((string)($_POST['email_prueba'] ?? ''));
        try {
            if (empty($c['place_id'])) throw new RuntimeException('Configura el Place ID en Ajustes.');
            $fake = ['nombre' => 'Ana', 'email' => $dest, 'token' => 'prueba'];
            enviar_correo($dest, plantilla((string)$c['invit_asunto'], ['nombre' => 'Ana', 'negocio' => $c['nombre']]), correo_invitacion_html($c, $fake));
            flash('Correo de prueba enviado a ' . $dest . '.');
        } catch (Throwable $t) {
            flash($t->getMessage(), 'err');
        }
    }
    redirect($aqui);
}

$st = q("SELECT
    SUM(estado = 'pendiente') pend, SUM(estado = 'enviada') env, SUM(clic IS NOT NULL) clics, SUM(estado = 'error') err
    FROM invitaciones WHERE cliente_id = ? AND creado >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$c['id']])->fetch();
$lista = q('SELECT * FROM invitaciones WHERE cliente_id = ? ORDER BY id DESC LIMIT 100', [$c['id']])->fetchAll();

layout_head('Invitaciones', $c, 'invitaciones');
if (empty($c['place_id'])) {
    echo '<div class="flash err">Este cliente no tiene Place ID. Configúralo en Ajustes, si no los correos no se pueden enviar.</div>';
}
?>
<div class="grid">
  <div class="stat"><b><?= (int)$st['pend'] ?></b><span>Programadas</span></div>
  <div class="stat"><b><?= (int)$st['env'] ?></b><span>Enviadas (30 días)</span></div>
  <div class="stat"><b><?= (int)$st['clics'] ?></b><span>Abrieron el enlace</span></div>
  <div class="stat"><b><?= (int)$st['env'] ? round(100 * $st['clics'] / $st['env']) . '%' : '—' ?></b><span>Tasa de clic</span></div>
</div>

<div class="dos" style="margin-top:16px">
  <div class="card">
    <h2>Invitar a un cliente</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="agregar">
      <label>Nombre</label><input type="text" name="nombre" placeholder="Opcional">
      <label>Correo</label><input type="email" name="email" required>
      <label>Cuándo enviar</label>
      <select name="cuando">
        <option value="retraso">En <?= (int)$c['invit_retraso_horas'] ?> horas (recomendado, después de la visita)</option>
        <option value="ya">En la próxima ejecución</option>
      </select>
      <p><button class="btn">Agregar</button></p>
    </form>
  </div>
  <div class="card">
    <h2>Agregar varios</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="lote">
      <label>Uno por línea: nombre, correo</label>
      <textarea name="lista" placeholder="Laura Gómez, laura@gmail.com&#10;Carlos, carlos@hotmail.com"></textarea>
      <label>Enviar en (horas)</label><input type="number" name="horas" min="0" value="0">
      <p><button class="btn">Agregar lista</button></p>
    </form>
    <p class="ayuda">Solo invita a personas que de verdad fueron clientes. No se repite un correo en <?= (int)cfg('invitacion_no_repetir_dias', 90) ?> días.</p>
  </div>
</div>

<div class="card">
  <h2>Correo de prueba</h2>
  <form method="post" class="fila"><?= csrf_field() ?><input type="hidden" name="accion" value="prueba">
    <input type="email" name="email_prueba" placeholder="tu@correo.com" required style="flex:1;min-width:200px">
    <button class="btn sec">Enviarme una prueba</button>
  </form>
  <p class="ayuda">El texto y el asunto se editan en Ajustes.</p>
</div>

<div class="card">
  <h2>Conectar otro sistema (opcional)</h2>
  <p class="ayuda">Tu sistema de citas, tienda o CRM puede crear invitaciones solo con una petición POST:</p>
<pre>POST <?= e(url('api.php')) ?>

cliente=<?= e($c['slug']) ?>
key=<?= e($c['api_key']) ?>
email=correo@cliente.com
nombre=Laura</pre>
</div>

<div class="card tabla-scroll">
  <h2>Últimas invitaciones</h2>
  <?php if (!$lista): ?><div class="vacio">Aún no hay invitaciones.</div><?php else: ?>
  <table><tr><th>Cliente</th><th>Programada</th><th>Estado</th><th>Abrió</th><th></th></tr>
  <?php foreach ($lista as $i): ?>
    <tr>
      <td><b><?= e($i['nombre'] ?: '—') ?></b><br><span class="ayuda"><?= e($i['email']) ?></span></td>
      <td><?= e(fecha_corta($i['programada'])) ?></td>
      <td><?php $m = ['pendiente' => 'warn', 'enviada' => 'ok', 'error' => 'err', 'cancelada' => 'gris']; ?>
        <span class="pill <?= $m[$i['estado']] ?>"><?= e($i['estado']) ?></span>
        <?php if ($i['error']): ?><div class="ayuda"><?= e($i['error']) ?></div><?php endif; ?></td>
      <td><?= $i['clic'] ? '✅ ' . e(fecha_corta($i['clic'])) : '—' ?></td>
      <td>
        <?php if (in_array($i['estado'], ['pendiente', 'error'], true)): ?>
        <form method="post" class="fila"><?= csrf_field() ?><input type="hidden" name="iid" value="<?= (int)$i['id'] ?>">
          <?php if ($i['estado'] === 'error'): ?><button class="btn peq sec" name="accion" value="reintentar">Reintentar</button><?php endif; ?>
          <button class="btn peq peligro" name="accion" value="cancelar">Cancelar</button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?></table>
  <?php endif; ?>
</div>
