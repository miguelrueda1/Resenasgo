<?php
$SIN_SESION = true;
require __DIR__ . '/inc/bootstrap.php';

$c = cliente_por_slug((string)($_GET['c'] ?? ''));
if (!$c) {
    http_response_code(404);
    exit('Enlace no válido.');
}
$origen = in_array($_GET['o'] ?? '', ['qr', 'email', 'link', 'web'], true) ? $_GET['o'] : 'link';
$destino = url_resena_google($c);

if (isset($_GET['ir']) && $destino) {
    q('INSERT INTO clics (cliente_id, origen) VALUES (?, ?)', [$c['id'], $origen]);
    if (!empty($_GET['t'])) {
        q('UPDATE invitaciones SET clic = COALESCE(clic, NOW()) WHERE token = ? AND cliente_id = ?', [(string)$_GET['t'], $c['id']]);
    }
    header('Location: ' . $destino, true, 302);
    exit;
}

$color = preg_match('/^#[0-9a-f]{3,8}$/i', (string)$c['color']) ? $c['color'] : '#1a73e8';
$ir = url('r.php?c=' . rawurlencode($c['slug']) . '&o=' . $origen . '&ir=1');
?><!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Déjanos tu reseña · <?= e($c['nombre']) ?></title>
<meta name="robots" content="noindex">
<style>
  body{margin:0;min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;background:linear-gradient(160deg,<?= e($color) ?>22,#f4f6fb 60%);color:#1f2937;padding:20px;box-sizing:border-box}
  .box{background:#fff;border-radius:20px;padding:32px 26px;max-width:420px;width:100%;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,.08)}
  .logo{max-height:80px;max-width:220px;margin-bottom:12px}
  h1{font-size:23px;margin:6px 0 10px}
  p{color:#4b5563;line-height:1.55;margin:0 0 18px}
  .est{font-size:40px;color:#fbbc04;letter-spacing:6px;margin:6px 0 16px}
  .btn{display:block;background:<?= e($color) ?>;color:#fff;text-decoration:none;padding:16px;border-radius:14px;font-weight:700;font-size:17px}
  .nota{font-size:13px;color:#6b7280;margin-top:14px}
  .pie{margin-top:18px;font-size:12px;color:#9ca3af}.pie a{color:#9ca3af}
</style></head><body>
<div class="box">
  <?php if ($c['logo_url']): ?><img class="logo" src="<?= e($c['logo_url']) ?>" alt="<?= e($c['nombre']) ?>"><?php endif; ?>
  <h1>¡Gracias por visitar <?= e($c['nombre']) ?>!</h1>
  <p>Tu opinión ayuda a otras personas a encontrarnos y a nosotros a mejorar. ¿Nos cuentas cómo te fue?</p>
  <div class="est">★★★★★</div>
  <?php if ($destino): ?>
    <a class="btn" href="<?= e($ir) ?>">Escribir mi reseña en Google</a>
    <div class="nota">Se abre Google Maps. Toma menos de un minuto.</div>
  <?php else: ?>
    <p><b>Este enlace aún no está configurado.</b></p>
  <?php endif; ?>
</div>
<div class="pie">Desarrollado por: <a href="https://explosion-creativa.com" target="_blank" rel="noopener">Explosión Creativa</a></div>
</body></html>
