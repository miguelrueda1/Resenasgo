<?php
/** @var array $c @var string $aqui */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $min = max(1, min(5, (int)($_POST['widget_min_estrellas'] ?? 4)));
    q('UPDATE clientes SET widget_min_estrellas = ? WHERE id = ?', [$min, $c['id']]);
    q('DELETE FROM ajustes WHERE clave = ?', ['places_' . $c['id']]);
    flash('Widget actualizado.');
    redirect($aqui);
}
$src = url('widget.php?c=' . rawurlencode($c['slug']));
$codigo = '<div id="resenasgo-' . $c['slug'] . '"></div>' . "\n" . '<script src="' . $src . '" async></script>';
$fuente = q('SELECT COUNT(*) FROM resenas WHERE cliente_id = ?', [$c['id']])->fetchColumn() > 0
    ? 'Reseñas sincronizadas desde la ficha vinculada.'
    : (cfg('google_places_key') && $c['place_id'] ? 'Places API de Google (muestra hasta 5 reseñas, se actualiza cada 12 horas).' : null);

layout_head('Widget web', $c, 'widget');
if (!$fuente) {
    echo '<div class="flash info">El widget necesita la ficha vinculada o, mientras tanto, una API key de Places en config.php y el Place ID del negocio.</div>';
}
?>
<div class="dos">
  <div class="card">
    <h2>Código para pegar en la web</h2>
    <textarea readonly id="cod" style="min-height:90px;font-family:monospace"><?= e($codigo) ?></textarea>
    <button class="btn peq sec" onclick="navigator.clipboard.writeText(document.getElementById('cod').value)">Copiar código</button>
    <p class="ayuda">En WordPress: bloque «HTML personalizado». En tus páginas a código: pégalo donde quieras que aparezca.</p>
    <p class="ayuda">Fuente: <?= e($fuente ?? 'ninguna todavía') ?></p>
    <form method="post"><?= csrf_field() ?>
      <label>Mostrar reseñas desde</label>
      <select name="widget_min_estrellas">
        <?php for ($i = 1; $i <= 5; $i++): ?><option value="<?= $i ?>" <?= (int)$c['widget_min_estrellas'] === $i ? 'selected' : '' ?>><?= $i ?> estrella<?= $i > 1 ? 's' : '' ?></option><?php endfor; ?>
      </select>
      <p class="ayuda">La calificación promedio y el total siempre son los reales de Google.</p>
      <p><button class="btn peq">Guardar</button></p>
    </form>
  </div>
  <div class="card">
    <h2>Vista previa</h2>
    <?= $codigo ?>
  </div>
</div>
