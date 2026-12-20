<?php
/*
 * API para que otros sistemas (agenda de citas, tienda, CRM) creen invitaciones.
 * POST cliente, key, email, nombre (opcional), horas (opcional)
 */
$SIN_SESION = true;
require __DIR__ . '/inc/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

function responder(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, ['ok' => false, 'error' => 'Usa POST']);
}
$in = $_POST;
if (!$in && str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json')) {
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
}
$c = cliente_por_slug((string)($in['cliente'] ?? ''));
if (!$c || !hash_equals((string)$c['api_key'], (string)($in['key'] ?? ''))) {
    responder(401, ['ok' => false, 'error' => 'Cliente o clave inválidos']);
}
$horas = isset($in['horas']) && $in['horas'] !== '' ? max(0, (int)$in['horas']) : null;
$motivo = crear_invitacion($c, (string)($in['email'] ?? ''), (string)($in['nombre'] ?? ''), $horas, 'api');
if ($motivo) {
    responder(200, ['ok' => false, 'omitida' => $motivo]);
}
responder(201, ['ok' => true]);
