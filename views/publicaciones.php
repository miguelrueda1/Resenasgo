<?php
/** @var array $c @var string $aqui */
$ctas = [
    ''           => 'Sin botón',
    'BOOK'       => 'Reservar',
    'LEARN_MORE' => 'Más información',
    'CALL'       => 'Llamar',
    'ORDER'      => 'Pedir en línea',
    'SHOP'       => 'Comprar',
    'SIGN_UP'    => 'Registrarse',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acc = $_POST['accion'] ?? '';
    try {
        if ($acc === 'ia') {
            $_SESSION['borrador_pub_' . $c['id']] = ia_publicacion($c, trim((string)($_POST['tema'] ?? '')) ?: 'Invitación general a visitar el negocio');
            flash('Borrador generado. Revísalo antes de programar.');
        } elseif ($acc === 'crear') {
            $texto = trim((string)($_POST['texto'] ?? ''));
            if ($texto === '') throw new RuntimeException('Escribe el texto de la publicación.');
            if (mb_strlen($texto) > 1500) throw new RuntimeException('Máximo 1500 caracteres.');
            $img = trim((string)($_POST['imagen_url'] ?? ''));
            if (!empty($_FILES['imagen']['name']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK) {
                if ($_FILES['imagen']['size'] > 5 * 1024 * 1024) throw new RuntimeException('La imagen pesa más de 5 MB.');
                $info = @getimagesize($_FILES['imagen']['tmp_name']);
                $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'][$info[2] ?? 0] ?? null;
                if (!$ext) throw new RuntimeException('La imagen debe ser JPG o PNG.');
                if ($info[0] < 250 || $info[1] < 250) throw new RuntimeException('Google pide imágenes de al menos 250×250 px.');
                $nombre = $c['id'] . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (!move_uploaded_file($_FILES['imagen']['tmp_name'], APP_DIR . '/uploads/posts/' . $nombre)) throw new RuntimeException('No se pudo guardar la imagen.');
                $img = url('uploads/posts/' . $nombre);
            }
            if ($img !== '' && !filter_var($img, FILTER_VALIDATE_URL)) throw new RuntimeException('La URL de la imagen no es válida.');
            $cta = array_key_exists($_POST['cta_tipo'] ?? '', $ctas) ? $_POST['cta_tipo'] : '';
            $ctaUrl = trim((string)($_POST['cta_url'] ?? ''));
            if ($cta !== '' && $cta !== 'CALL' && !filter_var($ctaUrl, FILTER_VALIDATE_URL)) throw new RuntimeException('El botón necesita una URL válida.');
            $prog = strtotime((string)($_POST['programada'] ?? '')) ?: time();
            q(
                'INSERT INTO publicaciones (cliente_id, texto, imagen_url, cta_tipo, cta_url, programada, repetir_dias) VALUES (?,?,?,?,?,?,?)',
                [$c['id'], $texto, $img ?: null, $cta ?: null, $ctaUrl ?: null, date('Y-m-d H:i:s', $prog), max(0, (int)($_POST['repetir_dias'] ?? 0))]
            );
            unset($_SESSION['borrador_pub_' . $c['id']]);
            flash('Publicación programada.');
        } elseif ($acc === 'cancelar') {
            q("UPDATE publicaciones SET estado = 'cancelada' WHERE id = ? AND cliente_id = ? AND estado IN ('programada','error')", [(int)$_POST['pid'], $c['id']]);
            flash('Publicación cancelada.');
        } elseif ($acc === 'ahora') {
            if (!g_vinculado($c)) throw new RuntimeException('Primero vincula la ficha en Ajustes.');
            $p = q("SELECT * FROM publicaciones WHERE id = ? AND cliente_id = ? AND estado IN ('programada','error')", [(int)$_POST['pid'], $c['id']])->fetch();
            if ($p && publicar_programada($c, $p)) flash('Publicada en Google.');
            else flash('No se pudo publicar. Mira el error en la lista.', 'err');
        }
    } catch (Throwable $t) {
        flash($t->getMessage(), 'err');
    }
    redirect($aqui);
}

$borrador = $_SESSION['borrador_pub_' . $c['id']] ?? '';
$lista = q("SELECT * FROM publicaciones WHERE cliente_id = ? ORDER BY (estado = 'programada') DESC, programada DESC LIMIT 60", [$c['id']])->fetchAll();

layout_head('Publicaciones', $c, 'publicaciones');
if (!g_vinculado($c)) {
    echo '<div class="flash info">Puedes ir programando publicaciones, pero solo salen a Google cuando la ficha esté vinculada.</div>';
}
?>
<div class="dos">
  <div class="card">
    <h2>Nueva publicación</h2>
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="accion" value="crear">
      <label>Texto</label>
      <textarea name="texto" maxlength="1500" style="min-height:150px" required><?= e($borrador) ?></textarea>
      <label>Imagen (JPG o PNG, mínimo 250×250)</label>
      <input type="file" name="imagen" accept="image/jpeg,image/png">
      <div class="ayuda">o pega una URL pública:</div>
      <input type="url" name="imagen_url" placeholder="https://...">
      <label>Botón</label>
      <select name="cta_tipo"><?php foreach ($ctas as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select>
      <input type="url" name="cta_url" placeholder="URL del botón (no aplica para Llamar)" style="margin-top:6px">
      <label>Publicar el</label>
      <input type="datetime-local" name="programada" value="<?= date('Y-m-d\TH:i', time() + 600) ?>">
      <label>Repetir cada (días)</label>
      <input type="number" name="repetir_dias" min="0" value="0">
      <div class="ayuda">0 = una sola vez. Ej: 7 para que salga cada semana.</div>
      <p><button class="btn">Programar</button></p>
    </form>
  </div>
  <div class="card">
    <h2>✨ Ideas con IA</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="ia">
      <label>¿De qué quieres hablar?</label>
      <textarea name="tema" placeholder="Ej: tenemos agenda disponible para balayage esta semana; temporada de novias; nuevo tratamiento de keratina"></textarea>
      <p><button class="btn sec">Generar borrador</button></p>
    </form>
    <p class="ayuda">El borrador aparece en el formulario de la izquierda para que lo revises. Google recomienda publicar al menos una vez por semana y con foto real del negocio.</p>
  </div>
</div>

<div class="card tabla-scroll">
  <h2>Programadas y enviadas</h2>
  <?php if (!$lista): ?><div class="vacio">Aún no hay publicaciones.</div><?php else: ?>
  <table><tr><th>Fecha</th><th>Texto</th><th>Estado</th><th></th></tr>
  <?php foreach ($lista as $p): ?>
    <tr>
      <td style="white-space:nowrap"><?= e(fecha_corta($p['programada'])) ?><?= $p['repetir_dias'] ? '<div class="ayuda">↻ cada ' . (int)$p['repetir_dias'] . ' días</div>' : '' ?></td>
      <td><?php if ($p['imagen_url']): ?><img src="<?= e($p['imagen_url']) ?>" alt="" style="width:60px;height:60px;object-fit:cover;border-radius:8px;float:left;margin-right:10px"><?php endif; ?>
        <?= e(mb_strimwidth($p['texto'], 0, 160, '…')) ?><?= $p['cta_tipo'] ? '<div class="ayuda">Botón: ' . e($ctas[$p['cta_tipo']] ?? $p['cta_tipo']) . '</div>' : '' ?></td>
      <td><?php $m = ['programada' => 'warn', 'publicada' => 'ok', 'error' => 'err', 'cancelada' => 'gris']; ?>
        <span class="pill <?= $m[$p['estado']] ?>"><?= e($p['estado']) ?></span>
        <?php if ($p['error']): ?><div class="ayuda"><?= e($p['error']) ?></div><?php endif; ?></td>
      <td><?php if (in_array($p['estado'], ['programada', 'error'], true)): ?>
        <form method="post" class="fila"><?= csrf_field() ?><input type="hidden" name="pid" value="<?= (int)$p['id'] ?>">
          <button class="btn peq sec" name="accion" value="ahora">Publicar ya</button>
          <button class="btn peq peligro" name="accion" value="cancelar">Cancelar</button>
        </form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?></table>
  <?php endif; ?>
</div>
