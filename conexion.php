<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['accion'] ?? '') === 'desconectar') {
        g_desconectar();
        flash('Google desconectado.');
    }
    redirect(url('conexion.php'));
}

$cuentas = null;
$errorPrueba = null;
if (g_conectado() && isset($_GET['probar'])) {
    try {
        $cuentas = g_cuentas();
    } catch (Throwable $t) {
        $errorPrueba = $t->getMessage();
    }
}

layout_head('Conexión con Google');
?>
<div class="card">
  <h2>Estado</h2>
  <?php if (!g_configurado()): ?>
    <div class="flash err">Faltan <code>google_client_id</code> y <code>google_client_secret</code> en config.php.</div>
  <?php elseif (!g_conectado()): ?>
    <p><span class="pill warn">No conectado</span></p>
    <p>Conecta la cuenta de Google que administra las fichas de tus clientes (la tuya de Explosión Creativa, con acceso de administrador a cada ficha).</p>
    <a class="btn" href="<?= e(url('google_callback.php?iniciar=1')) ?>">Conectar con Google</a>
  <?php else: ?>
    <p><span class="pill ok">Conectado</span></p>
    <div class="fila">
      <a class="btn sec" href="<?= e(url('conexion.php?probar=1')) ?>">Probar conexión</a>
      <form method="post" onsubmit="return confirm('¿Desconectar Google?')"><?= csrf_field() ?><input type="hidden" name="accion" value="desconectar"><button class="btn peligro">Desconectar</button></form>
    </div>
    <?php if ($errorPrueba): ?><div class="flash err" style="margin-top:12px"><?= e($errorPrueba) ?></div><?php endif; ?>
    <?php if (is_array($cuentas)): ?>
      <div class="flash ok" style="margin-top:12px">Funciona. Cuentas encontradas: <?= count($cuentas) ?></div>
      <ul><?php foreach ($cuentas as $a): ?><li><?= e($a['accountName'] ?? $a['name']) ?> <code><?= e($a['name']) ?></code></li><?php endforeach; ?></ul>
    <?php endif; ?>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Cómo pedir el acceso a la API de Google Business Profile</h2>
  <p class="ayuda">Sin esta aprobación Google da cuota 0 y el bot de respuestas, el monitor y las publicaciones no funcionan. Lo demás sí.</p>
  <div class="paso"><div class="n">1</div><div>En <b>console.cloud.google.com</b> crea un proyecto (ej. «ReseñasGO»).</div></div>
  <div class="paso"><div class="n">2</div><div>Llena el formulario de acceso a las APIs de Business Profile: busca en Google <b>«Business Profile APIs request access»</b> (página developers.google.com/my-business/content/prereqs). Usa un correo de tu dominio, pon el número del proyecto y explica que eres una agencia que gestiona las fichas de sus clientes para responder reseñas y publicar novedades.</div></div>
  <div class="paso"><div class="n">3</div><div>La cuenta de Google que pide el acceso debe administrar al menos una ficha verificada y activa desde hace más de 60 días, y tu web (explosion-creativa.com) debe coincidir con el correo.</div></div>
  <div class="paso"><div class="n">4</div><div>Cuando te aprueben, en <b>APIs y servicios &gt; Biblioteca</b> habilita: <i>My Business Account Management API</i>, <i>My Business Business Information API</i>, <i>Google My Business API</i> y <i>Business Profile Reviews API</i>.</div></div>
  <div class="paso"><div class="n">5</div><div>En <b>Pantalla de consentimiento OAuth</b> configura la app (tipo Externo) y agrega tu correo como usuario de prueba o publícala.</div></div>
  <div class="paso"><div class="n">6</div><div>En <b>Credenciales</b> crea un <i>ID de cliente OAuth</i> tipo <i>Aplicación web</i> con este URI de redirección:<br><code><?= e(url('google_callback.php')) ?></code><br>Copia el ID y el secreto en config.php.</div></div>
  <div class="paso"><div class="n">7</div><div>Vuelve aquí y toca <b>Conectar con Google</b>. Luego, en cada cliente, ve a <i>Ajustes &gt; Vincular ficha</i>.</div></div>
</div>
<?php layout_foot();
