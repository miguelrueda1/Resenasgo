<?php
require __DIR__ . '/inc/bootstrap.php';
require_login();

$c = cliente_por_id((int)($_GET['id'] ?? 0));
if (!$c) {
    flash('Cliente no encontrado.', 'err');
    redirect(url('index.php'));
}
$tabs = ['resenas', 'invitaciones', 'publicaciones', 'monitor', 'qr', 'widget', 'ajustes'];
$tab = in_array($_GET['tab'] ?? '', $tabs, true) ? $_GET['tab'] : 'resenas';
$aqui = url('cliente.php?id=' . $c['id'] . '&tab=' . $tab);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
}

require __DIR__ . '/views/' . $tab . '.php';
layout_foot();
