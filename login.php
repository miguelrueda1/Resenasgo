<?php
require __DIR__ . '/inc/bootstrap.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $intentos = $_SESSION['intentos'] ?? 0;
    if ($intentos >= 8 && ($_SESSION['bloqueo'] ?? 0) > time()) {
        $error = 'Demasiados intentos. Espera unos minutos.';
    } else {
        $u = q('SELECT * FROM usuarios WHERE email = ?', [trim($_POST['email'] ?? '')])->fetch();
        if ($u && password_verify((string)($_POST['pass'] ?? ''), $u['pass_hash'])) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            $_SESSION['unombre'] = $u['nombre'];
            unset($_SESSION['intentos'], $_SESSION['bloqueo']);
            redirect(url('index.php'));
        }
        $_SESSION['intentos'] = $intentos + 1;
        if ($_SESSION['intentos'] >= 8) {
            $_SESSION['bloqueo'] = time() + 600;
        }
        $error = 'Correo o contraseña incorrectos.';
    }
}
?><!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ingresar · ReseñasGO</title><link rel="stylesheet" href="<?= e(url('assets/app.css')) ?>"></head><body>
<div class="login card">
  <h1>⭐ ReseñasGO</h1>
  <?php if ($error): ?><div class="flash err"><?= e($error) ?></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Correo</label><input type="email" name="email" required autofocus>
    <label>Contraseña</label><input type="password" name="pass" required>
    <p><button class="btn">Ingresar</button></p>
  </form>
</div>
<div class="foot">Desarrollado por: <a href="https://explosion-creativa.com" target="_blank" rel="noopener">Explosión Creativa</a></div>
</body></html>
