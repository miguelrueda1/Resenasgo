<?php
/** @var array $c */
$linkQr = url_publica($c, 'qr');
$linkWeb = url_publica($c, 'link');
$directo = url_resena_google($c);

layout_head('QR y enlace', $c, 'qr');
if (!$directo) {
    echo '<div class="flash err">Falta el Place ID del negocio. Configúralo en Ajustes (o vincula la ficha y se llena solo).</div>';
}
?>
<div class="dos">
  <div class="card" style="text-align:center">
    <h2>Código QR</h2>
    <div id="qr" style="display:inline-block;padding:14px;background:#fff;border-radius:12px"></div>
    <p class="fila" style="justify-content:center">
      <button class="btn sec" onclick="descargar()">Descargar PNG</button>
      <a class="btn" href="<?= e(url('cartel.php?id=' . $c['id'])) ?>" target="_blank">Cartel para imprimir</a>
    </p>
    <p class="ayuda">Ponlo en el mostrador, el espejo, la factura o la tarjeta de cita.</p>
  </div>
  <div class="card">
    <h2>Enlaces</h2>
    <label>Para WhatsApp, Instagram y la web</label>
    <div class="fila"><input type="text" readonly value="<?= e($linkWeb) ?>" id="l1" style="flex:1"><button class="btn peq sec" onclick="copiar('l1')">Copiar</button></div>
    <div class="ayuda">Pasa por una página con la marca del negocio y cuenta los clics.</div>
    <?php if ($directo): ?>
    <label>Directo al formulario de Google</label>
    <div class="fila"><input type="text" readonly value="<?= e($directo) ?>" id="l2" style="flex:1"><button class="btn peq sec" onclick="copiar('l2')">Copiar</button></div>
    <?php endif; ?>
    <label>Mensaje listo para WhatsApp</label>
    <textarea id="l3" readonly>¡Gracias por visitarnos en <?= e($c['nombre']) ?>! 💛 Nos ayudarías mucho dejando tu opinión en Google, toma menos de un minuto: <?= e($linkWeb) ?></textarea>
    <button class="btn peq sec" onclick="copiar('l3')">Copiar mensaje</button>
    <p class="ayuda" style="margin-top:14px">Pídele la reseña a todos los clientes por igual, no solo a los contentos: Google prohíbe filtrar quién puede opinar y puede borrar reseñas si lo detecta.</p>
  </div>
</div>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
new QRCode(document.getElementById('qr'), {text: <?= json_encode($linkQr) ?>, width: 260, height: 260, correctLevel: QRCode.CorrectLevel.M});
function descargar(){
  const cv = document.querySelector('#qr canvas');
  const a = document.createElement('a');
  a.download = <?= json_encode('qr-' . $c['slug'] . '.png') ?>;
  a.href = cv.toDataURL('image/png');
  a.click();
}
function copiar(id){
  const el = document.getElementById(id); el.select();
  navigator.clipboard ? navigator.clipboard.writeText(el.value) : document.execCommand('copy');
}
</script>
