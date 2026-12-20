<?php
/** @var array $c @var string $aqui */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acc = $_POST['accion'] ?? '';
    $r = null;
    if (!empty($_POST['rid'])) {
        $r = q('SELECT * FROM resenas WHERE id = ? AND cliente_id = ?', [(int)$_POST['rid'], $c['id']])->fetch() ?: null;
    }
    try {
        if ($acc === 'sync') {
            if (!g_vinculado($c)) throw new RuntimeException('Primero vincula la ficha en Ajustes.');
            $n = g_sync_resenas($c, 20);
            flash("Sincronizadas $n reseñas.");
        } elseif ($acc === 'generar' && $r) {
            $estado = procesar_resena($c, $r, false);
            flash($estado === 'error' ? 'No se pudo generar la respuesta. Revisa el error en la reseña.' : 'Respuesta sugerida lista. Revísala y publícala.', $estado === 'error' ? 'err' : 'ok');
        } elseif ($acc === 'publicar' && $r) {
            g_responder($r, (string)($_POST['texto'] ?? ''));
            log_evento('respuesta', 'Respuesta publicada manualmente a ' . $r['autor'], (int)$c['id']);
            flash('Respuesta publicada en Google.');
        } elseif ($acc === 'guardar' && $r) {
            q("UPDATE resenas SET borrador = ?, estado = IF(estado = 'respondida', estado, 'pendiente') WHERE id = ?", [trim((string)$_POST['texto']), $r['id']]);
            flash('Borrador guardado.');
        } elseif ($acc === 'descartar' && $r) {
            q("UPDATE resenas SET borrador = NULL, estado = 'sin_respuesta', error = NULL WHERE id = ?", [$r['id']]);
            flash('Borrador descartado.');
        }
    } catch (Throwable $t) {
        flash($t->getMessage(), 'err');
    }
    redirect($aqui . '&f=' . urlencode($_GET['f'] ?? ''));
}

$stats = q("SELECT COUNT(*) total, ROUND(AVG(estrellas),2) prom,
    SUM(estado IN ('sin_respuesta','pendiente','error')) porresp,
    SUM(fecha >= DATE_SUB(NOW(), INTERVAL 30 DAY)) n30,
    ROUND(AVG(CASE WHEN fecha >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN estrellas END),2) prom30,
    SUM(estado = 'respondida') resp
    FROM resenas WHERE cliente_id = ?", [$c['id']])->fetch();
$dist = array_fill(1, 5, 0);
foreach (q('SELECT estrellas, COUNT(*) n FROM resenas WHERE cliente_id = ? GROUP BY estrellas', [$c['id']]) as $d) {
    if ($d['estrellas'] >= 1) $dist[(int)$d['estrellas']] = (int)$d['n'];
}
$meses = q("SELECT DATE_FORMAT(fecha, '%Y-%m') m, COUNT(*) n, ROUND(AVG(estrellas),1) p FROM resenas
    WHERE cliente_id = ? AND fecha >= DATE_SUB(DATE_FORMAT(NOW(), '%Y-%m-01'), INTERVAL 5 MONTH) GROUP BY m ORDER BY m", [$c['id']])->fetchAll();
$clics30 = (int)q('SELECT COUNT(*) FROM clics WHERE cliente_id = ? AND fecha >= DATE_SUB(NOW(), INTERVAL 30 DAY)', [$c['id']])->fetchColumn();

$filtros = ['' => 'Todas', 'porresponder' => 'Por responder', 'pendiente' => 'Por aprobar', 'respondida' => 'Respondidas', 'negativas' => '1 a 3 estrellas'];
$f = array_key_exists($_GET['f'] ?? '', $filtros) ? ($_GET['f'] ?? '') : '';
$where = 'cliente_id = ?';
if ($f === 'porresponder') $where .= " AND estado IN ('sin_respuesta','error')";
if ($f === 'pendiente') $where .= " AND estado = 'pendiente'";
if ($f === 'respondida') $where .= " AND estado = 'respondida'";
if ($f === 'negativas') $where .= ' AND estrellas <= 3';
$lista = q("SELECT * FROM resenas WHERE $where ORDER BY (estado = 'pendiente') DESC, fecha DESC LIMIT 100", [$c['id']])->fetchAll();

layout_head('Reseñas', $c, 'resenas');
$maxDist = max(1, max($dist));
$maxMes = 1;
foreach ($meses as $m) $maxMes = max($maxMes, (int)$m['n']);
?>
<div class="grid">
  <div class="stat"><b><?= $stats['prom'] ? e($stats['prom']) : '—' ?></b><span>Calificación promedio</span></div>
  <div class="stat"><b><?= (int)$stats['total'] ?></b><span>Reseñas totales</span></div>
  <div class="stat"><b><?= (int)$stats['n30'] ?></b><span>Nuevas en 30 días<?= $stats['prom30'] ? ' · ' . e($stats['prom30']) . '★' : '' ?></span></div>
  <div class="stat"><b><?= (int)$stats['porresp'] ?></b><span>Por responder</span></div>
  <div class="stat"><b><?= $stats['total'] ? round(100 * $stats['resp'] / $stats['total']) . '%' : '—' ?></b><span>Tasa de respuesta</span></div>
  <div class="stat"><b><?= $clics30 ?></b><span>Clics al enlace en 30 días</span></div>
</div>

<div class="dos" style="margin-top:16px">
  <div class="card">
    <h2>Distribución</h2>
    <?php for ($i = 5; $i >= 1; $i--): ?>
      <div class="barra"><span style="width:22px"><?= $i ?>★</span><div class="b"><i style="width:<?= round(100 * $dist[$i] / $maxDist) ?>%"></i></div><span style="width:34px;text-align:right"><?= $dist[$i] ?></span></div>
    <?php endfor; ?>
  </div>
  <div class="card">
    <h2>Últimos 6 meses</h2>
    <?php if (!$meses): ?><div class="vacio">Sin datos todavía.</div><?php endif; ?>
    <?php foreach ($meses as $m): ?>
      <div class="barra"><span style="width:62px"><?= e($m['m']) ?></span><div class="b"><i style="width:<?= round(100 * $m['n'] / $maxMes) ?>%;background:#1a73e8"></i></div><span style="width:80px;text-align:right"><?= (int)$m['n'] ?> · <?= e($m['p']) ?>★</span></div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="fila" style="justify-content:space-between">
    <div class="fila">
      <?php foreach ($filtros as $k => $v): ?>
        <a class="btn peq <?= $k === $f ? '' : 'sec' ?>" href="<?= e($aqui . '&f=' . $k) ?>"><?= e($v) ?></a>
      <?php endforeach; ?>
    </div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="accion" value="sync"><button class="btn peq sec" <?= g_vinculado($c) ? '' : 'disabled' ?>>↻ Sincronizar con Google</button></form>
  </div>
  <p class="ayuda">Última sincronización: <?= e(fecha_corta(ajuste_get('sync_' . $c['id']))) ?></p>

  <?php if (!g_vinculado($c)): ?>
    <div class="vacio">Vincula la ficha de Google en <a href="<?= e(url('cliente.php?id=' . $c['id'] . '&tab=ajustes')) ?>">Ajustes</a> para ver y responder las reseñas aquí.</div>
  <?php elseif (!$lista): ?>
    <div class="vacio">No hay reseñas con este filtro.</div>
  <?php endif; ?>

  <?php foreach ($lista as $r): ?>
  <div class="resena">
    <div class="cab">
      <?php if ($r['foto']): ?><img class="av" src="<?= e($r['foto']) ?>" alt="" referrerpolicy="no-referrer"><?php endif; ?>
      <b><?= e($r['autor']) ?></b> <?= estrellas_html((int)$r['estrellas']) ?>
      <span class="ayuda"><?= e(fecha_corta($r['fecha'])) ?></span>
      <?php
        $pills = ['sin_respuesta' => ['warn', 'Sin responder'], 'pendiente' => ['warn', 'Por aprobar'], 'respondida' => ['ok', 'Respondida'], 'error' => ['err', 'Error']];
        [$cls, $txt] = $pills[$r['estado']] ?? ['gris', $r['estado']];
      ?>
      <span class="pill <?= $cls ?>"><?= $txt ?></span>
      <?php if ($r['tiene_queja']): ?><span class="pill err">Queja</span><?php endif; ?>
    </div>
    <div class="txt"><?= $r['comentario'] ? e($r['comentario']) : '<i class="ayuda">Solo calificación, sin comentario.</i>' ?></div>

    <?php if ($r['estado'] === 'respondida'): ?>
      <div class="resp"><b>Tu respuesta:</b> <?= e($r['respuesta']) ?></div>
      <details style="margin-top:8px"><summary class="ayuda">Editar respuesta</summary>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>">
          <textarea name="texto"><?= e($r['respuesta']) ?></textarea>
          <p><button class="btn peq" name="accion" value="publicar">Actualizar en Google</button></p>
        </form>
      </details>
    <?php else: ?>
      <?php if ($r['error']): ?><div class="flash err"><?= e($r['error']) ?></div><?php endif; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>">
        <textarea name="texto" placeholder="Escribe la respuesta o genérala con IA"><?= e($r['borrador']) ?></textarea>
        <div class="fila" style="margin-top:8px">
          <button class="btn peq" name="accion" value="publicar" onclick="return confirm('¿Publicar esta respuesta en Google?')">Publicar en Google</button>
          <button class="btn peq sec" name="accion" value="generar"><?= $r['borrador'] ? '↻ Regenerar con IA' : '✨ Generar con IA' ?></button>
          <button class="btn peq sec" name="accion" value="guardar">Guardar borrador</button>
          <?php if ($r['borrador']): ?><button class="btn peq peligro" name="accion" value="descartar">Descartar</button><?php endif; ?>
        </div>
      </form>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
