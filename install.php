<?php
require __DIR__ . '/inc/bootstrap.php';

$errores = [];
$listo = false;

try {
    $hayUsuarios = (int)db()->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'usuarios'")->fetchColumn() > 0
        && (int)db()->query('SELECT COUNT(*) FROM usuarios')->fetchColumn() > 0;
} catch (Throwable $t) {
    exit('No se pudo conectar a la base de datos. Revisa config.php. Detalle: ' . e($t->getMessage()));
}

if ($hayUsuarios) {
    exit('ReseñasGO ya está instalado. Por seguridad, borra install.php del servidor. <a href="login.php">Ir al ingreso</a>');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nombre = trim($_POST['nombre'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pass = (string)($_POST['pass'] ?? '');
    if ($nombre === '') $errores[] = 'Escribe tu nombre.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errores[] = 'El correo no es válido.';
    if (mb_strlen($pass) < 8) $errores[] = 'La contraseña debe tener al menos 8 caracteres.';
    if (!$errores) {
        $sql = file_get_contents(__DIR__ . '/schema.sql');
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            db()->exec($stmt);
        }
        q('INSERT INTO usuarios (nombre, email, pass_hash) VALUES (?,?,?)', [$nombre, $email, password_hash($pass, PASSWORD_DEFAULT)]);
        $listo = true;
    }
}
?><!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Instalar ReseñasGO</title><link rel="stylesheet" href="assets/app.css"></head><body>
<div class="login card">
<?php if ($listo): ?>
  <h1>¡Instalado! ✅</h1>
  <p>Ahora <b>borra install.php</b> del servidor y entra con tu correo.</p>
  <a class="btn" href="login.php">Ir al ingreso</a>
<?php else: ?>
  <h1>Instalar ReseñasGO</h1>
  <?php foreach ($errores as $er): ?><div class="flash err"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Tu nombre</label><input type="text" name="nombre" required value="<?= e($_POST['nombre'] ?? '') ?>">
    <label>Correo de ingreso</label><input type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>">
    <label>Contraseña</label><input type="password" name="pass" required minlength="8">
    <p><button class="btn">Crear tablas y usuario</button></p>
  </form>
<?php endif; ?>
</div>
<div class="foot">Desarrollado por: <a href="https://explosion-creativa.com" target="_blank" rel="noopener">Explosión Creativa</a></div>
</body></html>
