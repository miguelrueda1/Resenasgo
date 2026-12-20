<?php
/** @var array $c @var string $aqui */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acc = $_POST['accion'] ?? '';
    try {
        if ($acc === 'guardar') {
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            $slug = slugify((string)($_POST['slug'] ?? '')) ?: slugify($nombre);
            if ($nombre === '') throw new RuntimeException('El nombre es obligatorio.');
            if (q('SELECT 1 FROM clientes WHERE slug = ? AND id <> ?', [$slug, $c['id']])->fetchColumn()) throw new RuntimeException('Ese identificador ya lo usa otro cliente.');
            $email = trim((string)($_POST['email_alertas'] ?? ''));
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('El correo de alertas no es válido.');
            $logo = trim((string)($_POST['logo_url'] ?? ''));
            if ($logo !== '' && !filter_var($logo, FILTER_VALIDATE_URL)) throw new RuntimeException('La URL del logo no es válida.');
            $color = preg_match('/^#[0-9a-f]{6}$/i', (string)($_POST['color'] ?? '')) ? $_POST['color'] : '#1a73e8';
            q(
                'UPDATE clientes SET nombre=?, slug=?, place_id=?, logo_url=?, color=?, email_alertas=?, tono=?, firma=?,
                 auto_responder=?, min_estrellas_auto=?, invit_retraso_horas=?, invit_asunto=?, invit_mensaje=?, activo=? WHERE id=?',
                [
                    $nombre, $slug, trim((string)($_POST['place_id'] ?? '')) ?: null, $logo ?: null, $color, $email ?: null,
                    trim((string)($_POST['tono'] ?? '')), trim((string)($_POST['firma'] ?? '')),
                    isset($_POST['auto_responder']) ? 1 : 0, max(1, min(5, (int)($_POST['min_estrellas_auto'] ?? 4))),
                    max(0, (int)($_POST['invit_retraso_horas'] ?? 3)), trim((string)($_POST['invit_asunto'] ?? '')),
                    trim((string)($_POST['invit_mensaje'] ?? '')), isset($_POST['activo']) ? 1 : 0, $c['id'],
                ]
            );
            flash('Ajustes guardados.');
        } elseif ($acc === 'vincular') {
            [$account, $location] = array_pad(explode('|', (string)($_POST['ficha'] ?? '')), 2, '');
            $lista = $_SESSION['fichas_cache'] ?? [];
            $sel = null;
            foreach ($lista as $f) {
                if ($f['account'] === $account && $f['name'] === $location) $sel = $f;
            }
            if (!$sel) throw new RuntimeException('Selecciona una ficha de la lista.');
            q(
                'UPDATE clientes SET gbp_account=?, gbp_location=?, gbp_titulo=?, vinculado_en=NOW(), place_id=COALESCE(?, place_id) WHERE id=?',
                [$sel['account'], $sel['name'], $sel['title'], $sel['placeId'] ?: null, $c['id']]
            );
            $c = cliente_por_id((int)$c['id']);
            $n = g_sync_resenas($c, 20);
            revisar_ficha($c);
            log_evento('google', 'Ficha vinculada: ' . $sel['title'], (int)$c['id']);
            flash("Ficha vinculada. Se importaron $n reseñas. Las reseñas viejas sin respuesta no se responden solas: respóndelas desde la pestaña Reseñas.");
        } elseif ($acc === 'desvincular') {
            q('UPDATE clientes SET gbp_account=NULL, gbp_location=NULL, gbp_titulo=NULL, vinculado_en=NULL WHERE id=?', [$c['id']]);
            flash('Ficha desvinculada. Las reseñas guardadas se conservan.');
        } elseif ($acc === 'nueva_key') {
            q('UPDATE clientes SET api_key=? WHERE id=?', [bin2hex(random_bytes(16)), $c['id']]);
            flash('Clave de API regenerada. Actualízala en los sistemas conectados.');
        } elseif ($acc === 'eliminar') {
            if (trim((string)($_POST['confirmar'] ?? '')) !== $c['slug']) throw new RuntimeException('Escribe el identificador exacto para eliminar.');
            q('DELETE FROM clientes WHERE id=?', [$c['id']]);
            flash('Cliente eliminado.');
            redirect(url('index.php'));
        }
    } catch (Throwable $t) {
        flash($t->getMessage(), 'err');
    }
    redirect($aqui);
}

$fichas = null;
$errFichas = null;
if (isset($_GET['cargar']) && g_conectado()) {
    try {
        $fichas = [];
        foreach (g_cuentas() as $a) {
            foreach (g_fichas($a['name']) as $l) {
                $dir = $l['storefrontAddress'] ?? [];
                $fichas[] = [
                    'account' => $a['name'],
                    'name'    => $l['name'],
                    'title'   => $l['title'] ?? $l['name'],
                    'dir'     => trim(implode(', ', array_filter([implode(' ', $dir['addressLines'] ?? []), $dir['locality'] ?? '']))),
                    'placeId' => $l['metadata']['placeId'] ?? null,
                ];
            }
        }
        $_SESSION['fichas_cache'] = $fichas;
    } catch (Throwable $t) {
        $errFichas = $t->getMessage();
    }
}

layout_head('Ajustes', $c, 'ajustes');
?>
<div class="card">
  <h2>Ficha de Google</h2>
  <?php if (g_vinculado($c)): ?>
    <p><span class="pill ok">Vinculada</span> <b><?= e($c['gbp_titulo']) ?></b> <span class="ayuda"><?= e($c['gbp_location']) ?> · desde <?= e(fecha_corta($c['vinculado_en'])) ?></span></p>
    <form method="post" onsubmit="return confirm('¿Desvincular la ficha?')"><?= csrf_field() ?><button class="btn peq peligro" name="accion" value="desvincular">Desvincular</button></form>
  <?php elseif (!g_conectado()): ?>
    <p class="ayuda">Primero conecta tu cuenta de Google en <a href="<?= e(url('conexion.php')) ?>">Conexión Google</a>. Mientras tanto puedes usar QR, invitaciones y widget con el Place ID.</p>
  <?php elseif ($fichas === null): ?>
    <?php if ($errFichas): ?><div class="flash err"><?= e($errFichas) ?></div><?php endif; ?>
    <a class="btn sec" href="<?= e($aqui . '&cargar=1') ?>">Cargar mis fichas de Google</a>
  <?php elseif (!$fichas): ?>
    <div class="flash err">La cuenta conectada no administra ninguna ficha. Pide al dueño del negocio que te agregue como administrador en su Perfil de Empresa.</div>
  <?php else: ?>
    <form method="post"><?= csrf_field() ?>
      <label>Elige la ficha de este cliente</label>
      <select name="ficha">
        <?php foreach ($fichas as $f): ?><option value="<?= e($f['account'] . '|' . $f['name']) ?>"><?= e($f['title'] . ($f['dir'] ? ' — ' . $f['dir'] : '')) ?></option><?php endforeach; ?>
      </select>
      <p><button class="btn" name="accion" value="vincular">Vincular e importar reseñas</button></p>
    </form>
  <?php endif; ?>
</div>

<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="accion" value="guardar">
  <h2>Datos del negocio</h2>
  <div class="dos">
    <div><label>Nombre</label><input type="text" name="nombre" value="<?= e($c['nombre']) ?>" required></div>
    <div><label>Identificador (para los enlaces)</label><input type="text" name="slug" value="<?= e($c['slug']) ?>"></div>
  </div>
  <label>Place ID de Google</label>
  <input type="text" name="place_id" value="<?= e($c['place_id']) ?>" placeholder="ChIJ...">
  <div class="ayuda">Se llena solo al vincular la ficha. Para buscarlo a mano: busca en Google «Place ID Finder» (página de Google Maps Platform) y escribe el nombre del negocio.</div>
  <div class="dos">
    <div><label>URL del logo</label><input type="url" name="logo_url" value="<?= e($c['logo_url']) ?>" placeholder="https://..."></div>
    <div><label>Color de la marca</label><input type="color" name="color" value="<?= e($c['color'] ?: '#1a73e8') ?>" style="height:42px;width:80px"></div>
  </div>
  <label>Correo de alertas</label>
  <input type="email" name="email_alertas" value="<?= e($c['email_alertas']) ?>" placeholder="dueño@negocio.com o tu correo">
  <div class="ayuda">Aquí llegan las reseñas negativas por aprobar y los cambios en la ficha.</div>
  <label><input type="checkbox" name="activo" <?= $c['activo'] ? 'checked' : '' ?>> Cliente activo</label>

  <h2 style="margin-top:22px">Respuestas con IA</h2>
  <label>Tono del negocio</label>
  <textarea name="tono"><?= e($c['tono']) ?></textarea>
  <div class="ayuda">Ej: «Cercano y alegre, tuteamos. Somos un salón familiar especializado en color.»</div>
  <label>Firma</label>
  <input type="text" name="firma" value="<?= e($c['firma']) ?>" placeholder="Equipo Floralba Duarte">
  <label><input type="checkbox" name="auto_responder" <?= $c['auto_responder'] ? 'checked' : '' ?>> Responder solas las reseñas positivas sin quejas</label>
  <label>Responder solas desde</label>
  <select name="min_estrellas_auto">
    <?php foreach ([5, 4] as $i): ?><option value="<?= $i ?>" <?= (int)$c['min_estrellas_auto'] === $i ? 'selected' : '' ?>><?= $i ?> estrellas</option><?php endforeach; ?>
  </select>
  <div class="ayuda">Las de 3 estrellas o menos, o con cualquier queja, siempre quedan para que las apruebes y te llega un correo.</div>

  <h2 style="margin-top:22px">Correo de invitación</h2>
  <label>Enviar cuántas horas después de la visita</label>
  <input type="number" name="invit_retraso_horas" min="0" value="<?= (int)$c['invit_retraso_horas'] ?>">
  <label>Asunto</label>
  <input type="text" name="invit_asunto" value="<?= e($c['invit_asunto']) ?>">
  <label>Mensaje</label>
  <textarea name="invit_mensaje" style="min-height:140px"><?= e($c['invit_mensaje']) ?></textarea>
  <div class="ayuda">Puedes usar {nombre} y {negocio}. El botón de «Escribir mi reseña en Google» se agrega solo.</div>
  <p><button class="btn">Guardar ajustes</button></p>
</form>

<div class="card">
  <h2>Clave de API</h2>
  <p><code><?= e($c['api_key']) ?></code></p>
  <form method="post" onsubmit="return confirm('Los sistemas conectados dejarán de funcionar hasta que pongas la nueva clave. ¿Seguir?')"><?= csrf_field() ?><button class="btn peq sec" name="accion" value="nueva_key">Regenerar clave</button></form>
</div>

<div class="card">
  <h2>Eliminar cliente</h2>
  <form method="post" class="fila"><?= csrf_field() ?>
    <input type="text" name="confirmar" placeholder="Escribe: <?= e($c['slug']) ?>" style="flex:1;min-width:200px">
    <button class="btn peligro" name="accion" value="eliminar">Eliminar con todos sus datos</button>
  </form>
</div>
