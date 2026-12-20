<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$c = cliente_por_id((int)($_GET['id'] ?? 0));
if (!$c) {
    exit('Cliente no encontrado.');
}
$color = preg_match('/^#[0-9a-f]{3,8}$/i', (string)$c['color']) ? $c['color'] : '#1a73e8';
?><!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Cartel QR · <?= e($c['nombre']) ?></title>
<style>
  @page{size:A5 portrait;margin:0}
  body{margin:0;font-family:system-ui,Arial,sans-serif;background:#e5e7eb}
  .hoja{width:148mm;height:210mm;margin:10px auto;background:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:12mm;box-sizing:border-box;border-top:10mm solid <?= e($color) ?>}
  .logo{max-height:28mm;max-width:90mm;margin-bottom:6mm}
  h1{font-size:26px;margin:0 0 3mm}
  p{font-size:16px;color:#374151;margin:0 0 6mm}
  .est{font-size:34px;color:#fbbc04;letter-spacing:6px;margin-bottom:5mm}
  #qr{padding:4mm;border:2px solid #e5e7eb;border-radius:6mm}
  .pie{margin-top:6mm;font-size:13px;color:#6b7280}
  .barra{text-align:center;margin:14px}
  @media print{body{background:#fff}.barra{display:none}.hoja{margin:0}}
</style></head><body>
<div class="barra"><button onclick="print()" style="padding:10px 18px;font-size:15px">🖨 Imprimir</button></div>
<div class="hoja">
  <?php if ($c['logo_url']): ?><img class="logo" src="<?= e($c['logo_url']) ?>" alt=""><?php else: ?><h2 style="margin:0 0 6mm"><?= e($c['nombre']) ?></h2><?php endif; ?>
  <h1>¿Cómo te atendimos?</h1>
  <div class="est">★★★★★</div>
  <p>Escanea el código y cuéntanos en Google.<br>Toma menos de un minuto.</p>
  <div id="qr"></div>
  <div class="pie">Apunta la cámara de tu celular al código</div>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>new QRCode(document.getElementById('qr'), {text: <?= json_encode(url_publica($c, 'qr')) ?>, width: 220, height: 220, correctLevel: QRCode.CorrectLevel.M});</script>
</body></html>
